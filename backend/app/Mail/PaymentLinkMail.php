<?php

namespace App\Mail;

use App\Models\User;
use App\Services\ContentAccess;
use App\Services\Payments\PayLink;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * The personal payment-page link: right after sign-up (welcome), once after the
 * free questions are done (reminder), or when the student asks for a new one.
 * Sent by email only, outside the apps.
 */
class PaymentLinkMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public string $url = '';

    public function __construct(public User $user, public string $purpose = 'welcome') {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: match ($this->purpose) {
            'reminder' => 'You finished your free MedAlbumin questions',
            'new_link' => 'Your MedAlbumin payment link',
            default => 'Welcome to MedAlbumin',
        });
    }

    public function content(): Content
    {
        // Built when the email is sent, so the 7 days start then.
        $this->url = PayLink::for($this->user);

        return new Content(markdown: 'emails.orders.payment-link', with: [
            'name' => $this->user->shortName(),
            'free' => app(ContentAccess::class)->freeQuestionLimit(),
            'days' => PayLink::DAYS,
        ]);
    }
}
