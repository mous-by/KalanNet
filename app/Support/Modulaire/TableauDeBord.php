<?php

namespace App\Support\Modulaire;

use App\Models\Classe;
use App\Models\Filiere;
use App\Support\AnneeAffichee;
use App\Support\ClassesAnnee;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Tableau de bord de la direction d'une école modulaire : avancement de chaque cohorte. */
class TableauDeBord
{
    /** @return Collection<int, array{id: int, nom: string, filiere: ?string, effectif: int, prevus: int, evalues: int, ouvertes: int, valides: int, taux: ?float}> */
    public static function avancement(int $idEcole): Collection
    {
        // Cohortes en formation l'année affichée seulement (les promotions sorties ne ralentissent plus la page).
        $annee = AnneeAffichee::annee($idEcole);
        $cohortes = ClassesAnnee::filtrer(Classe::withoutGlobalScopes()->where('idEcole', $idEcole)
            ->where('mode_evaluation', Classe::MODE_MODULAIRE)->orderBy('nom_classe')->get(), $annee);
        $ids = $cohortes->pluck('id_classe');

        // Calcul mémorisé ; la clé change dès qu'une note, une session, une affectation ou un apprenant change.
        $etat = [
            DB::table('notes_modules')->where('id_ecole', $idEcole)->max('updated_at'),
            DB::table('notes_modules')->where('id_ecole', $idEcole)->max('id_note_module'),
            DB::table('sessions_modules')->where('id_ecole', $idEcole)->selectRaw('count(*) n, max(updated_at) m, count(arretee_le) a')->first(),
            DB::table('eleve')->whereIn('id_classe', $ids)->selectRaw('count(*) n, sum(etat_dossier = 0) a, max(id_eleve) i')->first(),
            DB::table('modules_formation')->where('id_ecole', $idEcole)->selectRaw('count(*) n, max(updated_at) m')->first(),
            $ids->all(),
        ];
        $cle = 'tdb-modulaire:'.$idEcole.':'.($annee?->id_anneeScolaire ?? 0).':'.md5(json_encode($etat));

        return collect(Cache::remember($cle, now()->addHours(6), fn () => self::calculer($cohortes)->all()));
    }

    /** @param  Collection<int, Classe>  $cohortes */
    private static function calculer(Collection $cohortes): Collection
    {
        $filieres = Filiere::withoutGlobalScopes()->whereIn('id_filiere', $cohortes->pluck('id_filiere')->filter())->pluck('code', 'id_filiere');

        return $cohortes->map(function (Classe $c) use ($filieres) {
            $r = new ResultatsCohorte($c);
            $apprenants = ResultatsCohorte::apprenants($c)->pluck('id_eleve');
            $evalues = $r->modules->filter(fn ($m) => $r->evalue($m->id_module));
            $valides = 0;
            foreach ($evalues as $m) {
                $valides += $r->bilan($m->id_module, $apprenants)[CalculModulaire::VALIDE];
            }
            $attendus = $evalues->count() * $apprenants->count();

            return [
                'id' => (int) $c->id_classe,
                'nom' => $c->nom_classe,
                'filiere' => $filieres[$c->id_filiere] ?? null,
                'effectif' => $apprenants->count(),
                'prevus' => $r->modules->count(),
                'evalues' => $evalues->count(),
                'ouvertes' => $r->sessions->flatten()->filter(fn ($s) => !$s->estArretee())->count(),
                'valides' => $valides,
                'taux' => $attendus ? round($valides * 100 / $attendus, 1) : null,
            ];
        })->values();
    }
}
