<?php

namespace App\Support\Modulaire;

use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\CycleFormation;
use App\Models\Ecole;
use App\Models\Enseignant;
use App\Models\Filiere;
use App\Support\SchemaExiste;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Tableaux du rapport de rentrée et de fin d'année d'un établissement à formation modulaire, calculés à partir
 * des cohortes, des fiches élèves et enseignants : effectifs par filière et promotion, par niveau (CAP 1re-2e
 * année, BT 1re-4e année) et par secteur, professeurs par statut et par discipline, décision de maintien
 * (modules évalués, réussis, VALIDÉ / ENDETTÉ) et annexes (réorientés, orientés). Le niveau d'une cohorte est
 * son année de formation : début de l'année scolaire moins la promotion, plus un. Les cases que l'établissement
 * remplit lui-même (salles, besoins, départs) restent vides dans le fichier Excel.
 */
class RapportEtp
{
    public const TYPES = ['rentree' => 'Rapport de rentrée', 'fin' => "Rapport de fin d'année", 'succinct' => 'Rapport succinct ETP'];

    /** Statuts du modèle de l'académie (rapport succinct ETP), dans l'ordre des colonnes. */
    public const STATUTS_SUCCINCT = [
        'fonctionnaire_etat' => "Fonctionnaires de l'Etat",
        'fonctionnaire_collectivites' => 'Fonctionnaires des CT',
        'contractuel' => "Contractuels de l'Etat",
        'contractuel_collectivites' => 'Contractuels des CT',
        'vacataire' => 'Vacataires',
    ];

    private Collection $cohortes;
    private Collection $eleves;
    private Collection $enseignants;
    private int $ligne = 1;
    private Worksheet $f;

    public function __construct(public Ecole $ecole, public AnneeScolaire $annee, public string $type)
    {
        $debut = (int) substr((string) ($annee->date_debut ?: $annee->annee), 0, 4);
        $cycles = CycleFormation::withoutGlobalScopes()->where('id_ecole', $ecole->idEcole)->get()->keyBy('id_cycle');
        $filieres = Filiere::withoutGlobalScopes()->where('id_ecole', $ecole->idEcole)->get()->keyBy('id_filiere');
        $this->cohortes = Classe::withoutGlobalScopes()->where('idEcole', $ecole->idEcole)->where('mode_evaluation', Classe::MODE_MODULAIRE)
            ->orderBy('nom_classe')->get()
            ->map(function (Classe $c) use ($cycles, $filieres, $debut) {
                $cycle = $cycles[$c->id_cycle] ?? null;
                $duree = max(1, (int) ($cycle->duree_annees ?? 1));
                $c->setAttribute('rapport_cycle', $cycle && str_contains(mb_strtoupper((string) $cycle->code), 'CAP') ? 'CAP' : 'BT');
                $c->setAttribute('rapport_niveau', $c->promotion ? max(1, min($duree, $debut - (int) $c->promotion + 1)) : 1);
                $c->setAttribute('rapport_secteur', ($filieres[$c->id_filiere]->secteur ?? null) ?: 'industrie');
                $c->setAttribute('rapport_filiere', $filieres[$c->id_filiere]->nom_filiere ?? '');
                $c->setAttribute('rapport_cycle_code', $cycle->code ?? '');

                return $c;
            });
        $etp = SchemaExiste::table('eleves_etp');
        $this->eleves = DB::table('eleve as e')
            ->when($etp, fn ($q) => $q->leftJoin('eleves_etp as x', 'x.id_eleve', '=', 'e.id_eleve'))
            ->whereIn('e.id_classe', $this->cohortes->pluck('id_classe'))->where('e.etat_dossier', 0)
            ->where(fn ($q) => $q->where('e.id_annee', $annee->id_anneeScolaire)->orWhereNull('e.id_annee'))
            ->orderBy('e.nom_eleve')->orderBy('e.prenom_eleve')
            ->get(array_merge(['e.id_eleve', 'e.id_classe', 'e.nom_eleve', 'e.prenom_eleve', 'e.genre_eleve', 'e.matricule', 'e.date_naissance'],
                $etp ? ['x.reoriente', 'x.etablissement_origine', 'x.cap_origine', 'x.def_numero_place', 'x.exclusion_motif', 'x.exclusion_annee'] : []));
        $this->enseignants = Enseignant::withoutGlobalScopes()->where('id_ecole', $ecole->idEcole)->where(fn ($q) => $q->where('is_deleted', 0)->orWhereNull('is_deleted'))
            ->orderBy('nom_prenom_enseignant')->get()
            ->each(fn ($e) => $e->setAttribute('carriere', CarriereEnseignant::lire($e->id_enseignant)));
    }

