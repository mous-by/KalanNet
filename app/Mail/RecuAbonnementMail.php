<?php

namespace App\Mail;

use App\Models\AbonnementPaiement;
use App\Services\Abonnements\RecuAbonnement;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** E-mail « Paiement validé » avec le reçu d'abonnement en PDF (voir App\Services\Abonnements\RecuAbonnement). */
class RecuAbonnementMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly AbonnementPaiement $paiement) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'KalanNet : paiement validé, votre reçu n° '.app(RecuAbonnement::class)->numero($this->paiement));
    }

    public function content(): Content
    {
        return new Content(view: 'emails.recu-abonnement', with: app(RecuAbonnement::class)->donnees($this->paiement) + [
            'lienRecu' => route('abonnements.paiements.recu', $this->paiement),
        ]);
    }

    public function attachments(): array
    {
        $recus = app(RecuAbonnement::class);

        return [
            Attachment::fromData(fn () => $recus->pdf($this->paiement)->output(), $recus->nomFichier($this->paiement))->withMime('application/pdf'),
        ];
    }
}
