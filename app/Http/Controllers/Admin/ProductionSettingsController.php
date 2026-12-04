<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ProductionOrder;
use App\Models\Shop;
use App\Services\PriceCalculator;
use App\Services\ProductionService;
use App\Services\SettingsService;
use App\Services\WholesalePricing;
use App\Tenancy\CurrentShop;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * A retail shop's production preferences (where its orders ship), and the platform's
 * wholesale price list (platform admins).
 */
class ProductionSettingsController extends Controller
{
    /** Settings > General, "Production & shipping" (retail shops only). */
    public function update(Request $request, ProductionService $production)
    {
        abort_if(Shop::currentId() === Shop::DEFAULT_ID, 404);

        $toShop = $request->input('default_ship_to') === ProductionOrder::SHIP_TO_SHOP;
        $rules = [
            'default_ship_to' => ['required', Rule::in([ProductionOrder::SHIP_TO_CUSTOMER, ProductionOrder::SHIP_TO_SHOP])],
            'ship_address' => ['array'],
        ];

        foreach (ProductionService::ADDRESS_FIELDS as $field) {
            // Shipping to the shop by default needs a full address.
            $required = $toShop && in_array($field, ProductionService::REQUIRED_ADDRESS_FIELDS, true);
            $rules["ship_address.{$field}"] = [$required ? 'required' : 'nullable', 'string', 'max:255'];
        }

        $validated = $request->validate($rules, [], [
            'ship_address.name' => 'name',
            'ship_address.address' => 'address',
            'ship_address.city' => 'city',
            'ship_address.postal_code' => 'postal code',
            'ship_address.country' => 'country',
        ]);

        $production->saveShopSettings($validated['default_ship_to'], $validated['ship_address'] ?? []);

        return back()->with('success', 'Production settings saved.');
    }

    /** Settings > Wholesale prices (platform admins). */
    public function wholesale(WholesalePricing $wholesale, CurrentShop $currentShop)
    {
        // The platform's own retail list, to start the wholesale list from.
        $retail = $currentShop->run(
            Shop::findOrFail(Shop::DEFAULT_ID),
            fn () => app(SettingsService::class)->get('pricing_config', []),
        );

        return Inertia::render('dashboard/settings/Wholesale', [
            'wholesaleConfig' => $wholesale->config(),
            'retailConfig' => [...WholesalePricing::emptyConfig(), ...array_intersect_key((array) $retail, WholesalePricing::emptyConfig())],
        ]);
    }

    public function updateWholesale(Request $request, WholesalePricing $wholesale)
    {
        $validated = $request->validate([
            ...PriceCalculator::configRules('wholesale_config'),
            'wholesale_config' => 'required|array',
        ]);

        $wholesale->save($validated['wholesale_config']);

        return back();
    }
}
