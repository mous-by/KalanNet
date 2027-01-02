<?php

namespace App\Services\EmploiDuTemps;

use App\Models\Classe;
use App\Models\EmploiDuTemps;
use App\Support\GrilleEmploiDuTemps;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Emplois du temps faits sous Word : classe devinée, libellés des cases associés aux matières, enregistrement ; et
 * copie de l'emploi du temps d'une classe vers d'autres. L'enseignant de chaque cours est celui que la classe a pour
 * la matière (Classes → matières) : les emplois du temps Word ne donnent que les matières.
 */
class ImportEmploiDuTemps
{
    private const MOTS_VIDES = ['et', 'de', 'la', 'le', 'les', 'des', 'du', 'l', 'd', 'en', 'a'];

    /** Mots courts des emplois du temps, et ce qu'ils veulent dire. */
    private const SYNONYMES = [
        'math' => 'mathematiques', 'maths' => 'mathematiques', 'mathematique' => 'mathematiques', 'mathematiques' => 'mathematiques',
        'fr' => 'francais', 'franc' => 'francais', 'ang' => 'anglais', 'angl' => 'anglais', 'bio' => 'biologie',
        'geo' => 'geographie', 'hist' => 'histoire', 'phys' => 'physique', 'chim' => 'chimie', 'svt' => 'svt',
    ];

    /** Classes de l'école où un emploi du temps classique a un sens (ni cohorte modulaire, ni LMD). */
    public function classes(int $idEcole): Collection
    {
        return Classe::query()->where('idEcole', $idEcole)->orderBy('nom_classe')->get()
            ->reject(fn (Classe $c) => $c->estModulaire() || $c->estLmd())->values();
    }

    /** Matières enseignées dans les classes de l'école : [id => nom]. */
    public function matieres(int $idEcole): Collection
    {
        return DB::table('ligneclasse as l')->join('classe as c', 'c.id_classe', '=', 'l.id_classe')->join('matiere as m', 'm.id_matiere', '=', 'l.id_matiere')
            ->where('c.idEcole', $idEcole)->distinct()->orderBy('m.nom_matiere')->pluck('m.nom_matiere', 'm.id_matiere');
    }

    /** Classes devinées d'après le nom du fichier puis le titre (« 7è », « 8ème année », « 1ère et 2ème »…). */
    public function classesDevinees(string $fichier, string $titre, Collection $classes): array
    {
        foreach ([$fichier, $titre] as $texte) {
            $suffixe = '(?:e|è|é|ème|eme|ième|ieme|ere|ère|re|er)';
            preg_match_all('/(?<![\d-])(\d{1,2})\s*'.$suffixe.'(?![a-z])/iu', $texte, $m);
            $niveaux = $m[1];
            // « ème » en exposant perdu (PDF) : « DE LA 4 ANNEE », « 5 et 6 », « 1 et 2 Année ».
            if (preg_match_all('/(?<![\d-])(\d{1,2})(?!\d)\s*'.$suffixe.'?\s+(?:ann[ée]e|(?:et|&)\s+(\d{1,2})(?!\d))/iu', $texte, $m2, PREG_SET_ORDER)) {
                foreach ($m2 as $x) {
                    $niveaux[] = $x[1];
                    if (!empty($x[2])) {
                        $niveaux[] = $x[2];
                    }
                }
            }
            $trouvees = [];
            foreach (array_unique(array_map('intval', $niveaux)) as $niveau) {
                $trouvees = array_merge($trouvees, $classes->filter(fn ($c) => preg_match('/^\s*0?'.$niveau.'(?!\d)/u', Str::ascii((string) $c->nom_classe)))->pluck('id_classe')->all());
            }
            if ($trouvees) {
                return array_values(array_unique($trouvees));
            }
        }

        return [];
    }

