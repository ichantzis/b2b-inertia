<?php

namespace App\Http\Controllers\Admin; // Note the Admin namespace

use App\Http\Controllers\Controller; // Base Controller
use App\Models\Order;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Illuminate\Validation\Rule;
use Carbon\Carbon; // For date filtering

// For exports (you'll need to install these packages)
use Maatwebsite\Excel\Facades\Excel; // For Excel
use App\Exports\OrdersExport; // We'll create this custom export class
use Barryvdh\DomPDF\Facade\Pdf; // For PDF (using barryvdh/laravel-dompdf)
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Http;
use App\Services\PictufyService;
use App\Services\OrderPaymentService;
use App\Services\StripeService;
use App\Models\OrderItem;
use App\Models\ProductionOrder;
use App\Http\Controllers\Concerns\StreamsArtworkDownloads;
use App\Services\ProductionService;

class OrderController extends Controller
{
    use StreamsArtworkDownloads;

    /**
     * Display a listing of the orders.
     */
    public function index(Request $request)
    {
        // 1. Sort parameters (default: newest first). Whitelisted, as they go into the SQL.
        // Table column => what it sorts by. 'customer_name' is handled separately below.
        $sortColumns = [
            'id' => 'id',
            'order_number' => 'order_number',
            'total_amount' => 'total_amount',
            'print_on_material_value' => 'total_amount', // a fixed 15% of the total
            'status' => 'status',
            'payment_status' => 'payment_status',
            'created_at' => 'created_at',
        ];

        $sortField = $request->input('sort', 'created_at');
        if ($sortField !== 'customer_name' && ! array_key_exists($sortField, $sortColumns)) {
            $sortField = 'created_at';
        }
        $sortDirection = $request->input('direction') === 'asc' ? 'asc' : 'desc';

        // 2. Start Query
        $query = Order::with('customer', 'productionOrder:id,order_id,status');

        // Abandoned card checkouts are hidden unless asked for
        $showAbandoned = $request->boolean('show_abandoned');
        if (! $showAbandoned) {
            $query->withoutAbandoned();
        }

        // 3. Sorting
        if ($sortField === 'customer_name') {
            // Same name the table shows: the account's name, else the billing name
            $query->orderByRaw(
                "COALESCE((SELECT name FROM users WHERE users.id = orders.user_id), CONCAT(billing_first_name, ' ', billing_last_name)) {$sortDirection}"
            );
        } else {
            $query->orderBy($sortColumns[$sortField], $sortDirection);
        }
        // Tie-breaker: without it, rows with equal values (e.g. same status) can repeat or go missing across pages
        $query->orderBy('id', $sortDirection);

        // 4. Date range: either end may be left empty (same as the export)
        try {
            if ($request->filled('start_date')) {
                $query->where('created_at', '>=', Carbon::parse($request->input('start_date'))->startOfDay());
            }
            if ($request->filled('end_date')) {
                $query->where('created_at', '<=', Carbon::parse($request->input('end_date'))->endOfDay());
            }
        } catch (\Exception) {
            // Invalid date format: ignore the filter
        }

        $orders = $query->paginate(15)
            ->withQueryString()
            ->through(fn($order) => [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'customer_name' => $order->customer ? $order->customer->name : ($order->billing_first_name . ' ' . $order->billing_last_name),
                'customer_email' => $order->customer ? $order->customer->email : $order->billing_email,
                'total_amount' => $order->total_amount,
                'status' => $order->status,
                'payment_status' => $order->payment_status,
                'payment_method' => $order->payment_method,
                'payment_method_label' => $order->paymentMethodLabel(),
                'created_at' => $order->created_at->format('Y-m-d H:i:s'),
                'print_on_material_value' => $order->total_amount * 0.15,
                'production_status' => $order->productionOrder?->status,
            ]);

        return Inertia::render('dashboard/orders/Index', [
            'orders' => $orders,
            // Sort as actually applied, so the table's arrows match and later requests keep it
            'filters' => $request->only(['start_date', 'end_date']) + [
                'sort' => $sortField,
                'direction' => $sortDirection,
                'show_abandoned' => $showAbandoned,
            ],
            'abandonedCount' => Order::abandoned()->count(),
        ]);
    }

