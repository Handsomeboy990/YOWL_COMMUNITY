<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * La demande d'accord envoyée au parent d'un membre mineur.
 */
class ParentalConsentRequest extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $username,
        public string $fullname,
        public string $url,
        public int $days,
        public string $community,
    ) {}

    public function build(): self
    {
        return $this->subject("Votre accord est demandé pour le compte {$this->community} de {$this->fullname}")
            ->view('emails.parental-consent')
            ->text('emails.parental-consent-texte');
    }
}