    private static function mots(string $texte): array
    {
        $mots = preg_split('/[^a-z0-9]+/', Str::lower(Str::ascii($texte)), -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_map(fn ($m) => self::SYNONYMES[$m] ?? $m, array_diff($mots, self::MOTS_VIDES)));
    }

    /** Matière qui correspond au libellé d'une case (« MATH », « H/G », « ECM », « CHIMIE/ PHYSIQUE »…), ou null si aucune ou plusieurs. */
    public function matiere(string $libelle, Collection $matieres): ?int
    {
        $l = self::mots($libelle);
        if ($l === []) {
            return null;
        }
        $compact = implode('', $l);
        $meilleur = 0;
        $choix = [];
        foreach ($matieres as $id => $nom) {
            $m = self::mots((string) $nom);
            if ($m === []) {
                continue;
            }
            $initiales = implode('', array_map(fn ($x) => $x[0], $m));
            $couvre = fn (array $a, array $b) => collect($a)->every(fn ($x) => collect($b)->contains(fn ($y) => $x === $y || (strlen($x) >= 3 && str_starts_with($y, $x)) || (strlen($y) >= 3 && str_starts_with($x, $y))));
            $score = match (true) {
                $this->memes($l, $m) => 100,
                $compact === $initiales || $compact === implode('', $m) => 90,
                $couvre($l, $m) && $couvre($m, $l) => 80,
                $couvre($l, $m) => 60 - min(20, count($m) - count($l)),
                default => 0,
            };
            if ($score > $meilleur) {
                $meilleur = $score;
                $choix = [$id];
            } elseif ($score === $meilleur && $score > 0) {
                $choix[] = $id;
            }
        }

        return $meilleur >= 40 && count($choix) === 1 ? (int) $choix[0] : null;
    }

    private function memes(array $a, array $b): bool
    {
        sort($a);
        sort($b);

        return $a === $b;
    }

    /**
     * Enregistre un emploi du temps lu (créneaux et cases) dans chaque classe choisie.
     *
     * @param array<string, int|null> $correspondances [libellé => id_matiere]
     * @return array{classe: string, cours: int, ignores: array<int, string>, saute: ?string}
     */
    public function enregistrer(Classe $classe, int $idAnnee, array $tableau, array $correspondances, bool $remplacer): array
    {
        $existants = EmploiDuTemps::where('id_classe', $classe->id_classe)->where('id_annee_scolaire', $idAnnee)->count();
        if ($existants && !$remplacer) {
            return ['classe' => $classe->nom_classe, 'cours' => 0, 'ignores' => [], 'saute' => "elle a déjà un emploi du temps ({$existants} cours) : cochez « Remplacer » pour l'écraser"];
        }
        $enseignants = $this->enseignantsDeLaClasse((int) $classe->id_classe);
        $cours = [];
        $ignores = [];
        foreach ($tableau['cases'] as $jour => $parLigne) {
            if (!in_array($jour, GrilleEmploiDuTemps::JOURS, true)) {
                continue;
            }
            foreach ($parLigne as $i => $libelle) {
                $creneau = $tableau['creneaux'][$i] ?? null;
                $idMatiere = (int) ($correspondances[$libelle] ?? 0);
                if (!$creneau) {
                    continue;
                }
                if (!$idMatiere) {
                    $ignores[$libelle] = "« {$libelle} » (aucune matière choisie)";
                    continue;
                }
                if (!$enseignants->has($idMatiere)) {
                    $ignores[$libelle] = "« {$libelle} » (matière absente de la classe)";
                    continue;
                }
                $cours[] = ['id_classe' => $classe->id_classe, 'id_matiere' => $idMatiere, 'id_module' => null, 'id_enseignant' => $enseignants->get($idMatiere) ?: null,
                    'id_annee_scolaire' => $idAnnee, 'jour' => $jour, 'heure_debut' => $creneau['debut'].':00', 'heure_fin' => $creneau['fin'].':00'];
            }
        }

        DB::transaction(function () use ($classe, $idAnnee, $tableau, $cours) {
            EmploiDuTemps::where('id_classe', $classe->id_classe)->where('id_annee_scolaire', $idAnnee)->delete();
            foreach (array_chunk($cours, 200) as $lot) {
                EmploiDuTemps::insert($lot);
            }
            $horaires = [];
            $recreations = [];
            foreach (array_values($tableau['creneaux']) as $i => $c) {
                $cle = GrilleEmploiDuTemps::LIGNES[$i] ?? null;
                if ($cle === null) {
                    break;
                }
                $horaires[$cle] = ['debut' => $c['debut'], 'fin' => $c['fin']];
                if (!empty($c['recre'])) {
                    $recreations[$cle] = (int) $c['recre'];
                }
            }
            GrilleEmploiDuTemps::enregistrer((int) $classe->id_classe, $idAnnee, $horaires, $recreations, []);
        });

        return ['classe' => $classe->nom_classe, 'cours' => count($cours), 'ignores' => array_values($ignores), 'saute' => null];
    }

