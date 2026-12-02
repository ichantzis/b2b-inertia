<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Coupon;
use App\Models\NewsletterSubscriber;
use App\Services\NewsletterService;
use App\Services\OrderPaymentService;
use App\Services\StripeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Stripe\Checkout\Session as StripeSession;
use App\Http\Controllers\CartController;

class CheckoutController extends Controller
{
    public function __construct(
        protected StripeService $stripe,
        protected OrderPaymentService $payments,
    ) {}

    public function index(NewsletterService $newsletter)
    {
        $user = Auth::user();
        $cartController = app(CartController::class);
        $cart = $cartController->getCurrentCart(false);

        if ($cart) {
            // Prices are always recomputed server-side before showing the total.
            $repriced = $cartController->repriceCart($cart);
            if ($repriced['changed'] > 0 || $repriced['removed'] > 0) {
                $cartController->shareCartData();
            }
        }

        if (!$cart || $cart->items->isEmpty()) {
            return redirect()->route('cart.index')->withErrors(['cart' => 'Your cart is empty.']);
        }

        $cartTotal = $cartController->calculateCartTotal($cart);
        // We pass data to view, but we won't rely on it coming back in the request
        $cartItemsData = $cart->items->map(function ($item) {
            return [
                'id' => $item->id,
                'artwork_id' => $item->artwork_id,
                'type' => $item->type,
                'print_type' => $item->print_type ?? 'mono',
                'frame' => $item->frame,
                'size' => $item->size,
                'quantity' => $item->quantity,
                'artwork_data' => $item->artwork_data,
            ];
        })->all();

        return Inertia::render('Checkout', [
            'user' => $user,
            'cartItems' => $cartItemsData,
            'cartTotal' => $cartTotal,
            'paymentMethods' => $this->stripe->enabledPaymentMethods(),
            'isNewsletterSubscribed' => $newsletter->isSubscribed($user?->email),
        ]);
    }