    /**
     * Display the specified order.
     */
    public function show(Order $order, ProductionService $productionService)
    {
        $order->load('items', 'customer', 'productionOrder'); // Eager load items and customer
        $production = $order->productionOrder;

        return Inertia::render('dashboard/orders/Show', [ // Or Show.vue if editing is a separate step
            // Sent to production: its progress. Not yet: what sending would do.
            'production' => $production ? [
                'id' => $production->id,
                'status' => $production->status,
                'ship_to' => $production->ship_to,
                'shipping_address' => $production->shipping_address,
                'wholesale' => $production->isWholesale(),
                'wholesale_total' => $production->wholesale_total,
                'wholesale_missing' => $production->wholesaleMissing(),
                'items' => collect($production->items)
                    ->map(fn ($item) => ['order_item_id' => $item['order_item_id'], 'wholesale_price' => $item['wholesale_price']])
                    ->all(),
                'sent_at' => $production->sent_at?->format('Y-m-d H:i'),
                'started_at' => $production->started_at?->format('Y-m-d H:i'),
                'shipped_at' => $production->shipped_at?->format('Y-m-d H:i'),
                'tracking_number' => $production->tracking_number,
                'carrier' => $production->carrier,
                'shop_notes' => $production->shop_notes,
                'can_withdraw' => $production->status === ProductionOrder::STATUS_QUEUED,
            ] : null,
            'productionPreview' => $production ? null : $productionService->preview($order),
            'order' => [ // Transform the main order object
                'id' => $order->id,
                'order_number' => $order->order_number,
                'total_amount' => $order->total_amount,
                'status' => $order->status,
                'billing_first_name' => $order->billing_first_name,
                'billing_last_name' => $order->billing_last_name,
                'billing_email' => $order->billing_email,
                'billing_address' => $order->billing_address,
                'billing_city' => $order->billing_city,
                'billing_state_or_county' => $order->billing_state_or_county,
                'billing_country' => $order->billing_country,
                'billing_postal_code' => $order->billing_postal_code,
                'billing_phone' => $order->billing_phone,
                'wants_invoice' => $order->wants_invoice,
                'invoice_company_name' => $order->invoice_company_name,
                'invoice_vat_number' => $order->invoice_vat_number,
                'invoice_tax_office' => $order->invoice_tax_office,
                'invoice_profession' => $order->invoice_profession,
                'shipping_is_different' => $order->shipping_is_different,
                'shipping_first_name' => $order->shipping_first_name,
                'shipping_last_name' => $order->shipping_last_name,
                'shipping_email' => $order->shipping_email,
                'shipping_address' => $order->shipping_address,
                'shipping_city' => $order->shipping_city,
                'shipping_state_or_county' => $order->shipping_state_or_county,
                'shipping_country' => $order->shipping_country,
                'shipping_postal_code' => $order->shipping_postal_code,
                'shipping_phone' => $order->shipping_phone,
                'coupon_code' => $order->coupon_code,
                'discount_amount' => $order->discount_amount,
                'payment_method' => $order->payment_method,
                'payment_status' => $order->payment_status,
                'transaction_id' => $order->transaction_id,
                'payment_method_label' => $order->paymentMethodLabel(),
                'stripe_checkout_session_id' => $order->stripe_checkout_session_id,
                'stripe_payment_intent_id' => $order->stripe_payment_intent_id,
                'stripe_dashboard_url' => $order->stripeDashboardUrl(),
                'paid_at' => $order->paid_at?->format('Y-m-d H:i:s'),
                'refunded_amount' => $order->refunded_amount,
                'refundable_amount' => $order->refundableAmount(),
                'payment_details' => $order->payment_details,
                'card_summary' => $order->cardSummary(),
                'notes' => $order->notes,
                'created_at' => $order->created_at->format('Y-m-d H:i:s'),
                'updated_at' => $order->updated_at->format('Y-m-d H:i:s'),
                'customer' => $order->customer ? [ // Basic customer info
                    'id' => $order->customer->id,
                    'name' => $order->customer->name,
                    'email' => $order->customer->email,
                ] : null,
                'items' => $order->items->map(fn($item) => [ // Transform order items
                    'id' => $item->id,
                    'artwork_id' => $item->artwork_id,
                    'artwork_title' => $item->artwork_title,
                    'type' => $item->type,
                    'print_type' => $item->print_type ?? 'mono',
                    'frame' => $item->frame,
                    'size' => $item->size,
                    'price' => $item->price,
                    'quantity' => $item->quantity,
                    'artwork_data' => $item->artwork_data, // Contains img_thumb etc.
                ]),
            ]
        ]);
    }