    public static function fille(?string $genre): bool
    {
        return mb_strtoupper(mb_substr(trim((string) $genre), 0, 1)) === 'F';
    }

    /** Permanent (fonctionnaire), contractuel ou vacataire. */
    public static function categorieStatut(Enseignant $e): string
    {
        $statut = $e->carriere->statut_agent ?? null;

        return match (true) {
            $statut === 'vacataire', !$statut && $e->type_contrat_enseignant === 'VCT' => 'vacataires',
            in_array($statut, ['contractuel', 'contractuel_collectivites', 'conventionnaire'], true), !$statut && in_array($e->type_contrat_enseignant, ['CDI', 'CDD'], true) => 'contractuels',
            default => 'permanents',
        };
    }

    /* ---------------- Classeur ---------------- */

    public function classeur(): Spreadsheet
    {
        $classeur = new Spreadsheet;
        $classeur->getProperties()->setTitle(self::TYPES[$this->type].' '.$this->annee->annee)->setCreator('KalanNet');
        $this->f = $classeur->getActiveSheet()->setTitle('Effectifs');
        $this->entete();
        $this->effectifsParFiliere();
        $this->etablissements();
        foreach (['CAP' => 2, 'BT' => 4] as $cycle => $niveaux) {
            $this->parNiveau($cycle, $niveaux, 'Effectifs des élèves', fn ($e) => true);
            $this->parNiveau($cycle, $niveaux, 'Effectifs des promus', fn ($e, $c) => $c->rapport_niveau > 1);
            $this->parNiveau($cycle, $niveaux, 'Effectifs des redoublants', fn ($e) => false,
                'La formation modulaire ne fait pas redoubler : un apprenant garde ses modules validés et reprend seulement les autres.');
        }

        $this->feuille($classeur, 'Professeurs');
        $this->professeursParStatut();
        $this->ficheProfesseurs();
        $this->parDiscipline();
        $this->besoins();

        $this->feuille($classeur, 'Décision de maintien');
        $this->decisionMaintien();

        $this->feuille($classeur, 'Annexes');
        $this->annexes();
        $classeur->setActiveSheetIndex(0);

        return $classeur;
    }

    private function feuille(Spreadsheet $c, string $titre): void
    {
        $this->f = $c->createSheet()->setTitle($titre);
        $this->ligne = 1;
        $this->entete();
    }

    private function entete(): void
    {
        $academie = \App\Support\NomAcademie::sansPrefixe($this->ecole->academieRef?->nom_academie ?? $this->ecole->academie ?? '');
        foreach (array_filter([
            mb_strtoupper(self::TYPES[$this->type]).' – ANNÉE SCOLAIRE '.$this->annee->annee,
            mb_strtoupper((string) ($this->ecole->nomProfessionnel ?: $this->ecole->nomEcole)),
            $academie !== '' ? "Académie d'enseignement de ".$academie : null,
        ]) as $i => $texte) {
            $this->f->setCellValue('A'.$this->ligne, $texte);
            $this->f->getStyle('A'.$this->ligne)->getFont()->setBold($i === 0)->setSize($i === 0 ? 13 : 11);
            $this->ligne++;
        }
        $this->ligne++;
    }

