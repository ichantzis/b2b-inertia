@extends('emails.orders._simple_layout')

@section('title', 'New production order')

@section('body')
    <p>
        <strong>{{ $shopName }}</strong> sent order <strong>#{{ $orderNumber }}</strong> to production.
    </p>

    <div class="highlight">
        <p style="margin: 0 0 8px;">
            <strong>Ship to:</strong>
            {{ $production->ship_to === 'shop' ? 'the shop' : 'the customer' }}
            ({{ $production->shipping_address['name'] ?? '' }}, {{ $production->shipping_address['city'] ?? '' }})
        </p>
        <ul style="margin: 0; padding-left: 18px;">
            @foreach ($production->items as $item)
                <li>
                    {{ $item['quantity'] }} × {{ $item['title'] ?? $item['artwork_id'] }}
                    ({{ ucfirst($item['type'] ?? '') }}, {{ $item['size'] }}, {{ $item['frame'] }}{{ ($item['print_type'] ?? 'mono') === 'oil' ? ', oil' : '' }})
                    @if ($item['wholesale_price'] !== null)
                        - {{ number_format($item['wholesale_price'] * $item['quantity'], 2) }} €
                    @endif
                </li>
            @endforeach
        </ul>
        <p style="margin: 8px 0 0;">
            <strong>Wholesale total:</strong>
            @if ($production->wholesale_total !== null)
                {{ number_format($production->wholesale_total, 2) }} €
            @else
                to be confirmed (an item has no wholesale price)
            @endif
        </p>
        @if ($production->shop_notes)
            <p style="margin: 8px 0 0;"><strong>Notes:</strong> {{ $production->shop_notes }}</p>
        @endif
    </div>

    <p>
        <a href="{{ $url }}" style="color: #3b82f6; text-decoration: none;">Open it in the production queue</a>
    </p>
@endsection
