<?php

namespace App\Services;

use App\Mail\NewProductionOrder;
use App\Models\Order;
use App\Models\ProductionOrder;
use App\Models\Shop;
use App\Models\User;
use App\Tenancy\CurrentShop;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * Orders going from a shop to the platform's production queue.
 *
 * A shop admin sends an order (send) and may take it back while it is still queued (withdraw);
 * the platform admin moves it through production (update). Retail shops' orders are priced
 * from the wholesale list when sent; the original shop's own orders have no wholesale cost.
 */
class ProductionService
{
    /** Per-shop setting: where the shop's orders ship by default, and the shop's own address. */
    public const SETTING = 'production';

    public const ADDRESS_FIELDS = ['name', 'company', 'address', 'city', 'postal_code', 'country', 'phone'];

    /** Fields a ship-to-shop address needs. */
    public const REQUIRED_ADDRESS_FIELDS = ['name', 'address', 'city', 'postal_code', 'country'];

    public function __construct(
        private SettingsService $settings,
        private WholesalePricing $wholesale,
        private CurrentShop $currentShop,
    ) {
    }

    // --- The current shop's preferences -------------------------------------------------------

    public function shopSettings(): array
    {
        $stored = (array) ($this->settings->get(self::SETTING) ?: []);
        $address = array_fill_keys(self::ADDRESS_FIELDS, null);

        return [
            'default_ship_to' => ($stored['default_ship_to'] ?? null) === ProductionOrder::SHIP_TO_SHOP
                ? ProductionOrder::SHIP_TO_SHOP
                : ProductionOrder::SHIP_TO_CUSTOMER,
            'ship_address' => [...$address, ...array_intersect_key((array) ($stored['ship_address'] ?? []), $address)],
        ];
    }

    public function saveShopSettings(string $defaultShipTo, array $address): void
    {
        $this->settings->set(self::SETTING, [
            'default_ship_to' => $defaultShipTo,
            'ship_address' => array_intersect_key($address, array_flip(self::ADDRESS_FIELDS)),
        ], 'json');
    }

    public function hasShipAddress(): bool
    {
        $address = $this->shopSettings()['ship_address'];

        return collect(self::REQUIRED_ADDRESS_FIELDS)->every(fn ($field) => filled($address[$field]));
    }

    /** Where the current shop may ship: the original shop and shops without an address ship to the customer. */
    public function shipToOptions(): array
    {
        if (Shop::currentId() === Shop::DEFAULT_ID || ! $this->hasShipAddress()) {
            return [ProductionOrder::SHIP_TO_CUSTOMER];
        }

        return [ProductionOrder::SHIP_TO_CUSTOMER, ProductionOrder::SHIP_TO_SHOP];
    }

    public function defaultShipTo(): string
    {
        $default = $this->shopSettings()['default_ship_to'];

        return in_array($default, $this->shipToOptions(), true) ? $default : ProductionOrder::SHIP_TO_CUSTOMER;
    }

    // --- Sending ------------------------------------------------------------------------------

    /** Why the order cannot be sent to production, or null when it can. */
    public function cannotSendReason(Order $order): ?string
    {
        $order->loadMissing('items', 'productionOrder');

        return match (true) {
            $order->productionOrder !== null => 'This order has already been sent to production.',
            in_array($order->status, ['cancelled', 'refunded'], true) => 'The order is cancelled or refunded.',
            in_array($order->payment_status, ['failed', 'expired', 'cancelled', 'refunded'], true)
                => 'The payment failed, expired, was cancelled or refunded.',
            $order->isStripe() && ! in_array($order->payment_status, ['paid', 'partially_refunded'], true)
                => 'The card payment has not gone through yet.',
            $order->items->isEmpty() => 'The order has no items.',
            default => null,
        };
    }

    /** What sending would do, for the order page: cost estimate, ship-to options. */
    public function preview(Order $order): array
    {
        $reason = $this->cannotSendReason($order);
        $wholesale = (int) $order->shop_id !== Shop::DEFAULT_ID;
        $snapshot = $this->wholesale->snapshot($order->items, $wholesale);

        return [
            'can_send' => $reason === null,
            'reason' => $reason,
            'wholesale' => $wholesale,
            'items' => collect($snapshot['items'])
                ->map(fn ($item) => ['order_item_id' => $item['order_item_id'], 'wholesale_price' => $item['wholesale_price']])
                ->all(),
            'wholesale_total' => $snapshot['total'],
            'wholesale_missing' => $snapshot['missing'],
            'ship_to_options' => $this->shipToOptions(),
            'default_ship_to' => $this->defaultShipTo(),
            'ship_address' => $this->shopSettings()['ship_address'],
        ];
    }