    /** Titre, en-têtes (une ou deux lignes), lignes ; bordures. */
    private function tableau(string $titre, array $entetes, iterable $lignes, ?string $note = null): void
    {
        $this->f->setCellValue('A'.$this->ligne, $titre);
        $this->f->getStyle('A'.$this->ligne)->getFont()->setBold(true);
        $this->ligne++;
        $debut = $this->ligne;
        $largeur = 1;
        foreach ($entetes as $rang) {
            $col = 1;
            foreach ($rang as $cellule) {
                [$texte, $etendue] = is_array($cellule) ? $cellule : [$cellule, 1];
                $coord = Coordinate::stringFromColumnIndex($col).$this->ligne;
                $this->f->setCellValue($coord, $texte);
                if ($etendue > 1) {
                    $this->f->mergeCells($coord.':'.Coordinate::stringFromColumnIndex($col + $etendue - 1).$this->ligne);
                }
                $col += $etendue;
            }
            $largeur = max($largeur, $col - 1);
            $this->ligne++;
        }
        $fin = Coordinate::stringFromColumnIndex($largeur);
        $style = $this->f->getStyle("A{$debut}:{$fin}".($this->ligne - 1));
        $style->getFont()->setBold(true);
        $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E7ECF3');
        $style->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
        foreach ($lignes as $valeurs) {
            $this->f->fromArray(array_values($valeurs), null, 'A'.$this->ligne, true);
            $this->ligne++;
        }
        $this->f->getStyle("A{$debut}:{$fin}".($this->ligne - 1))->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        if ($note) {
            $this->f->setCellValue('A'.$this->ligne, $note);
            $this->f->getStyle('A'.$this->ligne)->getFont()->setItalic(true)->setSize(9);
            $this->ligne++;
        }
        $this->ligne++;
    }

    private function elevesDe(Classe $c): Collection
    {
        return $this->eleves->where('id_classe', $c->id_classe);
    }

    private function gft(Collection $eleves): array
    {
        $f = $eleves->filter(fn ($e) => self::fille($e->genre_eleve))->count();

        return [$eleves->count() - $f, $f, $eleves->count()];
    }

    private function effectifsParFiliere(): void
    {
        $lignes = [];
        $total = [0, 0, 0, 0, 0];
        foreach ($this->cohortes as $c) {
            $e = $this->elevesDe($c);
            [$g, $f, $t] = $this->gft($e);
            $exclus = $e->filter(fn ($x) => !empty($x->exclusion_motif))->count();
            $maintenus = $t - $exclus;
            $lignes[] = [$c->rapport_filiere, $c->rapport_cycle_code, $c->promotion, $c->rapport_niveau.'e année', $c->groupe, $g, $f, $t, $maintenus, $exclus];
            foreach ([$g, $f, $t, $maintenus, $exclus] as $i => $v) {
                $total[$i] += $v;
            }
        }
        $lignes[] = ['TOTAL', '', '', '', '', ...$total];
        $this->tableau('Tableau : effectifs par filière et par promotion', [['Filière', 'Cycle', 'Promotion', 'Niveau', 'Groupe', 'G', 'F', 'T', 'Maintenus', 'Exclus']], $lignes);
    }

    private function etablissements(): void
    {
        $prive = ($this->ecole->statut ?? 'public') === 'prive';
        $eleves = $this->eleves->count();
        $cap = $this->cohortes->where('rapport_cycle', 'CAP')->sum(fn ($c) => $this->elevesDe($c)->count());
        $ligne = [(string) ($this->ecole->nomProfessionnel ?: $this->ecole->nomEcole), '', $this->cohortes->count(), $eleves, $this->enseignants->count(), $cap, $eleves - $cap];
        $vide = ['', 0, 0, 0, 0, 0, 0];
        $this->tableau('Tableau : établissements, salles de classe, groupes pédagogiques, élèves et professeurs (CAP et BT)',
            [['Statut', 'École', 'Salles utilisées', 'Groupes pédagogiques', 'Élèves', 'Professeurs', ['Élèves', 2]], ['', '', '', '', '', '', 'CAP', 'BT']],
            [['Public', ...($prive ? $vide : $ligne)], ['Privé', ...($prive ? $ligne : $vide)]],
            'Salles utilisées : à compléter par l\'établissement.');
    }

