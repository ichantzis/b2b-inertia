@extends('emails.orders._simple_layout')

@section('title', $isFullRefund ? 'Your order has been refunded' : 'A partial refund has been issued')

@section('body')
    <p>Hello {{ $order->billing_first_name }},</p>

    <p>
        We have issued a refund of <strong>{{ number_format($amount, 2) }} €</strong>
        for your order <strong>#{{ $order->order_number }}</strong>.
    </p>

    <div class="highlight">
        Order total: {{ number_format($order->total_amount, 2) }} €<br>
        Total refunded: {{ number_format($order->refunded_amount, 2) }} €<br>
        @if($order->cardSummary())
            Refunded to: {{ $order->cardSummary() }}
        @endif
    </div>

    <p>
        Depending on your bank, it may take 5-10 business days for the amount to appear on your statement.
    </p>
@endsection