    public function store(Request $request, NewsletterService $newsletter)
    {
        $user = Auth::user();

        // 1. GET CART FROM DB (Source of Truth)
        // We do not rely on $request->items because it might be missing data or manipulated.
        $cartController = app(CartController::class);
        $cart = $cartController->getCurrentCart(false);

        if (!$cart || $cart->items->isEmpty()) {
            return redirect()->route('cart.index')->with('error', 'Your cart is empty.');
        }

        // Recompute prices server-side. If anything the customer was shown has changed
        // (price list / tier updated, or a tampered stored price), send them back to review
        // instead of charging an amount they didn't see.
        $repriced = $cartController->repriceCart($cart);
        if ($cart->items->isEmpty()) {
            return redirect()->route('cart.index')
                ->with('error', 'The items in your cart are no longer available.');
        }
        if ($repriced['changed'] > 0 || $repriced['removed'] > 0) {
            return redirect()->route('checkout.index')
                ->with('error', 'Prices in your cart have been updated. Please review your order before placing it.');
        }

        // Recalculate Subtotal from DB to ensure accuracy
        $dbSubtotal = $cartController->calculateCartTotal($cart);

        // --- Validation Rules (Removed 'items' validation since we use DB) ---
        $validationRules = [
            'billingInfo.firstName' => 'required|string|max:255',
            'billingInfo.lastName' => 'required|string|max:255',
            'billingInfo.email' => 'required|email|max:255',
            'billingInfo.country' => 'required|string|size:2',
            'billingInfo.streetAddress' => 'required|string|max:255',
            'billingInfo.city' => 'required|string|max:255',
            'billingInfo.stateOrCounty' => 'nullable|string|max:255',
            'billingInfo.postalCode' => 'required|string|max:20',
            'billingInfo.phone' => 'nullable|string|max:30',

            'wantsInvoice' => 'required|boolean',
            'invoiceDetails.companyName' => 'required_if:wantsInvoice,true|nullable|string|max:255',
            'invoiceDetails.vatNumber' => 'required_if:wantsInvoice,true|nullable|string|max:50',
            'invoiceDetails.profession' => 'required_if:wantsInvoice,true|nullable|string|max:255',
            'invoiceDetails.taxOffice' => 'nullable|string|max:255',

            'shippingIsDifferent' => 'required|boolean',

            'shippingInfo.firstName' => 'required_if:shippingIsDifferent,true|nullable|string|max:255',
            'shippingInfo.lastName' => 'required_if:shippingIsDifferent,true|nullable|string|max:255',
            'shippingInfo.email' => 'required_if:shippingIsDifferent,true|nullable|email|max:255',
            'shippingInfo.country' => 'required_if:shippingIsDifferent,true|nullable|string|size:2',
            'shippingInfo.streetAddress' => 'required_if:shippingIsDifferent,true|nullable|string|max:255',
            'shippingInfo.city' => 'required_if:shippingIsDifferent,true|nullable|string|max:255',
            'shippingInfo.stateOrCounty' => 'nullable|string|max:255',
            'shippingInfo.postalCode' => 'required_if:shippingIsDifferent,true|nullable|string|max:20',
            'shippingInfo.phone' => 'nullable|string|max:30',

            'paymentMethod' => ['required', 'string', Rule::in($this->stripe->enabledPaymentMethods())],
            'notes' => 'nullable|string|max:1000',
            'coupon_code' => 'nullable|exists:coupons,code',
            'subscribeNewsletter' => 'nullable|boolean',
        ];

        $validatedData = $request->validate($validationRules);
        $isStripe = $validatedData['paymentMethod'] === 'stripe';

        try {
            DB::beginTransaction();

            $billing = $validatedData['billingInfo'];
            $shipping = $validatedData['shippingIsDifferent'] ? $validatedData['shippingInfo'] : $billing;
            $invoice = $validatedData['wantsInvoice'] ? ($validatedData['invoiceDetails'] ?? []) : [];

            // --- COUPON LOGIC (Applied to DB Subtotal) ---
            $discountAmount = 0;
            $couponCode = null;

            if (!empty($validatedData['coupon_code'])) {
                $coupon = Coupon::where('code', $validatedData['coupon_code'])->first();

                if ($coupon && $coupon->isValid()) {
                    $couponCode = $coupon->code;
                    
                    if ($coupon->type === 'fixed') {
                        $discountAmount = $coupon->value;
                    } else {
                        $discountAmount = round(($dbSubtotal * $coupon->value) / 100, 2);
                    }
                    $discountAmount = min($discountAmount, $dbSubtotal);

                    // Stripe orders consume the coupon only once payment succeeds (OrderPaymentService::markPaid).
                    if (!$isStripe) {
                        $coupon->increment('used_count');
                    }
                }
            }

            $finalTotal = max(0, $dbSubtotal - $discountAmount);

            // --- UPDATE USER PROFILE ---
            if ($user) {
                $userUpdates = [
                    'address'     => $billing['streetAddress'],
                    'city'        => $billing['city'],
                    'postal_code' => $billing['postalCode'],
                    'country'     => $billing['country'],
                    'phone'       => $billing['phone'] ?? null,
                ];
                if ($validatedData['wantsInvoice'] && !empty($invoice)) {
                    $userUpdates['company_name'] = $invoice['companyName'] ?? null;
                    $userUpdates['vat_number']   = $invoice['vatNumber'] ?? null;
                    $userUpdates['tax_office']   = $invoice['taxOffice'] ?? null;
                    $userUpdates['profession']   = $invoice['profession'] ?? null;
                }
                $user->update($userUpdates);
            }

            // --- CREATE ORDER ---
            $order = Order::create([
                'user_id' => $user->id,
                'order_number' => 'ORD-TEMP-' . uniqid(),
                'total_amount' => $finalTotal,
                'status' => 'pending',
                'billing_first_name' => $billing['firstName'],
                'billing_last_name' => $billing['lastName'],
                'billing_email' => $billing['email'],
                'billing_address' => $billing['streetAddress'],
                'billing_city' => $billing['city'],
                'billing_state_or_county' => $billing['stateOrCounty'] ?? null,
                'billing_country' => $billing['country'],
                'billing_postal_code' => $billing['postalCode'],
                'billing_phone' => $billing['phone'] ?? null,
                'wants_invoice' => $validatedData['wantsInvoice'],
                'invoice_company_name' => $invoice['companyName'] ?? null,
                'invoice_vat_number' => $invoice['vatNumber'] ?? null,
                'invoice_tax_office' => $invoice['taxOffice'] ?? null,
                'invoice_profession' => $invoice['profession'] ?? null,
                'shipping_is_different' => $validatedData['shippingIsDifferent'],
                'shipping_first_name' => $shipping['firstName'],
                'shipping_last_name' => $shipping['lastName'],
                'shipping_email' => $shipping['email'] ?? $billing['email'],
                'shipping_address' => $shipping['streetAddress'],
                'shipping_city' => $shipping['city'],
                'shipping_state_or_county' => $shipping['stateOrCounty'] ?? null,
                'shipping_country' => $shipping['country'],
                'shipping_postal_code' => $shipping['postalCode'],
                'shipping_phone' => $shipping['phone'] ?? $billing['phone'] ?? null,
                'payment_method' => $validatedData['paymentMethod'],
                'payment_status' => 'pending',
                'notes' => $validatedData['notes'] ?? null,
                'coupon_code' => $couponCode,
                'discount_amount' => $discountAmount,
            ]);

            $order->update([
                'order_number' => 'ORD-' . str_pad($order->id, 5, '0', STR_PAD_LEFT)
            ]);

            // --- CREATE ITEMS FROM DB CART (Not Request) ---
            foreach ($cart->items as $cartItem) {
                // $cartItem->artwork_data is already a JSON array from your DB
                // so accessing ['title'] and ['price'] is safe and accurate.
                
                OrderItem::create([
                    'order_id' => $order->id,
                    'artwork_id' => $cartItem->artwork_id,
                    // Use the title stored in the Cart DB
                    'artwork_title' => $cartItem->artwork_data['title'] ?? 'Artwork', 
                    'type' => $cartItem->type,
                    'print_type' => $cartItem->print_type ?? 'mono',
                    'frame' => $cartItem->frame,
                    'size' => $cartItem->size,
                    'price' => $cartItem->artwork_data['price'] ?? 0,
                    'quantity' => $cartItem->quantity,
                    // Pass the full JSON structure (including img_thumb) from Cart DB
                    'artwork_data' => $cartItem->artwork_data, 
                ]);
            }

            // Stripe: keep the cart until the payment succeeds, so a cancelled payment can be retried.
            if (!$isStripe) {
                $cartController->clearCart();
            }
            DB::commit();

        } catch (\Illuminate\Validation\ValidationException $e) {
            DB::rollBack();
            throw $e;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Order creation failed: ' . $e->getMessage(), ['exception' => $e]);
            return redirect()->route('checkout.index')->with('error', 'There was an issue placing your order.');
        }

        // Newsletter opt-in (double opt-in email). Must never block the order.
        if (!empty($validatedData['subscribeNewsletter'])) {
            try {
                $newsletter->subscribe($billing['email'], NewsletterSubscriber::SOURCE_CHECKOUT, $user, $request->ip());
            } catch (\Throwable $e) {
                Log::error('Newsletter subscription at checkout failed: ' . $e->getMessage(), ['order' => $order->order_number]);
            }
        }

        if (!$isStripe) {
            $this->payments->sendOrderPlacedNotifications($order);

            return Inertia::location(route('checkout.complete', $order));
        }

        // --- STRIPE: create the Checkout Session, then collect the card on our own payment page ---
        try {
            $session = $this->stripe->createCheckoutSession($order);
            $order->update(['stripe_checkout_session_id' => $session->id]);

            return redirect()->route('checkout.pay', $order);
        } catch (\Throwable $e) {
            Log::error('Stripe checkout session creation failed: ' . $e->getMessage(), ['order' => $order->order_number]);
            $this->payments->markFailed($order);

            return redirect()->route('checkout.index')
                ->with('error', 'We could not start the card payment. Please try again or choose another payment method.');
        }
    }

