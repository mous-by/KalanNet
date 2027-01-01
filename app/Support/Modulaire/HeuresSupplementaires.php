<?php

namespace App\Support\Modulaire;

use App\Models\EmploiDuTemps;
use App\Models\Enseignant;
use App\Support\EmploiDuTempsIndividuel;
use Illuminate\Support\Collection;

/**
 * Heures supplémentaires par semaine : volume exécuté (emploi du temps individuel) moins le volume normal
 * (celui du grade ou de la fiche carrière). Un vacataire, ou dans le public un agent en poste dans l'administration
 * qui donne cours, n'a pas de volume normal : toutes ses heures comptent.
 * Volume normal inconnu (grade non renseigné) : heures supplémentaires « à compléter ».
 */
class HeuresSupplementaires
{
    /** @return Collection<int, array{enseignant: Enseignant, carriere: ?object, edt: EmploiDuTempsIndividuel, normal: ?float, execute: float, sup: ?float}> */
    public static function liste(int $idEcole, int $idAnnee, bool $tous = false): Collection
    {
        $ids = EmploiDuTemps::where('id_annee_scolaire', $idAnnee)->whereNotNull('id_enseignant')
            ->whereHas('classe', fn ($q) => $q->where('idEcole', $idEcole))->distinct()->pluck('id_enseignant');

        $requete = Enseignant::withoutGlobalScopes()->where('id_ecole', $idEcole)->where('is_deleted', 0)->whereIn('id_enseignant', $ids);
        // Gestionnaire d'un complexe : les enseignants de ses ordres seulement.
        if ($user = auth()->user()) {
            \App\Support\SchoolOrderAccess::applyEnseignantFilter($requete, $user, \App\Models\Ecole::withoutGlobalScopes()->find($idEcole));
        }

        return $requete
            ->orderBy('nom_prenom_enseignant')->get()
            ->map(function (Enseignant $e) use ($idAnnee) {
                $carriere = CarriereEnseignant::lire($e->id_enseignant);
                $edt = new EmploiDuTempsIndividuel($e, $idAnnee);
                $normal = CarriereEnseignant::volumeNormal($carriere, $e);
                $execute = $edt->heuresParSemaine();

                return [
                    'enseignant' => $e, 'carriere' => $carriere, 'edt' => $edt, 'normal' => $normal, 'execute' => $execute,
                    'sup' => $normal === null ? null : max(0.0, round($execute - $normal, 2)),
                ];
            })
            ->filter(fn ($l) => $tous || $l['sup'] === null || $l['sup'] > 0)
            ->values();
    }

    public static function statut(?object $carriere, Enseignant $e): string
    {
        $statut = CarriereEnseignant::STATUTS[$carriere->statut_agent ?? ''] ?? match ($e->type_contrat_enseignant) {
            'VCT' => 'Vacataire',
            'FONCTIONNAIRE' => 'Fonctionnaire',
            default => (string) $e->type_contrat_enseignant,
        };

        // En poste dans l'administration : toutes ses heures de cours sont supplémentaires.
        return !empty($carriere->administratif) && CarriereEnseignant::reglePublique((int) $e->id_ecole) ? trim($statut.' (administration)') : $statut;
    }
}
