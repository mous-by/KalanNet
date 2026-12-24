<?php

namespace App\Support;

use App\Models\AnneeScolaire;
use App\Models\Classe;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Classes vues pour une année scolaire : celle en cours par défaut, une autre ou « toutes » au choix.
 *
 * - Classe classique : elle sert chaque année, elle est toujours listée. Effectif de l'année en cours : élèves
 *   actifs dont l'année est celle-ci (un élève réinscrit passe d'une année à l'autre) ; année passée : élèves
 *   inscrits ou réinscrits dans la classe cette année-là.
 * - Cohorte modulaire : elle n'existe que pour une promotion. Elle est listée si elle est en formation cette
 *   année (promotion entre le début de l'année moins la durée du cycle, plus un, et le début de l'année), si sa
 *   promotion n'est pas renseignée, ou si elle n'a encore aucun apprenant (cohorte qui vient d'être créée).
 *   Effectif : ses apprenants actifs (ils restent dans la même cohorte d'une année à l'autre).
 */
class ClassesAnnee
{
    public const TOUTES = 'toutes';

    /** Années proposées (communes et propres à l'école), la plus récente d'abord. */
    public static function annees(): Collection
    {
        return AnneeAffichee::annees();
    }

    /** Année choisie : null pour « toutes les années », sinon l'année demandée ou celle en cours. */
    public static function choisie(mixed $valeur, ?int $idEcole): ?AnneeScolaire
    {
        if ($valeur === self::TOUTES) {
            return null;
        }
        $valeur = is_scalar($valeur) ? (int) $valeur : 0;

        return ($valeur ? AnneeScolaire::query()->find((int) $valeur) : null) ?? AnneeAffichee::annee($idEcole);
    }

    public static function debut(AnneeScolaire $annee): int
    {
        return (int) substr((string) ($annee->date_debut ?: $annee->annee), 0, 4);
    }

    /**
     * Classes de l'année (toutes si $annee est null), chacune avec effectif_annee (effectif affiché) et
     * effectif_total (tous les élèves rattachés, pour les opérations sur la classe entière).
     *
     * @param  Collection<int, Classe>  $classes
     * @return Collection<int, Classe>
     */
    public static function filtrer(Collection $classes, ?AnneeScolaire $annee): Collection
    {
        $ids = $classes->pluck('id_classe')->all();
        if ($ids === []) {
            return $classes;
        }
        $totaux = DB::table('eleve')->whereIn('id_classe', $ids)->groupBy('id_classe')->pluck(DB::raw('count(*)'), 'id_classe');
        $actifs = DB::table('eleve')->whereIn('id_classe', $ids)->where('etat_dossier', 0)->groupBy('id_classe')->pluck(DB::raw('count(*)'), 'id_classe');
        $courante = $annee && (int) $annee->id_anneeScolaire === (int) AnneeScolaire::enCours($annee->id_ecole ?: $classes->first()?->idEcole)?->id_anneeScolaire;
        $parAnnee = $annee ? self::effectifsClassiques($ids, $annee, $courante) : collect();
        $durees = DB::table('cycles_formation')->whereIn('id_cycle', $classes->pluck('id_cycle')->filter()->unique())->pluck('duree_annees', 'id_cycle');
        $debut = $annee ? self::debut($annee) : null;

        return $classes->filter(function (Classe $c) use ($annee, $debut, $durees, $totaux) {
            if (!$annee || $c->mode_evaluation !== Classe::MODE_MODULAIRE) {
                return true;
            }
            $duree = max(1, (int) ($durees[$c->id_cycle] ?? 1));

            return !$c->promotion || ($totaux[$c->id_classe] ?? 0) === 0
                || ((int) $c->promotion <= $debut && (int) $c->promotion + $duree - 1 >= $debut);
        })->each(function (Classe $c) use ($annee, $totaux, $actifs, $parAnnee) {
            $c->setAttribute('effectif_total', (int) ($totaux[$c->id_classe] ?? 0));
            $c->setAttribute('effectif_annee', match (true) {
                $c->mode_evaluation === Classe::MODE_MODULAIRE => (int) ($actifs[$c->id_classe] ?? 0),
                $annee === null => (int) ($totaux[$c->id_classe] ?? 0),
                default => (int) ($parAnnee[$c->id_classe] ?? 0),
            });
        })->values();
    }

    /**
     * Classes proposées dans une liste déroulante : celles de l'année affichée (barre du haut). Seules les cohortes
     * modulaires hors de l'année (promotion sortie ou pas encore entrée) sont retirées ; les classes classiques et
     * celles déjà choisies ($garder) restent toujours. Accepte des modèles ou de simples lignes de requête.
     *
     * $annee : l'année choisie dans le filtre de la page (modèle ou id) ; vide = année affichée.
     *
     * @param  Collection<int, object>  $classes
     */
    public static function pourListe(Collection $classes, mixed $garder = null, mixed $annee = null): Collection
    {
        $modulaires = $classes->filter(fn ($c) => ($c->mode_evaluation ?? null) === Classe::MODE_MODULAIRE);
        if ($modulaires->isEmpty()) {
            return $classes;
        }
        if (!$annee instanceof AnneeScolaire) {
            $annee = is_scalar($annee) && (int) $annee > 0 ? AnneeScolaire::query()->find((int) $annee) : null;
        }
        $annee ??= AnneeAffichee::annee((int) ($modulaires->first()->idEcole ?? 0) ?: null);
        if (!$annee) {
            return $classes;
        }
        $debut = self::debut($annee);
        $durees = DB::table('cycles_formation')->whereIn('id_cycle', $modulaires->pluck('id_cycle')->filter()->unique())->pluck('duree_annees', 'id_cycle');
        $peuplees = DB::table('eleve')->whereIn('id_classe', $modulaires->pluck('id_classe'))->distinct()->pluck('id_classe')->flip();
        $gardees = collect(is_iterable($garder) ? $garder : [$garder])->filter()->map(fn ($v) => (int) $v)->flip();

        return $classes->filter(function ($c) use ($debut, $durees, $peuplees, $gardees) {
            if (($c->mode_evaluation ?? null) !== Classe::MODE_MODULAIRE || isset($gardees[(int) $c->id_classe]) || empty($c->promotion) || !isset($peuplees[$c->id_classe])) {
                return true;
            }
            $duree = max(1, (int) ($durees[$c->id_cycle] ?? 1));

            return (int) $c->promotion <= $debut && (int) $c->promotion + $duree - 1 >= $debut;
        })->values();
    }

    /** Effectifs des classes classiques pour une année : élèves actifs (année en cours) ou inscrits cette année-là. */
    private static function effectifsClassiques(array $ids, AnneeScolaire $annee, bool $courante): Collection
    {
        $idAnnee = (int) $annee->id_anneeScolaire;
        if ($courante) {
            return DB::table('eleve')->whereIn('id_classe', $ids)->where('id_annee', $idAnnee)->where('etat_dossier', 0)
                ->groupBy('id_classe')->pluck(DB::raw('count(*)'), 'id_classe');
        }
        $lignes = DB::table('ligne_inscription')->whereIn('id_classe', $ids)->where('id_annee', $idAnnee)->select('id_classe', 'id_eleve')
            ->union(DB::table('ligne_reinscription')->whereIn('id_classe', $ids)->where('id_annee', $idAnnee)->select('id_classe', 'id_eleve'));

        return DB::query()->fromSub($lignes, 'l')->groupBy('id_classe')->pluck(DB::raw('count(distinct id_eleve)'), 'id_classe');
    }
}
