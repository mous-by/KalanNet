<?php

namespace App\Services\Abonnements;

use App\Mail\RecuAbonnementMail;
use App\Models\AbonnementPaiement;
use App\Models\AppNotification;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Reçu de paiement d'abonnement (PDF A5), délivré dès qu'un paiement passe « payé » (validation d'un dépôt manuel ou
 * paiement en ligne confirmé). Le QR code reprend le reçu en clair et, site en ligne, le lien de la page publique
 * « Reçu authentique » : une empreinte liée au numéro, au montant et à l'école fait échouer un reçu retouché.
 */
class RecuAbonnement
{
    /** Numéro du reçu, stable : AB-<année du paiement>-<n° du paiement sur 5 chiffres>. */
    public function numero(AbonnementPaiement $paiement): string
    {
        return 'AB-'.($paiement->paye_at ?? $paiement->created_at ?? now())->format('Y').'-'.str_pad((string) $paiement->id, 5, '0', STR_PAD_LEFT);
    }

    public function disponible(AbonnementPaiement $paiement): bool
    {
        return $paiement->statut === 'paye';
    }

    public function pdf(AbonnementPaiement $paiement): \Barryvdh\DomPDF\PDF
    {
        return Pdf::loadView('pdf.abonnements.recu', $this->donnees($paiement) + [
            'qr' => $this->qr($this->texteQr($paiement)),
        ])->setPaper('a5', 'portrait');
    }

    public function nomFichier(AbonnementPaiement $paiement): string
    {
        return 'Recu_abonnement_'.$this->numero($paiement).'.pdf';
    }

    /** Tout ce que le reçu et la page de vérification affichent. */
    public function donnees(AbonnementPaiement $paiement): array
    {
        $paiement->loadMissing(['offre', 'abonnement', 'ecole']);
        $ecole = $paiement->ecole;
        $adhesion = (float) ($paiement->frais_adhesion ?? 0);
        $montant = (float) $paiement->montant;
        $fin = $paiement->abonnement?->fin_at;
        $admin = $ecole ? User::withoutGlobalScopes()->where('idEcole', $ecole->idEcole)->where('droit', 'Admin')->where('statut', 1)->orderBy('idUtilisateur')->first() : null;
        $validePar = $paiement->reviewed_by ? User::withoutGlobalScopes()->find($paiement->reviewed_by) : null;

        return [
            'paiement' => $paiement,
            'numero' => $this->numero($paiement),
            'ecole' => $ecole,
            'admin' => $admin,
            'offre' => $paiement->offre,
            'montant' => $montant,
            'adhesion' => $adhesion,
            'abonnementSeul' => max(0, $montant - $adhesion),
            'devise' => $paiement->devise ?: 'FCFA',
            'canal' => AbonnementPaymentService::PROVIDERS[$paiement->fournisseur] ?? $paiement->fournisseur,
            'debut' => $paiement->abonnement?->debut_at,
            'fin' => $fin,
            'joursRestants' => $fin ? max(0, (int) now()->startOfDay()->diffInDays($fin->copy()->startOfDay(), false)) : null,
            'validePar' => $paiement->mode_paiement === 'MANUEL'
                ? ($validePar?->droit === 'revendeur' ? $validePar->nomPrenom.' (revendeur)' : ($validePar ? 'KalanNet' : null))
                : null,
            'site' => preg_replace('~^https?://~', '', rtrim((string) config('app.url'), '/')),
            'verification' => $this->enLigne() ? $this->lienVerification($paiement) : null,
        ];
    }

    /** Reçu en clair (lisible sans internet), puis le lien de vérification une fois le site en ligne. */
    public function texteQr(AbonnementPaiement $paiement): string
    {
        $d = $this->donnees($paiement);
        $lignes = [
            'KalanNet — Reçu '.$d['numero'],
            'École : '.($d['ecole']?->nomEcole ?? '—'),
            'Formule : '.($d['offre']?->nom ?? '—'),
            'Montant : '.number_format($d['montant'], 0, ',', ' ').' '.$d['devise'],
            'Payé le : '.optional($paiement->paye_at)->format('d/m/Y'),
            'Échéance : '.($d['fin'] ? $d['fin']->format('d/m/Y') : 'licence sans date de fin'),
        ];
        if ($d['verification']) {
            $lignes[] = 'Vérifier : '.$d['verification'];
        }

        return implode("\n", $lignes);
    }

