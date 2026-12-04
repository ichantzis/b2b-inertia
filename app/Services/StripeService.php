<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Shop;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Stripe\Checkout\Session;
use Stripe\PaymentIntent;
use Stripe\Refund;
use Stripe\StripeClient;

/**
 * Thin wrapper around the Stripe SDK.
 *
 * Credentials come from the settings table (Dashboard > Settings > Payments) for the
 * active mode (test|live), falling back to config('services.stripe') / .env for the original shop only.
 */
class StripeService
{
    public const CURRENCY = 'eur';

    protected ?StripeClient $client = null;

    public function __construct(protected SettingsService $settings)
    {
    }

    // ---------------------------------------------------------------------
    // Configuration
    // ---------------------------------------------------------------------

    public function mode(): string
    {
        return $this->settings->get('stripe_mode', 'test') === 'live' ? 'live' : 'test';
    }

    public function publishableKey(): ?string
    {
        return $this->settings->get("stripe_{$this->mode()}_publishable_key") ?: $this->envFallback('key');
    }

    public function secretKey(): ?string
    {
        return $this->settings->getEncrypted("stripe_{$this->mode()}_secret_key") ?: $this->envFallback('secret');
    }

    public function webhookSecret(): ?string
    {
        return $this->settings->getEncrypted("stripe_{$this->mode()}_webhook_secret") ?: $this->envFallback('webhook_secret');
    }

    /** The active mode's secret key comes from .env, not from the settings (original shop only). */
    public function usesEnvSecret(): bool
    {
        return ! $this->settings->getEncrypted("stripe_{$this->mode()}_secret_key") && (bool) $this->envFallback('secret');
    }

    /**
     * The .env keys are the original shop's Stripe account. Other shops use only the keys
     * they saved, so their customers never pay into the platform's account.
     */
    private function envFallback(string $key): ?string
    {
        return Shop::currentId() === Shop::DEFAULT_ID ? config("services.stripe.{$key}") : null;
    }

    /**
     * Both keys are needed: the secret key creates the session server-side and the
     * publishable key loads the Payment Element on our checkout page.
     */
    public function isConfigured(): bool
    {
        return ! empty($this->secretKey()) && ! empty($this->publishableKey());
    }

    public function isEnabled(): bool
    {
        return (bool) $this->settings->get('payment_stripe_enabled', false) && $this->isConfigured();
    }

    public function isBankTransferEnabled(): bool
    {
        return (bool) $this->settings->get('payment_bank_transfer_enabled', true);
    }

    /**
     * Payment methods the client may choose at checkout, in display order.
     * Bank transfer is always kept as a fallback if nothing else is available.
     */
    public function enabledPaymentMethods(): array
    {
        $methods = [];

        if ($this->isEnabled()) {
            $methods[] = 'stripe';
        }
        if ($this->isBankTransferEnabled() || empty($methods)) {
            $methods[] = 'bank_transfer';
        }

        return $methods;
    }

    public function client(): StripeClient
    {
        if ($this->client) {
            return $this->client;
        }

        $secret = $this->secretKey();
        if (! $secret) {
            throw new RuntimeException('Stripe is not configured (missing secret key).');
        }

        return $this->client = new StripeClient($secret);
    }

    /**
     * Returns null on success or the error message on failure.
     */
    public function testConnection(): ?string
    {
        try {
            $this->client()->balance->retrieve();

            return null;
        } catch (\Throwable $e) {
            return $e->getMessage();
        }
    }

    // ---------------------------------------------------------------------
    // Checkout
    // ---------------------------------------------------------------------