    /** Élèves par niveau et secteur (G/F), statut public ou privé. */
    private function parNiveau(string $cycle, int $niveaux, string $titre, \Closure $retenir, ?string $note = null): void
    {
        $colonnes = [];
        foreach (['tertiaire' => 'Tertiaire', 'industrie' => 'Industrie'] as $secteur => $libelle) {
            for ($n = 1; $n <= $niveaux; $n++) {
                $colonnes[] = [$secteur, $n, ($n === 1 ? '1re' : $n.'e').' année '.$libelle];
            }
        }
        $valeurs = [];
        $totalG = $totalF = 0;
        foreach ($colonnes as [$secteur, $n]) {
            $e = $this->cohortes->filter(fn ($c) => $c->rapport_cycle === $cycle && $c->rapport_secteur === $secteur && $c->rapport_niveau === $n)
                ->flatMap(fn ($c) => $this->elevesDe($c)->filter(fn ($x) => $retenir($x, $c)));
            [$g, $f] = $this->gft($e);
            array_push($valeurs, $g, $f);
            $totalG += $g;
            $totalF += $f;
        }
        $ligne = [...$valeurs, $totalG, $totalF, $totalG + $totalF];
        $zero = array_fill(0, count($ligne), 0);
        $prive = ($this->ecole->statut ?? 'public') === 'prive';
        $this->tableau("Tableau : {$titre} par niveau d'étude, par sexe et par statut d'école ({$cycle})", [
            ['Statut', ...array_map(fn ($c) => [$c[2], 2], $colonnes), ['Total élèves', 3]],
            ['', ...array_merge(...array_fill(0, count($colonnes), ['G', 'F'])), 'G', 'F', 'T'],
        ], [['Public', ...($prive ? $zero : $ligne)], ['Privé', ...($prive ? $ligne : $zero)], ['Total', ...$ligne]], $note);
    }

    private function professeursParStatut(): void
    {
        $lignes = [];
        foreach (['permanents' => 'Permanents (fonctionnaires)', 'contractuels' => 'Contractuels', 'vacataires' => 'Vacataires'] as $cle => $libelle) {
            $e = $this->enseignants->filter(fn ($x) => self::categorieStatut($x) === $cle);
            $f = $e->filter(fn ($x) => self::fille($x->genre_enseignant))->count();
            $lignes[] = [$libelle, $e->count() - $f, $f, $e->count()];
        }
        $lignes[] = ['Total', array_sum(array_column($lignes, 1)), array_sum(array_column($lignes, 2)), array_sum(array_column($lignes, 3))];
        $this->tableau('Tableau : répartition des professeurs par sexe et statut', [['Statut', 'H', 'F', 'T']], $lignes);
    }

