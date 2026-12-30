<?php

namespace App\Mail;

use App\Models\Order;
use App\Services\Payments\PayLink;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OrderRejectedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public Order $order) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'We could not confirm your MedAlbumin payment ('.$this->order->code.')');
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.orders.rejected', with: [
            'name' => $this->order->user->shortName(),
            'url' => PayLink::for($this->order->user),
        ]);
    }
}
