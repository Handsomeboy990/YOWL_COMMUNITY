<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * Prévient un membre inactif que son compte sera supprimé.
 */
class InactivityWarning extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $username,
        public int $months,
        public string $deadline,
        public string $loginUrl,
        public string $community,
    ) {}

    public function build(): self
    {
        return $this->subject("Votre compte {$this->community} sera supprimé le {$this->deadline}")
            ->view('emails.inactivity-warning')
            ->text('emails.inactivity-warning-texte');
    }
}
