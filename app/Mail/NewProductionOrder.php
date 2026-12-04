<?php

namespace App\Mail;

use App\Models\ProductionOrder;
use App\Services\ShopBranding;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * To the platform admin: a retail shop sent an order to production.
 * Sent as the platform (App\Services\ProductionService::notifyPlatform).
 */
class NewProductionOrder extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public ProductionOrder $production,
        public string $orderNumber,
        public string $shopName,
        public string $url,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Production order from {$this->shopName}: #{$this->orderNumber}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.production.new',
            with: [
                'supportEmail' => app(ShopBranding::class)->supportEmail(),
            ],
        );
    }
}
