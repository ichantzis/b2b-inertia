<?php

namespace App\Http\Controllers\Admin;

use App\Exports\ProductionOrdersExport;
use App\Http\Controllers\Concerns\StreamsArtworkDownloads;
use App\Http\Controllers\Controller;
use App\Models\ProductionOrder;
use App\Models\Shop;
use App\Services\PictufyService;
use App\Services\ProductionService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Maatwebsite\Excel\Facades\Excel;

/**
 * The platform's production queue: every shop's sent orders (platform admins only).
 * Rows are looked up across shops, since route-model binding would only see the current shop.
 */
class ProductionOrderController extends Controller
{
    use StreamsArtworkDownloads;

    /** "open" = queued + in production (the default), "all", or one status. */
    private const STATUS_FILTERS = ['open', 'all', ...ProductionOrder::STATUSES];

    public function index(Request $request)
    {
        $filters = $this->filters($request);
        $query = $this->query($filters);

        $summary = (clone $query)->reorder()->toBase()
            ->selectRaw('COUNT(*) as orders, COALESCE(SUM(wholesale_total), 0) as wholesale_total')
            ->first();
        $unpriced = (clone $query)->reorder()
            ->where('production_orders.shop_id', '!=', Shop::DEFAULT_ID)
            ->whereNull('wholesale_total')
            ->count();

        $orders = $query
            ->with('shop:id,name', 'order:id,order_number')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (ProductionOrder $production) => [
                'id' => $production->id,
                'shop' => $production->shop?->name,
                'shop_id' => $production->shop_id,
                'order_number' => $production->order?->order_number,
                'status' => $production->status,
                'ship_to' => $production->ship_to,
                'ship_name' => $production->shipping_address['name'] ?? null,
                'ship_city' => $production->shipping_address['city'] ?? null,
                'quantity' => collect($production->items)->sum('quantity'),
                'wholesale' => $production->isWholesale(),
                'wholesale_total' => $production->wholesale_total,
                'wholesale_missing' => $production->wholesaleMissing(),
                'tracking_number' => $production->tracking_number,
                'sent_at' => $production->sent_at?->format('Y-m-d H:i'),
            ]);