    /**
     * Update the specified order in storage.
     */
    public function update(Request $request, Order $order) // Renamed from updateOrder to update
    {
        // Define which fields are editable and their validation rules
        // 'sometimes' means the field is only validated if present in the request.
        // 'nullable' means it can be present but empty.
        // 'required' means it must be present and not empty.
        // Use 'required_if' for conditional requirements.

        $validatedData = $request->validate([
            'status' => ['required', Rule::in(['pending', 'processing', 'shipped', 'completed', 'delivered', 'cancelled', 'refunded'])],
            'payment_status' => ['required', Rule::in(Order::PAYMENT_STATUSES)],
            'notes' => 'nullable|string|max:1000',
            'transaction_id' => 'nullable|string|max:255',

            // Billing Information - use 'sometimes' if you only want to update if sent
            'billing_first_name' => 'sometimes|required|string|max:255',
            'billing_last_name' => 'sometimes|required|string|max:255',
            'billing_email' => 'sometimes|required|email|max:255',
            'billing_address' => 'sometimes|required|string|max:255',
            'billing_city' => 'sometimes|required|string|max:255',
            'billing_state_or_county' => 'nullable|string|max:255', // Already nullable in DB
            'billing_country' => 'sometimes|required|string|max:50', // Or size:2 if using codes
            'billing_postal_code' => 'sometimes|required|string|max:20',
            'billing_phone' => 'nullable|string|max:30',

            // Invoice Details
            'wants_invoice' => 'sometimes|required|boolean',
            'invoice_company_name' => 'required_if:wants_invoice,true|nullable|string|max:255',
            'invoice_vat_number' => 'required_if:wants_invoice,true|nullable|string|max:50',
            'invoice_tax_office' => 'nullable|string|max:255',
            'invoice_profession' => 'required_if:wants_invoice,true|nullable|string|max:255',

            // Shipping Information
            'shipping_is_different' => 'sometimes|required|boolean',
            // If shipping_is_different is true, these become conditionally required.
            // If shipping_is_different is false, these fields might not be sent by the form if they are copied from billing.
            // However, your form sends all fields, so 'sometimes' is still appropriate if admin doesn't touch a section.
            'shipping_first_name' => 'sometimes|required_if:shipping_is_different,true|nullable|string|max:255',
            'shipping_last_name' => 'sometimes|required_if:shipping_is_different,true|nullable|string|max:255',
            'shipping_email' => 'nullable|email|max:255', // Shipping email can be optional
            'shipping_address' => 'sometimes|required_if:shipping_is_different,true|nullable|string|max:255',
            'shipping_city' => 'sometimes|required_if:shipping_is_different,true|nullable|string|max:255',
            'shipping_state_or_county' => 'nullable|string|max:255',
            'shipping_country' => 'sometimes|required_if:shipping_is_different,true|nullable|string|max:50',
            'shipping_postal_code' => 'sometimes|required_if:shipping_is_different,true|nullable|string|max:20',
            'shipping_phone' => 'nullable|string|max:30',
        ]);

        // If shipping_is_different is false, copy billing to shipping before update
        // unless shipping fields were explicitly submitted (which 'sometimes' allows for partial updates).
        // The Vue form should ideally send all relevant shipping fields even if copied.
        // A simpler approach here is to rely on the Vue form to send the complete, correct data.

        // If `shipping_is_different` is submitted as false, we should ensure
        // that the shipping fields in $validatedData are populated from billing fields
        // if they were not explicitly sent for shipping.
        // However, your Vue form (`orderForm`) submits all these fields.
        if (array_key_exists('shipping_is_different', $validatedData) && !$validatedData['shipping_is_different']) {
            $validatedData['shipping_first_name'] = $validatedData['billing_first_name'] ?? $order->billing_first_name;
            $validatedData['shipping_last_name'] = $validatedData['billing_last_name'] ?? $order->billing_last_name;
            $validatedData['shipping_email'] = $validatedData['billing_email'] ?? $order->billing_email; // Or keep specific shipping email
            $validatedData['shipping_address'] = $validatedData['billing_address'] ?? $order->billing_address;
            $validatedData['shipping_city'] = $validatedData['billing_city'] ?? $order->billing_city;
            $validatedData['shipping_state_or_county'] = $validatedData['billing_state_or_county'] ?? $order->billing_state_or_county;
            $validatedData['shipping_country'] = $validatedData['billing_country'] ?? $order->billing_country;
            $validatedData['shipping_postal_code'] = $validatedData['billing_postal_code'] ?? $order->billing_postal_code;
            $validatedData['shipping_phone'] = $validatedData['billing_phone'] ?? $order->billing_phone;
        }

        // If wants_invoice is false, ensure invoice fields are nulled out
        if (array_key_exists('wants_invoice', $validatedData) && !$validatedData['wants_invoice']) {
            $validatedData['invoice_company_name'] = null;
            $validatedData['invoice_vat_number'] = null;
            $validatedData['invoice_tax_office'] = null;
            $validatedData['invoice_profession'] = null;
        }

        $order->update($validatedData);

        return redirect()->route('dashboard.orders.show', $order->id)->with('success', 'Order updated successfully.');
    }

