<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Services\OrderPaymentService;
use App\Services\StripeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Stripe\Checkout\Session;
use Stripe\Event;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;

/**
 * Receives Stripe events (public, CSRF-exempt, verified by signature).
 *
 * Subscribe the endpoint in the Stripe dashboard to:
 *   checkout.session.completed, checkout.session.async_payment_succeeded,
 *   checkout.session.async_payment_failed, checkout.session.expired, charge.refunded
 */
class StripeWebhookController extends Controller
{
    public const EVENTS = [
        'checkout.session.completed',
        'checkout.session.async_payment_succeeded',
        'checkout.session.async_payment_failed',
        'checkout.session.expired',
        'charge.refunded',
    ];

    public function __construct(
        protected StripeService $stripe,
        protected OrderPaymentService $payments,
    ) {
    }

    public function __invoke(Request $request)
    {
        $secret = $this->stripe->webhookSecret();
        if (! $secret) {
            Log::error('Stripe webhook received but no webhook secret is configured.');

            return response('Webhook not configured', 500);
        }

        try {
            $event = Webhook::constructEvent(
                $request->getContent(),
                (string) $request->header('Stripe-Signature'),
                $secret
            );
        } catch (SignatureVerificationException|\UnexpectedValueException $e) {
            Log::warning('Invalid Stripe webhook: ' . $e->getMessage());

            return response('Invalid signature', 400);
        }

        try {
            $this->handle($event);
        } catch (\Throwable $e) {
            Log::error("Stripe webhook {$event->type} ({$event->id}) failed: " . $e->getMessage(), ['exception' => $e]);

            // Non-2xx makes Stripe retry later.
            return response('Webhook handler error', 500);
        }

        return response('OK', 200);
    }

    protected function handle(Event $event): void
    {
        $object = $event->data->object;

        switch ($event->type) {
            case 'checkout.session.completed':
                /** @var Session $object */
                if ($order = $this->findOrderForSession($object)) {
                    if ($object->payment_status === Session::PAYMENT_STATUS_PAID) {
                        $this->payments->markPaid($order, $object);
                    }
                    // 'unpaid' = delayed payment method: wait for async_payment_* events.
                }
                break;

            case 'checkout.session.async_payment_succeeded':
                if ($order = $this->findOrderForSession($object)) {
                    $this->payments->markPaid($order, $object);
                }
                break;

            case 'checkout.session.async_payment_failed':
                if ($order = $this->findOrderForSession($object)) {
                    $this->payments->markFailed($order);
                }
                break;

            case 'checkout.session.expired':
                if ($order = $this->findOrderForSession($object)) {
                    $this->payments->markExpired($order);
                }
                break;

            case 'charge.refunded':
                $paymentIntentId = is_string($object->payment_intent) ? $object->payment_intent : $object->payment_intent?->id;
                $order = $paymentIntentId
                    ? Order::where('stripe_payment_intent_id', $paymentIntentId)->first()
                    : null;

                if ($order) {
                    $delta = $this->payments->applyRefund($order, $object->amount_refunded / 100);
                    // Delta is 0 when the admin refund action already recorded it (and emailed).
                    if ($delta > 0) {
                        $this->payments->sendRefundNotification($order, $delta);
                    }
                }
                break;

            default:
                // Not interesting - acknowledge so Stripe stops retrying.
                break;
        }
    }

    protected function findOrderForSession($session): ?Order
    {
        $order = null;

        $orderId = $session->metadata->order_id ?? $session->client_reference_id ?? null;
        if ($orderId) {
            $order = Order::find($orderId);
        }

        // Guard against metadata from another environment pointing at an unrelated local order.
        if ($order && $order->stripe_checkout_session_id && $order->stripe_checkout_session_id !== $session->id) {
            $order = null;
        }

        $order ??= Order::where('stripe_checkout_session_id', $session->id)->first();

        if (! $order) {
            Log::warning("Stripe webhook: no order found for checkout session {$session->id}");
        }

        return $order;
    }
}
