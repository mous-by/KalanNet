<?php

namespace App\Services\Modulaire;

use App\Http\Controllers\FormationModulaireController;
use App\Models\Classe;
use App\Support\DateNaissance;
use App\Support\Modulaire\CarriereEnseignant;
use App\Support\Modulaire\Referentiels;
use App\Support\Modulaire\Rubriques;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Reprise de l'historique d'une école en formation modulaire (IFP de Ségou) à partir d'un fichier JSON
 * lignes : une ligne par enregistrement, la clé « t » donnant la table d'origine.
 *
 * Tout est créé dans l'école cible uniquement (référentiel, années propres à l'école, cohortes, apprenants
 * et fiches ETP, anciens, formateurs et carrière, sessions et notes) ; rien n'est modifié ni supprimé
 * ailleurs. L'école doit être vide : une reprise ne se fait qu'une fois. Les données personnelles ne sont
 * jamais affichées : le bilan ne donne que des effectifs, le détail des anomalies va dans un fichier privé.
 */
class ImportHistoriqueModulaire
{
    private const ELEVES = 'IFP';
    private const ANCIENS = "ANCIENS ELEVES DE L'IFP";
    private const ENSEIGNANTS = '+ENSEIGNANT';
    private const MODULES = '+MODULE/TITRE/FILIERE';
    private const FILIERES_CYCLES = '+FILIERE/CYCLE';
    private const CORRECTIONS = '+ENREGISTREMENT DES MODULES CORRIGES';
    private const NOTES = '+NOTES MODULES PARTICULIAIRES';

    /** Codes de filière de l'historique => codes du référentiel. */
    private const CODES_FILIERE = ['TFL' => 'TFLM'];

    /** Filière d'attente des apprenants dont la filière n'est pas renseignée. */
    private const FILIERE_A_PRECISER = ['code' => 'NR', 'nom' => 'Filière à préciser'];

    private const CYCLES = [
        'BT' => ['nom' => 'Brevet de technicien', 'duree_annees' => 4, 'duree_max_annees' => 6, 'palier_code' => 'CAP', 'palier_annee' => 2],
        'CAP' => ['nom' => "Certificat d'aptitude professionnelle", 'duree_annees' => 2, 'duree_max_annees' => 4, 'palier_code' => null, 'palier_annee' => null],
    ];

    private const RUBRIQUES = ['PARTICULIAIRE' => Rubriques::PARTICULIERE, 'GENERALE' => Rubriques::GENERALE, 'DISCIPLINAIRE' => Rubriques::DISCIPLINAIRE];

    private const STATUTS = [
        'FONCTIONNAIRE DES COLLECTIVITES' => 'fonctionnaire_collectivites', 'FONCTIONNAIRE COLLECTIVITES' => 'fonctionnaire_collectivites',
        'FONCT DES COLLECTIVITES' => 'fonctionnaire_collectivites', "FONCTIONNAIRE DE L'ETAT" => 'fonctionnaire_etat',
        'CONTRACTUEL COLLECTIVITES' => 'contractuel_collectivites', 'CONTRACTUEL DES COLLECTIVITES' => 'contractuel_collectivites', 'CONTRACTUEL' => 'contractuel', 'CONVENTIONNAIRE' => 'conventionnaire', 'VACATAIRE' => 'vacataire',
    ];

    private const PAYS = ['MALI' => 'Mali', 'RCI' => "Côte d'Ivoire"];

    /** @var array<string, array<int, array>> */
    private array $tables = [];

    private int $idEcole;
    private ?int $idAdmin;
    private int $anneeCourante;
    private ?int $depuis;
    private array $ecartes = [];   // matricules des promotions non reprises

    private array $bilan = [];
    private array $anomalies = [];

    private array $cycles = [];      // code => id
    private array $filieres = [];    // code => id
    private array $modules = [];     // "filière|numéro" => id
    private array $titres = [];      // "filière|titre normalisé" => id
    private array $annees = [];      // année de début => id
    private array $cohortes = [];    // "cycle|filière|promotion|groupe" => id
    private array $eleves = [];      // matricule normalisé => [id, id_classe]
    private array $formateurs = [];  // matricule normalisé => id

