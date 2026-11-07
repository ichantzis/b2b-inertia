<?php

namespace App\Mail;

use App\Models\Order;
use App\Services\SettingsService;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PaymentFailed extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(public Order $order)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Payment failed for Order #' . $this->order->order_number,
        );
    }

    public function content(): Content
    {
        $settings = app(SettingsService::class);

        return new Content(
            view: 'emails.orders.payment_failed',
            with: [
                'supportEmail' => $settings->get('admin_notification_email', config('mail.from.address')),
            ],
        );
    }
}
