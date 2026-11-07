@extends('emails.orders._simple_layout')

@section('title', 'Your payment could not be completed')

@section('body')
    <p>Hello {{ $order->billing_first_name }},</p>

    <p>
        Unfortunately the payment for your order <strong>#{{ $order->order_number }}</strong>
        ({{ number_format($order->total_amount, 2) }} €) was not successful, so the order has not been processed.
    </p>

    <div class="highlight">
        The items are still in your cart. You can return to
        <a href="{{ route('checkout.index') }}" style="color: #3b82f6; text-decoration: none;">checkout</a>
        and try again with a different payment method.
    </div>
@endsection