        return Inertia::render('dashboard/production/Index', [
            'orders' => $orders,
            'filters' => $filters,
            'summary' => [
                'orders' => (int) $summary->orders,
                'wholesale_total' => round((float) $summary->wholesale_total, 2),
                'unpriced' => $unpriced,
            ],
            'shops' => Shop::orderBy('id')->get(['id', 'name']),
            'statuses' => ProductionOrder::STATUSES,
        ]);
    }

    public function show(int $production)
    {
        $production = $this->find($production)->load('shop:id,name', 'order', 'sender:id,name,email');
        $order = $production->order;

        return Inertia::render('dashboard/production/Show', [
            'production' => [
                'id' => $production->id,
                'shop' => $production->shop?->name,
                'shop_id' => $production->shop_id,
                'status' => $production->status,
                'ship_to' => $production->ship_to,
                'shipping_address' => $production->shipping_address,
                'wholesale' => $production->isWholesale(),
                'wholesale_total' => $production->wholesale_total,
                'wholesale_missing' => $production->wholesaleMissing(),
                'items' => collect($production->items)->values()->map(fn (array $item, int $index) => [
                    ...$item,
                    'line_total' => $item['wholesale_price'] === null ? null : round($item['wholesale_price'] * $item['quantity'], 2),
                    'download_url' => route('dashboard.production.download', [$production->id, $index]),
                ]),
                'sent_by' => $production->sender?->name ?? $production->sender?->email,
                'sent_at' => $production->sent_at?->format('Y-m-d H:i'),
                'started_at' => $production->started_at?->format('Y-m-d H:i'),
                'shipped_at' => $production->shipped_at?->format('Y-m-d H:i'),
                'tracking_number' => $production->tracking_number,
                'carrier' => $production->carrier,
                'shop_notes' => $production->shop_notes,
                'platform_notes' => $production->platform_notes,
            ],
            'order' => $order ? [
                'order_number' => $order->order_number,
                'created_at' => $order->created_at?->format('Y-m-d H:i'),
                'status' => $order->status,
                'payment_method' => $order->payment_method,
                'payment_status' => $order->payment_status,
                // Only the platform's own orders open in this dashboard.
                'url' => (int) $production->shop_id === Shop::DEFAULT_ID
                    ? route('dashboard.orders.show', $order->id)
                    : null,
            ] : null,
            'statuses' => ProductionOrder::STATUSES,
        ]);
    }

    public function update(Request $request, int $production, ProductionService $service)
    {
        $production = $this->find($production);

        $validated = $request->validate([
            'status' => ['required', Rule::in(ProductionOrder::STATUSES)],
            'tracking_number' => ['nullable', 'string', 'max:100'],
            'carrier' => ['nullable', 'string', 'max:100'],
            'platform_notes' => ['nullable', 'string', 'max:5000'],
        ]);

        $service->update($production, $validated);

        return back()->with('success', 'Production order updated.');
    }

    public function recalculate(int $production, ProductionService $service)
    {
        $production = $this->find($production);

        $service->recalculate($production);

        return back()->with('success', $production->wholesaleMissing()
            ? 'Prices updated; some items still have no wholesale price.'
            : 'Prices updated from the wholesale list.');
    }

    public function download(int $production, int $index, PictufyService $pictufy)
    {
        $item = $this->find($production)->items[$index] ?? abort(404);

        return $this->streamArtwork($item['artwork_id'] ?? null, $pictufy);
    }

    public function export(Request $request)
    {
        $request->validate(['format' => ['nullable', Rule::in(['csv', 'xlsx'])]]);

        $filters = $this->filters($request);
        $orders = $this->query($filters)->with('shop:id,name', 'order:id,order_number')->get();

        $fileName = 'production-orders-' . now()->format('Y-m-d') . '.' . ($request->input('format') ?: 'xlsx');

        return Excel::download(new ProductionOrdersExport($orders), $fileName);
    }

    // ------------------------------------------------------------------------------------------

    private function find(int $id): ProductionOrder
    {
        return ProductionOrder::acrossShops()->findOrFail($id);
    }

    private function filters(Request $request): array
    {
        $validated = $request->validate([
            'status' => ['nullable', Rule::in(self::STATUS_FILTERS)],
            'shop_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'search' => ['nullable', 'string', 'max:100'],
        ]);

        return [
            'status' => $validated['status'] ?? 'open',
            'shop_id' => isset($validated['shop_id']) ? (int) $validated['shop_id'] : null,
            'from' => $validated['from'] ?? null,
            'to' => $validated['to'] ?? null,
            'search' => $validated['search'] ?? null,
        ];
    }

    private function query(array $filters): Builder
    {
        $status = $filters['status'];

        return ProductionOrder::acrossShops()
            ->when($status === 'open', fn (Builder $q) => $q->whereIn('status', ProductionOrder::OPEN_STATUSES))
            ->when(! in_array($status, ['open', 'all'], true), fn (Builder $q) => $q->where('status', $status))
            ->when($filters['shop_id'], fn (Builder $q, int $shopId) => $q->where('production_orders.shop_id', $shopId))
            ->when($filters['from'], fn (Builder $q, string $from) => $q->where('sent_at', '>=', Carbon::parse($from)->startOfDay()))
            ->when($filters['to'], fn (Builder $q, string $to) => $q->where('sent_at', '<=', Carbon::parse($to)->endOfDay()))
            ->when($filters['search'], fn (Builder $q, string $search) => $q->whereHas(
                'order',
                fn (Builder $order) => $order->where('order_number', 'like', '%' . $search . '%'),
            ))
            // What is still to be made: the oldest first. Everything else: the newest first.
            ->orderBy('sent_at', $status === 'open' ? 'asc' : 'desc')
            ->orderBy('id', $status === 'open' ? 'asc' : 'desc');
    }
}