    /** $depuis : première promotion reprise (null = toutes) ; les apprenants sans promotion ne sont alors pas repris. */
    public function __construct(string $fichier, int $idEcole, ?int $depuis = null)
    {
        $this->idEcole = $idEcole;
        $this->depuis = $depuis;
        $flux = fopen($fichier, 'r');
        if (!$flux) {
            throw new \RuntimeException('Fichier illisible.');
        }
        while (($ligne = fgets($flux)) !== false) {
            $r = json_decode($ligne, true);
            if (is_array($r) && isset($r['t'])) {
                $this->tables[$r['t']][] = $r;
            }
        }
        fclose($flux);
        foreach ([self::ELEVES, self::MODULES, self::NOTES] as $requise) {
            if (empty($this->tables[$requise])) {
                throw new \RuntimeException("Table « {$requise} » absente du fichier.");
            }
        }
    }

    /** Ce que contient le fichier : table => nombre de lignes. */
    public function contenu(): array
    {
        return array_map('count', $this->tables);
    }

    /** @return array{bilan: array, anomalies: array} */
    public function importer(): array
    {
        $this->idAdmin = DB::table('utilisateurs')->where('idEcole', $this->idEcole)->where('droit', 'Admin')->orderBy('idUtilisateur')->value('idUtilisateur');
        $this->anneeCourante = (int) substr((string) (\App\Models\AnneeScolaire::enCours($this->idEcole)?->annee ?? now()->year), 0, 4);

        $this->referentiel();
        $this->formateurs();
        $this->apprenants();
        $this->notes();

        return ['bilan' => $this->bilan, 'anomalies' => $this->anomalies];
    }

    /* ------------------------------------------------------------------ Référentiel */

    private function referentiel(): void
    {
        foreach (self::CYCLES as $code => $cycle) {
            $id = DB::table('cycles_formation')->where('id_ecole', $this->idEcole)->where('code', $code)->value('id_cycle');
            $this->cycles[$code] = $id ?: DB::table('cycles_formation')->insertGetId($cycle + ['id_ecole' => $this->idEcole, 'code' => $code, 'actif' => 1, 'created_at' => now(), 'updated_at' => now()]);
            $this->compter('cycles', $id ? 0 : 1);
        }

        $reference = collect(Referentiels::lire('ifp_segou')['filieres'])->keyBy('code');
        $cycleDe = [];
        foreach ($this->tables[self::FILIERES_CYCLES] ?? [] as $r) {
            $cycleDe[$this->codeFiliere($r['FILIERE'])] = $this->codeCycle($r['CYCLE']);
        }
        $codes = collect($this->tables[self::MODULES])->map(fn ($r) => $this->codeFiliere($r['FILIERE']))->filter()->unique();
        foreach ($codes as $code) {
            $ref = $reference->get($code);
            $this->filiere($code, $ref['nom'] ?? $code, $this->cycles[$cycleDe[$code] ?? 'BT'] ?? null, $ref['secteur'] ?? null);
        }

        // Modules de la table de référence de l'école, puis ceux qui n'apparaissent que dans les notes (archivés).
        foreach ($this->tables[self::MODULES] as $r) {
            $this->module($this->codeFiliere($r['FILIERE']), (int) $r['N°MODULE'], (string) $r['TITRE'], $r['COMPETENCE'] ?? null, $r['SEUIL'] ?? 60, true);
        }
        $titres = [];
        foreach ($this->tables[self::NOTES] as $r) {
            $code = $this->codeFiliere($r['FILIERE']);
            if ($code && $r['N°MODULE'] !== null && $this->aUneNote($r) && !isset($this->modules["{$code}|{$r['N°MODULE']}"])) {
                $titres["{$code}|{$r['N°MODULE']}"][trim((string) $r['TITRE'])] = ($titres["{$code}|{$r['N°MODULE']}"][trim((string) $r['TITRE'])] ?? 0) + 1;
            }
        }
        foreach ($titres as $cle => $variantes) {
            [$code, $numero] = explode('|', $cle);
            arsort($variantes);
            $this->module($code, (int) $numero, (string) array_key_first($variantes), null, 60, false);
            $this->compter('modules archivés (seulement dans les notes)');
        }
    }

    private function filiere(string $code, string $nom, ?int $idCycle, ?string $secteur): int
    {
        if (isset($this->filieres[$code])) {
            return $this->filieres[$code];
        }
        $id = DB::table('filieres')->where('id_ecole', $this->idEcole)->where('code', $code)->value('id_filiere');
        if (!$id) {
            $id = DB::table('filieres')->insertGetId(['id_ecole' => $this->idEcole, 'code' => $code, 'nom_filiere' => mb_substr($nom, 0, 100),
                'id_cycle' => $idCycle, 'secteur' => $secteur, 'actif' => 1, 'created_at' => now(), 'updated_at' => now()]);
            $this->compter('filières');
        }

        return $this->filieres[$code] = (int) $id;
    }

