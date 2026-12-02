@extends('emails.orders._simple_layout')

@section('title', 'Confirm your subscription')

@section('body')
    <p>Hello,</p>

    <p>
        Thank you for signing up to the {{ config('app.name') }} newsletter.
        Please confirm your email address by clicking the button below.
    </p>

    <p style="text-align: center; margin: 30px 0;">
        <a href="{{ $confirmUrl }}"
            style="display: inline-block; background-color: #171717; color: #ffffff; padding: 12px 28px; text-decoration: none; border-radius: 9999px; font-weight: bold; font-size: 14px;">
            Confirm subscription
        </a>
    </p>

    <div class="highlight">
        This link is valid for {{ $validDays }} days. If the button does not work, copy this address into your browser:<br>
        <span style="word-break: break-all; font-size: 12px;">{{ $confirmUrl }}</span>
    </div>

    <p style="color: #777; font-size: 13px;">
        If you did not request this, you can safely ignore this email. You will not be subscribed.
    </p>
@endsection
