<?php

namespace App\Models;

use App\Tenancy\BelongsToShop;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\URL;

class NewsletterSubscriber extends Model
{
    use BelongsToShop;
    use Prunable;

    public const STATUS_PENDING = 'pending';
    public const STATUS_SUBSCRIBED = 'subscribed';
    public const STATUS_UNSUBSCRIBED = 'unsubscribed';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_SUBSCRIBED,
        self::STATUS_UNSUBSCRIBED,
    ];

    public const SOURCE_FOOTER = 'footer';
    public const SOURCE_REGISTRATION = 'registration';
    public const SOURCE_CHECKOUT = 'checkout';

    /** Days a confirmation link stays valid. */
    public const CONFIRMATION_TTL_DAYS = 7;

    /** Unconfirmed sign-ups older than this are deleted by `model:prune`. */
    public const PRUNE_PENDING_AFTER_DAYS = 30;

    protected $fillable = [
        'email',
        'user_id',
        'status',
        'source',
        'ip_address',
        'confirmation_sent_at',
        'confirmed_at',
        'unsubscribed_at',
    ];

    protected function casts(): array
    {
        return [
            'confirmation_sent_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'unsubscribed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeSubscribed(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_SUBSCRIBED);
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isSubscribed(): bool
    {
        return $this->status === self::STATUS_SUBSCRIBED;
    }

    public function isUnsubscribed(): bool
    {
        return $this->status === self::STATUS_UNSUBSCRIBED;
    }

    /**
     * Signed, expiring link for the double opt-in email.
     */
    public function confirmUrl(): string
    {
        return URL::temporarySignedRoute(
            'newsletter.confirm',
            now()->addDays(self::CONFIRMATION_TTL_DAYS),
            ['subscriber' => $this->id],
        );
    }

    /**
     * Signed, non-expiring link to the unsubscribe page.
     */
    public function unsubscribeUrl(): string
    {
        return URL::signedRoute('newsletter.unsubscribe', ['subscriber' => $this->id]);
    }

    /**
     * Unconfirmed sign-ups are not kept forever (GDPR data minimisation).
     */
    public function prunable(): Builder
    {
        return static::where('status', self::STATUS_PENDING)
            ->where('created_at', '<', now()->subDays(self::PRUNE_PENDING_AFTER_DAYS));
    }
}