    /**
     * Copie l'emploi du temps d'une classe (horaires et cours) vers une autre ; chaque cours y prend l'enseignant
     * de la classe cible pour la matière. Les matières que la classe cible n'a pas sont laissées de côté.
     */
    public function copier(Classe $source, Classe $cible, int $idAnnee, bool $remplacer): array
    {
        $existants = EmploiDuTemps::where('id_classe', $cible->id_classe)->where('id_annee_scolaire', $idAnnee)->count();
        if ($existants && !$remplacer) {
            return ['classe' => $cible->nom_classe, 'cours' => 0, 'ignores' => [], 'saute' => "elle a déjà un emploi du temps ({$existants} cours) : cochez « Remplacer » pour l'écraser"];
        }
        $enseignants = $this->enseignantsDeLaClasse((int) $cible->id_classe);
        $noms = DB::table('matiere')->pluck('nom_matiere', 'id_matiere');
        $cours = [];
        $ignores = [];
        foreach (EmploiDuTemps::where('id_classe', $source->id_classe)->where('id_annee_scolaire', $idAnnee)->whereNotNull('id_matiere')->get() as $c) {
            if (!$enseignants->has((int) $c->id_matiere)) {
                $ignores[$c->id_matiere] = '« '.($noms[$c->id_matiere] ?? '?').' » (matière absente de la classe)';
                continue;
            }
            $cours[] = ['id_classe' => $cible->id_classe, 'id_matiere' => $c->id_matiere, 'id_module' => null,
                'id_enseignant' => $enseignants->get((int) $c->id_matiere) ?: null, 'id_annee_scolaire' => $idAnnee,
                'jour' => $c->jour, 'heure_debut' => $c->heure_debut, 'heure_fin' => $c->heure_fin];
        }
        $grille = GrilleEmploiDuTemps::lire((int) $source->id_classe, $idAnnee, EmploiDuTemps::where('id_classe', $source->id_classe)->where('id_annee_scolaire', $idAnnee)->get());

        DB::transaction(function () use ($cible, $idAnnee, $cours, $grille) {
            EmploiDuTemps::where('id_classe', $cible->id_classe)->where('id_annee_scolaire', $idAnnee)->delete();
            foreach (array_chunk($cours, 200) as $lot) {
                EmploiDuTemps::insert($lot);
            }
            GrilleEmploiDuTemps::enregistrer((int) $cible->id_classe, $idAnnee, $grille['horaires'], $grille['recreations'], $grille['recreations_jours'] ?? []);
        });

        return ['classe' => $cible->nom_classe, 'cours' => count($cours), 'ignores' => array_values($ignores), 'saute' => null];
    }

