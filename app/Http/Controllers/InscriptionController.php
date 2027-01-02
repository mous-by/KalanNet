<?php

namespace App\Http\Controllers;

use App\Support\SchemaExiste;
use App\Models\Eleve;
use App\Models\Classe;
use App\Models\AnneeScolaire;
use App\Models\Ecole;
use App\Models\Matiere;
use App\Models\ParentModel;
use App\Models\Planification;
use App\Support\ExamenNational;
use App\Support\ClasseSuivante;
use App\Support\Ordres;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;

class InscriptionController extends Controller
{
    public function index(Request $request)
    {
        // Même règle que le menu : voir les inscriptions ou pouvoir inscrire.
        $user = \Illuminate\Support\Facades\Auth::user();
        abort_unless($user && ($user->droit === 'SupAdmin' || $user->userHasAnyPermission(['inscriptions_apercu', 'inscriptions_inscrire'])), 403, 'Permission insuffisante.');
        $classes = Classe::where('idEcole', session('idEcole'))->orderBy('nom_classe')->get();
        $classeIds = $classes->pluck('id_classe');
        // L'année suivante doit exister quand les résultats sortent (fin juin à fin juillet), sans démarche de l'école.
        AnneeScolaire::assurerAnneesCommunes();
        $annees = AnneeScolaire::orderByDesc('id_anneeScolaire')->get();
        $parents = ParentModel::where('idEcole', session('idEcole'))->orderBy('nom_prenom_parent')->get();
        $planifications = Planification::whereIn('id_classe', $classeIds)->orderBy('motif')->get();
        $planificationRequired = $this->schoolRequiresPlanification();
        $planificationLabel = $planificationRequired ? 'Formule de paiement' : 'Coopérative';
        $matieresLv2 = Matiere::lv2()->with('ordres')->orderBy('nom_matiere')->get();
        $eleves = Eleve::where('id_ecole', session('idEcole'))
            ->where('etat_dossier', 0)
            ->with('classe')
            ->orderBy('nom_eleve')->orderBy('prenom_eleve')
            ->get();
        $activeTab = in_array($request->query('tab'), ['group', 'reinscription'], true) ? $request->query('tab') : 'individual';
        $reinscriptionFilters = $activeTab === 'reinscription' ? $this->defaultReinscriptionFilters($annees) : [];
        $reinscriptionPreview = null;
        $examenFinalGrade = ExamenNational::final(session('idEcole'))['grade'] ?? null;
        [$classes, $classesSource] = $this->listesInscription($classes);

        return view('pedagogie.inscriptions.index', compact('classes', 'classesSource', 'annees', 'parents', 'planifications', 'planificationRequired', 'planificationLabel', 'matieresLv2', 'eleves', 'activeTab', 'reinscriptionFilters', 'reinscriptionPreview', 'examenFinalGrade'));
    }

    public function create()
    {
        return redirect()->route('inscriptions.index', ['tab' => 'individual']);
    }

    public function createGroup()
    {
        return redirect()->route('inscriptions.index', ['tab' => 'group']);
    }

    public function createReinscription()
    {
        return redirect()->route('inscriptions.index', ['tab' => 'reinscription']);
    }

    public function previewReinscription(Request $request)
    {
        $context = $this->reinscriptionContext($request);

        return view('pedagogie.inscriptions.index', $context);
    }

