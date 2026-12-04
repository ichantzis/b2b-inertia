<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * To a new shop admin: set your password on the shop's own domain.
 * Sent as that shop (App\Services\ShopProvisioner::sendInvitation), so it carries its name.
 */
class ShopAdminInvitation extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public User $user,
        public string $shopName,
        public string $resetUrl,
        public string $dashboardUrl,
        public int $expiresInHours,
        public ?string $supportEmail,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "You're the admin of {$this->shopName}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.shops.invitation',
        );
    }
}
