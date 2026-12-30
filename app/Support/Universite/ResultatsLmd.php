<?php

namespace App\Support\Universite;

use App\Http\Controllers\UniversiteController;
use App\Models\Classe;
use App\Models\Ecole;
use App\Models\Eleve;
use App\Models\LmdNote;
use App\Models\LmdUe;
use Illuminate\Support\Collection;

/**
 * Résultats d'une classe de licence pour une année (règles de l'école, voir ReglesLmd) :
 * - note d'un élément constitutif : (devoir × p1 + examen × p2) ÷ (p1 + p2) ; rattrapage selon la règle de l'école ;
 * - moyenne d'UE : moyenne des éléments pondérée par leur coefficient (les crédits par défaut) ; UE acquise au seuil ;
 * - moyenne de semestre : moyenne des UE pondérée par leurs crédits ; compensation des UE si l'école la pratique,
 *   jamais pour une UE non compensable ;
 * - année : moyenne des deux semestres pondérée par leurs crédits, compensation des semestres si l'école la pratique ;
 * - décision : tous les crédits = admis, au moins les crédits de passage = admis avec dettes, sinon ajourné.
 * Une note manquante laisse l'UE, le semestre et l'année « incomplets » (pas de décision).
 */
class ResultatsLmd
{
    public const ACQUISE = 'A';
    public const COMPENSEE = 'AC';
    public const NON_ACQUISE = 'NA';

    public const LIBELLES_UE = [self::ACQUISE => 'Acquise', self::COMPENSEE => 'Acquise par compensation', self::NON_ACQUISE => 'Non acquise'];

    public const DECISIONS = [
        'admis' => 'Admis(e)',
        'admis_dettes' => 'Admis(e) avec dettes',
        'ajourne' => 'Ajourné(e)',
        'incomplet' => 'Résultats incomplets',
    ];

    public readonly array $regles;
    /** @var array<int> */
    public readonly array $semestres;
    /** @var Collection<int, Collection<int, LmdUe>> UE par semestre, avec leurs éléments constitutifs. */
    public readonly Collection $ues;
    public readonly Collection $etudiants;
    /** @var array<int, array<int, LmdNote>> notes[id_eleve][id_ecue] */
    private array $notes = [];
    private ?array $calcul = null;

    public function __construct(public readonly Classe $classe, public readonly int $idAnnee)
    {
        $this->regles = ReglesLmd::lire(Ecole::withoutGlobalScopes()->find($classe->idEcole));
        $this->semestres = UniversiteController::semestres((int) $classe->niveau_lmd);
        $this->ues = LmdUe::withoutGlobalScopes()->where('id_parcours', $classe->id_lmd_parcours)->whereIn('semestre', $this->semestres)
            ->with(['ecues' => fn ($q) => $q->withoutGlobalScopes()])
            ->orderBy('semestre')->orderBy('ordre')->orderBy('code')->get()
            ->filter(fn (LmdUe $ue) => $ue->ecues->isNotEmpty())
            ->groupBy('semestre');
        $notes = LmdNote::withoutGlobalScopes()->where('id_classe', $classe->id_classe)->where('id_annee', $idAnnee)->get();
        foreach ($notes as $note) {
            $this->notes[$note->id_eleve][$note->id_ecue] = $note;
        }
        $this->etudiants = self::etudiants($classe, $idAnnee, array_keys($this->notes));
    }

    /** Étudiants de la classe pour l'année, et ceux qui y ont des notes (partis depuis). */
    public static function etudiants(Classe $classe, int $idAnnee, array $avecNotes = []): Collection
    {
        return Eleve::withoutGlobalScopes()
            ->where(fn ($q) => $q->where(fn ($q) => $q->where('id_classe', $classe->id_classe)->where('id_annee', $idAnnee)->where('etat_dossier', 0))
                ->orWhereIn('id_eleve', $avecNotes ?: [0]))
            ->orderBy('nom_eleve')->orderBy('prenom_eleve')
            ->get(['id_eleve', 'nom_eleve', 'prenom_eleve', 'matricule', 'genre_eleve']);
    }

    public function note(int $idEleve, int $idEcue): ?LmdNote
    {
        return $this->notes[$idEleve][$idEcue] ?? null;
    }

    /** Note d'un élément constitutif sur 20 (null : rien de saisi). */
    public static function noteEcue(?float $devoir, ?float $examen, ?float $rattrapage, array $regles): ?float
    {
        if ($devoir === null && $examen === null && $rattrapage === null) {
            return null;
        }
        $pd = (float) $regles['poids_devoir'];
        $pe = (float) $regles['poids_examen'];
        $total = $pd + $pe ?: 1.0;
        $normale = ($devoir === null && $examen === null) ? null : ($pd * ($devoir ?? 0) + $pe * ($examen ?? 0)) / $total;
        if ($rattrapage !== null) {
            $note = $regles['rattrapage'] === 'remplace'
                ? ($pd * ($devoir ?? 0) + $pe * $rattrapage) / $total
                : max($normale ?? 0.0, $rattrapage);
        } else {
            $note = $normale;
        }

        return round((float) $note, 2);
    }

    public static function mention(?float $moyenne): ?string
    {
        return match (true) {
            $moyenne === null || $moyenne < 10 => null,
            $moyenne < 12 => 'Passable',
            $moyenne < 14 => 'Assez bien',
            $moyenne < 16 => 'Bien',
            default => 'Très bien',
        };
    }

    public function creditsAnnee(): int
    {
        return (int) $this->ues->flatten(1)->sum(fn (LmdUe $ue) => $ue->credits());
    }