    public function importGroup(Request $request)
    {
        $this->authorizePermission('inscriptions_inscrire');
        $data = $request->validate([
            'fichier_excel' => 'required|file|mimes:xls,xlsx',
            'id_classe' => 'required|exists:classe,id_classe',
            'id_annee' => 'required|exists:anneescolaire,id_anneeScolaire',
            // La présence de la formule dépend des lignes Excel : toutes peuvent
            // être subventionnées, auquel cas leur formule est résolue plus bas.
            'id_planification' => ['nullable', 'integer', 'exists:planification,id_planification'],
            'date_inscription' => ['nullable', 'date_format:Y-m-d'],
            'subventionnes_tous' => ['nullable', 'boolean'],
        ]);

        $idEcole = session('idEcole');
        $classe = Classe::where('idEcole', $idEcole)->find($data['id_classe']);
        if (!$classe) {
            throw ValidationException::withMessages([
                'id_classe' => 'La classe choisie n’appartient pas à votre école.',
            ]);
        }

        $planificationId = $data['id_planification'] ?? null;
        $planification = $planificationId
            ? Planification::where('id_classe', $data['id_classe'])
                ->where('id_annee', $data['id_annee'])
                ->find($planificationId)
            : null;
        if ($planificationId && !$planification) {
            throw ValidationException::withMessages([
                'id_planification' => 'La planification choisie ne correspond pas à cette classe et cette année scolaire.',
            ]);
        }

        if (!class_exists(IOFactory::class)) {
            return back()->with('error', 'La bibliothèque PhpSpreadsheet n’est pas disponible.');
        }

        $spreadsheet = IOFactory::load($request->file('fichier_excel')->getRealPath());
        // Première feuille (« Élèves » dans le modèle), même si le fichier a été
        // enregistré avec une autre feuille ouverte.
        $worksheet = $spreadsheet->getSheet(0);
        $highestRow = $worksheet->getHighestDataRow();
        $createdCount = 0;
        $subventionnesCount = 0;
        $doublonsCount = 0;
        $completesCount = 0;
        $subventionnesTous = $request->boolean('subventionnes_tous');

        DB::transaction(function () use ($worksheet, $highestRow, $data, $idEcole, $classe, $planificationId, $subventionnesTous, &$createdCount, &$subventionnesCount, &$doublonsCount, &$completesCount) {
            // Sérialise les imports sur cette classe pour éviter que deux imports
            // simultanés ne passent tous les deux le contrôle de doublons.
            Classe::whereKey($classe->id_classe)->lockForUpdate()->firstOrFail();

            // Identité (nom, prénom, naissance) => matricules déjà présents.
            $elevesConnus = [];
            $inscrits = DB::table('ligne_inscription as inscription')
                ->join('eleve as eleve', 'eleve.id_eleve', '=', 'inscription.id_eleve')
                ->where('inscription.id_classe', $data['id_classe'])
                ->where('inscription.id_annee', $data['id_annee'])
                ->where('eleve.id_ecole', $idEcole)
                ->select('eleve.id_eleve', 'eleve.prenom_eleve', 'eleve.nom_eleve', 'eleve.date_naissance', 'eleve.genre_eleve', 'eleve.matricule')
                ->get();
            // Élèves déjà inscrits dans cette classe et cette année : une ligne du fichier qui les
            // désigne complète leur fiche (cases vides seulement) au lieu de créer un doublon.
            $dejaInscrits = new \App\Support\Inscriptions\ElevesDejaInscrits($inscrits);
            $inscrits
                ->each(function ($eleve) use (&$elevesConnus) {
                    $this->memoriserEleve(
                        $elevesConnus,
                        $this->cleIdentiteEleve($eleve->prenom_eleve, $eleve->nom_eleve, $eleve->date_naissance, $eleve->genre_eleve),
                        $eleve->matricule
                    );
                });

            $dateInscription = $data['date_inscription'] ?? now()->toDateString();
            $ficheEtp = $classe->estModulaire() && \App\Support\SchemaExiste::colonne('eleves_etp', 'pere_prenom');

            for ($row = 2; $row <= $highestRow; $row++) {
                $prenom = trim((string) $worksheet->getCell('A' . $row)->getValue());
                $nom = trim((string) $worksheet->getCell('B' . $row)->getValue());
                if ($prenom === '' && $nom === '') {
                    continue;
                }
                if ($prenom === '' || $nom === '') {
                    continue;
                }

                try {
                    $dateNaissance = $this->normalizeExcelDate($worksheet->getCell('C' . $row)->getValue());
                } catch (ValidationException $e) {
                    throw ValidationException::withMessages([
                        'fichier_excel' => "Date de naissance invalide à la ligne {$row}. Utilisez JJ/MM/AAAA (ex. 22/04/2009) ou « vers 2009 » si seule l’année est connue.",
                    ]);
                }
                $genreSaisi = Str::lower(Str::ascii(trim((string) $worksheet->getCell('F' . $row)->getValue())));
                $genre = in_array($genreSaisi, ['feminin', 'f', 'fille'], true) ? 'Féminin' : 'Masculin';
                $matricule = $this->normalizeMatricule((string) $worksheet->getCell('H' . $row)->getValue());
                $identite = $this->cleIdentiteEleve($prenom, $nom, $dateNaissance, $genre);
                $existant = $dejaInscrits->trouver($prenom, $nom, $dateNaissance, $matricule);
                if ($existant) {
                    $lv2 = trim((string) $worksheet->getCell('I' . $row)->getValue());
                    $etp = [];
                    if ($ficheEtp) {
                        foreach (\App\Services\Inscriptions\ModeleInscriptionGroupe::COLONNES_ETP as $colonne => [$champ]) {
                            $etp[$champ] = mb_substr(\App\Support\Excel\TexteSansFormule::lire($worksheet->getCell($colonne.$row)), 0, ['def_numero_place' => 30, 'etablissement_origine' => 190, 'cap_origine' => 190, 'mere_nom_prenom' => 190][$champ] ?? 120) ?: null;
                        }
                    }
                    $complete = \App\Support\Inscriptions\ElevesDejaInscrits::completer($existant, [
                        'date_naissance' => $dateNaissance,
                        'lieu_naiss' => trim((string) $worksheet->getCell('D' . $row)->getValue()),
                        'adresse_eleve' => trim((string) $worksheet->getCell('E' . $row)->getValue()),
                        'id_matiere_lv2' => $lv2 !== '' ? $this->idLv2PourClasse($lv2, $classe) : null,
                    ], $etp, (int) $idEcole);
                    $complete ? $completesCount++ : $doublonsCount++;
                    $this->memoriserEleve($elevesConnus, $identite, $matricule);
                    continue;
                }
                if ($this->estDoublon($elevesConnus, $identite, $matricule)) {
                    $doublonsCount++;
                    continue;
                }
                $this->memoriserEleve($elevesConnus, $identite, $matricule);

                $lieuNaiss = trim((string) $worksheet->getCell('D' . $row)->getValue()) ?: 'Non renseigné';
                $adresse = trim((string) $worksheet->getCell('E' . $row)->getValue()) ?: null;
                $casSocial = trim((string) $worksheet->getCell('G' . $row)->getValue());
                $casSocialNormalized = Str::lower(Str::ascii($casSocial));
                if ($casSocialNormalized === 'dispense' || $casSocialNormalized === 'dispenser') {
                    $casSocial = 'Dipenser';
                } elseif ($casSocialNormalized === 'malade') {
                    $casSocial = 'Malade';
                } else {
                    $casSocial = 'normal';
                }
                // Colonne optionnelle (fichiers existants sans cette colonne
                // continuent de fonctionner normalement, l'eleve est juste
                // cree sans langue LV2 — a completer ensuite sur sa fiche).
                $langueLv2 = trim((string) $worksheet->getCell('I' . $row)->getValue());
                $idMatiereLv2 = null;
                if ($langueLv2 !== '') {
                    $matiereLv2 = Matiere::lv2()->where('nom_matiere', $langueLv2 . ' LV2')->first();
                    if ($matiereLv2) {
                        $this->ensureMatiereLv2CompatibleWithClasse($matiereLv2->id_matiere, $classe);
                        $idMatiereLv2 = $matiereLv2->id_matiere;
                    }
                }

                // Colonne optionnelle J : Oui = la formule ne s'applique pas ;
                // l'État versera une subvention globale répartie entre élèves.
                $valeurJ = mb_strtolower(trim((string) $worksheet->getCell('J' . $row)->getValue()));
                $subventionne = $subventionnesTous
                    || in_array(\Illuminate\Support\Str::ascii($valeurJ), ['oui', 'o', 'yes', 'y', '1', 'x', 'subventionne'], true)
                    || $valeurJ === 'نعم';
                if (!$subventionne && $this->schoolRequiresPlanification() && !$planificationId) {
                    throw ValidationException::withMessages([
                        'id_planification' => __('inscriptions.ligne_prefix', ['ligne' => $row]) . ' ' . __('inscriptions.select_planification'),
                    ]);
                }
                if ($subventionne && !\App\Support\SubventionEtat::classeEligible($classe)) {
                    throw ValidationException::withMessages([
                        'fichier_excel' => __('inscriptions.ligne_prefix', ['ligne' => $row]) . ' ' . __('eleves.statut_subventionne_non_eligible'),
                    ]);
                }
                $planificationEleve = $subventionne ? null : $planificationId;

                $eleve = new Eleve();
                $eleve->prenom_eleve = $prenom;
                $eleve->nom_eleve = $nom;
                $eleve->date_naissance = $dateNaissance;
                $eleve->lieu_naiss = $lieuNaiss;
                $eleve->adresse_eleve = $adresse;
                $eleve->id_classe = $data['id_classe'];
                $eleve->id_annee = $data['id_annee'];
                $eleve->genre_eleve = $genre;
                $eleve->matricule = $matricule ?: $this->generateMatricule(['nom_eleve' => $nom, 'prenom_eleve' => $prenom]);
                $eleve->date_inscription = $dateInscription;
                $eleve->image = 'assets/images/avatars/avatar-1.png';
                $eleve->cas_social = $casSocial;
                $eleve->mode_paiement = null;
                $eleve->id_matiere_lv2 = $idMatiereLv2;
                $eleve->id_ecole = $idEcole;
                $eleve->etat_dossier = 0;
                $eleve->statut_paiement = $subventionne ? 'subventionne' : 'normal';
                $eleve->save();

                DB::table('ligne_inscription')->insert([
                    'id_eleve' => $eleve->id_eleve,
                    'id_classe' => $data['id_classe'],
                    'id_annee' => $data['id_annee'],
                    'id_planification' => $planificationEleve,
                    'date_inscription' => $dateInscription,
                ]);

                // Cohorte modulaire : fiche ETP (colonnes K à Q du modèle), si au moins une case est remplie.
                if ($ficheEtp) {
                    $etp = [];
                    foreach (\App\Services\Inscriptions\ModeleInscriptionGroupe::COLONNES_ETP as $colonne => [$champ]) {
                        $etp[$champ] = mb_substr(\App\Support\Excel\TexteSansFormule::lire($worksheet->getCell($colonne.$row)), 0, ['def_numero_place' => 30, 'etablissement_origine' => 190, 'cap_origine' => 190, 'mere_nom_prenom' => 190][$champ] ?? 120) ?: null;
                    }
                    $etp['reoriente'] = in_array(Str::lower(Str::ascii((string) $etp['reoriente'])), ['oui', 'o', 'yes', '1', 'x'], true);
                    if (array_filter($etp)) {
                        DB::table('eleves_etp')->insert($etp + ['id_eleve' => $eleve->id_eleve, 'id_ecole' => $idEcole, 'created_at' => now(), 'updated_at' => now()]);
                    }
                }

                if ($subventionne) {
                    \App\Support\SubventionEtat::synchroniser($eleve);
                    $subventionnesCount++;
                }

                $createdCount++;
            }

            if ($createdCount === 0 && $doublonsCount === 0 && $completesCount === 0) {
                throw ValidationException::withMessages(['fichier_excel' => 'Aucune ligne valide trouvée dans le fichier Excel : il faut au moins un prénom et un nom (colonnes A et B), à partir de la ligne 2.']);
            }
        });

        $message = "Import effectué : {$createdCount} élève(s) inscrits.";
        if ($completesCount > 0) {
            $message .= " {$completesCount} fiche(s) d'élèves déjà inscrits complétée(s) (seules les cases vides ont été remplies).";
        }
        if ($doublonsCount > 0) {
            $message .= " {$doublonsCount} doublon(s) ignoré(s) : ces élèves sont déjà inscrits dans cette classe et cette année, ou apparaissent plusieurs fois dans le fichier.";
        }
        if ($subventionnesCount > 0) {
            $message .= ' ' . __('inscriptions.import_dont_subventionnes', ['count' => $subventionnesCount]);
        }

        return redirect()->route('inscriptions.index', ['tab' => 'group'])->with('success', $message);
    }