    /**
     * On-site payment step: renders Stripe's Payment Element for the order's Checkout Session.
     */
    public function pay(Request $request, Order $order)
    {
        $this->authorizeOrder($request, $order);

        if (!$order->isStripe() || $order->isPaid()) {
            return redirect()->route('checkout.complete', $order);
        }

        if ($order->payment_status !== 'pending' || !$order->stripe_checkout_session_id) {
            return redirect()->route('checkout.index')
                ->with('error', 'This payment is no longer active. Your cart is still saved - please place the order again.');
        }

        try {
            $session = $this->stripe->retrieveSession($order->stripe_checkout_session_id);
        } catch (\Throwable $e) {
            Log::error('Stripe session retrieval failed: ' . $e->getMessage(), ['order' => $order->order_number]);

            return redirect()->route('checkout.index')
                ->with('error', 'We could not load the card payment form. Please try again or choose another payment method.');
        }

        if ($session->status !== StripeSession::STATUS_OPEN) {
            return $this->redirectForSession($order, $session);
        }

        $order->load('items');

        return Inertia::render('CheckoutPayment', [
            'order' => $order->only([
                'order_number', 'total_amount', 'discount_amount', 'coupon_code',
                'billing_first_name', 'billing_last_name', 'billing_email', 'billing_address',
                'billing_city', 'billing_state_or_county', 'billing_postal_code', 'billing_country',
            ]) + [
                'items' => $order->items->map(fn ($item) => $item->only([
                    'id', 'artwork_id', 'artwork_title', 'type', 'print_type', 'frame', 'size',
                    'price', 'quantity', 'artwork_data',
                ]))->all(),
            ],
            'subtotal' => round($order->items->sum(fn ($item) => (float) $item->price * $item->quantity), 2),
            'stripe' => [
                'publishableKey' => $this->stripe->publishableKey(),
                'clientSecret' => $session->client_secret,
            ],
            // Prefills the Payment Element's billing fields (country / postcode) from the checkout form.
            'billingAddress' => [
                'name' => trim($order->billing_first_name . ' ' . $order->billing_last_name),
                'address' => [
                    'line1' => $order->billing_address,
                    'city' => $order->billing_city,
                    'state' => $order->billing_state_or_county,
                    'postal_code' => $order->billing_postal_code,
                    'country' => $order->billing_country,
                ],
            ],
        ]);
    }