    /**
     * Refund a Stripe payment (full when no amount is given, otherwise partial).
     */
    public function refund(Request $request, Order $order, StripeService $stripe, OrderPaymentService $payments)
    {
        $refundable = $order->refundableAmount();

        if ($refundable <= 0) {
            return back()->with('error', 'This order has no refundable Stripe payment.');
        }

        $validated = $request->validate([
            'amount' => ['nullable', 'numeric', 'min:0.01', 'max:' . $refundable],
            'reason' => ['nullable', Rule::in(['requested_by_customer', 'duplicate', 'fraudulent'])],
        ], [
            'amount.max' => 'You can refund at most ' . number_format($refundable, 2) . ' €.',
        ]);

        $amount = isset($validated['amount']) ? round((float) $validated['amount'], 2) : $refundable;

        try {
            $refund = $stripe->refund($order, $amount, $validated['reason'] ?? null);
        } catch (\Throwable $e) {
            Log::error("Stripe refund failed for {$order->order_number}: " . $e->getMessage());

            return back()->with('error', 'Stripe refund failed: ' . $e->getMessage());
        }

        $refundedNow = $refund->amount / 100;
        // The charge.refunded webhook may already have recorded it; delta is 0 then (and it sent the email).
        $delta = $payments->applyRefund($order, (float) $order->refunded_amount + $refundedNow);
        if ($delta > 0) {
            $payments->sendRefundNotification($order, $delta);
        }

        return back()->with('success', 'Refunded ' . number_format($refundedNow, 2) . ' € via Stripe.');
    }

