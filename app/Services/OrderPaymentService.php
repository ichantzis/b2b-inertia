<?php

namespace App\Services;

use App\Mail\NewOrderAdminNotification;
use App\Mail\OrderConfirmation;
use App\Mail\OrderRefunded;
use App\Mail\PaymentFailed;
use App\Models\Cart;
use App\Models\Coupon;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Stripe\Checkout\Session;

/**
 * Order payment state transitions.
 *
 * Every method is idempotent: the Stripe success redirect and the webhook may both
 * report the same payment, so state is re-checked under a row lock before changing.
 */
class OrderPaymentService
{
    public function __construct(
        protected StripeService $stripe,
        protected SettingsService $settings,
    ) {
    }

    /**
     * Mark a Stripe order as paid. Returns true only for the call that performed the transition.
     */
    public function markPaid(Order $order, Session $session): bool
    {
        $paymentIntentId = is_string($session->payment_intent)
            ? $session->payment_intent
            : $session->payment_intent?->id;

        // Network call kept outside the DB transaction.
        $details = $this->fetchPaymentDetails($paymentIntentId, (bool) $session->livemode);

        $transitioned = DB::transaction(function () use ($order, $session, $paymentIntentId, $details) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->first();

            if (! $locked || $locked->isPaid()) {
                return false;
            }

            $locked->update([
                'payment_status' => 'paid',
                'status' => 'processing',
                'paid_at' => now(),
                'stripe_checkout_session_id' => $locked->stripe_checkout_session_id ?: $session->id,
                'stripe_payment_intent_id' => $paymentIntentId,
                'transaction_id' => $paymentIntentId,
                'payment_details' => $details,
            ]);

            // Deferred until payment so abandoned checkouts don't consume coupon usages.
            if ($locked->coupon_code) {
                Coupon::where('code', $locked->coupon_code)->increment('used_count');
            }

            // No auth/session inside a webhook, so clear the cart by owner.
            if ($locked->user_id) {
                Cart::where('user_id', $locked->user_id)->delete();
            }

            return true;
        });

        if ($transitioned) {
            $order->refresh();
            $this->sendOrderPlacedNotifications($order);
        }

        return $transitioned;
    }

    public function markFailed(Order $order): bool
    {
        $changed = $this->transitionUnpaid($order, ['payment_status' => 'failed', 'status' => 'cancelled']);

        if ($changed) {
            $this->safeSend($order->billing_email, new PaymentFailed($order->refresh()), 'payment failed');
        }

        return $changed;
    }

    public function markExpired(Order $order): bool
    {
        return $this->transitionUnpaid($order, ['payment_status' => 'expired', 'status' => 'cancelled']);
    }

    public function markCancelled(Order $order): bool
    {
        return $this->transitionUnpaid($order, ['payment_status' => 'cancelled', 'status' => 'cancelled']);
    }

    /**
     * Sync the refunded total (EUR, absolute value as reported by Stripe).
     * Returns the newly refunded amount (0 when nothing changed), so callers can avoid duplicate emails.
     */
    public function applyRefund(Order $order, float $totalRefunded): float
    {
        $delta = DB::transaction(function () use ($order, $totalRefunded) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->first();
            if (! $locked) {
                return 0.0;
            }

            $current = (float) $locked->refunded_amount;
            $totalRefunded = round(min($totalRefunded, (float) $locked->total_amount), 2);

            if ($totalRefunded <= $current) {
                return 0.0;
            }

            $isFull = $totalRefunded >= (float) $locked->total_amount;

            $locked->update([
                'refunded_amount' => $totalRefunded,
                'payment_status' => $isFull ? 'refunded' : 'partially_refunded',
                'status' => $isFull ? 'refunded' : $locked->status,
            ]);

            return round($totalRefunded - $current, 2);
        });

        $order->refresh();

        return $delta;
    }

    public function sendRefundNotification(Order $order, float $amount): void
    {
        $this->safeSend($order->billing_email, new OrderRefunded($order, $amount), 'refund');
    }

    /**
     * Admin + customer emails for a newly placed (bank transfer) or newly paid (Stripe) order.
     */
    public function sendOrderPlacedNotifications(Order $order): void
    {
        $order->loadMissing('items');

        $adminEmail = $this->settings->get('admin_notification_email', config('mail.from.address'));
        if ($adminEmail) {
            $this->safeSend($adminEmail, new NewOrderAdminNotification($order), 'admin notification');
        }

        $this->safeSend($order->billing_email, new OrderConfirmation($order), 'customer confirmation');
    }

    // ---------------------------------------------------------------------

    protected function transitionUnpaid(Order $order, array $attributes): bool
    {
        $changed = DB::transaction(function () use ($order, $attributes) {
            $locked = Order::whereKey($order->id)->lockForUpdate()->first();

            if (! $locked || $locked->payment_status !== 'pending') {
                return false;
            }

            $locked->update($attributes);

            return true;
        });

        $order->refresh();

        return $changed;
    }

    protected function fetchPaymentDetails(?string $paymentIntentId, bool $livemode): array
    {
        $details = ['livemode' => $livemode];

        if (! $paymentIntentId) {
            return $details;
        }

        try {
            $intent = $this->stripe->retrievePaymentIntent($paymentIntentId);
            $charge = $intent->latest_charge;

            if ($charge && ! is_string($charge)) {
                $pmd = $charge->payment_method_details;
                $details['type'] = $pmd?->type;
                $details['receipt_url'] = $charge->receipt_url;

                if ($pmd && $pmd->type === 'card' && $pmd->card) {
                    $details['brand'] = $pmd->card->brand;
                    $details['last4'] = $pmd->card->last4;
                }
            }
        } catch (\Throwable $e) {
            Log::warning("Could not fetch Stripe payment details for {$paymentIntentId}: " . $e->getMessage());
        }

        return $details;
    }

    protected function safeSend(?string $to, $mailable, string $label): void
    {
        if (! $to) {
            return;
        }

        try {
            Mail::to($to)->send($mailable);
        } catch (\Throwable $e) {
            Log::error("Failed to send {$label} email: " . $e->getMessage());
        }
    }
}
