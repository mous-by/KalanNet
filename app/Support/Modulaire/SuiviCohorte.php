<?php

namespace App\Support\Modulaire;

use App\Models\Classe;
use App\Models\ModuleFormation;
use App\Support\AnneeAffichee;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Suivi des modules d'une cohorte : ce qui est fait et ce qu'il reste à faire.
 *
 * - arrete : dernière session arrêtée (notes prises en compte) ;
 * - a_arreter : session ouverte, tous les convoqués ont une note (ou sont absents) ; il ne reste qu'à l'arrêter ;
 * - en_saisie : session ouverte, des notes manquent ;
 * - sans_formateur : pas encore évalué, aucun formateur affecté, alors que la promotion a atteint l'année du module ;
 * - a_commencer : pas encore évalué, formateur affecté (ou module d'une année que la promotion n'a pas atteinte).
 */
class SuiviCohorte
{
    public const ETATS = [
        'sans_formateur' => ['Sans formateur', 'danger', 'bi-person-x'],
        'en_saisie' => ['Notes en saisie', 'warning', 'bi-pencil'],
        'a_arreter' => ['À arrêter', 'primary', 'bi-lock'],
        'a_commencer' => ['À commencer', 'light', 'bi-hourglass'],
        'arrete' => ['Arrêté', 'success', 'bi-check2-circle'],
    ];

    /** Année de formation atteinte par la promotion l'année affichée (null si la promotion est inconnue). */
    public static function niveau(Classe $classe, ?\App\Models\AnneeScolaire $annee = null): ?int
    {
        $annee ??= AnneeAffichee::annee((int) $classe->idEcole);
        if (!$classe->promotion || !$annee) {
            return null;
        }

        return max(1, (int) substr((string) ($annee->date_debut ?: $annee->annee), 0, 4) - (int) $classe->promotion + 1);
    }

    /**
     * État de suivi d'un module, avec le nombre de notes saisies sur le nombre attendu pour une session ouverte.
     *
     * @return array{suivi: string, saisies: ?int, attendues: ?int}
     */
    public static function etat(ResultatsCohorte $resultats, ModuleFormation $module, Collection $idsApprenants, bool $aFormateur, ?int $niveau): array
    {
        $derniere = $resultats->derniereSession($module->id_module);
        if ($derniere && $derniere->estArretee()) {
            return ['suivi' => 'arrete', 'saisies' => null, 'attendues' => null];
        }
        if ($derniere) {
            $convoques = $resultats->convoques($module->id_module, (int) $derniere->numero, $idsApprenants);
            $notees = DB::table('notes_modules')->where('id_session_module', $derniere->id_session_module)
                ->where(fn ($q) => $q->whereNotNull('note')->orWhere('absent', 1))->pluck('id_eleve')->all();
            $saisies = count(array_intersect($convoques, $notees));

            return ['suivi' => $convoques !== [] && $saisies >= count($convoques) ? 'a_arreter' : 'en_saisie', 'saisies' => $saisies, 'attendues' => count($convoques)];
        }
        $atteinte = $niveau === null || !$module->annee_formation || (int) $module->annee_formation <= $niveau;

        return ['suivi' => !$aFormateur && $atteinte ? 'sans_formateur' : 'a_commencer', 'saisies' => null, 'attendues' => null];
    }

    /**
     * Résumé par cohorte pour la liste des classes : sessions ouvertes et modules sans formateur (années atteintes).
     *
     * @param  Collection<int, Classe>  $cohortes
     * @return Collection<int, array{ouvertes: int, sans_formateur: int}>
     */
    public static function resumes(Collection $cohortes): Collection
    {
        $ids = $cohortes->pluck('id_classe')->all();
        if ($ids === []) {
            return collect();
        }
        $ouvertes = DB::table('sessions_modules')->whereIn('id_classe', $ids)->whereNull('arretee_le')
            ->groupBy('id_classe')->pluck(DB::raw('count(*)'), 'id_classe');
        $affectes = DB::table('affectations_modules')->whereIn('id_classe', $ids)->get(['id_classe', 'id_module'])
            ->groupBy('id_classe')->map(fn ($g) => $g->pluck('id_module')->flip());
        $evalues = DB::table('sessions_modules')->whereIn('id_classe', $ids)->distinct()->get(['id_classe', 'id_module'])
            ->groupBy('id_classe')->map(fn ($g) => $g->pluck('id_module')->flip());
        $modules = DB::table('modules_formation')->whereIn('id_filiere', $cohortes->pluck('id_filiere')->filter()->unique())
            ->where('actif', 1)->get(['id_module', 'id_filiere', 'annee_formation'])->groupBy('id_filiere');

        $annee = AnneeAffichee::annee((int) $cohortes->first()->idEcole);

        return $cohortes->mapWithKeys(function (Classe $c) use ($ouvertes, $affectes, $evalues, $modules, $annee) {
            $niveau = self::niveau($c, $annee);
            $sans = collect($modules->get($c->id_filiere, []))->filter(fn ($m) => ($niveau === null || !$m->annee_formation || (int) $m->annee_formation <= $niveau)
                && !isset($affectes[$c->id_classe][$m->id_module]) && !isset($evalues[$c->id_classe][$m->id_module]))->count();

            return [$c->id_classe => ['ouvertes' => (int) ($ouvertes[$c->id_classe] ?? 0), 'sans_formateur' => $sans]];
        });
    }
}
