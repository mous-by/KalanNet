<?php

namespace App\Services\Abonnements;

use App\Models\Abonnement;
use App\Models\AbonnementPaiement;
use App\Models\Ecole;
use App\Support\SchemaExiste;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Le SupAdmin annule un abonnement (erreur de saisie, paiement rendu…), puis peut le supprimer.
 *
 * Annuler : l'abonnement passe « annulé » (l'accès de l'école n'en tient plus compte) et ses paiements payés
 * aussi : ils sortent du chiffre d'affaires, leur reçu ne se vérifie plus, et la commission ou le reversement
 * du revendeur encore dus sont annulés. Les frais d'adhésion qu'ils réglaient sont de nouveau dus.
 *
 * Supprimer (seulement un abonnement annulé) : l'abonnement, ses paiements et leurs preuves disparaissent.
 */
class AnnulationAbonnement
{
    public function annuler(Abonnement $abonnement, string $motif, int $idUtilisateur): int
    {
        if ($abonnement->statut === 'annule') {
            throw new RuntimeException('Cet abonnement est déjà annulé.');
        }

        return DB::transaction(function () use ($abonnement, $motif, $idUtilisateur) {
            $abonnement = Abonnement::whereKey($abonnement->id)->lockForUpdate()->firstOrFail();
            $paiements = $this->paiements($abonnement)->where('statut', 'paye')->lockForUpdate()->get();
            $note = 'Annulé le '.now()->format('d/m/Y').' : '.$motif;

            foreach ($paiements as $paiement) {
                $this->annulerLigne($paiement, $note, $idUtilisateur);
            }
            $abonnement->update(['statut' => 'annule']);

            return $paiements->count();
        });
    }

    public function supprimer(Abonnement $abonnement): int
    {
        if ($abonnement->statut !== 'annule') {
            throw new RuntimeException("Annulez d'abord l'abonnement : seul un abonnement annulé peut être supprimé.");
        }

        $preuves = [];
        $nombre = DB::transaction(function () use ($abonnement, &$preuves) {
            $paiements = $this->paiements($abonnement)->lockForUpdate()->get();
            $preuves = $paiements->pluck('preuve_url')->filter()->all();
            AbonnementPaiement::whereIn('id', $paiements->pluck('id'))->delete();
            Abonnement::whereKey($abonnement->id)->delete();

            return $paiements->count();
        });

        $this->effacerPreuves($preuves);

        return $nombre;
    }

    /**
     * Depuis la liste des paiements : un paiement qui a créé un abonnement l'annule avec lui ; une tranche
     * d'adhésion payée seule (sans abonnement) est annulée seule.
     */
    public function annulerPaiement(AbonnementPaiement $paiement, string $motif, int $idUtilisateur): int
    {
        if ($paiement->statut !== 'paye') {
            throw new RuntimeException('Seul un paiement payé peut être annulé.');
        }
        $abonnement = $this->abonnementDe($paiement);
        if ($abonnement && $abonnement->statut !== 'annule') {
            return $this->annuler($abonnement, $motif, $idUtilisateur);
        }

        DB::transaction(function () use ($paiement, $motif, $idUtilisateur) {
            $ligne = AbonnementPaiement::whereKey($paiement->id)->lockForUpdate()->firstOrFail();
            $this->annulerLigne($ligne, 'Annulé le '.now()->format('d/m/Y').' : '.$motif, $idUtilisateur);
        });

        return 1;
    }

    /** Supprime un paiement annulé ; avec son abonnement s'il est annulé lui aussi. */
    public function supprimerPaiement(AbonnementPaiement $paiement): int
    {
        if ($paiement->statut !== 'annule') {
            throw new RuntimeException("Annulez d'abord le paiement : seul un paiement annulé peut être supprimé.");
        }
        $abonnement = $this->abonnementDe($paiement);
        if ($abonnement && $abonnement->statut === 'annule') {
            return $this->supprimer($abonnement);
        }
        $preuve = $paiement->preuve_url;
        AbonnementPaiement::whereKey($paiement->id)->delete();
        $this->effacerPreuves([$preuve]);

        return 1;
    }

