<?php

namespace App\Support\Universite;

use App\Models\Classe;
use App\Models\LmdDeliberation;
use App\Models\LmdNote;
use App\Models\LmdParcours;
use App\Models\LmdSeance;
use App\Models\LmdUe;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Tableau de bord de l'établissement du supérieur : avancement des notes et des délibérations de chaque classe de licence. */
class TableauDeBord
{
    /** @return array{classes: Collection<int, array>, admis: int, arretees: int, seances_a_valider: int} */
    public static function licence(int $idEcole, ?int $idAnnee): array
    {
        $classes = Classe::withoutGlobalScopes()->where('idEcole', $idEcole)->where('mode_evaluation', Classe::MODE_LMD)
            ->orderBy('niveau_lmd')->orderBy('nom_classe')->get();
        $vide = ['classes' => collect(), 'admis' => 0, 'arretees' => 0, 'seances_a_valider' => 0];
        if ($classes->isEmpty() || !$idAnnee) {
            return $vide;
        }

        // Requêtes groupées pour toutes les classes : effectifs, éléments par parcours et semestre, notes, délibérations.
        $effectifs = DB::table('eleve')->whereIn('id_classe', $classes->pluck('id_classe'))->where('id_annee', $idAnnee)->where('etat_dossier', 0)
            ->groupBy('id_classe')->selectRaw('id_classe, COUNT(*) as n')->pluck('n', 'id_classe');
        $elements = LmdUe::withoutGlobalScopes()->whereIn('lmd_ue.id_parcours', $classes->pluck('id_lmd_parcours')->filter()->unique())
            ->join('lmd_ecue', 'lmd_ecue.id_ue', '=', 'lmd_ue.id_ue')
            ->groupBy('lmd_ue.id_parcours', 'lmd_ue.semestre')->selectRaw('lmd_ue.id_parcours, lmd_ue.semestre, COUNT(*) as n')->get()
            ->groupBy('id_parcours');
        $notes = LmdNote::withoutGlobalScopes()->whereIn('id_classe', $classes->pluck('id_classe'))->where('id_annee', $idAnnee)->whereNotNull('examen')
            ->groupBy('id_classe')->selectRaw('id_classe, COUNT(*) as n')->pluck('n', 'id_classe');
        $parcours = LmdParcours::withoutGlobalScopes()->whereIn('id_parcours', $classes->pluck('id_lmd_parcours')->filter()->unique())->pluck('nom', 'id_parcours');
        $deliberations = LmdDeliberation::withoutGlobalScopes()->whereIn('id_classe', $classes->pluck('id_classe'))->where('id_annee', $idAnnee)
            ->get()->keyBy('id_classe');

        $lignes = $classes->map(function (Classe $c) use ($effectifs, $elements, $notes, $deliberations, $parcours, $idAnnee) {
            $niveau = max(1, (int) $c->niveau_lmd);
            $semestres = [2 * $niveau - 1, 2 * $niveau];
            $effectif = (int) ($effectifs[$c->id_classe] ?? 0);
            $parSemestre = ($elements->get($c->id_lmd_parcours) ?? collect())->whereIn('semestre', $semestres);
            $attendues = $effectif * (int) $parSemestre->sum('n');
            $saisies = (int) ($notes[$c->id_classe] ?? 0);
            $deliberation = $deliberations->get($c->id_classe);
            $arretee = (bool) $deliberation?->estArretee();
            $admis = null;
            if ($arretee) {
                $decisions = collect((new ResultatsLmd($c, $idAnnee))->tous())->countBy(fn ($r) => $r['annee']['decision']);
                $admis = (int) ($decisions['admis'] ?? 0) + (int) ($decisions['admis_dettes'] ?? 0);
            }

            return [
                'id' => (int) $c->id_classe,
                'nom' => $c->nom_classe,
                'parcours' => $parcours[$c->id_lmd_parcours] ?? null,
                'semestres' => 'S'.$semestres[0].'–S'.$semestres[1],
                'effectif' => $effectif,
                'elements' => (int) $parSemestre->sum('n'),
                'taux' => $attendues > 0 ? min(100, round($saisies * 100 / $attendues, 1)) : null,
                'arretee' => $arretee,
                'admis' => $admis,
            ];
        });

        return [
            'classes' => $lignes,
            'admis' => (int) $lignes->sum('admis'),
            'arretees' => $lignes->where('arretee', true)->count(),
            'seances_a_valider' => LmdSeance::withoutGlobalScopes()->where('id_ecole', $idEcole)->where('id_annee', $idAnnee)->where('valide', false)->count(),
        ];
    }
}