    /**
     * Export orders to a specified format.
     */
    public function exportOrders(Request $request)
    {
        $validatedData = $request->validate([
            'format' => ['required', Rule::in(['xlsx', 'pdf'])],
            'start_date' => 'nullable|date_format:Y-m-d',
            'end_date' => 'nullable|date_format:Y-m-d|after_or_equal:start_date',
            'show_abandoned' => 'nullable|boolean',
        ]);

        $format = $validatedData['format'];
        $showAbandoned = $request->boolean('show_abandoned');
        $fileName = 'orders_export_' . now()->format('Ymd_His') . '.' . $format;

        $startDate = $request->filled('start_date') ? Carbon::parse($validatedData['start_date'])->startOfDay() : null;
        $endDate = $request->filled('end_date') ? Carbon::parse($validatedData['end_date'])->endOfDay() : null;

        // for Excel export app/Exports/OrdersExport.php is used
        if ($format === 'xlsx') {
            return Excel::download(new OrdersExport($startDate, $endDate, $showAbandoned), $fileName);
        }

        // for PDF export we use this logic and the /resources/views/exports/orders_pdf.blade.php view
        if ($format === 'pdf') {
            $query = Order::with('items')->latest();
            if (! $showAbandoned) {
                $query->withoutAbandoned();
            }
            if ($startDate) {
                $query->where('created_at', '>=', $startDate);
            }
            if ($endDate) {
                $query->where('created_at', '<=', $endDate);
            }
            $ordersData = $query->get();

            $totalAmountSum = 0;
            $totalPrintOnMaterialSum = 0;

            $mappedOrders = $ordersData->map(function ($order) use (&$totalAmountSum, &$totalPrintOnMaterialSum) {
                $printOnMaterial = $order->total_amount * 0.15;
                $totalAmountSum += $order->total_amount;
                $totalPrintOnMaterialSum += $printOnMaterial;

                $itemsString = $order->items->map(function ($item) {
                    // Format currency for each item's price for PDF consistency
                    $formattedPrice = number_format($item->price, 2, ',', '.');
                    return "{$item->quantity}x {$item->artwork_title} (Type: {$item->type}, Frame: {$item->frame}, Size: {$item->size}) @ {$formattedPrice} €";
                })->implode("<br>"); // Use <br> for HTML line breaks in PDF

                return [
                    'order_number' => $order->order_number,
                    'order_items_html' => $itemsString, // Items as HTML string
                    'created_at' => $order->created_at->format('Y-m-d H:i'),
                    'status' => ucfirst($order->status),
                    'payment_status' => ucfirst($order->payment_status),
                    'total_amount' => (float) $order->total_amount,
                    'print_on_material_value' => (float) $printOnMaterial,
                ];
            });

            $totals = [
                'total_orders' => $mappedOrders->count(),
                'total_amount_sum' => $totalAmountSum,
                'total_print_on_material_sum' => $totalPrintOnMaterialSum,
            ];

            // Pass data to a Blade view for PDF rendering
            $pdf = Pdf::loadView('exports.orders_pdf', [
                'orders' => $mappedOrders,
                'totals' => $totals,
                'filter_start_date' => $startDate ? $startDate->format('Y-m-d') : null,
                'filter_end_date' => $endDate ? $endDate->format('Y-m-d') : null,
            ]);

            // Optional: Set paper size and orientation
            // $pdf->setPaper('a4', 'landscape');

            return $pdf->download($fileName);
        }

        // Should not reach here if validation is correct
        return redirect()->back()->withErrors(['format' => 'Invalid export format requested.']);
    }

    public function downloadArtwork($orderId, $itemId, PictufyService $pictufyService)
    {
        $orderItem = OrderItem::where('order_id', $orderId)->where('id', $itemId)->firstOrFail();

        return $this->streamArtwork($orderItem->artwork_id, $pictufyService);
    }
}