    private function ficheProfesseurs(): void
    {
        $statuts = ['fonctionnaire_etat' => 'F. État', 'fonctionnaire_collectivites' => 'F. C.', 'contractuel' => 'Cont. État', 'contractuel_collectivites' => 'Cont. C.', 'conventionnaire' => 'Conv.', 'vacataire' => 'Vac.'];
        $this->tableau('Tableau : fiche de renseignements actualisés des professeurs',
            [['N°', 'Prénom et nom', 'N° Mle', 'Sexe', 'Statut', 'Corps', 'Diplôme', 'Niveau', 'Catégorie', 'Classe', 'Échelon', 'Grade', 'Spécialité', 'Volume normal (h/sem.)', 'Prise de service']],
            $this->enseignants->values()->map(fn ($e, $i) => [
                $i + 1, $e->nom_prenom_enseignant, $e->matricule, self::fille($e->genre_enseignant) ? 'F' : 'M',
                $statuts[$e->carriere->statut_agent ?? ''] ?? HeuresSupplementaires::statut($e->carriere, $e),
                $e->carriere->corps ?? '', $e->diplome_enseignant, $e->carriere->niveau_etude ?? '', $e->carriere->categorie ?? '',
                $e->carriere->classe ?? '', $e->carriere->echelon ?? '', $e->carriere->grade ?? '', $e->specialite,
                CarriereEnseignant::volumeNormal($e->carriere, $e), $e->carriere->date_prise_service ?? '',
            ]));
    }

    private function parDiscipline(): void
    {
        $lignes = [];
        $total = array_fill(0, 12, 0);
        foreach ($this->enseignants->groupBy(fn ($e) => trim((string) $e->specialite) ?: 'Non renseignée')->sortKeys() as $discipline => $groupe) {
            $valeurs = [];
            foreach (['permanents', 'contractuels', 'vacataires'] as $cle) {
                $e = $groupe->filter(fn ($x) => self::categorieStatut($x) === $cle);
                $f = $e->filter(fn ($x) => self::fille($x->genre_enseignant))->count();
                array_push($valeurs, $e->count() - $f, $f, $e->count());
            }
            $f = $groupe->filter(fn ($x) => self::fille($x->genre_enseignant))->count();
            array_push($valeurs, $groupe->count() - $f, $f, $groupe->count());
            foreach ($valeurs as $i => $v) {
                $total[$i] += $v;
            }
            $lignes[] = [$discipline, ...$valeurs];
        }
        $lignes[] = ['TOTAL', ...$total];
        $this->tableau('Tableau : effectif du personnel enseignant par discipline, statut et genre', [
            ['Disciplines', ['Permanents', 3], ['Contractuels', 3], ['Vacataires', 3], ['Total', 3]],
            ['', 'H', 'F', 'T', 'H', 'F', 'T', 'H', 'F', 'T', 'H', 'F', 'T'],
        ], $lignes, 'Disciplines : spécialité de chaque enseignant (fiche enseignant).');
    }

    private function besoins(): void
    {
        $this->tableau('Tableau : besoins en personnel enseignant', [['Disciplines', 'Professeurs en place', 'Départs probables', 'Besoins nouveaux']],
            $this->enseignants->groupBy(fn ($e) => trim((string) $e->specialite) ?: 'Non renseignée')->sortKeys()
                ->map(fn ($g, $d) => [$d, $g->count(), '', ''])->values(),
            'Départs probables et besoins nouveaux : à compléter par l\'établissement.');
    }

    private function decisionMaintien(): void
    {
        foreach ($this->cohortes as $c) {
            $e = $this->elevesDe($c);
            if ($e->isEmpty()) {
                continue;
            }
            $d = (new DocumentsModulaires($c))->dettes();
            $parEleve = $d['sans']->concat($d['avec'])->keyBy(fn ($l) => (int) $l['apprenant']->id_eleve);
            $this->tableau("Décision de maintien – {$c->nom_classe} ({$c->rapport_filiere}, promotion {$c->promotion})",
                [['N°', 'Matricule', 'Nom', 'Prénom', 'Sexe', 'Modules évalués', 'Modules réussis', 'Observation']],
                $e->values()->map(function ($x, $i) use ($parEleve, $d) {
                    $l = $parEleve[(int) $x->id_eleve] ?? null;

                    return [$i + 1, $x->matricule, mb_strtoupper((string) $x->nom_eleve), $x->prenom_eleve, self::fille($x->genre_eleve) ? 'F' : 'M',
                        $d['evalues'], $l['valides'] ?? 0,
                        !$l ? '' : ($l['a_reprendre'] === [] ? 'VALIDÉ' : 'ENDETTÉ (modules '.implode(', ', $l['a_reprendre']).')')];
                }));
        }
    }

