<?php

namespace App\Mail;

use App\Models\NewsletterSubscriber;
use App\Services\ShopBranding;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class NewsletterConfirmation extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(public NewsletterSubscriber $subscriber)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Please confirm your newsletter subscription',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.newsletter.confirm',
            with: [
                'confirmUrl' => $this->subscriber->confirmUrl(),
                'validDays' => NewsletterSubscriber::CONFIRMATION_TTL_DAYS,
                'supportEmail' => app(ShopBranding::class)->supportEmail(),
            ],
        );
    }
}
