<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OrderApprovedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Order $order) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your full access is active');
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.orders.approved', with: [
            'name' => $this->order->user->shortName(),
            'until' => $this->order->subscription?->ends_at?->format('j F Y'),
            'webUrl' => route('webapp.home'),
        ]);
    }
}
