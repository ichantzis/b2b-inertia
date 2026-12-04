<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\ProductionOrder;
use App\Services\ProductionService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * A shop admin sends one of the shop's orders to the platform's production queue,
 * or takes it back while it is still queued.
 */
class OrderProductionController extends Controller
{
    public function store(Request $request, Order $order, ProductionService $production)
    {
        $validated = $request->validate([
            'ship_to' => ['required', Rule::in([ProductionOrder::SHIP_TO_CUSTOMER, ProductionOrder::SHIP_TO_SHOP])],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $production->send($order, $request->user(), $validated['ship_to'], $validated['notes'] ?? null);

        return back()->with('success', 'Order sent to production.');
    }

    public function destroy(Order $order, ProductionService $production)
    {
        $productionOrder = $order->productionOrder()->firstOrFail();

        $production->withdraw($productionOrder);

        return back()->with('success', 'Order withdrawn from production.');
    }
}
