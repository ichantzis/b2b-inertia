@extends('emails.orders._simple_layout')

@section('title', 'Your shop is ready')

@section('body')
    <p>Hello <strong>{{ $user->name }}</strong>,</p>

    <p>
        You are now an administrator of <strong>{{ $shopName }}</strong>.
        Set your password to sign in and manage your shop: orders, prices, branding and pages.
    </p>

    <p style="text-align: center; margin: 25px 0;">
        <a href="{{ $resetUrl }}"
           style="display: inline-block; background-color: #111827; color: #ffffff; padding: 12px 30px; text-decoration: none; border-radius: 6px; font-weight: bold; font-size: 15px;">
            Set your password
        </a>
    </p>

    <p style="font-size: 13px; color: #6b7280; text-align: center;">
        This link expires in {{ $expiresInHours }} hours.
    </p>

    <div class="highlight">
        <p style="margin: 0;">
            <strong>Your dashboard:</strong>
            <a href="{{ $dashboardUrl }}" style="color: #3b82f6; text-decoration: none;">{{ $dashboardUrl }}</a>
        </p>
        <p style="margin: 8px 0 0;">Sign in with this email address: {{ $user->email }}</p>
    </div>
@endsection
