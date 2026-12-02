<?php

namespace App\Mail;

use App\Models\NewsletterSubscriber;
use App\Services\SettingsService;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class NewsletterWelcome extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(public NewsletterSubscriber $subscriber)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'You are subscribed to the ' . config('app.name') . ' newsletter',
        );
    }

    public function content(): Content
    {
        $settings = app(SettingsService::class);

        return new Content(
            view: 'emails.newsletter.welcome',
            with: [
                'unsubscribeUrl' => $this->subscriber->unsubscribeUrl(),
                'supportEmail' => $settings->get('admin_notification_email', config('mail.from.address')),
            ],
        );
    }
}
