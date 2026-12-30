<?php

namespace App\Support\Universite;

use App\Http\Controllers\UniversiteController;
use App\Models\Classe;
use App\Models\Ecole;
use App\Models\Eleve;
use App\Models\AnneeScolaire;
use App\Models\LmdDeliberation;
use App\Models\LmdNote;
use App\Models\LmdPointJury;
use App\Models\LmdResultatUe;
use App\Models\LmdUe;
use Illuminate\Support\Collection;

/**
 * Résultats d'une classe de licence pour une année (règles de l'école, voir ReglesLmd) :
 * - note d'un élément constitutif : (devoir × p1 + examen × p2) ÷ (p1 + p2) ; rattrapage selon la règle de l'école ;
 * - moyenne d'UE : moyenne des éléments pondérée par leur coefficient (les crédits par défaut) ; UE acquise au seuil ;
 * - moyenne de semestre : moyenne des UE pondérée par leurs crédits ; compensation des UE si l'école la pratique,
 *   jamais pour une UE non compensable ;
 * - année : moyenne des deux semestres pondérée par leurs crédits, compensation des semestres si l'école la pratique ;
 * - points de jury : ajoutés à la moyenne d'un semestre (plafonnés par la règle de l'école), avant la compensation ;
 * - UE capitalisée : acquise une année antérieure (délibération arrêtée), elle reste acquise avec sa moyenne ;
 * - dettes : UE d'un niveau inférieur non acquise à la dernière délibération ; ses notes se saisissent dans la
 *   classe de l'année ; une dette non soldée empêche le passage ;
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
    public readonly ?LmdDeliberation $deliberation;
    /** @var array<int, array<int, LmdPointJury>> points[id_eleve][semestre] */
    private array $points = [];
    /** @var array<int, array<int, LmdResultatUe>> UE acquises une année antérieure : [id_eleve][id_ue] */
    private array $capitalisees = [];
    /** @var array<int, array<int, true>> dettes[id_eleve][id_ue] */
    private array $dettes = [];
    /** @var Collection<int, LmdUe> UE des niveaux inférieurs du parcours, avec leurs éléments constitutifs. */
    public readonly Collection $uesInferieures;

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
        $this->deliberation = LmdDeliberation::withoutGlobalScopes()->where('id_classe', $classe->id_classe)->where('id_annee', $idAnnee)->first();
        foreach (LmdPointJury::withoutGlobalScopes()->where('id_classe', $classe->id_classe)->where('id_annee', $idAnnee)->get() as $p) {
            $this->points[$p->id_eleve][$p->semestre] = $p;
        }

        // Résultats arrêtés des années antérieures : capitalisation et dettes.
        $this->uesInferieures = LmdUe::withoutGlobalScopes()->where('id_parcours', $classe->id_lmd_parcours)->where('semestre', '<', min($this->semestres))
            ->with(['ecues' => fn ($q) => $q->withoutGlobalScopes()])->orderBy('semestre')->orderBy('ordre')->orderBy('code')->get()
            ->filter(fn (LmdUe $ue) => $ue->ecues->isNotEmpty())->keyBy('id_ue');
        $anterieures = self::anneesAnterieures($idAnnee);
        if ($anterieures !== [] && $this->etudiants->isNotEmpty()) {
            $idsUe = $this->ues->flatten(1)->pluck('id_ue')->merge($this->uesInferieures->keys())->all();
            $lignes = LmdResultatUe::withoutGlobalScopes()->whereIn('id_eleve', $this->etudiants->pluck('id_eleve'))
                ->whereIn('id_annee', $anterieures)->whereIn('id_ue', $idsUe ?: [0])->get()
                ->sortBy(fn ($r) => array_search($r->id_annee, $anterieures, true));   // de la plus ancienne à la plus récente
            $dernier = [];
            foreach ($lignes as $r) {
                if ($r->statut !== self::NON_ACQUISE) {
                    $this->capitalisees[$r->id_eleve][$r->id_ue] = $r;
                }
                $dernier[$r->id_eleve][$r->id_ue] = $r->statut;
            }
            foreach ($dernier as $idEleve => $ues) {
                foreach ($ues as $idUe => $statut) {
                    if ($statut === self::NON_ACQUISE && $this->uesInferieures->has($idUe) && !isset($this->capitalisees[$idEleve][$idUe])) {
                        $this->dettes[$idEleve][$idUe] = true;
                    }
                }
            }
        }
    }

    /** Années universitaires antérieures à celle donnée (par date de début), de la plus ancienne à la plus récente. */
    public static function anneesAnterieures(int $idAnnee): array
    {
        $debut = AnneeScolaire::withoutGlobalScopes()->whereKey($idAnnee)->value('date_debut');
        if (!$debut) {
            return [];
        }

        return AnneeScolaire::withoutGlobalScopes()->where('date_debut', '<', $debut)->orderBy('date_debut')
            ->pluck('id_anneeScolaire')->map(fn ($id) => (int) $id)->all();
    }

    public function estArretee(): bool
    {
        return (bool) $this->deliberation?->estArretee();
    }

    public function pointsJury(int $idEleve, int $semestre): ?LmdPointJury
    {
        return $this->points[$idEleve][$semestre] ?? null;
    }

    /** UE en dette d'un étudiant (niveaux inférieurs), avec leurs éléments constitutifs. */
    public function dettes(int $idEleve): Collection
    {
        return $this->uesInferieures->only(array_keys($this->dettes[$idEleve] ?? []))->values();
    }

    /** Étudiants qui ont l'UE donnée en dette. */
    public function etudiantsEnDette(int $idUe): Collection
    {
        return $this->etudiants->filter(fn ($e) => isset($this->dettes[$e->id_eleve][$idUe]))->values();
    }

    /** UE en dette d'au moins un étudiant de la classe. */
    public function uesEnDette(): Collection
    {
        $ids = [];
        foreach ($this->dettes as $ues) {
            $ids += $ues;
        }

        return $this->uesInferieures->only(array_keys($ids))->values();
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
                if ($cap = $this->capitalisees[$idEleve][$ue->id_ue] ?? null) {
                    $ues[$ue->id_ue] = ['ue' => $ue, 'credits' => $ue->credits(), 'ecues' => [], 'moyenne' => $cap->moyenne === null ? null : (float) $cap->moyenne,
                        'statut' => self::ACQUISE, 'capitalisee' => true];

                    continue;
                }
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
                    'statut' => $moyenne === null ? null : ($moyenne >= $seuil ? self::ACQUISE : self::NON_ACQUISE), 'capitalisee' => false,
                ];
            }
            $credits = array_sum(array_column($ues, 'credits'));
            $complet = $ues !== [] && !in_array(null, array_column($ues, 'moyenne'), true);
            $brute = $complet && $credits > 0
                ? round(array_sum(array_map(fn ($u) => $u['moyenne'] * $u['credits'], $ues)) / $credits, 2)
                : null;
            $points = $brute === null ? 0.0 : min((float) ($this->pointsJury($idEleve, $s)?->points ?? 0), (float) $this->regles['points_jury_max']);
            $moyenne = $brute === null ? null : round(min(20.0, $brute + $points), 2);
            if ($moyenne !== null && $this->regles['compensation_ue'] && $moyenne >= $seuil && !$this->bloquee($ues)) {
                $ues = $this->compenser($ues);
            }
            $semestres[$s] = ['ues' => $ues, 'moyenne' => $moyenne, 'moyenne_brute' => $brute, 'points_jury' => $points, 'credits' => $credits];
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

        // Dettes des niveaux inférieurs : leurs éléments, notés cette année dans la classe, sans compensation.
        $dettes = [];
        foreach ($this->dettes($idEleve) as $ue) {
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
            $m = $complet && $poids > 0 ? round($somme / $poids, 2) : null;
            $dettes[$ue->id_ue] = ['ue' => $ue, 'credits' => $ue->credits(), 'ecues' => $ecues, 'moyenne' => $m,
                'statut' => $m === null ? null : ($m >= $seuil ? self::ACQUISE : self::NON_ACQUISE)];
        }
        $dettesIncompletes = in_array(null, array_column($dettes, 'statut'), true);
        $dettesRestantes = count(array_filter($dettes, fn ($d) => $d['statut'] !== self::ACQUISE));

        $decision = match (true) {
            $moyenne === null || $dettesIncompletes => 'incomplet',
            $dettesRestantes > 0 => 'ajourne',
            $acquis >= $credits => 'admis',
            $acquis >= (int) $this->regles['credits_passage'] && (int) $this->classe->niveau_lmd < 3 => 'admis_dettes',
            default => 'ajourne',
        };

        return [
            'semestres' => $semestres,
            'dettes' => $dettes,
            'annee' => [
                'moyenne' => $moyenne, 'credits' => $credits, 'credits_acquis' => $acquis, 'decision' => $decision,
                'mention' => $decision === 'admis' ? self::mention($moyenne) : null, 'rang' => null,
                'points_jury' => array_sum(array_column($semestres, 'points_jury')), 'dettes_restantes' => $dettesRestantes,
            ],
        ];
    }

    /** Étudiants aux résultats incomplets (notes manquantes) : la délibération ne peut pas être arrêtée. */
    public function incomplets(): Collection
    {
        return $this->etudiants->filter(fn ($e) => $this->tous()[$e->id_eleve]['annee']['decision'] === 'incomplet')->values();
    }

    /**
     * Arrêt de la délibération : les résultats de chaque UE (de l'année et des dettes) sont écrits ; une UE acquise
     * le restera les années suivantes, une UE non acquise devient une dette si l'étudiant passe.
     */
    public function arreter(int $idUtilisateur): void
    {
        \Illuminate\Support\Facades\DB::transaction(function () use ($idUtilisateur) {
            LmdResultatUe::withoutGlobalScopes()->where('id_classe', $this->classe->id_classe)->where('id_annee', $this->idAnnee)->delete();
            $lignes = [];
            foreach ($this->tous() as $idEleve => $r) {
                $ues = array_merge(...array_values(array_map(fn ($sem) => array_values($sem['ues']), $r['semestres'])), ...[array_values($r['dettes'])]);
                foreach ($ues as $u) {
                    if (($u['capitalisee'] ?? false) || $u['statut'] === null) {
                        continue;
                    }
                    $lignes[] = ['id_ecole' => $this->classe->idEcole, 'id_classe' => $this->classe->id_classe, 'id_annee' => $this->idAnnee,
                        'id_eleve' => $idEleve, 'id_ue' => $u['ue']->id_ue, 'moyenne' => $u['moyenne'], 'statut' => $u['statut'],
                        'credits' => $u['credits'], 'created_at' => now(), 'updated_at' => now()];
                }
            }
            foreach (array_chunk($lignes, 500) as $lot) {
                LmdResultatUe::withoutGlobalScopes()->insert($lot);
            }
            LmdDeliberation::withoutGlobalScopes()->updateOrCreate(
                ['id_classe' => $this->classe->id_classe, 'id_annee' => $this->idAnnee],
                ['id_ecole' => $this->classe->idEcole, 'arretee_at' => now(), 'arretee_par' => $idUtilisateur],
            );
        });
    }

    /** Réouverture : les résultats arrêtés de la classe pour l'année sont retirés, les notes redeviennent modifiables. */
    public function rouvrir(): void
    {
        \Illuminate\Support\Facades\DB::transaction(function () {
            LmdResultatUe::withoutGlobalScopes()->where('id_classe', $this->classe->id_classe)->where('id_annee', $this->idAnnee)->delete();
            LmdDeliberation::withoutGlobalScopes()->where('id_classe', $this->classe->id_classe)->where('id_annee', $this->idAnnee)
                ->update(['arretee_at' => null, 'arretee_par' => null]);
        });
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
