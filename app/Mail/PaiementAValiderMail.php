<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** E-mail « Nouveau paiement à valider » : une école vient d'envoyer sa preuve de paiement (SupAdmin, revendeur). */
class PaiementAValiderMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $nom,
        public readonly string $ecole,
        public readonly string $montant,
        public readonly string $objet,
        public readonly string $canal,
        public readonly string $reference,
        public readonly string $lien,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'KalanNet : paiement à valider – '.$this->ecole.' ('.$this->montant.')');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.paiement-a-valider');
    }
}