    private function abonnementDe(AbonnementPaiement $paiement): ?Abonnement
    {
        return $paiement->abonnement_id
            ? Abonnement::find($paiement->abonnement_id)
            : Abonnement::where('dernier_paiement_id', $paiement->id)->first();
    }

    private function annulerLigne(AbonnementPaiement $paiement, string $note, int $idUtilisateur): void
    {
        $changements = [
            'statut' => 'annule',
            'review_note' => mb_substr(trim(($paiement->review_note ? $paiement->review_note.' · ' : '').$note), 0, 1000),
            'reviewed_by' => $idUtilisateur,
            'reviewed_at' => now(),
        ];
        // Ce qui restait à verser ou à reverser pour ce paiement n'est plus dû ; ce qui a déjà été versé reste tracé.
        if ($paiement->reverse_statut === 'en_attente') {
            $changements['reverse_statut'] = 'annule';
        }
        if (SchemaExiste::colonne('abonnement_paiements', 'commission_statut') && $paiement->commission_statut === 'a_verser') {
            $changements['commission_statut'] = 'annule';
        }
        $paiement->update($changements);
        $this->adhesionDeNouveauDue($paiement);
    }

    /** Preuves de dépôt (photos) : seulement celles du dossier des reçus d'abonnement. */
    private function effacerPreuves(array $urls): void
    {
        $dossier = realpath(public_path('uploads/subscription_receipts'));
        foreach (array_filter($urls) as $url) {
            $chemin = realpath(public_path(ltrim((string) $url, '/')));
            if ($chemin && $dossier && str_starts_with($chemin, $dossier.DIRECTORY_SEPARATOR) && is_file($chemin)) {
                @unlink($chemin);
            }
        }
    }

    /** Paiements de l'abonnement : ceux qui lui sont rattachés, et celui qui l'a créé. */
    private function paiements(Abonnement $abonnement)
    {
        return AbonnementPaiement::query()->where('ecole_id', $abonnement->ecole_id)
            ->where(fn ($q) => $q->where('abonnement_id', $abonnement->id)
                ->when($abonnement->dernier_paiement_id, fn ($o) => $o->orWhere('id', $abonnement->dernier_paiement_id)));
    }

    /**
     * Le paiement annulé ne règle plus l'adhésion : une tranche de moins, et l'adhésion de nouveau due si plus
     * aucun paiement payé ne la règle.
     */
    private function adhesionDeNouveauDue(AbonnementPaiement $paiement): void
    {
        if (!SchemaExiste::colonne('ecole', 'adhesion_payee')) {
            return;
        }
        $ecole = Ecole::withoutGlobalScopes()->lockForUpdate()->find($paiement->ecole_id);
        if (!$ecole) {
            return;
        }
        $autresPayes = AbonnementPaiement::where('ecole_id', $ecole->idEcole)->where('statut', 'paye')->where('id', '!=', $paiement->id);
        $changements = [];
        if (SchemaExiste::colonne('ecole', 'adhesion_tranches') && (int) $ecole->adhesion_tranches >= 2) {
            if ((float) $paiement->frais_adhesion > 0) {
                $payees = max(0, (int) $ecole->adhesion_tranches_payees - 1);
                $changements = ['adhesion_tranches_payees' => $payees, 'adhesion_payee' => $payees >= (int) $ecole->adhesion_tranches];
            }
        } elseif ((float) $paiement->frais_adhesion > 0 && !(clone $autresPayes)->where('frais_adhesion', '>', 0)->exists()) {
            $changements = ['adhesion_payee' => false];
        }
        if ($changements) {
            Ecole::withoutGlobalScopes()->where('idEcole', $ecole->idEcole)->update($changements);
        }
    }
}