    /**
     * return_url of the Checkout Session: Stripe.js sends the customer here after confirming
     * the payment (also after 3DS or redirect-based payment methods).
     */
    public function stripeSuccess(Request $request, Order $order)
    {
        $this->authorizeOrder($request, $order);

        $sessionId = (string) $request->query('session_id', '');

        if (!$order->isStripe() || $order->isPaid() || $sessionId === '' || $sessionId !== $order->stripe_checkout_session_id) {
            return redirect()->route('checkout.complete', $order);
        }

        try {
            $session = $this->stripe->retrieveSession($sessionId);
        } catch (\Throwable $e) {
            Log::error('Stripe success verification failed: ' . $e->getMessage(), ['order' => $order->order_number]);

            // The webhook will still finalise the order.
            return redirect()->route('checkout.complete', $order);
        }

        return $this->redirectForSession($order, $session);
    }

    /**
     * "Edit details" on the payment page: abandon this payment and go back to the checkout form.
     */
    public function stripeCancel(Request $request, Order $order)
    {
        $this->authorizeOrder($request, $order);

        if ($order->isStripe() && !$order->isPaid() && $order->payment_status === 'pending') {
            if ($order->stripe_checkout_session_id) {
                try {
                    $session = $this->stripe->retrieveSession($order->stripe_checkout_session_id);

                    // Paid in the meantime (e.g. in another tab): never cancel a completed payment.
                    if ($session->status === StripeSession::STATUS_COMPLETE) {
                        return $this->redirectForSession($order, $session);
                    }
                } catch (\Throwable $e) {
                    Log::info('Stripe session retrieval on cancel failed: ' . $e->getMessage(), ['order' => $order->order_number]);
                }

                $this->stripe->expireSession($order->stripe_checkout_session_id);
            }
            $this->payments->markCancelled($order);
        }

        return redirect()->route('checkout.index')
            ->with('success', 'Payment cancelled. Your cart is still saved - update your details and continue when you are ready.');
    }

    /**
     * Where to send the customer for a Checkout Session's current state.
     * The webhook remains the source of truth; this only speeds up the happy path.
     */
    protected function redirectForSession(Order $order, StripeSession $session)
    {
        if ($session->status === StripeSession::STATUS_COMPLETE) {
            if ($session->payment_status === StripeSession::PAYMENT_STATUS_PAID) {
                $this->payments->markPaid($order, $session);
            }
            // Otherwise (delayed payment methods) the webhook will finalise the order.

            return redirect()->route('checkout.complete', $order);
        }

        if ($session->status === StripeSession::STATUS_EXPIRED) {
            $this->payments->markExpired($order);

            return redirect()->route('checkout.index')
                ->with('error', 'Your payment session expired. Your cart is still saved - please place the order again.');
        }

        // Still open: e.g. the customer backed out of a bank / wallet redirect.
        return redirect()->route('checkout.pay', $order)
            ->with('error', 'Your payment was not completed. Please try again or use another payment method.');
    }

    public function complete(Request $request, Order $order)
    {
        $this->authorizeOrder($request, $order);

        return Inertia::render('CheckoutComplete', [
            'order' => array_merge($order->load('items')->toArray(), [
                'card_summary' => $order->cardSummary(),
                'card_brand' => $order->payment_details['brand'] ?? null,
                'card_last_four' => $order->payment_details['last4'] ?? null,
                'receipt_url' => $order->payment_details['receipt_url'] ?? null,
            ]),
        ]);
    }

    protected function authorizeOrder(Request $request, Order $order): void
    {
        if (!$request->user() || $request->user()->id !== $order->user_id) {
            abort(403);
        }
    }

    public function validateCoupon(Request $request)
    {
        $request->validate(['code' => 'required|string']);
        $coupon = Coupon::where('code', $request->code)->first();
        if (!$coupon || !$coupon->isValid()) {
            return response()->json(['message' => 'Invalid or expired coupon.'], 422);
        }
        return response()->json([
            'code' => $coupon->code,
            'type' => $coupon->type,
            'value' => $coupon->value,
            'message' => 'Coupon applied successfully!'
        ]);
    }
}