    /** Site en ligne : adresse publique en HTTPS (une adresse locale ne s'ouvre pas sur un téléphone). */
    public function enLigne(): bool
    {
        $url = (string) config('app.url');

        return str_starts_with($url, 'https://') && !preg_match('~://(localhost|127\.|192\.168\.|10\.)~', $url);
    }

    public function lienVerification(AbonnementPaiement $paiement): string
    {
        return route('abonnements.recu.verifier', ['numero' => $this->numero($paiement), 'cle' => $this->cle($paiement)]);
    }

    public function cleValide(AbonnementPaiement $paiement, string $cle): bool
    {
        return hash_equals($this->cle($paiement), $cle);
    }

    /** Paiement désigné par un numéro de reçu (AB-2026-00042), payé seulement. */
    public function parNumero(string $numero): ?AbonnementPaiement
    {
        if (!preg_match('/^AB-(\d{4})-(\d{1,10})$/', $numero, $m)) {
            return null;
        }
        $paiement = AbonnementPaiement::query()->where('statut', 'paye')->find((int) $m[2]);

        return $paiement && $this->numero($paiement) === $numero ? $paiement : null;
    }

    /**
     * Le reçu arrive tout de suite chez l'école : notification (cloche) à ses Admins et Gestionnaires, avec le lien du
     * reçu, et le PDF par e-mail aux adresses valides, envoyé une fois la page affichée (la validation n'attend pas
     * le serveur d'e-mails). Une panne d'envoi ne bloque jamais la validation.
     */
    /** @return array{notifications: int, emails: int} */
    public function envoyer(AbonnementPaiement $paiement, bool $renvoi = false): array
    {
        $bilan = ['notifications' => 0, 'emails' => 0];
        try {
            $d = $this->donnees($paiement);
            $destinataires = User::withoutGlobalScopes()
                ->where('idEcole', $paiement->ecole_id)
                ->whereIn('droit', ['Admin', 'Gestionnaire'])
                ->where('statut', 1)
                ->get();
            $echeance = $d['fin'] ? 'Votre abonnement court jusqu’au '.$d['fin']->format('d/m/Y').'.' : 'Licence sans date de fin.';

            foreach ($destinataires as $user) {
                AppNotification::create([
                    'user_id' => $user->idUtilisateur,
                    'type' => 'abonnement',
                    'title' => $renvoi ? 'Votre reçu de paiement (renvoyé par KalanNet)' : 'Paiement validé : votre reçu est prêt',
                    'message' => 'Paiement de '.number_format($d['montant'], 0, ',', ' ').' '.$d['devise'].' ('.($d['offre']?->nom ?? 'abonnement').') validé. '.$echeance.' Reçu n° '.$d['numero'].'.',
                    'link' => route('abonnements.paiements.recu', $paiement, false),
                    'data' => ['event' => 'SUBSCRIPTION_RECEIPT', 'paiement_id' => $paiement->id, 'ecole_id' => $paiement->ecole_id],
                ]);
                $bilan['notifications']++;
            }

            $emails = $destinataires->pluck('email')->map(fn ($e) => trim((string) $e))
                ->filter(fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL))->unique()->values();
            $bilan['emails'] = $emails->count();
            if ($emails->isEmpty()) {
                return $bilan;
            }
            $id = $paiement->id;
            app()->terminating(function () use ($id, $emails) {
                try {
                    $paiement = AbonnementPaiement::find($id);
                    if ($paiement) {
                        foreach ($emails as $email) {
                            Mail::to($email)->send(new RecuAbonnementMail($paiement));
                        }
                    }
                } catch (\Throwable $e) {
                    Log::warning('Reçu d’abonnement non envoyé par e-mail : '.$e->getMessage());
                }
            });
        } catch (\Throwable $e) {
            Log::warning('Reçu d’abonnement : notification non créée : '.$e->getMessage());
        }

        return $bilan;
    }

    private function cle(AbonnementPaiement $paiement): string
    {
        return substr(hash_hmac('sha256', $this->numero($paiement).'|'.(float) $paiement->montant.'|'.$paiement->ecole_id, (string) config('app.key')), 0, 20);
    }

    private function qr(string $texte): string
    {
        $qr = (new Builder())->build(writer: new PngWriter(), data: $texte, size: 190, margin: 4);

        return 'data:image/png;base64,'.base64_encode($qr->getString());
    }
}
