<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Tells the payment team that a new payment is waiting for review. */
class OrderSubmittedAdminMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Order $order) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'New payment to review: '.$this->order->code.' · '.$this->order->currency.' '.number_format((float) $this->order->amount, 2));
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.orders.submitted-admin', with: [
            'url' => route('admin.orders', ['status' => 'pending_review', 'q' => $this->order->code]),
        ]);
    }
}