    public function downloadGroupTemplate()
    {
        $this->authorizePermission('inscriptions_inscrire');
        if (!class_exists(IOFactory::class)) {
            return back()->with('error', 'La bibliothèque PhpSpreadsheet n’est pas disponible.');
        }

        $spreadsheet = app(\App\Services\Inscriptions\ModeleInscriptionGroupe::class)
            ->creer(Ecole::withoutGlobalScopes()->find(session('idEcole')));

        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, 'modele_inscription_groupe.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private function normalizeExcelDate($value): ?string
    {
        return \App\Support\DateNaissance::normaliser($value);
    }

    public function store(Request $request)
    {
        $this->authorizePermission('inscriptions_inscrire');
        $data = $request->validate([
            'prenom_eleve' => 'required',
            'nom_eleve' => 'required',
            'id_classe' => 'required|integer|exists:classe,id_classe',
            'id_annee' => 'required|integer|exists:anneescolaire,id_anneeScolaire',
            'genre_eleve' => ['required', Rule::in(['Masculin', 'Féminin'])],
            'date_naissance' => ['nullable', 'string', 'max:30', \App\Support\DateNaissance::regle()],
            'lieu_naiss' => 'nullable',
            'adresse_eleve' => 'nullable',
            ...\App\Support\CasSocial::regles(),
            'mode_paiement' => 'nullable',
            'date_inscription' => ['nullable', 'date_format:Y-m-d'],
            'matricule' => 'nullable|string|max:50',
            'image' => 'nullable|image|mimes:jpg,jpeg,png,webp,gif|max:5120',
            'parent_id' => 'nullable|exists:parents,id_parent',
            'lien_parent' => 'nullable|string|max:100',
            'informer' => 'nullable|string|in:Oui,Non',
            // Pas de formule à choisir pour un subventionné ni pour un cas
            // social « Autre » : elle est appliquée d'office (voir plus bas).
            'id_planification' => [
                Rule::requiredIf(fn () => $this->schoolRequiresPlanification()
                    && !$request->boolean('subventionne_etat')
                    && $request->input('cas_social') !== \App\Support\CasSocial::AUTRE),
                'nullable', 'integer', 'exists:planification,id_planification',
            ],
            'id_matiere_lv2' => ['nullable', 'integer', Rule::exists('matiere', 'id_matiere')->where('est_lv2', true)],
            'subventionne_etat' => 'nullable|boolean',
        ], [
            'id_planification.required' => __('inscriptions.formule_obligatoire'),
            ...\App\Support\CasSocial::messages(),
        ]);

        $classe = Classe::where('idEcole', session('idEcole'))->findOrFail($data['id_classe']);

        $subventionne = !empty($data['subventionne_etat']);
        // Cas social « Autre » : frais propre à l'élève, sauf s'il est
        // subventionné (l'État paie tout) ou si l'école n'a pas de formule.
        [$casSocial, $casSocialNature, $casSocialMontant] = \App\Support\CasSocial::depuisFormulaire(
            $data,
            $this->schoolRequiresPlanification() && !$subventionne
        );
        if ($subventionne && !\App\Support\SubventionEtat::classeEligible($classe)) {
            throw ValidationException::withMessages([
                'subventionne_etat' => __('eleves.statut_subventionne_non_eligible'),
            ]);
        }
        $planificationId = $subventionne
            ? null
            : ($casSocialMontant !== null
                ? $this->formuleCasSocialOuErreur($classe, (int) $data['id_annee'])
                : ($data['id_planification'] ?? null));
        if ($planificationId) {
            Planification::where('id_classe', $data['id_classe'])
                ->where('id_annee', $data['id_annee'])
                ->findOrFail($planificationId);
        }

        \App\Support\CasSocial::verifierMontant($casSocialMontant, $planificationId ? (int) $planificationId : null, null, (int) $data['id_annee']);

        // La LV2 ne concerne que le secondaire (champ masqué sinon).
        if (!\App\Support\Lv2::classeConcernee($classe)) {
            $data['id_matiere_lv2'] = null;
        }
        if (!empty($data['id_matiere_lv2'])) {
            $this->ensureMatiereLv2CompatibleWithClasse((int) $data['id_matiere_lv2'], $classe);
        }

        DB::transaction(function () use ($request, $data, $planificationId, $subventionne, $casSocial, $casSocialNature, $casSocialMontant) {
            $eleve = new Eleve();
            $eleve->prenom_eleve = $data['prenom_eleve'];
            $eleve->nom_eleve = $data['nom_eleve'];
            $eleve->date_naissance = $this->validDateOrNull($data['date_naissance'] ?? null, 'date_naissance');
            $eleve->lieu_naiss = $data['lieu_naiss'] ?: 'Non renseigné';
            $eleve->adresse_eleve = $data['adresse_eleve'] ?? null;
            $eleve->id_classe = $data['id_classe'];
            $eleve->id_annee = $data['id_annee'];
            $eleve->genre_eleve = $data['genre_eleve'];
            $eleve->matricule = $this->normalizeMatricule($data['matricule'] ?? null) ?: $this->generateMatricule($data);
            $eleve->date_inscription = $data['date_inscription'] ?? now()->toDateString();
            $eleve->image = $this->storeImage($request);
            $eleve->cas_social = $casSocial;
            $eleve->mode_paiement = $data['mode_paiement'] ?? null;
            $eleve->id_matiere_lv2 = $data['id_matiere_lv2'] ?? null;
            $eleve->id_ecole = session('idEcole');
            $eleve->statut_paiement = $subventionne ? 'subventionne' : 'normal';
            $eleve->save();

            if (!empty($data['parent_id'])) {
                $eleve->parents()->syncWithoutDetaching([
                    $data['parent_id'] => [
                        'lien_parent' => $data['lien_parent'] ?? 'Parent',
                        'informer' => $data['informer'] ?? 'Non',
                    ],
                ]);
            }

            DB::table('ligne_inscription')->insert([
                'id_eleve' => $eleve->id_eleve,
                'id_classe' => $data['id_classe'],
                'id_annee' => $data['id_annee'],
                'id_planification' => $planificationId,
                'date_inscription' => $eleve->date_inscription,
                'cas_social_nature' => $casSocialNature,
                'montant_cas_social' => $casSocialMontant,
            ]);

            \App\Support\SubventionEtat::synchroniser($eleve);
        });

        return redirect()->route('eleves.index')->with('success', 'Élève inscrit avec succès.');
    }

    public function storeGroup(Request $request)
    {
        $this->authorizePermission('inscriptions_inscrire');
        $data = $request->validate([
            'id_classe' => 'required|exists:classe,id_classe',
            'id_annee' => 'required|exists:anneescolaire,id_anneeScolaire',
            'id_planification' => [$this->schoolRequiresPlanification() ? 'required' : 'nullable', 'integer', 'exists:planification,id_planification'],
            'date_inscription' => ['nullable', 'date_format:Y-m-d'],
            'eleves' => 'required|array|min:1',
            'eleves.*.prenom_eleve' => 'required|string|max:255',
            'eleves.*.nom_eleve' => 'required|string|max:255',
            'eleves.*.genre_eleve' => ['required', Rule::in(['Masculin', 'Féminin'])],
            'eleves.*.date_naissance' => ['nullable', 'string', 'max:30', \App\Support\DateNaissance::regle()],
            'eleves.*.lieu_naiss' => 'nullable|string|max:255',
            'eleves.*.matricule' => 'nullable|string|max:50',
            'eleves.*.id_matiere_lv2' => ['nullable', 'integer', Rule::exists('matiere', 'id_matiere')->where('est_lv2', true)],
        ]);

        $idEcole = session('idEcole');
        $classe = Classe::where('idEcole', $idEcole)->findOrFail($data['id_classe']);
        foreach ($data['eleves'] as $row) {
            if (!empty($row['id_matiere_lv2'])) {
                $this->ensureMatiereLv2CompatibleWithClasse((int) $row['id_matiere_lv2'], $classe);
            }
        }
        $planificationId = $data['id_planification'] ?? null;
        if ($planificationId) {
            Planification::where('id_classe', $data['id_classe'])
                ->where('id_annee', $data['id_annee'])
                ->findOrFail($planificationId);
        }
        $dateInscription = $data['date_inscription'] ?? now()->toDateString();

        DB::transaction(function () use ($data, $dateInscription, $idEcole, $planificationId) {
            foreach ($data['eleves'] as $row) {
                $eleve = Eleve::create([
                    'prenom_eleve' => $row['prenom_eleve'],
                    'nom_eleve' => $row['nom_eleve'],
                    'date_naissance' => $this->validDateOrNull($row['date_naissance'] ?? null, 'date_naissance'),
                    'lieu_naiss' => $row['lieu_naiss'] ?? 'Non renseigné',
                    'adresse_eleve' => null,
                    'id_classe' => $data['id_classe'],
                    'id_annee' => $data['id_annee'],
                    'genre_eleve' => $row['genre_eleve'],
                    'matricule' => $this->normalizeMatricule($row['matricule'] ?? null) ?: $this->generateMatricule($row),
                    'date_inscription' => $dateInscription,
                    'image' => 'assets/images/avatars/avatar-1.png',
                    'cas_social' => 'normal',
                    'mode_paiement' => null,
                    'id_matiere_lv2' => $row['id_matiere_lv2'] ?? null,
                    'id_ecole' => $idEcole,
                    'etat_dossier' => 0,
                ]);

                DB::table('ligne_inscription')->insert([
                    'id_eleve' => $eleve->id_eleve,
                    'id_classe' => $data['id_classe'],
                    'id_annee' => $data['id_annee'],
                    'id_planification' => $planificationId,
                    'date_inscription' => $dateInscription,
                ]);
            }
        });

        return redirect()->route('eleves.index', ['id_classe' => $data['id_classe'], 'id_annee' => $data['id_annee']])
            ->with('success', 'Inscription par groupe enregistrée avec succès.');
    }

    public function storeReinscription(Request $request)
    {
        $this->authorizePermission('inscriptions_reinscrire');

        if ($request->has('preview_reinscription')) {
            return $this->previewReinscription($request);
        }

        if ($request->has('eleves')) {
            return $this->storeReinscriptionsIntelligentes($request);
        }

        $data = $request->validate([
            'id_eleve' => 'required|exists:eleve,id_eleve',
            'id_classe' => 'required|exists:classe,id_classe',
            'id_annee' => 'required|exists:anneescolaire,id_anneeScolaire',
            'statut' => 'required|in:passant,redoublant,non défini,non_defini,ajourne,abandon,exclu',
            'date_reinscription' => 'nullable|date',
            'id_planification' => 'nullable|integer|exists:planification,id_planification',
        ]);

        $idEcole = session('idEcole');
        $eleve = Eleve::where('id_ecole', $idEcole)
            ->where('etat_dossier', 0)
            ->findOrFail($data['id_eleve']);

        Classe::where('idEcole', $idEcole)->findOrFail($data['id_classe']);
        AnneeScolaire::findOrFail($data['id_annee']);

        $dateReinscription = $data['date_reinscription'] ?? now()->toDateString();
        $planificationId = !empty($data['id_planification'])
            ? Planification::where('id_classe', $data['id_classe'])->where('id_annee', $data['id_annee'])->findOrFail($data['id_planification'])->id_planification
            : null;

        if (DB::table('ligne_reinscription')
            ->where('id_eleve', $eleve->id_eleve)
            ->where('id_annee', $data['id_annee'])
            ->exists()) {
            return redirect()->route('inscriptions.index', ['tab' => 'reinscription'])
                ->with('error', 'Cet élève a déjà été réinscrit pour l’année scolaire choisie.');
        }

        DB::transaction(function () use ($eleve, $data, $dateReinscription, $planificationId) {
            $reinscriptionId = DB::table('reinscription')->insertGetId([
                'statut' => $data['statut'],
                'date_reinscription' => $dateReinscription,
                'enrolement' => 1,
                'moyenneGeneral' => null,
            ]);

            DB::table('ligne_reinscription')->insert([
                'id_eleve' => $eleve->id_eleve,
                'id_classe' => $data['id_classe'],
                'id_annee' => $data['id_annee'],
                'id_reinscription' => $reinscriptionId,
            ]);

            $eleve->id_classe = $data['id_classe'];
            $eleve->id_annee = $data['id_annee'];
            $eleve->date_inscription = $dateReinscription;
            $eleve->save();
            $this->lierFormuleAnnee($eleve, (int) $data['id_classe'], (int) $data['id_annee'], $planificationId, $dateReinscription);
            // Un élève subventionné le reste pour la nouvelle année (si sa classe y ouvre droit).
            \App\Support\SubventionEtat::synchroniser($eleve);
        });

        return redirect()->route('inscriptions.index', ['tab' => 'reinscription'])
            ->with('success', 'Réinscription enregistrée avec succès.');
    }

    /**
     * Listes déroulantes : les cohortes modulaires en formation cette année (promotions sorties masquées) ; pour la
     * classe de départ d'une réinscription, aussi celles de l'année précédente (diplômés sortants à enregistrer).
     */
    private function listesInscription($classes, array $garder = []): array
    {
        $idEcole = (int) session('idEcole');
        $enCours = AnneeScolaire::enCours($idEcole ?: null);
        $precedente = $enCours ? AnneeScolaire::query()->whereDate('date_debut', '<', $enCours->date_debut)->orderByDesc('date_debut')->first() : null;
        $garder = array_values(array_filter($garder));
        $annee = \App\Support\ClassesAnnee::pourListe($classes, $garder, $enCours);
        $source = $precedente
            ? $classes->whereIn('id_classe', $annee->pluck('id_classe')->merge(\App\Support\ClassesAnnee::pourListe($classes, $garder, $precedente)->pluck('id_classe'))->all())->values()
            : $annee;

        return [$annee, $source];
    }

    private function reinscriptionContext(Request $request): array
    {
        $classes = Classe::where('idEcole', session('idEcole'))->orderBy('nom_classe')->get();
        $classeIds = $classes->pluck('id_classe');
        // L'année suivante doit exister quand les résultats sortent (fin juin à fin juillet), sans démarche de l'école.
        AnneeScolaire::assurerAnneesCommunes();
        $annees = AnneeScolaire::orderByDesc('id_anneeScolaire')->get();
        $parents = ParentModel::where('idEcole', session('idEcole'))->orderBy('nom_prenom_parent')->get();
        $planifications = Planification::whereIn('id_classe', $classeIds)->orderBy('motif')->get();
        $planificationRequired = $this->schoolRequiresPlanification();
        $planificationLabel = $planificationRequired ? 'Formule de paiement' : 'Coopérative';
        $matieresLv2 = Matiere::lv2()->with('ordres')->orderBy('nom_matiere')->get();
        $eleves = Eleve::where('id_ecole', session('idEcole'))
            ->where('etat_dossier', 0)
            ->with('classe')
            ->orderBy('nom_eleve')->orderBy('prenom_eleve')
            ->get();

        $activeTab = 'reinscription';
        $reinscriptionPreview = $this->buildReinscriptionPreview($request, $classes);
        $reinscriptionFilters = array_merge(
            $this->defaultReinscriptionFilters($annees),
            array_filter($request->only(['source_classe_id', 'source_annee_id', 'target_annee_id', 'target_classe_id', 'date_reinscription']), fn ($value) => $value !== null && $value !== '')
        );
        $examenFinalGrade = ExamenNational::final(session('idEcole'))['grade'] ?? null;
        [$classes, $classesSource] = $this->listesInscription($classes, $request->only(['source_classe_id', 'target_classe_id']));

        return compact(
            'classes',
            'classesSource',
            'annees',
            'parents',
            'planifications',
            'planificationRequired',
            'planificationLabel',
            'matieresLv2',
            'eleves',
            'activeTab',
            'reinscriptionPreview',
            'reinscriptionFilters',
            'examenFinalGrade'
        );
    }

    private function buildReinscriptionPreview(Request $request, $classes): array
    {
        $data = $request->validate([
            'source_classe_id' => 'required|integer|exists:classe,id_classe',
            'source_annee_id' => 'required|integer|exists:anneescolaire,id_anneeScolaire',
            'target_annee_id' => 'required|integer|exists:anneescolaire,id_anneeScolaire',
            'target_classe_id' => 'nullable|integer|exists:classe,id_classe',
            'date_reinscription' => 'nullable|date',
        ]);

        $idEcole = session('idEcole');
        $sourceClasse = $classes->firstWhere('id_classe', (int) $data['source_classe_id']);
        if (!$sourceClasse) {
            throw ValidationException::withMessages(['source_classe_id' => 'La classe source n’appartient pas à votre école.']);
        }

        $sourceAnnee = AnneeScolaire::find((int) $data['source_annee_id']);
        $targetAnnee = AnneeScolaire::find((int) $data['target_annee_id']);
        $this->ensureTargetYearAfterSource($sourceAnnee, $targetAnnee);

        // Cohorte modulaire : la même classe suit la promotion toute sa formation (années de formation), sans
        // moyenne annuelle ni examen DEF/BAC ; la réinscription la reconduit, l'école ajuste au besoin.
        $modulaire = $sourceClasse->estModulaire();
        // Licence (LMD) : niveau suivant du même parcours ; ni moyenne de bulletin, ni examen national.
        $lmd = $sourceClasse->estLmd();
        $suggestedTargetClasse = !empty($data['target_classe_id'])
            ? $classes->firstWhere('id_classe', (int) $data['target_classe_id'])
            : ($modulaire ? $sourceClasse : ($lmd ? self::classeLmdSuivante($sourceClasse, $classes) : $this->suggestNextClasse($sourceClasse, $classes)));

        if ($suggestedTargetClasse && (int) $suggestedTargetClasse->idEcole !== (int) $idEcole) {
            throw ValidationException::withMessages(['target_classe_id' => 'La classe cible n’appartient pas à votre école.']);
        }

        $defaultTargetClasse = $suggestedTargetClasse ?: $sourceClasse;
        $examLevel = ($modulaire || $lmd) ? null : $this->nationalExamLevel($sourceClasse);

        $students = Eleve::where('id_ecole', $idEcole)
            ->where('etat_dossier', 0)
            ->where('id_classe', $sourceClasse->id_classe)
            ->where('id_annee', (int) $data['source_annee_id'])
            ->with('classe')
            ->orderBy('nom_eleve')->orderBy('prenom_eleve')
            ->get();

        $existingIds = DB::table('ligne_reinscription')
            ->whereIn('id_eleve', $students->pluck('id_eleve'))
            ->where('id_annee', (int) $data['target_annee_id'])
            ->pluck('id_eleve')
            ->map(fn ($id) => (int) $id)
            ->all();

        $threshold = $this->passageThreshold($sourceClasse);
        $decisionsCap = PropositionPassageController::decisionsCap((int) $idEcole, (int) $sourceClasse->id_classe, (int) $data['source_annee_id']);
        // Licence : décision proposée d'après les crédits acquis dans l'année (résultats de la classe).
        $resultatsLmd = $lmd ? (new \App\Support\Universite\ResultatsLmd($sourceClasse, (int) $data['source_annee_id']))->tous() : [];
        $rows = $students->map(function ($student) use ($sourceClasse, $defaultTargetClasse, $suggestedTargetClasse, $data, $existingIds, $threshold, $examLevel, $decisionsCap, $modulaire, $lmd, $resultatsLmd) {
            $moyenne = $lmd ? ($resultatsLmd[$student->id_eleve]['annee']['moyenne'] ?? null)
                : ($modulaire ? null : $this->moyenneAnnuelle($student->id_eleve, $sourceClasse->id_classe, (int) $data['source_annee_id']));
            $resultatNational = $examLevel
                ? $this->resultatNational($student->id_eleve, $sourceClasse->id_classe, (int) $data['source_annee_id'], $examLevel)
                : null;
            $proposal = $examLevel
                ? $this->proposeNationalExamDecision($resultatNational, $examLevel, $suggestedTargetClasse)
                : (($modulaire || Ordres::sansNotes($sourceClasse->ordreEnseignement)) ? 'passant' : $this->proposeDecision($moyenne, $threshold));
            if ($lmd) {
                $proposal = match ($resultatsLmd[$student->id_eleve]['annee']['decision'] ?? 'incomplet') {
                    'admis' => $suggestedTargetClasse ? 'passant' : 'diplome_sortant',
                    'admis_dettes' => $suggestedTargetClasse ? 'passant' : 'redoublant',
                    'ajourne' => 'redoublant',
                    default => 'non_defini',
                };
            }
            // Fiche validée par le CAP : sa décision remplace le calcul (l'école peut encore l'ajuster).
            $decisionCap = $decisionsCap[$student->id_eleve] ?? null;
            if ($decisionCap) {
                $proposal = match ($decisionCap['decision']) {
                    'passe' => $suggestedTargetClasse ? 'passant' : 'admis_sortant',
                    'redouble' => 'redoublant',
                    // Au fondamental, KalanNet n'exclut d'office qu'en fin de scolarité (classe déjà doublée,
                    // deux redoublements) : c'est le motif présélectionné, l'école peut le changer.
                    'exclu' => 'exclu_epuisement',
                    default => $decisionCap['decision'],
                };
            }
            $classeCibleId = match ($proposal) {
                'redoublant', 'exclu', 'exclu_insuffisance', 'exclu_epuisement', 'abandon' => $sourceClasse->id_classe,
                'admis_sortant', 'diplome_sortant', 'en_attente_resultat' => null,
                default => $defaultTargetClasse->id_classe,
            };

            return [
                'eleve' => $student,
                'moyenne' => $moyenne,
                'moyenne_examen' => $resultatNational?->moyenne !== null ? round((float) $resultatNational->moyenne, 2) : null,
                'resultat_national' => $resultatNational?->decision,
                'niveau_examen' => $examLevel,
                'seuil' => $threshold,
                'decision_proposee' => $proposal,
                'decision_cap' => (bool) $decisionCap,
                'motif_cap' => $decisionCap['observation'] ?? (in_array($proposal, ['exclu', 'exclu_insuffisance', 'exclu_epuisement', 'abandon'], true) ? 'Décision du CAP' : null),
                'classe_cible_id' => $classeCibleId,
                'deja_reinscrit' => in_array((int) $student->id_eleve, $existingIds, true),
            ];
        });

        $examLevelEstFinal = $examLevel && ExamenNational::estFinal($examLevel, session('idEcole'));

        return [
            'sourceClasse' => $sourceClasse,
            'targetClasse' => $examLevelEstFinal || ($examLevel && !$examLevelEstFinal && !$suggestedTargetClasse) ? null : $defaultTargetClasse,
            'sourceAnnee' => $sourceAnnee,
            'targetAnnee' => $targetAnnee,
            'date' => $data['date_reinscription'] ?? now()->toDateString(),
            'rows' => $rows,
            'seuil' => $threshold,
            'stats' => [
                'total' => $rows->count(),
                'passants' => $rows->where('decision_proposee', 'passant')->count(),
                'redoublants' => $rows->where('decision_proposee', 'redoublant')->count(),
                'sans_moyenne' => $rows->where('decision_proposee', 'non_defini')->count(),
                'sortants' => $rows->whereIn('decision_proposee', ['admis_sortant', 'diplome_sortant'])->count(),
                'en_attente_resultat' => $rows->where('decision_proposee', 'en_attente_resultat')->count(),
                'deja_reinscrits' => $rows->where('deja_reinscrit', true)->count(),
            ],
            'niveauExamen' => $examLevel,
        ];
    }

    private function storeReinscriptionsIntelligentes(Request $request)
    {
        $data = $request->validate([
            'source_classe_id' => 'required|integer|exists:classe,id_classe',
            'source_annee_id' => 'required|integer|exists:anneescolaire,id_anneeScolaire',
            'target_annee_id' => 'required|integer|exists:anneescolaire,id_anneeScolaire',
            'date_reinscription' => 'nullable|date',
            'eleves' => 'required|array|min:1',
            'eleves.*.selected' => 'nullable',
            'eleves.*.id_eleve' => 'required|integer|exists:eleve,id_eleve',
            // « exclu » sans motif reste accepté pour les anciens formulaires ; l'écran propose les deux motifs officiels.
            'eleves.*.decision' => 'nullable|string|in:passant,redoublant,admis_sortant,diplome_sortant,en_attente_resultat,ajourne,abandon,exclu,exclu_insuffisance,exclu_epuisement',
            'eleves.*.id_classe' => 'nullable|integer|exists:classe,id_classe',
            'eleves.*.motif_decision' => 'nullable|string|max:1000',
            'eleves.*.id_planification' => 'nullable|integer|exists:planification,id_planification',
        ]);

        $idEcole = session('idEcole');
        $sourceClasse = Classe::where('idEcole', $idEcole)->findOrFail((int) $data['source_classe_id']);
        $sourceAnnee = AnneeScolaire::findOrFail((int) $data['source_annee_id']);
        $targetAnnee = AnneeScolaire::findOrFail((int) $data['target_annee_id']);
        $this->ensureTargetYearAfterSource($sourceAnnee, $targetAnnee);
        $dateReinscription = $data['date_reinscription'] ?? now()->toDateString();
        $selectedRows = collect($data['eleves'])->filter(fn ($row) => !empty($row['selected']));

        if ($selectedRows->isEmpty()) {
            return redirect()->route('inscriptions.index', ['tab' => 'reinscription'])
                ->with('error', 'Veuillez cocher au moins un élève à réinscrire.');
        }

        // Élève sans moyenne : aucune décision n'est présélectionnée, l'école doit la choisir.
        if ($selectedRows->contains(fn ($row) => empty($row['decision']))) {
            throw ValidationException::withMessages(['eleves' => __('inscriptions.reinscription_decision_requise')]);
        }

        $missingMotif = $selectedRows->first(function ($row) {
            return in_array($row['decision'] ?? null, ['ajourne', 'abandon', 'exclu'], true)
                && trim((string) ($row['motif_decision'] ?? '')) === '';
        });
        if ($missingMotif) {
            throw ValidationException::withMessages([
                'motif_decision' => 'Le motif est obligatoire pour les décisions Ajourné, Abandon et Exclu.',
            ]);
        }

        // Comme à l'inscription : les élèves ordinaires doivent avoir une formule.
        // Les élèves subventionnés sont financés par les versements globaux de l'État.
        $subventionnes = Eleve::where('id_ecole', session('idEcole'))
            ->whereIn('id_eleve', $selectedRows->pluck('id_eleve'))
            ->where('statut_paiement', 'subventionne')
            ->pluck('id_eleve')
            ->mapWithKeys(fn ($id) => [(int) $id => true]);

        if ($this->schoolRequiresPlanification()) {
            $missingPlanification = $selectedRows->first(fn ($row) => in_array($row['decision'] ?? null, ['passant', 'redoublant'], true)
                && empty($row['id_planification'])
                && !$subventionnes->has((int) $row['id_eleve']));
            if ($missingPlanification) {
                throw ValidationException::withMessages([
                    'id_planification' => __('inscriptions.reinscription_formule_requise'),
                ]);
            }
        }

        $classes = Classe::where('idEcole', $idEcole)->get()->keyBy('id_classe');
        $threshold = $this->passageThreshold($sourceClasse);
        $created = 0;
        $skipped = 0;
        $forced = 0;
        $sorties = 0;
        $diplomes = 0;
        $ajournes = 0;

        DB::transaction(function () use ($selectedRows, $data, $idEcole, $sourceClasse, $classes, $threshold, $dateReinscription, $subventionnes, &$created, &$skipped, &$forced, &$sorties, &$diplomes, &$ajournes) {
            foreach ($selectedRows as $row) {
                $eleve = Eleve::where('id_ecole', $idEcole)
                    ->where('id_classe', $sourceClasse->id_classe)
                    ->where('id_annee', (int) $data['source_annee_id'])
                    ->find((int) $row['id_eleve']);

                if (!$eleve || DB::table('ligne_reinscription')
                    ->where('id_eleve', (int) $row['id_eleve'])
                    ->where('id_annee', (int) $data['target_annee_id'])
                    ->exists()) {
                    $skipped++;
                    continue;
                }

                $decision = $row['decision'] ?? null;
                if (!$decision) {
                    $skipped++;
                    continue;
                }
                if ($decision === 'en_attente_resultat') {
                    $skipped++;
                    continue;
                }

                // Cohorte modulaire : ni moyenne annuelle classique, ni examen DEF/BAC, donc jamais de « passage forcé ».
                $modulaire = $sourceClasse->estModulaire() || $sourceClasse->estLmd();
                $moyenne = $modulaire ? null : $this->moyenneAnnuelle($eleve->id_eleve, $sourceClasse->id_classe, (int) $data['source_annee_id']);
                $examLevel = $modulaire ? null : $this->nationalExamLevel($sourceClasse);
                $resultatNational = $examLevel
                    ? $this->resultatNational($eleve->id_eleve, $sourceClasse->id_classe, (int) $data['source_annee_id'], $examLevel)
                    : null;
                $statut = $decision;

                if (!$examLevel && $decision === 'passant' && $moyenne !== null && $moyenne < $threshold) {
                    $statut = 'passage_force';
                    $forced++;
                }

                $targetClasseId = !empty($row['id_classe']) ? (int) $row['id_classe'] : null;
                if (in_array($decision, ['redoublant', 'ajourne', 'abandon', 'exclu', 'exclu_insuffisance', 'exclu_epuisement', 'admis_sortant', 'diplome_sortant'], true)) {
                    // ligne_reinscription.id_classe est NOT NULL en base : pour
                    // les sortants (DEF/BAC), on y trace la classe de depart
                    // (ex: la Terminale), sans jamais reaffecter eleve.id_classe
                    // qui reste sciemment fige (voir plus bas).
                    $targetClasseId = $sourceClasse->id_classe;
                }

                if ($targetClasseId !== null && !$classes->has($targetClasseId)) {
                    $skipped++;
                    continue;
                }
                if (in_array($decision, ['passant', 'redoublant'], true) && $targetClasseId === null) {
                    $skipped++;
                    continue;
                }

                $planificationId = null;
                if (in_array($decision, ['passant', 'redoublant'], true)
                    && $subventionnes->has((int) $eleve->id_eleve)
                    && \App\Support\SubventionEtat::classeEligible($classes->get($targetClasseId))) {
                    // Subventionné : pas de formule (NULL, la clé étrangère refuse 0).
                    $planificationId = null;
                } elseif (in_array($decision, ['passant', 'redoublant'], true) && !empty($row['id_planification'])) {
                    $planificationId = Planification::where('id_classe', $targetClasseId)
                        ->where('id_annee', (int) $data['target_annee_id'])
                        ->whereKey((int) $row['id_planification'])
                        ->value('id_planification');
                    if (!$planificationId) {
                        $skipped++;
                        continue;
                    }
                }

                $insert = [
                    'statut' => $statut,
                    'date_reinscription' => $dateReinscription,
                    'enrolement' => in_array($decision, ['passant', 'redoublant'], true) ? 1 : 0,
                    'moyenneGeneral' => $resultatNational?->moyenne ?? $moyenne,
                ];
                if (SchemaExiste::colonne('reinscription', 'statut_propose')) {
                    $insert['statut_propose'] = $examLevel
                        ? $this->proposeNationalExamDecision($resultatNational, $examLevel, $classes->get($targetClasseId))
                        : $this->proposeDecision($moyenne, $threshold);
                }
                if (SchemaExiste::colonne('reinscription', 'motif_decision')) {
                    $insert['motif_decision'] = $row['motif_decision'] ?? null;
                }

                $reinscriptionId = DB::table('reinscription')->insertGetId($insert);

                DB::table('ligne_reinscription')->insert([
                    'id_eleve' => $eleve->id_eleve,
                    'id_classe' => $targetClasseId,
                    'id_annee' => (int) $data['target_annee_id'],
                    'id_reinscription' => $reinscriptionId,
                ]);

                if (in_array($decision, ['passant', 'redoublant'], true)) {
                    $eleve->id_classe = $targetClasseId;
                    $eleve->id_annee = (int) $data['target_annee_id'];
                    $eleve->date_inscription = $dateReinscription;
                    $eleve->etat_dossier = 0;
                    $eleve->save();
                    $this->lierFormuleAnnee($eleve, $targetClasseId, (int) $data['target_annee_id'], $planificationId, $dateReinscription);
                    \App\Support\SubventionEtat::synchroniser($eleve);
                } elseif ($decision === 'ajourne') {
                    $ajournes++;
                } elseif (in_array($decision, ['admis_sortant', 'diplome_sortant'], true)) {
                    $eleve->id_annee = (int) $data['target_annee_id'];
                    // Statut distinct des retraits (etat_dossier=2) : une reussite
                    // au DEF/BAC n'est pas un abandon et ne doit pas gonfler le
                    // "Taux d'Abandon" du tableau de bord.
                    $eleve->etat_dossier = 3;
                    $eleve->save();
                    $diplomes++;
                } else {
                    $eleve->id_classe = $targetClasseId;
                    $eleve->id_annee = (int) $data['target_annee_id'];
                    $eleve->etat_dossier = 2;
                    $eleve->save();
                    $sorties++;
                }

                $created++;
            }
        });

        $message = "{$created} décision(s) de réinscription enregistrée(s).";
        if ($forced > 0) {
            $message .= " {$forced} passage(s) forcé(s).";
        }
        if ($ajournes > 0) {
            $message .= " {$ajournes} ajourné(s).";
        }
        if ($diplomes > 0) {
            $message .= " {$diplomes} diplômé(s).";
        }
        if ($sorties > 0) {
            $message .= " {$sorties} sortie(s) pour abandon/exclusion.";
        }
        if ($skipped > 0) {
            $message .= " {$skipped} élève(s) ignoré(s) car déjà traité(s) ou invalide(s).";
        }

        return redirect()->route('inscriptions.index', ['tab' => 'reinscription'])
            ->with('success', $message);
    }

    /**
     * Cas social « Autre » : comme pour un subventionné, la formule annuelle de
     * la classe (ou sa seule formule) est appliquée d'office ; le frais du cas
     * social en remplace le montant.
     */
    protected function formuleCasSocialOuErreur(Classe $classe, int $anneeId): int
    {
        $formule = \App\Support\SubventionEtat::formulePourSubventionne((int) $classe->id_classe, $anneeId);
        if (!$formule) {
            throw ValidationException::withMessages([
                'cas_social' => __('eleves.cas_social_formule_manquante', ['classe' => $classe->nom_classe]),
            ]);
        }

        return $formule;
    }

    /**
     * ligne_inscription relie un élève à sa formule de paiement pour une année
     * (paiements, dossier élève, espace parent, subventions). Une réinscription
     * doit donc aussi l'écrire pour la nouvelle année.
     */
    private function lierFormuleAnnee(Eleve $eleve, int $classeId, int $anneeId, ?int $planificationId, string $date): void
    {
        $existe = DB::table('ligne_inscription')
            ->where('id_eleve', $eleve->id_eleve)
            ->where('id_annee', $anneeId)
            ->exists();

        if ($existe) {
            DB::table('ligne_inscription')
                ->where('id_eleve', $eleve->id_eleve)
                ->where('id_annee', $anneeId)
                ->update(['id_classe' => $classeId, 'id_planification' => $planificationId]);

            return;
        }

        DB::table('ligne_inscription')->insert([
            'id_eleve' => $eleve->id_eleve,
            'id_classe' => $classeId,
            'id_annee' => $anneeId,
            'id_planification' => $planificationId,
            'date_inscription' => $date,
        ]);
    }

    private function passageThreshold(Classe $classe): float
    {
        $ordre = Str::lower(Str::ascii((string) $classe->ordreEnseignement));

        return str_contains($ordre, 'fondamentale1') || str_contains($ordre, 'fondamentale i') ? 5.0 : 10.0;
    }

    /**
     * Jardin : Petite -> Moyenne -> Grande section -> 1ère année (Petite -> Grande si l'école n'a pas de Moyenne section).
     * Même lettre de classe si elle existe (« Petite section A » -> « Moyenne section A »).
     */
    private function suggestApresJardin(Classe $sourceClasse, $classes): ?Classe
    {
        $nomCible = ClasseSuivante::nom($sourceClasse->nom_classe);
        if ($nomCible === null) {
            return null;
        }
        $normaliser = fn ($nom) => Str::lower(Str::ascii(trim(preg_replace('/\s+/', ' ', (string) $nom))));
        $autres = $classes->filter(fn ($c) => (int) $c->id_classe !== (int) $sourceClasse->id_classe);

        $exacte = $autres->first(fn ($c) => $normaliser($c->nom_classe) === $normaliser($nomCible));
        if ($exacte) {
            return $exacte;
        }

        if (ClasseSuivante::ordre(Ordres::JARDIN, $sourceClasse->nom_classe) === Ordres::JARDIN) {
            // Section suivante qui existe dans l'école : Moyenne, sinon Grande (école à deux sections).
            $depart = (int) ClasseSuivante::section($sourceClasse->nom_classe);
            foreach (array_slice(['petite', 'moyenne', 'grande'], $depart + 1) as $section) {
                $cible = $autres->first(fn ($c) => $c->ordreEnseignement === Ordres::JARDIN && str_contains($normaliser($c->nom_classe), $section.' section'));
                if ($cible) {
                    return $cible;
                }
            }

            return null;
        }

        return $autres->first(fn ($c) => $c->ordreEnseignement !== Ordres::JARDIN && $this->extractClasseLevel($c->nom_classe) === 1);
    }

    private function proposeDecision(?float $moyenne, float $threshold): string
    {
        if ($moyenne === null) {
            return 'non_defini';
        }

        return $moyenne >= $threshold ? 'passant' : 'redoublant';
    }

    /**
     * Moyenne annuelle de l'élève dans sa classe : moyenne des périodes
     * composées (mois ou trimestres), avec le calcul du bulletin de la classe.
     */
    private function moyenneAnnuelle(int $idEleve, int $idClasse, int $idAnnee): ?float
    {
        $classe = Classe::withoutGlobalScopes()->find($idClasse);
        if (!$classe) {
            return null;
        }

        $calcul = \App\Support\ModelesBulletin::calcul(\App\Support\ModelesBulletin::pourClasse($classe));
        $moyenne = \App\Services\Bulletins\MoyennesAnnuelles::pour($classe, $idAnnee, $calcul)->pourEleve($idEleve)['moyenne'] ?? null;

        return $moyenne !== null ? round((float) $moyenne, 2) : null;
    }

    private function nationalExamLevel(Classe $classe): ?string
    {
        return ExamenNational::pourClasse($classe, session('idEcole'));
    }

    private function resultatNational(int $idEleve, int $idClasse, int $idAnnee, string $niveau): ?object
    {
        if (!SchemaExiste::table('resultats_def_terminal')) {
            return null;
        }

        return DB::table('resultats_def_terminal')
            ->where('id_eleve', $idEleve)
            ->where('id_annee', $idAnnee)
            ->where('niveau_examen', $niveau)
            ->where(function ($query) use ($idClasse) {
                $query->whereNull('id_classe')->orWhere('id_classe', $idClasse);
            })
            ->orderByDesc('date_resultat')
            ->orderByDesc('id')
            ->first();
    }

    private function proposeNationalExamDecision(?object $resultat, string $niveau, ?Classe $nextClasse): string
    {
        if (!$resultat || !$resultat->decision) {
            return 'en_attente_resultat';
        }

        $decision = Str::lower(Str::ascii((string) $resultat->decision));
        if ($decision === 'admis') {
            if (ExamenNational::estFinal($niveau, session('idEcole'))) {
                return 'diplome_sortant';
            }

            return $nextClasse ? 'passant' : 'admis_sortant';
        }

        return 'redoublant';
    }

    /** Licence : L1 INFO -> L2 INFO, même groupe s'il existe (L1 INFO G2 -> L2 INFO G2) ; après la L3, aucune. */
    public static function classeLmdSuivante(Classe $sourceClasse, $classes): ?Classe
    {
        $suivantes = $classes->filter(fn ($c) => $c->estLmd() && (int) $c->id_lmd_parcours === (int) $sourceClasse->id_lmd_parcours
            && (int) $c->niveau_lmd === (int) $sourceClasse->niveau_lmd + 1);

        return $suivantes->first(fn ($c) => (string) $c->groupe === (string) $sourceClasse->groupe) ?? $suivantes->first();
    }

    private function suggestNextClasse(Classe $sourceClasse, $classes): ?Classe
    {
        if (Ordres::sansNotes($sourceClasse->ordreEnseignement)) {
            return $this->suggestApresJardin($sourceClasse, $classes);
        }

        $currentLevel = $this->extractClasseLevel($sourceClasse->nom_classe);
        if ($currentLevel === null) {
            return null;
        }

        $niveauSuivant = $classes->filter(fn ($classe) => (int) $classe->id_classe !== (int) $sourceClasse->id_classe
            && $this->extractClasseLevel($classe->nom_classe) === $currentLevel + 1);

        // Plusieurs classes du niveau suivant : la même section d'abord (7ème B -> 8ème B).
        $groupe = ClasseSuivante::groupe($sourceClasse->nom_classe);

        return $niveauSuivant->first(fn ($classe) => ClasseSuivante::groupe($classe->nom_classe) === $groupe) ?? $niveauSuivant->first();
    }

    private function extractClasseLevel(?string $name): ?int
    {
        return ExamenNational::extractClasseLevel($name);
    }

    private function defaultReinscriptionFilters($annees): array
    {
        $current = $this->currentSchoolYear($annees);
        $next = $current ? $this->nextSchoolYear($current, $annees) : null;

        return [
            'source_annee_id' => $current?->id_anneeScolaire,
            'target_annee_id' => $next?->id_anneeScolaire,
            'date_reinscription' => now()->toDateString(),
        ];
    }

    private function currentSchoolYear($annees)
    {
        $today = now()->toDateString();

        $current = $annees->first(function ($annee) use ($today) {
            return !empty($annee->date_debut)
                && !empty($annee->date_fin)
                && $annee->date_debut <= $today
                && $annee->date_fin >= $today;
        });

        return $current ?: $annees->first();
    }

    private function nextSchoolYear($current, $annees)
    {
        $currentStart = $this->schoolYearStart($current);
        if ($currentStart === null) {
            return null;
        }

        return $annees->first(fn ($annee) => $this->schoolYearStart($annee) === $currentStart + 1);
    }

    private function schoolYearStart($annee): ?int
    {
        if (!$annee) {
            return null;
        }

        if (preg_match('/(20\d{2}|19\d{2})/', (string) $annee->annee, $matches)) {
            return (int) $matches[1];
        }

        if (!empty($annee->date_debut) && preg_match('/^(20\d{2}|19\d{2})/', (string) $annee->date_debut, $matches)) {
            return (int) $matches[1];
        }

        return null;
    }

    private function ensureTargetYearAfterSource($sourceAnnee, $targetAnnee): void
    {
        $sourceStart = $this->schoolYearStart($sourceAnnee);
        $targetStart = $this->schoolYearStart($targetAnnee);

        if ($sourceStart !== null && $targetStart !== null && $targetStart <= $sourceStart) {
            throw ValidationException::withMessages([
                'target_annee_id' => 'L’année cible doit obligatoirement être après l’année actuelle.',
            ]);
        }
    }

    private function schoolRequiresPlanification(): bool
    {
        $ecole = Ecole::withoutGlobalScopes()->find(session('idEcole'));
        $statut = Str::lower(Str::ascii((string) ($ecole->statut ?? '')));

        return $statut !== 'public';
    }

    /**
     * Meme regle que EleveController::ensureMatiereLv2CompatibleWithClasse()
     * — dupliquee ici faute d'heritage entre les deux controleurs.
     */
    private function ensureMatiereLv2CompatibleWithClasse(int $idMatiereLv2, Classe $classe): void
    {
        $map = [
            'jardin' => 'Jardin',
            'fondamentale1' => 'Fondamentale I',
            'fondamentale2' => 'Fondamentale II',
            'secondairegenerale' => 'Secondaire Generale',
            'secondairetechniqueetprofessionnel' => 'Secondaire Technique et Professionnel',
            'secondaire' => 'Secondaire Generale',
            'technique' => 'Secondaire Technique et Professionnel',
        ];
        $ordreLabel = $map[$classe->ordreEnseignement] ?? $classe->ordreEnseignement;

        $compatible = DB::table('matiere_ordre')
            ->where('id_matiere', $idMatiereLv2)
            ->where('ordre_enseignement', $ordreLabel)
            ->exists();

        if (!$compatible) {
            throw ValidationException::withMessages([
                'id_matiere_lv2' => "Cette langue LV2 n'est pas proposée pour cette classe.",
            ]);
        }
    }

    private function validDateOrNull(?string $value, string $field): ?string
    {
        return \App\Support\DateNaissance::normaliser($value, $field);
    }

    private function generateMatricule(array $data): string
    {
        $year = now()->format('y');
        $nom = $this->asciiLetters($data['nom_eleve'] ?? '');
        $prenom = $this->asciiLetters($data['prenom_eleve'] ?? '');
        $seed = strtoupper(str_pad(substr($nom, 0, 2) . substr($prenom, 0, 2), 4, 'X'));

        return 'ELV-' . $year . '-' . $seed . random_int(100, 999);
    }

    private function normalizeMatricule(?string $matricule): ?string
    {
        $matricule = trim((string) $matricule);
        if ($matricule === '') {
            return null;
        }

        $matricule = Str::ascii($matricule);
        $matricule = preg_replace('/[^A-Za-z0-9_-]/', '', $matricule);

        return $matricule !== '' ? substr($matricule, 0, 50) : null;
    }

    /**
     * Clé d'identité d'un élève (nom, prénom, date de naissance — ou genre à
     * défaut de date), sans tenir compte des accents ni de la casse.
     */
    /** Langue LV2 du fichier (« Anglais ») si elle existe et convient à la classe ; sinon null. */
    private function idLv2PourClasse(string $langue, Classe $classe): ?int
    {
        $matiere = Matiere::lv2()->where('nom_matiere', $langue . ' LV2')->first();
        if (!$matiere) {
            return null;
        }
        try {
            $this->ensureMatiereLv2CompatibleWithClasse($matiere->id_matiere, $classe);
        } catch (ValidationException) {
            return null;
        }

        return (int) $matiere->id_matiere;
    }

    private function cleIdentiteEleve(?string $prenom, ?string $nom, mixed $dateNaissance, ?string $genre): ?string
    {
        $normaliser = static function (?string $valeur): string {
            $valeur = Str::lower(Str::ascii(trim((string) $valeur)));
            return preg_replace('/\s+/', ' ', $valeur) ?? $valeur;
        };
        $prenom = $normaliser($prenom);
        $nom = $normaliser($nom);
        if ($prenom === '' || $nom === '') {
            return null;
        }

        $date = $dateNaissance instanceof \DateTimeInterface
            ? $dateNaissance->format('Y-m-d')
            : $normaliser((string) $dateNaissance);

        return $nom . '|' . $prenom . ($date !== '' ? '|date:' . $date : '|genre:' . $normaliser($genre));
    }

    /**
     * Doublon = même identité ET même matricule. Une ligne sans matricule ne
     * peut être comparée que sur l'identité.
     */
    private function estDoublon(array $elevesConnus, ?string $identite, ?string $matricule): bool
    {
        if ($identite === null || !isset($elevesConnus[$identite])) {
            return false;
        }

        $matricule = $this->normalizeMatricule($matricule);

        return $matricule === null || isset($elevesConnus[$identite][Str::lower($matricule)]);
    }

    private function memoriserEleve(array &$elevesConnus, ?string $identite, ?string $matricule): void
    {
        if ($identite === null) {
            return;
        }

        $matricule = $this->normalizeMatricule($matricule);
        $elevesConnus[$identite][$matricule === null ? '' : Str::lower($matricule)] = true;
    }

    private function asciiLetters(string $value): string
    {
        $value = Str::ascii($value);
        $value = preg_replace('/[^A-Za-z]/', '', $value);

        return strtoupper($value ?: 'XXXX');
    }

    private function storeImage(Request $request): string
    {
        if (!$request->hasFile('image')) {
            return 'assets/images/avatars/avatar-1.png';
        }

        $directory = public_path('image_eleves');
        if (!File::exists($directory)) {
            File::makeDirectory($directory, 0755, true);
        }

        $file = $request->file('image');
        $name = \App\Support\FichierTeleverse::nom($file, 'eleve_', \App\Support\FichierTeleverse::IMAGES, 'image');
        $file->move($directory, $name);

        return 'image_eleves/' . $name;
    }

    protected function authorizePermission(string $permission): void
    {
        $user = \Illuminate\Support\Facades\Auth::user();
        if (!$user || ($user->droit !== 'SupAdmin' && !$user->userHasPermission($permission))) {
            abort(403, 'Permission insuffisante.');
        }
    }
}
