@extends('emails.orders._simple_layout')

@section('title', 'Welcome to our newsletter')

@section('body')
    <p>Hello,</p>

    <p>
        Your subscription is confirmed. From now on you will receive news about new collections,
        artists and offers from {{ config('app.name') }}.
    </p>

    <p style="text-align: center; margin: 30px 0;">
        <a href="{{ route('artworks') }}"
            style="display: inline-block; background-color: #171717; color: #ffffff; padding: 12px 28px; text-decoration: none; border-radius: 9999px; font-weight: bold; font-size: 14px;">
            Discover artworks
        </a>
    </p>

    <p style="color: #777; font-size: 13px;">
        You can unsubscribe at any time:
        <a href="{{ $unsubscribeUrl }}" style="color: #777;">unsubscribe from the newsletter</a>.
    </p>
@endsection