    private function annexes(): void
    {
        $age = fn ($x) => $x->date_naissance && strtotime((string) $x->date_naissance) ? \Illuminate\Support\Carbon::parse($x->date_naissance)->age : '';
        $cohorte = $this->cohortes->keyBy('id_classe');
        $ligne = fn ($x, $i) => [$i + 1, $x->def_numero_place ?? '', mb_strtoupper((string) $x->nom_eleve).' '.$x->prenom_eleve, self::fille($x->genre_eleve) ? 'F' : 'M',
            $age($x), $x->etablissement_origine ?? '', $x->cap_origine ?? '', $cohorte[$x->id_classe]->rapport_filiere ?? '', $cohorte[$x->id_classe]->rapport_cycle_code ?? '', $x->matricule];
        $entetes = [['N°', 'N° de place', 'Prénom et nom', 'Sexe', 'Âge', 'École d\'origine', 'CAP d\'origine', 'Filière', 'Cycle', 'Matricule']];
        $this->tableau('Annexe 1 : liste des élèves orientés présents (1re année)',
            $entetes, $this->eleves->filter(fn ($x) => ($cohorte[$x->id_classe]->rapport_niveau ?? 0) === 1 && empty($x->reoriente))->values()->map($ligne));
        $this->tableau('Annexe 2 : liste des élèves réorientés ou transférés',
            $entetes, $this->eleves->filter(fn ($x) => !empty($x->reoriente))->values()->map($ligne));
        $this->tableau('Annexe 3 : liste des élèves orientés physiquement absents', $entetes, [],
            'À compléter par l\'établissement : les élèves orientés qui ne se sont pas présentés ne sont pas inscrits.');
    }
    /* ---------------- Rapport succinct (modèle de l'académie, enseignement technique et professionnel) ---------------- */

    /** Colonne du modèle pour un enseignant : statut de sa carrière, sinon déduit du type de contrat. */
    public static function statutSuccinct(Enseignant $e): string
    {
        $statut = $e->carriere->statut_agent ?? null;

        return match (true) {
            $statut !== null && isset(self::STATUTS_SUCCINCT[$statut]) => $statut,
            $statut === 'conventionnaire' => 'contractuel',
            $statut === null && $e->type_contrat_enseignant === 'VCT' => 'vacataire',
            $statut === null && in_array($e->type_contrat_enseignant, ['CDI', 'CDD'], true) => 'contractuel',
            default => 'fonctionnaire_etat',
        };
    }