    private function module(string $code, int $numero, string $titre, ?string $competence, mixed $seuil, bool $actif): void
    {
        $cle = "{$code}|{$numero}";
        if (isset($this->modules[$cle]) || !isset($this->filieres[$code])) {
            return;
        }
        $rubrique = self::RUBRIQUES[Str::upper(trim((string) $competence))] ?? Rubriques::PARTICULIERE;
        $id = DB::table('modules_formation')->where('id_filiere', $this->filieres[$code])->where('numero', $numero)->value('id_module')
            ?: DB::table('modules_formation')->insertGetId([
                'id_ecole' => $this->idEcole, 'id_filiere' => $this->filieres[$code], 'numero' => $numero,
                'intitule' => mb_substr($this->espaces($titre) ?: "Module {$numero}", 0, 255), 'rubrique' => $rubrique,
                'enseignement_general' => (int) Rubriques::estDisciplinaire($rubrique), 'seuil' => is_numeric($seuil) ? (float) $seuil : 60,
                'actif' => (int) $actif, 'created_at' => now(), 'updated_at' => now(),
            ]);
        $this->modules[$cle] = (int) $id;
        $this->titres["{$code}|".$this->cleTitre($titre)] ??= (int) $id;
        $this->compter('modules');
    }

    /* ------------------------------------------------------------------ Formateurs */

    private function formateurs(): void
    {
        $vus = [];
        foreach ($this->tables[self::ENSEIGNANTS] ?? [] as $i => $r) {
            $matricule = $this->espaces($r['N° MATRICULE'] ?? '') ?: 'SANS-MLE-'.($i + 1);
            $cle = $this->cle($matricule);
            if (isset($vus[$cle])) {
                $this->compter('formateurs en double ignorés');

                continue;
            }
            $vus[$cle] = true;
            $statut = self::STATUTS[$this->cleTexte($r['STATUT'] ?? '')] ?? null;
            $id = DB::table('enseignants')->insertGetId([
                'nom_prenom_enseignant' => mb_substr(trim($this->espaces($r['PRENOM'] ?? '').' '.$this->espaces($r['NOM'] ?? '')), 0, 200),
                'genre_enseignant' => ['M' => 'Masculin', 'F' => 'Feminin'][Str::upper(trim((string) ($r['SEXE'] ?? '')))] ?? null,
                'telephone_enseignant' => mb_substr($this->espaces($r['N° TEL'] ?? ''), 0, 100),
                'date_naissance_enseignant' => $this->dateNaissance($r['DATE DE NAISSANCE'] ?? null),
                'lieu_naissance_enseignant' => mb_substr($this->espaces($r['LIEU DE NAISSANCE'] ?? ''), 0, 100) ?: null,
                'diplome_enseignant' => mb_substr($this->espaces($r['DIPLÔME'] ?? ''), 0, 100) ?: null,
                'type_contrat_enseignant' => in_array($statut, ['fonctionnaire_etat', 'fonctionnaire_collectivites'], true) ? 'FONCTIONNAIRE' : (in_array($statut, ['contractuel', 'contractuel_collectivites'], true) ? 'CDI' : null),
                'matricule' => mb_substr($matricule, 0, 100),
                'specialite' => mb_substr($this->espaces($r['SPECIALITE'] ?? ''), 0, 255) ?: null,
                'pere_nom_prenom' => mb_substr(trim($this->espaces($r['PRENOM PERE'] ?? '').' '.$this->espaces($r['NOM PERE'] ?? '')), 0, 255) ?: null,
                'mere_nom_prenom' => mb_substr(trim($this->espaces($r['PRENOM MERE'] ?? '').' '.$this->espaces($r['NOM MERE'] ?? '')), 0, 255) ?: null,
                'id_ecole' => $this->idEcole, 'is_deleted' => 0, 'salaire_mois_mode' => 12,
            ]);
            $this->formateurs[$cle] = (int) $id;

            $grade = collect(array_keys(CarriereEnseignant::GRADES))->first(fn ($g) => $this->cleTexte($g) === $this->cleTexte($r['GRADE'] ?? ''));
            $categorie = Str::upper(str_replace(' ', '', (string) ($r['CATEGORIE'] ?? '')));
            $niveau = Str::upper(str_replace(' ', '', (string) ($r["NIVEAU D'ETUDE"] ?? '')));
            $pays = $this->espaces($r['PAYS DE NAISSANCE'] ?? '');
            $carriere = array_filter([
                'statut_agent' => $statut,
                'grade' => $grade,
                'categorie' => in_array($categorie, CarriereEnseignant::CATEGORIES, true) ? $categorie : null,
                'classe' => $this->entier($r['CLASSE'] ?? null, 1, 9),
                'echelon' => $this->entier($r['ECHELLON'] ?? null, 1, 20),
                'niveau_etude' => in_array($niveau, CarriereEnseignant::NIVEAUX, true) ? $niveau : null,
                'filiere' => mb_substr($this->espaces($r['FILIERE'] ?? ''), 0, 120) ?: null,
                'annee_recrutement' => $this->entier($r['ANNEE DE RECRUTEMENT'] ?? null, 1960, (int) date('Y')),
                'date_prise_service' => $this->dateIso($r['DATE DE PRISE DE SERVICE'] ?? null),
                'decision_recrutement' => mb_substr($this->espaces($r['N°DECISION RECRUT/INTEGRATION'] ?? ''), 0, 120) ?: null,
                'decision_grade' => mb_substr($this->espaces($r['N°DECISION GRADE'] ?? ''), 0, 120) ?: null,
                'decision_avancement' => mb_substr($this->espaces($r['N° DECISION DU DERNIER AVANCEMENT'] ?? ''), 0, 120) ?: null,
                'pays_naissance' => $pays === '' ? null : (self::PAYS[Str::upper($pays)] ?? mb_substr($pays, 0, 80)),
            ], fn ($v) => $v !== null);
            if ($r['GRADE'] ?? null) {
                $grade ?: $this->anomalie('grades non reconnus (laissés vides)', $matricule, (string) $r['GRADE']);
            }
            if ($carriere) {
                DB::table('enseignants_etp')->insert($carriere + ['id_enseignant' => $id, 'id_ecole' => $this->idEcole, 'created_at' => now(), 'updated_at' => now()]);
            }
            $this->compter('formateurs');
        }
    }

