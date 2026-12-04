<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Tenancy\BelongsToShop;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use BelongsToShop;
    use HasFactory;
    use Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'pricing_tier_id',
        'phone',
        'address',
        'city',
        'country',
        'postal_code',
        // Company/B2B fields
        'company_name',
        'vat_number',
        'tax_office',
        'profession',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    public const ROLE_CUSTOMER = 'customer';

    /** Runs their own shop's dashboard (orders, users, coupons, shop settings). */
    public const ROLE_ADMIN = 'admin';

    /** Runs the platform: shared catalog (Pictufy sync, curated lists), high-res files. Shop 1 only. */
    public const ROLE_PLATFORM_ADMIN = 'platform_admin';

    public const ROLES = [self::ROLE_CUSTOMER, self::ROLE_ADMIN, self::ROLE_PLATFORM_ADMIN];

    /** Roles with access to the dashboard. */
    public const ADMIN_ROLES = [self::ROLE_ADMIN, self::ROLE_PLATFORM_ADMIN];

    /** Dashboard access (shop admin or platform admin). */
    public function isAdmin(): bool
    {
        return in_array($this->role, self::ADMIN_ROLES, true);
    }

    /**
     * Platform powers need the role *and* an account of the platform's own shop, so a
     * platform_admin row in another shop's users grants nothing.
     */
    public function isPlatformAdmin(): bool
    {
        return $this->role === self::ROLE_PLATFORM_ADMIN && (int) $this->shop_id === Shop::DEFAULT_ID;
    }

    /** Roles this user may give others in the users admin. */
    public function assignableRoles(): array
    {
        return $this->isPlatformAdmin()
            ? self::ROLES
            : [self::ROLE_CUSTOMER, self::ROLE_ADMIN];
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    // Ο χρήστης ανήκει σε μία βαθμίδα τιμολόγησης
    public function pricingTier()
    {
        return $this->belongsTo(PricingTier::class);
    }

    // Ένα χρήσιμο Accessor για να παίρνεις την έκπτωση απευθείας (π.χ. $user->active_discount)
    public function getActiveDiscountAttribute()
    {
        return $this->pricingTier ? $this->pricingTier->discount_percentage : 0;
    }

    /**
     * Send the password reset notification.
     *
     * @param  string  $token
     * @return void
     */
    public function sendPasswordResetNotification($token)
    {
        $this->notify(new \App\Notifications\ResetPasswordNotification($token));
    }
}
