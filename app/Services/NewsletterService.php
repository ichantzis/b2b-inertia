<?php

namespace App\Services;

use App\Mail\NewsletterConfirmation;
use App\Mail\NewsletterSubscribedAdminNotification;
use App\Mail\NewsletterWelcome;
use App\Models\NewsletterSubscriber;
use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Double opt-in newsletter subscriptions.
 *
 * Every source (footer, registration, checkout) goes through subscribe(), which stores a
 * "pending" row and emails a signed confirmation link. Only confirmed rows are "subscribed".
 */
class NewsletterService
{
    public const RESULT_CONFIRMATION_SENT = 'confirmation_sent';
    public const RESULT_ALREADY_SUBSCRIBED = 'already_subscribed';
    public const RESULT_MAIL_FAILED = 'mail_failed';

    /** Don't resend a confirmation email to a pending address more often than this. */
    public const RESEND_COOLDOWN_MINUTES = 10;

    public function __construct(protected SettingsService $settings)
    {
    }

    public function subscribe(string $email, string $source, ?User $user = null, ?string $ip = null): string
    {
        $email = Str::lower(trim($email));

        $subscriber = NewsletterSubscriber::firstOrNew(['email' => $email]);

        // Link the row to the account when the address is the user's own.
        if ($user && Str::lower($user->email) === $email) {
            $subscriber->user_id = $user->id;
        }

        if ($subscriber->exists && $subscriber->isSubscribed()) {
            if ($subscriber->isDirty('user_id')) {
                $subscriber->save();
            }

            return self::RESULT_ALREADY_SUBSCRIBED;
        }

        $recentlySent = $subscriber->exists
            && $subscriber->isPending()
            && $subscriber->confirmation_sent_at?->gt(now()->subMinutes(self::RESEND_COOLDOWN_MINUTES));

        if ($recentlySent) {
            if ($subscriber->isDirty('user_id')) {
                $subscriber->save();
            }

            return self::RESULT_CONFIRMATION_SENT;
        }

        // New, previously unsubscribed, or a stale pending sign-up: (re)start the opt-in.
        $subscriber->fill([
            'status' => NewsletterSubscriber::STATUS_PENDING,
            'source' => $source,
            'ip_address' => $ip,
            'confirmation_sent_at' => now(),
        ]);
        $subscriber->save();

        $sent = $this->safeSend($email, new NewsletterConfirmation($subscriber), 'newsletter confirmation');

        if (! $sent) {
            // Allow an immediate retry instead of waiting for the cooldown.
            $subscriber->update(['confirmation_sent_at' => null]);

            return self::RESULT_MAIL_FAILED;
        }

        return self::RESULT_CONFIRMATION_SENT;
    }

    public function confirm(NewsletterSubscriber $subscriber): void
    {
        $subscriber->update([
            'status' => NewsletterSubscriber::STATUS_SUBSCRIBED,
            'confirmed_at' => now(),
            'unsubscribed_at' => null,
        ]);

        $this->safeSend($subscriber->email, new NewsletterWelcome($subscriber), 'newsletter welcome');

        $adminEmail = $this->settings->get('admin_notification_email', config('mail.from.address'));
        $this->safeSend($adminEmail, new NewsletterSubscribedAdminNotification($subscriber), 'newsletter admin notification');
    }

    public function unsubscribe(NewsletterSubscriber $subscriber): void
    {
        if ($subscriber->isUnsubscribed()) {
            return;
        }

        $subscriber->update([
            'status' => NewsletterSubscriber::STATUS_UNSUBSCRIBED,
            'unsubscribed_at' => now(),
        ]);
    }

    public function isSubscribed(?string $email): bool
    {
        if (! $email) {
            return false;
        }

        return NewsletterSubscriber::subscribed()
            ->where('email', Str::lower(trim($email)))
            ->exists();
    }

    protected function safeSend(?string $to, Mailable $mailable, string $label): bool
    {
        if (! $to) {
            return false;
        }

        try {
            Mail::to($to)->send($mailable);

            return true;
        } catch (\Throwable $e) {
            Log::error("Failed to send {$label} email: " . $e->getMessage());

            return false;
        }
    }
}
