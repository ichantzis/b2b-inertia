<?php

namespace App\Mail;

use App\Models\NewsletterSubscriber;
use App\Services\ShopBranding;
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
        return new Content(
            view: 'emails.newsletter.welcome',
            with: [
                'unsubscribeUrl' => $this->subscriber->unsubscribeUrl(),
                'supportEmail' => app(ShopBranding::class)->supportEmail(),
            ],
        );
    }
}