    public static function toCents(float|string $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    public function createCheckoutSession(Order $order): Session
    {
        $order->loadMissing('items');

        $lineItems = [];
        $itemsTotalCents = 0;

        foreach ($order->items as $item) {
            $unitCents = self::toCents($item->price);
            $itemsTotalCents += $unitCents * $item->quantity;

            $description = collect([
                $item->type,
                $item->print_type === 'oil' ? 'Oil print' : null,
                $item->frame,
                $item->size,
            ])->filter()->implode(' | ');

            $productData = ['name' => mb_substr($item->artwork_title ?: 'Artwork', 0, 250)];
            if ($description !== '') {
                $productData['description'] = $description;
            }
            $image = $item->artwork_data['img_thumb'] ?? null;
            if ($image && str_starts_with($image, 'https://')) {
                $productData['images'] = [$image];
            }

            $lineItems[] = [
                'quantity' => $item->quantity,
                'price_data' => [
                    'currency' => self::CURRENCY,
                    'unit_amount' => $unitCents,
                    'product_data' => $productData,
                ],
            ];
        }

        $metadata = [
            'order_id' => (string) $order->id,
            'order_number' => $order->order_number,
        ];

        $params = [
            // Rendered on our own page with the Payment Element (no redirect to checkout.stripe.com).
            'ui_mode' => Session::UI_MODE_ELEMENTS,
            'mode' => 'payment',
            'line_items' => $lineItems,
            'customer_email' => $order->billing_email,
            'client_reference_id' => (string) $order->id,
            'metadata' => $metadata,
            'payment_intent_data' => [
                'metadata' => $metadata,
                'description' => 'Order ' . $order->order_number,
            ],
            'locale' => 'auto',
            'expires_at' => now()->addMinutes(30)->timestamp,
            // Where Stripe.js sends the customer after confirming (and back from 3DS / redirect-based methods).
            // success_url / cancel_url are not allowed in elements mode.
            // {CHECKOUT_SESSION_ID} is substituted by Stripe, so it must not go through route() encoding.
            'return_url' => route('checkout.stripe.success', $order) . '?session_id={CHECKOUT_SESSION_ID}',
        ];

        $discountCents = self::toCents($order->discount_amount ?? 0);
        if ($discountCents > 0) {
            // Local coupons are mirrored as one-off Stripe coupons so the session total includes the discount.
            $stripeCoupon = $this->client()->coupons->create([
                'amount_off' => min($discountCents, $itemsTotalCents),
                'currency' => self::CURRENCY,
                'duration' => 'once',
                'max_redemptions' => 1,
                'name' => mb_substr($order->coupon_code ?: 'Discount', 0, 40),
                'metadata' => $metadata,
            ], ['idempotency_key' => "coupon-order-{$order->id}-{$order->created_at?->timestamp}"]);

            $params['discounts'] = [['coupon' => $stripeCoupon->id]];
        }

        $stripeTotal = max(0, $itemsTotalCents - $discountCents);
        if ($stripeTotal !== self::toCents($order->total_amount)) {
            Log::warning('Stripe total mismatch', [
                'order' => $order->order_number,
                'stripe_cents' => $stripeTotal,
                'order_cents' => self::toCents($order->total_amount),
            ]);
        }

        return $this->client()->checkout->sessions->create(
            $params,
            ['idempotency_key' => "checkout-order-{$order->id}-{$order->created_at?->timestamp}"]
        );
    }

    public function retrieveSession(string $sessionId): Session
    {
        return $this->client()->checkout->sessions->retrieve($sessionId);
    }

    public function expireSession(string $sessionId): void
    {
        try {
            $session = $this->retrieveSession($sessionId);
            if ($session->status === Session::STATUS_OPEN) {
                $this->client()->checkout->sessions->expire($sessionId);
            }
        } catch (\Throwable $e) {
            Log::info("Could not expire Stripe session {$sessionId}: " . $e->getMessage());
        }
    }

    public function retrievePaymentIntent(string $paymentIntentId): PaymentIntent
    {
        return $this->client()->paymentIntents->retrieve($paymentIntentId, ['expand' => ['latest_charge']]);
    }

    // ---------------------------------------------------------------------
    // Refunds
    // ---------------------------------------------------------------------

    /**
     * Refund the given amount (EUR) or the full remaining amount when null.
     */
    public function refund(Order $order, ?float $amount = null, ?string $reason = null): Refund
    {
        if (! $order->stripe_payment_intent_id) {
            throw new RuntimeException('This order has no Stripe payment to refund.');
        }

        $params = [
            'payment_intent' => $order->stripe_payment_intent_id,
            'metadata' => [
                'order_id' => (string) $order->id,
                'order_number' => $order->order_number,
            ],
        ];

        if ($amount !== null) {
            $params['amount'] = self::toCents($amount);
        }
        if (in_array($reason, ['duplicate', 'fraudulent', 'requested_by_customer'], true)) {
            $params['reason'] = $reason;
        }

        return $this->client()->refunds->create($params);
    }
}
