<?php

namespace App\Mail;

use App\Models\Order;
use App\Services\SettingsService;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OrderRefunded extends Mailable
{
    use Queueable;
    use SerializesModels;

    /**
     * @param  float  $amount  Amount refunded by this particular refund (EUR).
     */
    public function __construct(public Order $order, public float $amount)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Refund for Order #' . $this->order->order_number,
        );
    }

    public function content(): Content
    {
        $settings = app(SettingsService::class);

        return new Content(
            view: 'emails.orders.refunded',
            with: [
                'supportEmail' => $settings->get('admin_notification_email', config('mail.from.address')),
                'isFullRefund' => $this->order->payment_status === 'refunded',
            ],
        );
    }
}
