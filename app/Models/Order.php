<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory; // Assuming you might use factories
use Illuminate\Database\Eloquent\Model;

class Order extends Model
{
    use HasFactory; // Good practice

    protected $fillable = [
        'user_id',
        'order_number',
        'total_amount',
        'status',

        'billing_first_name',
        'billing_last_name',
        'billing_email',
        'billing_address',
        'billing_city',
        'billing_state_or_county',
        'billing_country',
        'billing_postal_code',
        'billing_phone',

        'wants_invoice',
        'invoice_company_name',
        'invoice_vat_number',
        'invoice_tax_office',
        'invoice_profession',

        'shipping_is_different',
        'shipping_first_name',
        'shipping_last_name',
        'shipping_email',
        'shipping_address',
        'shipping_city',
        'shipping_state_or_county',
        'shipping_country',
        'shipping_postal_code',
        'shipping_phone',

        'coupon_code',
        'discount_amount',

        'payment_method',
        'payment_status',
        'transaction_id',
        'notes',

        'stripe_checkout_session_id',
        'stripe_payment_intent_id',
        'paid_at',
        'refunded_amount',
        'payment_details',
    ];

    protected $casts = [
        'total_amount' => 'decimal:2',
        'discount_amount' => 'decimal:2',
        'refunded_amount' => 'decimal:2',
        'shipping_is_different' => 'boolean',
        'wants_invoice' => 'boolean',
        'payment_details' => 'array',
        'paid_at' => 'datetime',
        // Timestamps are automatically cast
    ];

    public const PAYMENT_METHODS = ['bank_transfer', 'stripe'];

    public const PAYMENT_STATUSES = [
        'pending', 'paid', 'failed', 'expired', 'cancelled', 'partially_refunded', 'refunded',
    ];

    /**
     * Orders that count towards revenue/statistics: excludes cancelled orders and
     * card payments that were abandoned, expired or failed.
     */
    public function scopeCountable($query)
    {
        return $query->where('status', '!=', 'cancelled')
            ->whereNotIn('payment_status', ['expired', 'failed', 'cancelled']);
    }

    public function paymentMethodLabel(): string
    {
        return match ($this->payment_method) {
            'stripe' => 'Card (Stripe)',
            'bank_transfer' => 'Bank Transfer',
            'cod' => 'Cash on Delivery',
            default => ucfirst(str_replace('_', ' ', (string) $this->payment_method)),
        };
    }

    /**
     * e.g. "Visa •••• 4242" - null when no card details were captured.
     */
    public function cardSummary(): ?string
    {
        $last4 = $this->payment_details['last4'] ?? null;
        if (! $last4) {
            return null;
        }

        return ucfirst($this->payment_details['brand'] ?? 'Card') . ' •••• ' . $last4;
    }

    public function isStripe(): bool
    {
        return $this->payment_method === 'stripe';
    }

    /**
     * True once money has been captured (including orders that were later partially refunded).
     */
    public function isPaid(): bool
    {
        return in_array($this->payment_status, ['paid', 'partially_refunded', 'refunded'], true);
    }

    public function refundableAmount(): float
    {
        if (! $this->isStripe() || ! $this->stripe_payment_intent_id || ! $this->isPaid()) {
            return 0.0;
        }

        return max(0, round((float) $this->total_amount - (float) $this->refunded_amount, 2));
    }

    public function stripeDashboardUrl(): ?string
    {
        if (! $this->stripe_payment_intent_id) {
            return null;
        }

        $livemode = $this->payment_details['livemode'] ?? false;

        return 'https://dashboard.stripe.com/' . ($livemode ? '' : 'test/') . 'payments/' . $this->stripe_payment_intent_id;
    }

    public function customer()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    /**
     * Get the route key for the model.
     * This tells Laravel to look for 'order_number' in URLs instead of 'id'.
     */
    public function getRouteKeyName()
    {
        return 'order_number';
    }
}