    /**
     * Les trois tableaux du modèle : personnel enseignant par statut et par sexe, CAP (1re et 2e année) et BT (1re à
     * 4e année) par filière, effectifs et redoublants. Les totaux restent des formules : l'établissement peut corriger
     * un chiffre, les totaux suivent. La formation modulaire ne fait pas redoubler : redoublants à 0.
     */
    public function succinct(): Spreadsheet
    {
        $classeur = new Spreadsheet;
        $classeur->getProperties()->setTitle('Rapport succinct ETP '.$this->annee->annee)->setCreator('KalanNet');
        $nom = mb_strtoupper((string) ($this->ecole->nomProfessionnel ?: $this->ecole->nomEcole));

        // Tableau 1 : personnel enseignant.
        $f = $classeur->getActiveSheet()->setTitle('Tab ESP PUBLIC');
        $f->setCellValue('A2', 'Répartition du personnel enseignant par statut et par sexe — '.$this->annee->annee);
        $f->mergeCells('A2:J2');
        $f->setCellValue('A4', 'ETABLIS.');
        $f->mergeCells('A4:A5');
        $col = 2;
        foreach ([...self::STATUTS_SUCCINCT, 'total' => 'TOTAL'] as $cle => $libelle) {
            $this->groupe($f, $col, 4, $libelle, ['H', 'F', 'T']);
            $col += 3;
        }
        $f->setCellValue('A6', $nom);
        $col = 2;
        foreach (array_keys(self::STATUTS_SUCCINCT) as $cle) {
            $e = $this->enseignants->filter(fn ($x) => self::statutSuccinct($x) === $cle);
            $femmes = $e->filter(fn ($x) => self::fille($x->genre_enseignant))->count();
            [$h, $fe, $t] = array_map(fn ($c) => Coordinate::stringFromColumnIndex($c).'6', [$col, $col + 1, $col + 2]);
            $f->setCellValue($h, $e->count() - $femmes);
            $f->setCellValue($fe, $femmes);
            $this->formule($f, $t, "={$h}+{$fe}");
            $col += 3;
        }
        foreach ([0, 1, 2] as $k) {
            $cellules = array_map(fn ($i) => Coordinate::stringFromColumnIndex(2 + 3 * $i + $k).'6', range(0, count(self::STATUTS_SUCCINCT) - 1));
            $this->formule($f, Coordinate::stringFromColumnIndex($col + $k).'6', '='.implode('+', $cellules));
        }
        $this->cadre($f, 'A4:'.Coordinate::stringFromColumnIndex($col + 2).'6', 'A4:'.Coordinate::stringFromColumnIndex($col + 2).'5');
        $f->getColumnDimension('A')->setWidth(28);

        $this->niveauxSuccinct($classeur->createSheet(), 'CAP-Tab 2 ESP', 'II-CAP ESP', 'CAP', 2, $nom, 3);
        $this->niveauxSuccinct($classeur->createSheet(), 'BT-Tab 3 ESP', 'I-BT ESP', 'BT', 4, $nom, 4);
        $classeur->setActiveSheetIndex(0);

        return $classeur;
    }