    /* ------------------------------------------------------------------ Apprenants */

    private function apprenants(): void
    {
        // Ce que la table des notes dit de chaque apprenant (filière, cycle, promotion), même sans note saisie.
        $parNotes = [];
        foreach ($this->tables[self::NOTES] as $r) {
            $p = &$parNotes[$this->cle($r['N°MATRICULE'] ?? '')];
            foreach (['FILIERE' => $this->codeFiliere($r['FILIERE']), 'CYCLE' => $this->codeCycle($r['CYCLE'], null), 'PROMOTION' => $r['PROMOTION']] as $k => $v) {
                if ($v !== null && $v !== '') {
                    $p[$k][$v] = ($p[$k][$v] ?? 0) + 1;
                }
            }
            unset($p);
        }
        $plusFrequent = function (?array $valeurs) {
            if (!$valeurs) {
                return null;
            }
            arsort($valeurs);

            return array_key_first($valeurs);
        };

        // Apprenants : table principale d'abord, puis les anciens qui n'y figurent pas.
        $fiches = [];
        foreach ([self::ELEVES => false, self::ANCIENS => true] as $table => $ancien) {
            foreach ($this->tables[$table] ?? [] as $r) {
                $cle = $this->cle($r['N°MATRICULE'] ?? '');
                if (isset($this->ecartes[$cle])) {
                    continue;
                }
                if ($cle === '' || isset($fiches[$cle])) {
                    if ($cle !== '' && $ancien) {
                        $fiches[$cle]['ancien'] = $r;
                    } else {
                        $this->compter('apprenants sans matricule ignorés', $cle === '' ? 1 : 0);
                    }

                    continue;
                }
                $notes = $parNotes[$cle] ?? [];
                $filiere = $this->codeFiliere($r['FILIERE'] ?? null) ?? $plusFrequent($notes['FILIERE'] ?? null);
                if (!$this->codeFiliere($r['FILIERE'] ?? null) && $filiere) {
                    $this->compter('filières retrouvées par les notes');
                }
                $promotion = $this->entier($r['PROMOTION'] ?? null, 1990, 2100) ?? $this->entier($plusFrequent($notes['PROMOTION'] ?? null), 1990, 2100);
                if ($this->depuis && (!$promotion || $promotion < $this->depuis)) {
                    $this->ecartes[$cle] = true;
                    $this->compter($promotion ? "apprenants des promotions avant {$this->depuis} (non repris)" : 'apprenants sans promotion (non repris)');

                    continue;
                }
                $cycle = $this->codeCycle($r['CYCLE'] ?? null, null) ?? $plusFrequent($notes['CYCLE'] ?? null);
                if (!$cycle) {
                    $cycle = 'BT';
                    $this->anomalie('cycle non renseigné (mis en BT)', $r['N°MATRICULE'], '');
                }
                if (!$filiere) {
                    $this->anomalie('filière non renseignée (filière « à préciser »)', $r['N°MATRICULE'], (string) $promotion);
                }
                if (!$promotion) {
                    $this->anomalie('promotion non renseignée', $r['N°MATRICULE'], (string) $filiere);
                }
                $fiches[$cle] = ['r' => $r, 'filiere' => $filiere ?? self::FILIERE_A_PRECISER['code'], 'cycle' => $cycle, 'promotion' => $promotion,
                    'groupe' => $this->entier($r['GROUPE'] ?? null, 1, 99), 'ancien' => $ancien ? $r : null];
            }
        }

        // Groupes : seulement quand une promotion d'une filière en compte plusieurs (« G1 », « G2 »…).
        $groupes = [];
        foreach ($fiches as $f) {
            if ($f['groupe']) {
                $groupes["{$f['cycle']}|{$f['filiere']}|{$f['promotion']}"][$f['groupe']] = true;
            }
        }

        $lignesEleves = [];
        foreach ($fiches as $cle => $f) {
            $plusieurs = count($groupes["{$f['cycle']}|{$f['filiere']}|{$f['promotion']}"] ?? []) > 1;
            $groupe = $plusieurs ? 'G'.($f['groupe'] ?: 1) : null;
            $idClasse = $this->cohorte($f['cycle'], $f['filiere'], $f['promotion'], $groupe);
            $duree = self::CYCLES[$f['cycle']]['duree_annees'];
            $debut = $f['promotion'] ? min($f['promotion'] + $duree - 1, $this->anneeCourante) : $this->anneeCourante;
            $lignesEleves[] = [$cle, $f, $idClasse, $this->annee($debut)];
        }

        foreach (array_chunk($lignesEleves, 500) as $lot) {
            DB::transaction(fn () => $this->inscrire($lot));
        }
    }