    /** @return array<int, array> résultats par étudiant (id_eleve), avec le rang à l'année. */
    public function tous(): array
    {
        if ($this->calcul !== null) {
            return $this->calcul;
        }
        $calcul = [];
        foreach ($this->etudiants as $e) {
            $calcul[$e->id_eleve] = $this->calculer((int) $e->id_eleve);
        }

        // Rang à l'année parmi les moyennes connues (ex æquo : même rang).
        $moyennes = collect($calcul)->map(fn ($r) => $r['annee']['moyenne'])->filter(fn ($m) => $m !== null)->sortDesc();
        $rang = 0;
        $precedente = null;
        foreach ($moyennes->values() as $i => $m) {
            if ($m !== $precedente) {
                $rang = $i + 1;
                $precedente = $m;
            }
            foreach ($moyennes->keys()->filter(fn ($id) => $moyennes[$id] === $m) as $id) {
                $calcul[$id]['annee']['rang'] = $rang;
            }
        }

        return $this->calcul = $calcul;
    }

    public function etudiant(int $idEleve): array
    {
        return $this->tous()[$idEleve] ?? $this->calculer($idEleve);
    }

    private function calculer(int $idEleve): array
    {
        $seuil = (float) $this->regles['seuil'];
        $semestres = [];
        foreach ($this->semestres as $s) {
            $ues = [];
            foreach ($this->ues->get($s, collect()) as $ue) {
                $somme = 0.0;
                $poids = 0.0;
                $complet = true;
                $ecues = [];
                foreach ($ue->ecues as $ecue) {
                    $n = $this->note($idEleve, $ecue->id_ecue);
                    $valeur = $n ? self::noteEcue($n->devoir, $n->examen, $n->rattrapage, $this->regles) : null;
                    $ecues[$ecue->id_ecue] = $valeur;
                    if ($valeur === null) {
                        $complet = false;
                    } else {
                        $somme += $valeur * $ecue->poids();
                        $poids += $ecue->poids();
                    }
                }
                $moyenne = $complet && $poids > 0 ? round($somme / $poids, 2) : null;
                $ues[$ue->id_ue] = [
                    'ue' => $ue, 'credits' => $ue->credits(), 'ecues' => $ecues, 'moyenne' => $moyenne,
                    'statut' => $moyenne === null ? null : ($moyenne >= $seuil ? self::ACQUISE : self::NON_ACQUISE),
                ];
            }
            $credits = array_sum(array_column($ues, 'credits'));
            $complet = $ues !== [] && !in_array(null, array_column($ues, 'moyenne'), true);
            $moyenne = $complet && $credits > 0
                ? round(array_sum(array_map(fn ($u) => $u['moyenne'] * $u['credits'], $ues)) / $credits, 2)
                : null;
            if ($moyenne !== null && $this->regles['compensation_ue'] && $moyenne >= $seuil && !$this->bloquee($ues)) {
                $ues = $this->compenser($ues);
            }
            $semestres[$s] = ['ues' => $ues, 'moyenne' => $moyenne, 'credits' => $credits];
        }

        // Année : compensation des deux semestres.
        $credits = array_sum(array_column($semestres, 'credits'));
        $complet = !in_array(null, array_column($semestres, 'moyenne'), true) && $semestres !== [];
        $moyenne = $complet && $credits > 0
            ? round(array_sum(array_map(fn ($s) => $s['moyenne'] * $s['credits'], $semestres)) / $credits, 2)
            : null;
        $toutes = array_merge(...array_values(array_map(fn ($s) => $s['ues'], $semestres)));
        if ($moyenne !== null && $this->regles['compensation_semestres'] && $moyenne >= $seuil && !$this->bloquee($toutes)) {
            foreach ($semestres as $s => $sem) {
                $semestres[$s]['ues'] = $this->compenser($sem['ues']);
            }
        }

        foreach ($semestres as $s => $sem) {
            $acquis = array_sum(array_map(fn ($u) => in_array($u['statut'], [self::ACQUISE, self::COMPENSEE], true) ? $u['credits'] : 0, $sem['ues']));
            $semestres[$s]['credits_acquis'] = $acquis;
            $semestres[$s]['valide'] = $sem['moyenne'] === null ? null : $acquis === $sem['credits'];
            $semestres[$s]['mention'] = $semestres[$s]['valide'] ? self::mention($sem['moyenne']) : null;
        }
        $acquis = array_sum(array_column($semestres, 'credits_acquis'));
        $decision = match (true) {
            $moyenne === null => 'incomplet',
            $acquis >= $credits => 'admis',
            $acquis >= (int) $this->regles['credits_passage'] && (int) $this->classe->niveau_lmd < 3 => 'admis_dettes',
            default => 'ajourne',
        };

        return [
            'semestres' => $semestres,
            'annee' => [
                'moyenne' => $moyenne, 'credits' => $credits, 'credits_acquis' => $acquis, 'decision' => $decision,
                'mention' => $decision === 'admis' ? self::mention($moyenne) : null, 'rang' => null,
            ],
        ];
    }

    /** Une UE non compensable non acquise empêche toute compensation. */
    private function bloquee(array $ues): bool
    {
        foreach ($ues as $u) {
            if ($u['ue']->non_compensable && $u['statut'] === self::NON_ACQUISE) {
                return true;
            }
        }

        return false;
    }

    private function compenser(array $ues): array
    {
        foreach ($ues as $id => $u) {
            if ($u['statut'] === self::NON_ACQUISE && !$u['ue']->non_compensable) {
                $ues[$id]['statut'] = self::COMPENSEE;
            }
        }

        return $ues;
    }
}