    /** Tableau CAP ou BT : une ligne par filière, effectif total et redoublants (G, F, T) par année, puis le total. */
    private function niveauxSuccinct(Worksheet $f, string $onglet, string $titre, string $cycle, int $annees, string $nom, int $haut): void
    {
        $f->setTitle($onglet);
        $f->setCellValue('A'.($haut - 2), $titre);
        $f->getStyle('A'.($haut - 2))->getFont()->setBold(true);
        $f->setCellValue("A{$haut}", 'ETABLIS.');
        $f->setCellValue("B{$haut}", 'FILIERES');
        $f->mergeCells("A{$haut}:A".($haut + 2));
        $f->mergeCells("B{$haut}:B".($haut + 2));
        $col = 3;
        foreach ([...array_map(fn ($n) => $n === 1 ? '1ereA' : $n.'emeA', range(1, $annees)), 'TOTAL'] as $libelle) {
            $f->setCellValue(Coordinate::stringFromColumnIndex($col).$haut, $libelle);
            $f->mergeCells(Coordinate::stringFromColumnIndex($col).$haut.':'.Coordinate::stringFromColumnIndex($col + 5).$haut);
            $this->groupe($f, $col, $haut + 1, 'eff total', ['G', 'F', 'T']);
            $this->groupe($f, $col + 3, $haut + 1, 'redoubts', ['G', 'F', 'T']);
            $col += 6;
        }
        $derniere = $col - 1;

        // Filières ouvertes cette année (au moins un apprenant), dans l'ordre alphabétique.
        $filieres = $this->cohortes->where('rapport_cycle', $cycle)->filter(fn ($c) => $c->rapport_niveau <= $annees && $this->elevesDe($c)->isNotEmpty())
            ->groupBy('rapport_filiere')->sortBy(fn ($g, $nom) => \Illuminate\Support\Str::ascii(mb_strtolower((string) $nom)));
        $l = $haut + 3;
        $premiere = $l;
        foreach ($filieres as $filiere => $groupe) {
            $f->setCellValue("B{$l}", $filiere ?: 'Filière non renseignée');
            for ($n = 1; $n <= $annees; $n++) {
                $e = $groupe->where('rapport_niveau', $n)->flatMap(fn ($c) => $this->elevesDe($c));
                [$g, $fi] = $this->gft($e);
                $c0 = 3 + 6 * ($n - 1);
                $f->setCellValue(Coordinate::stringFromColumnIndex($c0).$l, $g);
                $f->setCellValue(Coordinate::stringFromColumnIndex($c0 + 1).$l, $fi);
                $f->setCellValue(Coordinate::stringFromColumnIndex($c0 + 3).$l, 0);
                $f->setCellValue(Coordinate::stringFromColumnIndex($c0 + 4).$l, 0);
                foreach ([0, 3] as $d) {
                    $a = Coordinate::stringFromColumnIndex($c0 + $d).$l;
                    $b = Coordinate::stringFromColumnIndex($c0 + $d + 1).$l;
                    $this->formule($f, Coordinate::stringFromColumnIndex($c0 + $d + 2).$l, "={$a}+{$b}");
                }
            }
            // Total de la ligne : somme des années, colonne par colonne.
            for ($k = 0; $k < 6; $k++) {
                $cellules = array_map(fn ($n) => Coordinate::stringFromColumnIndex(3 + 6 * ($n - 1) + $k).$l, range(1, $annees));
                $this->formule($f, Coordinate::stringFromColumnIndex(3 + 6 * $annees + $k).$l, '='.implode('+', $cellules));
            }
            $l++;
        }
        if ($l === $premiere) {
            $f->setCellValue("B{$l}", 'Aucune classe '.$cycle);
            $l++;
        }
        $f->setCellValue("B{$l}", 'Total');
        for ($c = 3; $c <= $derniere; $c++) {
            $lettre = Coordinate::stringFromColumnIndex($c);
            $this->formule($f, $lettre.$l, "=SUM({$lettre}{$premiere}:{$lettre}".($l - 1).')');
        }
        $f->setCellValue("A{$premiere}", $nom);
        $f->mergeCells("A{$premiere}:A{$l}");
        $f->getStyle("A{$premiere}")->getAlignment()->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
        $f->getStyle("B{$l}:".Coordinate::stringFromColumnIndex($derniere).$l)->getFont()->setBold(true);
        $this->cadre($f, "A{$haut}:".Coordinate::stringFromColumnIndex($derniere).$l, "A{$haut}:".Coordinate::stringFromColumnIndex($derniere).($haut + 2));
        $f->getColumnDimension('A')->setWidth(22);
        $f->getColumnDimension('B')->setWidth(34);
    }

    /** Libellé fusionné sur plusieurs colonnes, avec ses sous-colonnes sur la ligne suivante. */
    private function groupe(Worksheet $f, int $col, int $ligne, string $libelle, array $sous): void
    {
        $f->setCellValue(Coordinate::stringFromColumnIndex($col).$ligne, $libelle);
        $f->mergeCells(Coordinate::stringFromColumnIndex($col).$ligne.':'.Coordinate::stringFromColumnIndex($col + count($sous) - 1).$ligne);
        foreach ($sous as $i => $s) {
            $f->setCellValue(Coordinate::stringFromColumnIndex($col + $i).($ligne + 1), $s);
        }
    }

    /** Formule écrite telle quelle (le classeur l'écrit sinon comme du texte, voir TexteSansFormule). */
    private function formule(Worksheet $f, string $cellule, string $formule): void
    {
        $f->setCellValueExplicit($cellule, $formule, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_FORMULA);
    }

    private function cadre(Worksheet $f, string $plage, string $entete): void
    {
        $f->getStyle($plage)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);
        $f->getStyle($plage)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $style = $f->getStyle($entete);
        $style->getFont()->setBold(true);
        $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('E7ECF3');
        $style->getAlignment()->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);
    }
}