    private function inscrire(array $lot): void
    {
        foreach ($lot as [$cle, $f, $idClasse, $idAnnee]) {
            $r = $f['r'];
            $promotion = $f['promotion'];
            $dateInscription = ($promotion ?: $this->anneeCourante).'-10-01';
            $idEleve = DB::table('eleve')->insertGetId([
                'prenom_eleve' => mb_substr($this->espaces($r['PRENOM'] ?? ''), 0, 100),
                'nom_eleve' => mb_substr($this->espaces($r['NOM'] ?? ''), 0, 100),
                'matricule' => mb_substr($this->espaces($r['N°MATRICULE']), 0, 50),
                'genre_eleve' => ['M' => 'Masculin', 'F' => 'Féminin'][Str::upper(trim((string) ($r['SEXE'] ?? '')))] ?? 'Masculin',
                'date_naissance' => $this->naissanceEleve($r),
                'lieu_naiss' => mb_substr($this->espaces($r['LIEU DE NAISSANCE'] ?? ''), 0, 255),
                'adresse_eleve' => mb_substr($this->espaces($r['RESIDENCE DES PARENTS'] ?? '') ?: $this->espaces($r['QUARTIER TUTEUR'] ?? ''), 0, 50) ?: null,
                'annee_def' => $this->entier($r['ANNEE DEF'] ?? null, 1980, 2100),
                'id_classe' => $idClasse, 'id_annee' => $idAnnee, 'id_ecole' => $this->idEcole,
                'date_inscription' => $dateInscription, 'image' => 'assets/images/avatars/avatar-1.png',
                'cas_social' => 'normal', 'statut_paiement' => 'normal', 'etat_dossier' => 0,
            ]);
            $this->eleves[$cle] = [$idEleve, $idClasse];
            DB::table('ligne_inscription')->insert(['id_eleve' => $idEleve, 'id_classe' => $idClasse, 'id_annee' => $idAnnee, 'id_planification' => null, 'date_inscription' => $dateInscription]);

            $exclu = !empty($r['EXCLUS']);
            $etp = array_filter([
                'def_lieu' => mb_substr($this->espaces($r['LIEU DEF'] ?? ''), 0, 120) ?: null,
                'def_numero_place' => mb_substr($this->espaces($r['N°PLACE'] ?? ''), 0, 30) ?: null,
                'reoriente' => !empty($r['REORIENTE/TRANSFERT']) ? 1 : null,
                'etablissement_origine' => mb_substr($this->espaces($r['ETABLISSEMENT'] ?? ''), 0, 190) ?: null,
                'cap_origine' => mb_substr($this->espaces($r['CAP'] ?? ''), 0, 190) ?: null,
                'exclusion_motif' => $exclu ? (mb_substr($this->espaces($r['MOTIF'] ?? ''), 0, 255) ?: 'Exclusion') : null,
                'exclusion_annee' => $exclu ? $this->entier($r["ANNEE D'EXCLUSION"] ?? null, 1980, 2100) : null,
                'pere_prenom' => mb_substr($this->espaces($r['PRENOM PERE'] ?? ''), 0, 120) ?: null,
                'mere_nom_prenom' => mb_substr(trim($this->espaces($r['PRENOM MERE'] ?? '').' '.$this->espaces($r['NOM MERE'] ?? '')), 0, 190) ?: null,
            ], fn ($v) => $v !== null);
            if ($etp) {
                DB::table('eleves_etp')->insert($etp + ['reoriente' => 0, 'id_eleve' => $idEleve, 'id_ecole' => $this->idEcole, 'created_at' => now(), 'updated_at' => now()]);
            }
            $this->compter('apprenants');
            $this->compter('apprenants exclus', (int) $exclu);

            if ($a = $f['ancien']) {
                DB::table('anciens_apprenants')->insertOrIgnore([
                    'id_ecole' => $this->idEcole, 'id_eleve' => $idEleve, 'id_classe' => $idClasse,
                    'promotion' => $promotion,
                    'employeur' => mb_substr($this->espaces($a["STRUCTURE D'EMBAUCHE"] ?? '') ?: $this->espaces($a["LIEU D'EMBAUCHE"] ?? ''), 0, 190) ?: null,
                    'poste' => mb_substr($this->espaces($a["TACHE DE L'ANCIEN ELEVE"] ?? ''), 0, 190) ?: null,
                    'date_embauche' => $this->dateIso($a["DATE D'EMBAUCHE"] ?? null),
                    'telephone' => mb_substr($this->espaces($a["N° TEL DE L'ANCIEN ELEVE"] ?? ''), 0, 30) ?: null,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $this->compter('anciens apprenants');
            }
        }
    }

    private function cohorte(string $cycle, string $filiere, ?int $promotion, ?string $groupe): int
    {
        $cle = "{$cycle}|{$filiere}|{$promotion}|{$groupe}";
        if (isset($this->cohortes[$cle])) {
            return $this->cohortes[$cle];
        }
        $idFiliere = $this->filieres[$filiere] ?? $this->filiere($filiere, $filiere === self::FILIERE_A_PRECISER['code'] ? self::FILIERE_A_PRECISER['nom'] : $filiere, $this->cycles[$cycle], null);
        $nom = $promotion ? FormationModulaireController::nomCohorte($cycle, $filiere, $promotion, $groupe) : mb_substr("{$cycle} {$filiere} sans promotion", 0, 50);

        $this->compter('cohortes');

        return $this->cohortes[$cle] = (int) DB::table('classe')->insertGetId([
            'nom_classe' => $nom, 'ordreEnseignement' => FormationModulaireController::ORDRE_ETP, 'idEcole' => $this->idEcole,
            'id_filiere' => $idFiliere, 'id_cycle' => $this->cycles[$cycle], 'promotion' => $promotion, 'groupe' => $groupe,
            'mode_evaluation' => Classe::MODE_MODULAIRE,
        ]);
    }

    /** Année scolaire commençant en septembre $debut : l'année commune si elle existe, sinon une année propre à l'école. */
    private function annee(int $debut): int
    {
        if (isset($this->annees[$debut])) {
            return $this->annees[$debut];
        }
        $libelle = $debut.'-'.($debut + 1);
        $id = DB::table('anneescolaire')->where('annee', $libelle)->where(fn ($q) => $q->whereNull('id_ecole')->orWhere('id_ecole', $this->idEcole))
            ->orderByRaw('id_ecole IS NULL DESC')->value('id_anneeScolaire');
        if (!$id) {
            $id = DB::table('anneescolaire')->insertGetId(['annee' => $libelle, 'date_debut' => "{$debut}-09-01", 'date_fin' => ($debut + 1).'-08-31', 'id_ecole' => $this->idEcole]);
            $this->compter('années scolaires propres à l\'école');
        }

        return $this->annees[$debut] = (int) $id;
    }

    /* ------------------------------------------------------------------ Sessions et notes */

    private function notes(): void
    {
        // Corrections enregistrées (formateur, date, copies, année) : par cohorte et module, dans l'ordre des dates.
        $corrections = [];
        foreach ($this->tables[self::CORRECTIONS] ?? [] as $r) {
            $code = $this->codeFiliere($r['FILIERE'] ?? null);
            $idModule = $code ? ($this->titres["{$code}|".$this->cleTitre((string) ($r['TITRE'] ?? ''))] ?? null) : null;
            if (!$idModule) {
                $this->compter('corrections sans module reconnu');

                continue;
            }
            $corrections[$this->cleCorrection($this->codeCycle($r['CYCLE'] ?? null), $code, $r['PROMOTION'] ?? null, $r['GROUPE'] ?? null, $idModule)][] = $r;
        }
        foreach ($corrections as &$liste) {
            usort($liste, fn ($a, $b) => strcmp((string) $a['DATE DE DECHARGE'], (string) $b['DATE DE DECHARGE']));
        }
        unset($liste);

        // Notes par cohorte (celle de l'apprenant) et module : session 1 = note 1, session 2 = note 2.
        $sessions = [];
        foreach ($this->tables[self::NOTES] as $r) {
            if (!$this->aUneNote($r)) {
                continue;
            }
            $code = $this->codeFiliere($r['FILIERE']);
            $idModule = $code ? ($this->modules["{$code}|{$r['N°MODULE']}"] ?? null) : null;
            $eleve = $this->eleves[$this->cle($r['N°MATRICULE'] ?? '')] ?? null;
            if (isset($this->ecartes[$this->cle($r['N°MATRICULE'] ?? '')])) {
                continue;
            }
            if (!$idModule || !$eleve) {
                $this->compter($eleve ? 'notes sans filière ou module (ignorées)' : 'notes d\'apprenants inconnus (ignorées)');

                continue;
            }
            [$idEleve, $idClasse] = $eleve;
            $s = &$sessions["{$idClasse}|{$idModule}"];
            $s['r'] ??= $r;
            if ($r['NOTE1'] !== null) {
                $s[1][$idEleve] = [$this->note($r['NOTE1']), 0];
            } else {
                $s[1][$idEleve] = [null, 1]; // pas de note 1 mais une note 2 : absent à la première session
            }
            if ($r['NOTE2'] !== null) {
                $s[2][$idEleve] = [$this->note($r['NOTE2']), 0];
            }
            unset($s);
        }

        $classes = DB::table('classe')->where('idEcole', $this->idEcole)->get(['id_classe', 'id_cycle', 'id_filiere', 'promotion', 'groupe'])->keyBy('id_classe');
        $cycleCode = array_flip($this->cycles);
        $filiereCode = array_flip($this->filieres);
        foreach (array_chunk($sessions, 200, true) as $lot) {
            DB::transaction(function () use ($lot, $corrections, $classes, $cycleCode, $filiereCode) {
                foreach ($lot as $cle => $s) {
                    [$idClasse, $idModule] = array_map('intval', explode('|', $cle));
                    $c = $classes[$idClasse];
                    $groupe = $c->groupe ? (int) substr($c->groupe, 1) : null;
                    $liste = $corrections[$this->cleCorrection($cycleCode[$c->id_cycle], $filiereCode[$c->id_filiere], $c->promotion, $groupe, $idModule)] ?? [];
                    foreach ([1, 2] as $numero) {
                        if (empty($s[$numero])) {
                            continue;
                        }
                        $corr = $liste[$numero - 1] ?? null;
                        $date = $corr ? $this->dateIso($corr['DATE DE DECHARGE'] ?? null) : null;
                        $annee = $corr && preg_match('/^(\d{4})-\d{4}$/', (string) $corr['ANNEE SCOLAIRE'], $m) ? $this->annee((int) $m[1]) : null;
                        $formateur = $corr ? ($this->formateurs[$this->cle($corr['N° MATRICULE'] ?? '')] ?? null) : null;
                        $idSession = DB::table('sessions_modules')->insertGetId([
                            'id_ecole' => $this->idEcole, 'id_classe' => $idClasse, 'id_module' => $idModule, 'numero' => $numero,
                            'date_session' => $date, 'id_annee' => $annee, 'id_enseignant' => $formateur,
                            'copies' => $corr ? $this->entier($corr['NOMBRE DE COPIES'] ?? null, 0, 65535) : null,
                            'arretee_par' => $this->idAdmin, 'arretee_le' => ($date ?? now()->toDateString()).' 12:00:00',
                            'created_at' => now(), 'updated_at' => now(),
                        ]);
                        $this->compter('sessions');
                        $this->compter('sessions avec formateur et date', $corr ? 1 : 0);
                        if ($numero === 1 && $formateur) {
                            DB::table('affectations_modules')->insertOrIgnore(['id_ecole' => $this->idEcole, 'id_classe' => $idClasse, 'id_module' => $idModule,
                                'id_enseignant' => $formateur, 'created_at' => now(), 'updated_at' => now()]);
                        }
                        $lignes = [];
                        foreach ($s[$numero] as $idEleve => [$note, $absent]) {
                            $lignes[] = ['id_ecole' => $this->idEcole, 'id_session_module' => $idSession, 'id_eleve' => $idEleve, 'note' => $note, 'absent' => $absent,
                                'saisie_par' => $this->idAdmin, 'created_at' => now(), 'updated_at' => now()];
                        }
                        foreach (array_chunk($lignes, 1000) as $paquet) {
                            DB::table('notes_modules')->insert($paquet);
                        }
                        $this->compter('notes', count($lignes));
                    }
                }
            });
        }
    }

    private function cleCorrection(?string $cycle, ?string $filiere, mixed $promotion, mixed $groupe, int $idModule): string
    {
        return $cycle.'|'.$filiere.'|'.(int) $promotion.'|'.(int) ($groupe ?: 1).'|'.$idModule;
    }

    /* ------------------------------------------------------------------ Outils */

    private function aUneNote(array $r): bool
    {
        return ($r['NOTE1'] ?? null) !== null || ($r['NOTE2'] ?? null) !== null;
    }

    private function note(mixed $v): float
    {
        return max(0, min(100, (float) $v));
    }

    private function codeFiliere(mixed $code): ?string
    {
        $code = Str::upper(trim((string) $code));

        return $code === '' ? null : (self::CODES_FILIERE[$code] ?? $code);
    }

    private function codeCycle(mixed $code, ?string $defaut = 'BT'): ?string
    {
        $code = Str::upper(trim((string) $code));

        return isset(self::CYCLES[$code]) ? $code : $defaut;
    }

    private function cle(mixed $matricule): string
    {
        return Str::upper(preg_replace('/\s+/', '', (string) $matricule) ?? '');
    }

    private function cleTitre(string $titre): string
    {
        return preg_replace('/[^A-Z0-9]+/', '', Str::upper(Str::ascii($titre))) ?? '';
    }

    private function cleTexte(mixed $texte): string
    {
        return trim(preg_replace('/[^A-Z\']+/', ' ', str_replace("''", "'", Str::upper(Str::ascii((string) $texte)))) ?? '');
    }

    private function espaces(mixed $texte): string
    {
        return trim(preg_replace('/\s+/u', ' ', (string) $texte) ?? '');
    }

    private function entier(mixed $v, int $min, int $max): ?int
    {
        $v = trim((string) $v);

        return preg_match('/^\d+$/', $v) && (int) $v >= $min && (int) $v <= $max ? (int) $v : null;
    }

    private function dateIso(mixed $v): ?string
    {
        return preg_match('/^(\d{4}-\d{2}-\d{2})/', (string) $v, $m) && (int) substr($m[1], 0, 4) > 1900 ? $m[1] : null;
    }

    private function dateNaissance(mixed $texte): ?string
    {
        $texte = $this->espaces($texte);
        if ($texte === '') {
            return null;
        }
        try {
            return DateNaissance::normaliser($texte);
        } catch (\Throwable) {
            $this->compter('dates de naissance illisibles (laissées vides)');

            return null;
        }
    }

    private function naissanceEleve(array $r): ?string
    {
        $annee = $this->entier($r['ANNEE'] ?? null, 1950, 2020);
        if (!$annee) {
            return null;
        }
        $mois = $this->espaces($r['MOIS'] ?? '');
        $jour = $this->espaces($r['JOUR'] ?? '');
        if ($mois === '' || Str::upper($mois) === 'VERS' || $jour === '') {
            return DateNaissance::PREFIXE_VERS.$annee;
        }

        return $this->dateNaissance("{$jour} {$mois} {$annee}") ?? DateNaissance::PREFIXE_VERS.$annee;
    }

    private function compter(string $quoi, int $n = 1): void
    {
        $this->bilan[$quoi] = ($this->bilan[$quoi] ?? 0) + $n;
    }

    private function anomalie(string $type, mixed $matricule, string $detail): void
    {
        $this->anomalies[$type][] = trim($matricule.' '.$detail);
        $this->compter($type);
    }
}
