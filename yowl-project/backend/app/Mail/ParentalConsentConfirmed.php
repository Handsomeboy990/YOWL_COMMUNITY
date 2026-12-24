<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * La confirmation envoyée au parent après son accord, avec le lien pour le
 * retirer plus tard.
 */
class ParentalConsentConfirmed extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $fullname,
        public string $url,
        public string $community,
    ) {}

    public function build(): self
    {
        return $this->subject("Accord enregistré pour le compte {$this->community} de {$this->fullname}")
            ->view('emails.parental-consent-confirmed')
            ->text('emails.parental-consent-confirmed-texte');
    }
}