    public function send(Order $order, User $sender, string $shipTo, ?string $notes = null): ProductionOrder
    {
        if (! in_array($shipTo, $this->shipToOptions(), true)) {
            throw ValidationException::withMessages(['ship_to' => $shipTo === ProductionOrder::SHIP_TO_SHOP
                ? 'Add your shop\'s shipping address in Settings > General first.'
                : 'Choose where the order ships.']);
        }

        $shopAddress = $this->shopSettings()['ship_address'];

        $production = DB::transaction(function () use ($order, $sender, $shipTo, $notes, $shopAddress) {
            // Locked, so two clicks cannot both pass the "not sent yet" check (order_id is unique too).
            $locked = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($reason = $this->cannotSendReason($locked)) {
                throw ValidationException::withMessages(['production' => $reason]);
            }

            $snapshot = $this->wholesale->snapshot($locked->items, (int) $locked->shop_id !== Shop::DEFAULT_ID);

            $production = $locked->productionOrder()->create([
                'shop_id' => $locked->shop_id,
                'status' => ProductionOrder::STATUS_QUEUED,
                'ship_to' => $shipTo,
                'shipping_address' => $shipTo === ProductionOrder::SHIP_TO_SHOP
                    ? [...$shopAddress, 'state' => null, 'email' => null]
                    : self::customerAddress($locked),
                'items' => $snapshot['items'],
                'wholesale_total' => $snapshot['total'],
                'sent_by' => $sender->id,
                'sent_at' => now(),
                'shop_notes' => filled($notes) ? $notes : null,
            ]);

            if ($locked->status === 'pending') {
                $locked->update(['status' => 'processing']);
            }

            return $production;
        });

        $order->refresh();

        if ($production->isWholesale()) {
            $this->notifyPlatform($production, $order);
        }

        return $production;
    }

    /** The shop takes the order back; only before production has started. */
    public function withdraw(ProductionOrder $production): void
    {
        DB::transaction(function () use ($production) {
            $locked = ProductionOrder::acrossShops()->whereKey($production->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== ProductionOrder::STATUS_QUEUED) {
                throw ValidationException::withMessages([
                    'production' => 'Production has already started; contact the platform to cancel it.',
                ]);
            }

            $locked->delete();
        });
    }

    // --- The platform's side ------------------------------------------------------------------

    /**
     * Status, tracking and notes from the production queue. Shipping to the customer also marks
     * the shop's order shipped, so the shop and its customer see it.
     */
    public function update(ProductionOrder $production, array $data): void
    {
        $status = $data['status'] ?? $production->status;

        if ($production->status === ProductionOrder::STATUS_SHIPPED && $status === ProductionOrder::STATUS_CANCELLED) {
            throw ValidationException::withMessages(['status' => 'A shipped order cannot be cancelled.']);
        }

        DB::transaction(function () use ($production, $data, $status) {
            $production->fill([
                'status' => $status,
                ...array_intersect_key($data, array_flip(['tracking_number', 'carrier', 'platform_notes'])),
            ]);

            if ($status === ProductionOrder::STATUS_IN_PRODUCTION && ! $production->started_at) {
                $production->started_at = now();
            }

            if ($status === ProductionOrder::STATUS_SHIPPED && ! $production->shipped_at) {
                $production->shipped_at = now();
                $production->started_at ??= now();

                if ($production->ship_to === ProductionOrder::SHIP_TO_CUSTOMER) {
                    Order::acrossShops()
                        ->whereKey($production->order_id)
                        ->whereIn('status', ['pending', 'processing'])
                        ->update(['status' => 'shipped']);
                }
            }

            $production->save();
        });
    }

    /** Price the items again from the current wholesale list (after the list was completed). */
    public function recalculate(ProductionOrder $production): void
    {
        if (! $production->isWholesale()) {
            return;
        }

        $snapshot = $this->wholesale->snapshot($production->items, true);

        $production->update([
            'items' => $snapshot['items'],
            'wholesale_total' => $snapshot['total'],
        ]);
    }

    // ------------------------------------------------------------------------------------------

    /** Where the order's customer wants it delivered (orders always have shipping_* filled). */
    public static function customerAddress(Order $order): array
    {
        return [
            'name' => trim($order->shipping_first_name . ' ' . $order->shipping_last_name),
            'company' => null,
            'address' => $order->shipping_address,
            'city' => $order->shipping_city,
            'state' => $order->shipping_state_or_county,
            'postal_code' => $order->shipping_postal_code,
            'country' => $order->shipping_country,
            'phone' => $order->shipping_phone ?: $order->billing_phone,
            'email' => $order->shipping_email ?: $order->billing_email,
        ];
    }

    /** Email the platform admin, as the platform (its branding, its admin email, its domain). */
    private function notifyPlatform(ProductionOrder $production, Order $order): void
    {
        $shopName = $production->shop?->name ?? ('Shop #' . $production->shop_id);
        $platform = Shop::findOrFail(Shop::DEFAULT_ID);

        $this->currentShop->run($platform, function () use ($platform, $production, $order, $shopName) {
            $to = $this->settings->get('admin_notification_email', config('mail.from.address'));

            if (! $to) {
                return;
            }

            // Links go to the platform's own domain, not the shop's domain this request came in on.
            $url = $platform->url() . route('dashboard.production.show', $production->id, false);

            try {
                Mail::to($to)->send(new NewProductionOrder($production, $order->order_number, $shopName, $url));
            } catch (\Throwable $e) {
                Log::error('Failed to send production order email: ' . $e->getMessage());
            }
        });
    }
}
