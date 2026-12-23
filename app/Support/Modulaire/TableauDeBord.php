<?php

namespace App\Support\Modulaire;

use App\Models\Classe;
use App\Models\Filiere;
use Illuminate\Support\Collection;

/** Tableau de bord de la direction d'une école modulaire : avancement de chaque cohorte. */
class TableauDeBord
{
    /** @return Collection<int, array{id: int, nom: string, filiere: ?string, effectif: int, prevus: int, evalues: int, ouvertes: int, valides: int, taux: ?float}> */
    public static function avancement(int $idEcole): Collection
    {
        $cohortes = Classe::withoutGlobalScopes()->where('idEcole', $idEcole)
            ->where('mode_evaluation', Classe::MODE_MODULAIRE)->orderBy('nom_classe')->get();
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