    /**
     * Matières de l'emploi du temps d'une classe, avec l'enseignant proposé : celui de ses cours s'ils ont tous le même,
     * sinon celui de la classe. [['id_matiere', 'nom', 'cours', 'id_enseignant', 'plusieurs']].
     */
    public function matieresDeLEmploi(Classe $classe, int $idAnnee): array
    {
        $cours = EmploiDuTemps::where('id_classe', $classe->id_classe)->where('id_annee_scolaire', $idAnnee)->whereNotNull('id_matiere')->get();
        $deLaClasse = $this->enseignantsDeLaClasse((int) $classe->id_classe);
        $noms = DB::table('matiere')->whereIn('id_matiere', $cours->pluck('id_matiere')->unique())->pluck('nom_matiere', 'id_matiere');

        return $cours->groupBy('id_matiere')->map(function ($lot, $id) use ($deLaClasse, $noms) {
            $actuels = $lot->pluck('id_enseignant')->filter()->unique()->values();

            return ['id_matiere' => (int) $id, 'nom' => (string) ($noms[$id] ?? '?'), 'cours' => $lot->count(),
                'id_enseignant' => $actuels->count() === 1 ? (int) $actuels->first() : ($actuels->isEmpty() ? $deLaClasse->get((int) $id) : null),
                'plusieurs' => $actuels->count() > 1];
        })->sortBy('nom', SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
    }

    /**
     * Un enseignant par matière pour tous les cours de la classe (cases laissées vides : inchangées).
     * $dansLaClasse : le même enseignant est aussi mis dans les matières de la classe.
     *
     * @param  array<int, int>  $choix  [id_matiere => id_enseignant]
     */
    public function affecterEnseignants(Classe $classe, int $idAnnee, array $choix, bool $dansLaClasse): int
    {
        $choix = array_filter($choix);
        $valides = DB::table('enseignants')->where('id_ecole', $classe->idEcole)->where('is_deleted', 0)
            ->whereIn('id_enseignant', array_values($choix))->pluck('id_enseignant')->map(fn ($id) => (int) $id)->all();
        $modifies = 0;
        DB::transaction(function () use ($classe, $idAnnee, $choix, $valides, $dansLaClasse, &$modifies) {
            foreach ($choix as $idMatiere => $idEnseignant) {
                if (!in_array((int) $idEnseignant, $valides, true)) {
                    continue;
                }
                $modifies += EmploiDuTemps::where('id_classe', $classe->id_classe)->where('id_annee_scolaire', $idAnnee)
                    ->where('id_matiere', (int) $idMatiere)->update(['id_enseignant' => (int) $idEnseignant]);
                if ($dansLaClasse) {
                    DB::table('ligneclasse')->where('id_classe', $classe->id_classe)->where('id_matiere', (int) $idMatiere)
                        ->update(['id_enseignants' => (int) $idEnseignant]);
                }
            }
        });

        return $modifies;
    }

    /**
     * Matières de la classe et leur enseignant : [id_matiere => id_enseignant|null]. Matière sans enseignant : le maître
     * de la classe s'il n'y en a qu'un (premier cycle, un maître pour toutes les matières).
     */
    private function enseignantsDeLaClasse(int $idClasse): Collection
    {
        $maitres = DB::table('classe_maitres')->where('id_classe', $idClasse)->pluck('id_enseignant')
            ->merge(DB::table('classe')->where('id_classe', $idClasse)->get(['id_maitre_francais'])->pluck('id_maitre_francais'))
            ->filter()->map(fn ($id) => (int) $id)->unique()->values();
        $maitre = $maitres->count() === 1 ? $maitres->first() : null;

        return DB::table('ligneclasse')->where('id_classe', $idClasse)->orderByRaw('id_enseignants IS NULL')->get(['id_matiere', 'id_enseignants'])
            ->groupBy('id_matiere')->map(fn ($g) => $g->first()->id_enseignants ? (int) $g->first()->id_enseignants : $maitre)
            ->mapWithKeys(fn ($v, $k) => [(int) $k => $v]);
    }
}
