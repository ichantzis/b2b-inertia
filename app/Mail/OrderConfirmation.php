<?php

namespace App\Mail;

use App\Models\Order;
use App\Services\ShopBranding;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OrderConfirmation extends Mailable
{
    use Queueable, SerializesModels;

    public $order;

    /**
     * Create a new message instance.
     */
    public function __construct(Order $order)
    {
        $this->order = $order;
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Order Confirmation #' . $this->order->order_number,
        );
    }

    // public function build()
    // {
    //     return $this->subject('Order Confirmation #' . $this->order->order_number)
    //                 ->view('emails.orders.confirmation');
    // }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        // The shop's contact email (falls back to the admin notification email)
        $supportEmail = app(ShopBranding::class)->supportEmail();

        return new Content(
            view: 'emails.orders.confirmation',

            // 2. Pass the data to the view here
            with: [
                'supportEmail' => $supportEmail,
            ],
        );
    }

    /**
     * Get the attachments for the message.
     *
     * @return array<int, \Illuminate\Mail\Mailables\Attachment>
     */
    public function attachments(): array
    {
        return [];
    }
}
