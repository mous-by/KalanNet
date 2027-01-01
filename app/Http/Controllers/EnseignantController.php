<?php

namespace App\Http\Controllers;

use App\Models\Classe;
use App\Models\Enseignant;
use App\Rules\PaysPhone;
use App\Support\ProgrammeLecons;
use App\Support\Telephone;
use App\Models\LigneClasse;
use App\Models\Salaire;
use App\Models\AnneeScolaire;
use App\Services\Enseignants\ExcelEnseignants;
use Illuminate\Support\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\Rule;

class EnseignantController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::user();

        $query = Enseignant::query();

        if (in_array($user->droit, ['SupAdmin', 'DAE', 'DCAP'], true)) {
            // Handled by global query scopes automatically!
        } elseif ($user->droit === 'Admin' || $user->droit === 'Gestionnaire') {
            // Handled by global query scopes automatically!
        } elseif ($user->droit === 'enseignant') {
            $query->where('id_enseignant', $user->id_enseignant);
        } else {
            return abort(403, 'Accès non autorisé');
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($inner) use ($search) {
                $inner->where('nom_prenom_enseignant', 'LIKE', "%{$search}%")
                    ->orWhere('email_enseignant', 'LIKE', "%{$search}%")
                    ->orWhere('telephone_enseignant', 'LIKE', "%{$search}%")
                    ->orWhere('matricule', 'LIKE', "%{$search}%");
            });
        }

        $enseignants = $query->orderBy('nom_prenom_enseignant')->paginate(20)->withQueryString();
        // Seuls les enseignants sans aucune activité peuvent être supprimés.
        $supprimables = array_flip($this->enseignantsSansActivite($enseignants->pluck('id_enseignant')->all()));

        return view('enseignants.index', compact('enseignants', 'supprimables'));
    }

    public function create()
    {
        $this->authorizeTeacherManagement('create');
        $ecole = Auth::user()->ecole;
        return view('enseignants.form', [
            'enseignant' => new Enseignant(),
            'mode' => 'create',
            'ecole' => $ecole,
            'contratsAutorises' => $this->contratsAutorises($ecole),
            'avecCarriere' => (bool) \App\Support\Modulaire\CarriereEnseignant::ecoleCourante(),
            'carriere' => null,
            'suggestions' => \App\Support\Modulaire\CarriereEnseignant::ecoleCourante() ? \App\Support\Modulaire\CarriereEnseignant::suggestions((int) $ecole?->idEcole) : [],
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizeTeacherManagement('create');
        $data = $this->validateEnseignant($request);
        $data['avatar_enseignant'] = $this->storeAvatar($request);
        $data['pwd'] = Hash::make(\Illuminate\Support\Str::random(40));
        $data['id_ecole'] = session('idEcole') ?: Auth::user()->idEcole;
        $data['matricule'] = ($data['matricule'] ?? null) ?: $this->generateMatricule($data);

        $enseignant = Enseignant::create($this->mapFields($data));
        $this->enregistrerCarriere($request, $enseignant, $data);

        return redirect()->route('enseignants.index')->with('success', 'Enseignant ajouté avec succès.');
    }

    public function show($id)
    {
        $enseignant = Enseignant::with([
            'ecole.academieRef',
            'ecole.capRef',
            'emargements.classe',
            'emargements.matiere',
            'emargements.trimestre',
            'presences.classe',
            'presences.trimestre',
        ])
            ->findOrFail($id);
        
        // Authorization check
        $this->authorizeEnseignant($enseignant);

        $lignesClasses = LigneClasse::with(['classe', 'matiere'])
            ->where('id_enseignants', $enseignant->id_enseignant)
            ->orderBy('id_classe')
            ->get();
        // Classes du Jardin : maître de la classe, sans matière.
        $lignesClasses = $lignesClasses->concat(
            Classe::whereHas('maitres', fn ($q) => $q->where('enseignants.id_enseignant', $enseignant->id_enseignant))->get()
                ->map(fn ($classe) => (new LigneClasse(['id_classe' => $classe->id_classe]))->setRelation('classe', $classe)->setRelation('matiere', null))
        );

        $recentEmargements = $enseignant->emargements()
            ->with(['classe', 'matiere', 'module', 'trimestre', 'lecon'])
            ->orderByDesc('date_emargement')
            ->limit(8)
            ->get();

        $emargementStats = [
            'total' => $enseignant->emargements()->count(),
            'valides' => $enseignant->emargements()->where('valide', 1)->count(),
            'heures' => $enseignant->emargements()->sum('nombre_heure'),
        ];

        $recentPresences = $enseignant->presences()
            ->with(['classe', 'trimestre', 'lecons'])
            ->orderByDesc('date_presence')
            ->limit(8)
            ->get();

        $presenceStats = [
            'total' => $enseignant->presences()->count(),
            'valides' => $enseignant->presences()->where('valide', 1)->count(),
            'heures' => $enseignant->presences()->sum('nombre_heure'),
        ];
        $programmeProgress = $this->teacherProgrammeProgress($enseignant, $lignesClasses);
        $validatedHours = (float) $enseignant->emargements()->where('valide', 1)->sum('nombre_heure');
        $vctPayment = [
            'eligible' => $enseignant->type_contrat_enseignant === 'VCT',
            'heures_validees' => $validatedHours,
            'prix_heure' => (float) ($enseignant->prix_heure ?? 0),
            'montant' => $enseignant->type_contrat_enseignant === 'VCT' ? $validatedHours * (float) ($enseignant->prix_heure ?? 0) : 0,
        ];
        $monthlyBulletin = $this->monthlySalaryBulletin($enseignant);
        $licence = $this->licence($enseignant);

        return view('enseignants.show', compact(
            'enseignant',
            'lignesClasses',
            'recentEmargements',
            'emargementStats',
            'recentPresences',
            'presenceStats',
            'programmeProgress',
            'vctPayment',
            'monthlyBulletin',
            'licence'
        ));
    }

    public function edit($id)
    {
        $this->authorizeTeacherManagement('update');
        $enseignant = Enseignant::findOrFail($id);
        $this->authorizeEnseignant($enseignant);

        return view('enseignants.form', [
            'enseignant' => $enseignant,
            'mode' => 'edit',
            'ecole' => Auth::user()->ecole,
            'contratsAutorises' => $this->contratsAutorises(Auth::user()->ecole),
            'avecCarriere' => (bool) \App\Support\Modulaire\CarriereEnseignant::ecoleCourante(),
            'carriere' => \App\Support\Modulaire\CarriereEnseignant::lire($enseignant->id_enseignant),
            'suggestions' => \App\Support\Modulaire\CarriereEnseignant::ecoleCourante() ? \App\Support\Modulaire\CarriereEnseignant::suggestions((int) $enseignant->id_ecole) : [],
        ]);
    }

    public function update(Request $request, $id)
    {
        $this->authorizeTeacherManagement('update');
        $enseignant = Enseignant::findOrFail($id);
        $this->authorizeEnseignant($enseignant);

        $data = $this->validateEnseignant($request, $enseignant->id_enseignant);
        $data['matricule'] = ($data['matricule'] ?? null) ?: $this->generateMatricule($data);

        $mapped = $this->mapFields($data);
        $avatar = $this->storeAvatar($request, $enseignant->avatar_enseignant);
        if ($avatar) {
            $mapped['avatar_enseignant'] = $avatar;
        }

        $enseignant->update($mapped);
        $this->enregistrerCarriere($request, $enseignant, $data);

        return redirect()->route('enseignants.edit', $enseignant->id_enseignant)->with('success', 'Modification effectuée avec succès.');
    }

    public function archive($id)
    {
        $this->authorizeTeacherManagement('archive');
        $enseignant = Enseignant::findOrFail($id);
        $this->authorizeEnseignant($enseignant);

        $enseignant->update([
            'is_deleted' => 1,
            'deleted_at' => now(),
        ]);

        return redirect()->route('enseignants.index')->with('success', 'Enseignant archivé avec succès.');
    }

    public function reactivate($id)
    {
        $this->authorizeTeacherManagement('archive');
        $enseignant = Enseignant::findOrFail($id);
        $this->authorizeEnseignant($enseignant);

        $enseignant->update([
            'is_deleted' => 0,
            'deleted_at' => null,
        ]);

        return redirect()->route('enseignants.index')->with('success', 'Enseignant réactivé avec succès.');
    }

    /**
     * Suppression définitive, seulement pour un enseignant qui n'a encore rien
     * fait (aucun émargement, présence, note, salaire ni évaluation) : par
     * exemple saisi par erreur. Sinon, il faut l'archiver. Ses affectations
     * (classes, emploi du temps) et son compte de connexion sont retirés.
     */
    public function destroy($id)
    {
        $this->authorizeTeacherManagement('delete');
        $enseignant = Enseignant::findOrFail($id);
        $this->authorizeEnseignant($enseignant);

        if (!in_array((int) $enseignant->id_enseignant, $this->enseignantsSansActivite([(int) $enseignant->id_enseignant]), true)) {
            return back()->with('error', "Impossible de supprimer {$enseignant->nom_prenom_enseignant} : il a déjà une activité (émargements, présences, notes ou salaires). Archivez-le plutôt.");
        }

        DB::transaction(function () use ($enseignant) {
            $id = (int) $enseignant->id_enseignant;
            LigneClasse::where('id_enseignants', $id)->update(['id_enseignants' => null]);
            DB::table('classe_maitres')->where('id_enseignant', $id)->delete();
            DB::table('emploi_du_temps')->where('id_enseignant', $id)->delete();
            $comptes = DB::table('utilisateurs')->where('id_enseignant', $id)->pluck('idUtilisateur');
            DB::table('user_permission')->whereIn('user_id', $comptes)->delete();
            DB::table('utilisateurs')->whereIn('idUtilisateur', $comptes)->delete();
            $enseignant->delete();
        });

        return redirect()->route('enseignants.index')->with('success', "Enseignant {$enseignant->nom_prenom_enseignant} supprimé.");
    }

    /**
     * Parmi $ids, les enseignants sans aucune activité enregistrée.
     *
     * @param  int[]  $ids
     * @return int[]
     */
    protected function enseignantsSansActivite(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $actifs = collect(['emargement', 'presences', 'ligne_evaluation', 'salaire', 'evaluationprof'])
            ->flatMap(fn ($table) => DB::table($table)->whereIn('id_enseignant', $ids)->distinct()->pluck('id_enseignant'))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->all();

        return array_values(array_diff(array_map('intval', $ids), $actifs));
    }

    public function importForm()
    {
        $this->autoriserImportExport('enseignants_importer');
        $ecole = \App\Models\Ecole::withoutGlobalScopes()->find($this->ecoleCourante());

        return view('enseignants.import', [
            'contrats' => $this->contratsAutorises($ecole),
            'maxLignes' => ExcelEnseignants::MAX_LIGNES,
        ]);
    }

    public function importTemplate()
    {
        $this->autoriserImportExport('enseignants_importer');
        $ecole = \App\Models\Ecole::withoutGlobalScopes()->find($this->ecoleCourante());
        $classeur = app(ExcelEnseignants::class)->modele($this->contratsAutorises($ecole), (bool) \App\Support\Modulaire\CarriereEnseignant::ecoleCourante());

        return response()->streamDownload(function () use ($classeur) {
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($classeur))->save('php://output');
        }, 'modele_import_enseignants.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    /**
     * Import Excel : tout le fichier est vérifié avec les règles du formulaire
     * avant d'enregistrer quoi que ce soit ; à la moindre erreur, rien n'est
     * importé et chaque ligne à corriger est indiquée.
     */
    public function import(Request $request)
    {
        $this->autoriserImportExport('enseignants_importer');
        $schoolId = $this->ecoleCourante();
        $request->validate([
            'fichier' => 'required|file|mimes:xlsx,xls|max:5120',
        ], [
            'fichier.required' => 'Choisissez le fichier Excel à importer.',
            'fichier.mimes' => 'Le fichier doit être un fichier Excel (.xlsx ou .xls).',
        ]);

        try {
            $lignes = app(ExcelEnseignants::class)->lire($request->file('fichier')->getRealPath());
        } catch (\Throwable $e) {
            return back()->with('error', 'Le fichier n’a pas pu être lu. Utilisez le modèle Excel proposé.');
        }

        if (empty($lignes)) {
            return back()->with('error', 'Le fichier ne contient aucun enseignant.');
        }
        if (count($lignes) > ExcelEnseignants::MAX_LIGNES) {
            return back()->with('error', 'Le fichier contient '.count($lignes).' enseignants : '.ExcelEnseignants::MAX_LIGNES.' au plus par fichier.');
        }

        $carriere = (bool) \App\Support\Modulaire\CarriereEnseignant::ecoleCourante();
        $regles = $this->reglesEnseignant($schoolId) + ($carriere ? \App\Support\Modulaire\CarriereEnseignant::regles() : []);
        $noms = collect(ExcelEnseignants::COLONNES)->mapWithKeys(fn ($c) => [$c[0] => '« '.$c[1].' »'])->all();
        $erreurs = [];
        $dejaVus = ['telephone' => [], 'email' => [], 'matricule' => []];

        foreach ($lignes as $numero => &$donnees) {
            if (!empty($donnees['telephone'])) {
                $donnees['telephone'] = Telephone::normalize((string) $donnees['telephone'], $schoolId);
            }
            $validation = \Illuminate\Support\Facades\Validator::make($donnees, $regles, [], $noms);
            $messages = $validation->fails() ? $validation->errors()->all() : [];

            foreach ($dejaVus as $champ => $valeurs) {
                $valeur = $donnees[$champ] ?? null;
                if ($valeur === null || $valeur === '') {
                    continue;
                }
                $cle = mb_strtolower((string) $valeur);
                if (isset($valeurs[$cle])) {
                    $messages[] = $noms[$champ].' : déjà utilisé à la ligne '.$valeurs[$cle].' du fichier.';
                } else {
                    $dejaVus[$champ][$cle] = $numero;
                }
            }

            if ($messages) {
                $erreurs[$numero] = $messages;
            }
        }
        unset($donnees);

        if ($erreurs) {
            return back()
                ->with('error', count($erreurs).' ligne(s) à corriger : aucun enseignant n’a été importé.')
                ->with('erreurs_import', $erreurs);
        }

        DB::transaction(function () use ($lignes, $schoolId, $carriere) {
            foreach ($lignes as $donnees) {
                $donnees['avatar_enseignant'] = 'assets/images/avatars/avatar-1.png';
                $donnees['pwd'] = Hash::make(\Illuminate\Support\Str::random(40));
                $donnees['id_ecole'] = $schoolId;
                $donnees['matricule'] = ($donnees['matricule'] ?? null) ?: $this->generateMatricule($donnees);
                $enseignant = Enseignant::create($this->mapFields($donnees));
                if ($carriere && !empty($donnees['etp'])) {
                    \App\Support\Modulaire\CarriereEnseignant::enregistrer($enseignant, $donnees['etp']);
                }
            }
        });

        return redirect()->route('enseignants.index')->with('success', count($lignes).' enseignant(s) importé(s) avec succès.');
    }

    /** Liste Excel des enseignants de l'école (actifs et archivés), réimportable. */
    public function export()
    {
        $this->autoriserImportExport('enseignants_exporter');
        $schoolId = $this->ecoleCourante();
        $ecole = \App\Models\Ecole::withoutGlobalScopes()->find($schoolId);
        $enseignants = \App\Support\SchoolOrderAccess::applyEnseignantFilter(Enseignant::withoutGlobalScopes()->where('id_ecole', $schoolId), Auth::user(), $ecole)
            ->orderBy('is_deleted')->orderBy('nom_prenom_enseignant')->get();
        $classeur = app(ExcelEnseignants::class)->export($enseignants, $ecole?->nomEcole, array_values($this->contratsAutorises($ecole)));
        $fichier = 'Enseignants_'.\Illuminate\Support\Str::slug($ecole?->nomEcole ?: 'ecole', '_').'_'.now()->format('Y-m-d').'.xlsx';

        return response()->streamDownload(function () use ($classeur) {
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($classeur))->save('php://output');
        }, $fichier, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private function ecoleCourante(): int
    {
        $idEcole = (int) (session('idEcole') ?: Auth::user()->idEcole);
        abort_unless($idEcole, 403, "Sélectionnez d'abord une école.");

        return $idEcole;
    }

    private function autoriserImportExport(string $permission): void
    {
        $user = Auth::user();
        abort_unless($user && ($user->droit === 'SupAdmin' || (in_array($user->droit, ['Admin', 'Gestionnaire'], true) && $user->userHasPermission($permission))), 403, 'Permission insuffisante.');
    }

    protected function validateEnseignant(Request $request, ?int $ignoreId = null): array
    {
        $schoolId = $ignoreId
            ? Enseignant::withoutGlobalScopes()->where('id_enseignant', $ignoreId)->value('id_ecole')
            : (session('idEcole') ?: Auth::user()->idEcole);

        if ($request->filled('telephone')) {
            $request->merge(['telephone' => Telephone::normalize($request->input('telephone'), $schoolId)]);
        }

        return $request->validate($this->reglesEnseignant($schoolId, $ignoreId) + [
            'avatar' => 'nullable|image|mimes:jpg,jpeg,png,webp,gif|max:5120',
        ] + \App\Support\Modulaire\CarriereEnseignant::regles());
    }

    /** Carrière (grade, échelon, volume horaire...) : établissement à formation modulaire ou lycée public. */
    protected function enregistrerCarriere(Request $request, Enseignant $enseignant, array $data): void
    {
        if ($request->has('etp') && \App\Support\Modulaire\CarriereEnseignant::ecoleCourante()) {
            \App\Support\Modulaire\CarriereEnseignant::enregistrer($enseignant, $data['etp'] ?? []);
        }
    }

    /** Règles communes au formulaire et à l'import Excel. */
    protected function reglesEnseignant(?int $schoolId, ?int $ignoreId = null): array
    {
        $ecole = $schoolId ? \App\Models\Ecole::withoutGlobalScopes()->find($schoolId) : Auth::user()->ecole;
        $contratsAutorises = implode(',', array_keys($this->contratsAutorises($ecole)));

        return [
            'nom_prenom' => 'required|string|max:200',
            'genre' => 'nullable|string|in:Feminin,Masculin,Féminin',
            'email' => [
                'nullable',
                'email',
                'max:255',
                Rule::unique('enseignants', 'email_enseignant')
                    ->where(fn ($query) => $query->where('id_ecole', $schoolId))
                    ->ignore($ignoreId, 'id_enseignant'),
            ],
            'telephone' => [
                'required',
                new PaysPhone($schoolId),
                Rule::unique('enseignants', 'telephone_enseignant')
                    ->where(fn ($query) => $query->where('id_ecole', $schoolId))
                    ->ignore($ignoreId, 'id_enseignant'),
            ],
            'date_naissance' => 'nullable|date',
            'lieu_naissance' => 'nullable|string|max:100',
            'diplome' => 'nullable|string|max:100',
            'type_contrat' => 'nullable|string|in:' . $contratsAutorises,
            'salaire' => 'nullable|numeric|min:0',
            'salaire_mois_mode' => 'nullable|integer|in:9,12',
            'duree_contrat' => 'nullable|string|max:100',
            'nombre_heure' => 'nullable|numeric|min:0',
            'prix_heure' => 'nullable|numeric|min:0',
            'taux_heure_sup' => 'nullable|integer|min:0|max:1000000',
            'grade_universitaire' => 'nullable|string|in:'.implode(',', array_keys(\App\Support\Universite\ServiceEnseignants::GRADES)),
            'matricule' => ['nullable', 'string', 'max:100', Rule::unique('enseignants', 'matricule')->ignore($ignoreId, 'id_enseignant')],
            'statut_matrimonial' => 'nullable|string|max:50',
            'nombre_enfants' => 'nullable|integer|min:0',
            'pere_nom_prenom' => 'nullable|string|max:255',
            'mere_nom_prenom' => 'nullable|string|max:255',
            'specialite' => 'nullable|string|max:255',
            'service_employeur' => 'nullable|string|max:255',
            'anciennete_annees' => 'nullable|integer|min:0',
        ];
    }

    protected function contratsAutorises($ecole): array
    {
        $statut = strtolower((string) ($ecole->statut ?? ''));
        $type = strtolower((string) ($ecole->typeEcole ?? ''));
        $isPublic = str_contains($statut, 'public') || str_contains($type, 'public');
        $isPrivate = str_contains($statut, 'priv') || str_contains($type, 'priv');

        if ($isPublic && !$isPrivate) {
            return ['FONCTIONNAIRE' => 'FONCTIONNAIRE', 'VCT' => 'VCT'];
        }

        return ['CDI' => 'CDI', 'CDD' => 'CDD', 'VCT' => 'VCT'];
    }

    private function teacherProgrammeProgress(Enseignant $enseignant, $lignesClasses)
    {
        // Leçons du programme officiel, matières en double comprises (même nom, autre id).
        $leconsParClasseMatiere = ProgrammeLecons::parClasseMatiere($lignesClasses);

        return $lignesClasses->map(function ($ligne) use ($enseignant, $leconsParClasseMatiere) {
            $lessons = $leconsParClasseMatiere->get($ligne->id_classe . '_' . $ligne->id_matiere, collect());

            $completedIds = $enseignant->emargements()
                ->where('id_classe', $ligne->id_classe)
                ->where('id_matiere', $ligne->id_matiere)
                ->where('valide', 1)
                ->pluck('id_lecon')
                ->filter()
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values();

            $total = $lessons->count();
            $completed = $lessons->whereIn('id_lecon', $completedIds)->count();
            $next = $lessons->first(fn ($lesson) => !$completedIds->contains((int) $lesson->id_lecon));

            return [
                'classe' => $ligne->classe,
                'matiere' => $ligne->matiere,
                'total' => $total,
                'completed' => $completed,
                'percent' => $total > 0 ? round(($completed / $total) * 100, 1) : 0,
                'next' => $next,
            ];
        });
    }

    /**
     * Supérieur : enseignements de l'année (heures par classe, élément et type de cours), dernières séances et service.
     * Null pour les autres établissements, dont la fiche ne change pas.
     */
    private function licence(Enseignant $enseignant): ?array
    {
        $ecole = $enseignant->ecole;
        if (!$ecole?->estSuperieur() || !\App\Support\Universite\ServiceEnseignants::ecoleConcernee($ecole)) {
            return null;
        }
        $annee = \App\Support\AnneeAffichee::annee((int) $ecole->idEcole);
        $seances = \App\Models\LmdSeance::withoutGlobalScopes()->with(['ecue', 'classe'])->where('id_enseignant', $enseignant->id_enseignant)
            ->where('id_annee', $annee?->id_anneeScolaire)->orderByDesc('date_seance')->get();
        $enseignements = $seances->where('valide', true)->groupBy(fn ($s) => $s->id_classe.'-'.$s->id_ecue)->map(fn ($groupe) => [
            'classe' => $groupe->first()->classe?->nom_classe,
            'ecue' => $groupe->first()->ecue?->intitule,
            'par_type' => collect(\App\Support\Universite\ServiceEnseignants::TYPES)->map(fn ($l, $t) => (float) $groupe->where('type', $t)->sum('heures'))->all(),
        ])->values();

        return [
            'annee' => $annee,
            'grade' => \App\Support\Universite\ServiceEnseignants::GRADES[$enseignant->grade_universitaire ?? ''] ?? null,
            'enseignements' => $enseignements,
            'seances' => $seances->take(10),
            'bilan' => $annee ? \App\Support\Universite\ServiceEnseignants::bilan($enseignant, $annee, \App\Support\Universite\ServiceEnseignants::grille($ecole)) : null,
            'tutelle' => \App\Support\Universite\ReglesLmd::lire($ecole)['tutelle'],
        ];
    }

    private function monthlySalaryBulletin(Enseignant $enseignant): array
    {
        $date = now()->startOfMonth();
        $month = $date->format('m');
        $year = $date->format('Y');
        $contract = strtoupper((string) $enseignant->type_contrat_enseignant);
        $source = $this->defaultSalarySource($enseignant);
        $paymentType = $contract === 'VCT' ? $source : 'mensuel';
        $reference = 'SAL-' . strtoupper($paymentType) . '-' . $year . '-' . $month . '-' . $enseignant->id_enseignant;
        $periodStart = $date->copy()->startOfDay();
        $periodEnd = $date->copy()->endOfMonth()->endOfDay();
        $hours = 0.0;

        $vacations = $contract === 'VCT' && $source === 'cours_lmd'
            ? \App\Support\Universite\ServiceEnseignants::vacations($enseignant, (int) $year, (int) $month)
            : null;
        if ($vacations) {
            $hours = $vacations['heures'];
        } elseif ($contract === 'VCT' && $source === 'presence') {
            $hours = (float) $enseignant->presences()
                ->where('valide', 1)
                ->whereBetween('date_presence', [$periodStart, $periodEnd])
                ->sum('nombre_heure');
        } elseif ($contract === 'VCT') {
            $hours = (float) $enseignant->emargements()
                ->where('valide', 1)
                ->whereBetween('date_emargement', [$periodStart, $periodEnd])
                ->sum('nombre_heure');
        }

        $amountDue = $vacations ? $vacations['montant'] : ($contract === 'VCT'
            ? $hours * (float) ($enseignant->prix_heure ?? 0)
            : $this->monthlyFixedSalaryDue($enseignant, $source, $periodStart, (float) ($enseignant->salaire_enseignant ?? 0)));

        $salary = Salaire::with('lignes')
            ->where('reference', $reference)
            ->first();
        $paid = (float) ($salary?->lignes->sum('montant_verse') ?? 0);
        $remaining = max($amountDue - $paid, 0);

        return [
            'managed_by_school' => in_array($contract, ['CDI', 'CDD', 'VCT'], true),
            'month' => $month,
            'year' => $year,
            'source' => $source,
            'label' => Carbon::create((int) $year, (int) $month, 1)->locale('fr')->translatedFormat('F Y'),
            'hours' => $hours,
            'amount_due' => $amountDue,
            'paid' => $paid,
            'remaining' => $remaining,
            'status' => $remaining <= 0 && $amountDue > 0 ? 'Payé' : ($paid > 0 ? 'Partiel' : 'À payer'),
            'reference' => $reference,
            'salary' => $salary,
            'detail' => $vacations['detail'] ?? null,
            'complementaires' => $source === 'cours_lmd' && \App\Support\Universite\ServiceEnseignants::estPermanent($enseignant)
                ? \App\Support\Universite\ServiceEnseignants::complementaires($enseignant, (int) $year, (int) $month)
                : null,
        ];
    }

    private function defaultSalarySource(Enseignant $enseignant): string
    {
        // Supérieur : les heures viennent des séances de cours de la licence.
        if ($enseignant->ecole?->estSuperieur() && \App\Support\Universite\ServiceEnseignants::ecoleConcernee($enseignant->ecole)) {
            return 'cours_lmd';
        }

        $type = str($enseignant->ecole?->typeEcole ?? '')->lower()->ascii()->toString();

        return str_contains($type, 'fondamentale i') && !str_contains($type, 'fondamentale ii')
            ? 'presence'
            : 'emargement';
    }

    private function monthlyFixedSalaryDue(Enseignant $enseignant, string $source, Carbon $monthStart, float $monthlySalary): float
    {
        $annee = AnneeScolaire::withoutGlobalScopes()
            ->where(function ($query) use ($enseignant) {
                $query->where('id_ecole', $enseignant->id_ecole)->orWhereNull('id_ecole');
            })
            ->where('date_debut', '<=', $monthStart->toDateString())
            ->where('date_fin', '>=', $monthStart->toDateString())
            ->orderByRaw('id_ecole IS NULL')
            ->orderByDesc('id_anneeScolaire')
            ->first();

        if (!$annee || !$this->teacherHasSalaryActivity($enseignant, $source, $annee)) {
            return 0.0;
        }

        $monthsCount = (int) ($enseignant->salaire_mois_mode ?: 12);
        $monthsCount = in_array($monthsCount, [9, 12], true) ? $monthsCount : 12;
        $academicStart = Carbon::parse($annee->date_debut ?: now()->startOfYear())->startOfMonth();
        $start = $monthsCount === 9
            ? $this->firstSalaryActivityMonth($enseignant, $source, $annee)
            : $academicStart;

        if (!$start) {
            return 0.0;
        }

        if ($start->lt($academicStart)) {
            $start = $academicStart;
        }

        $end = Carbon::parse($annee->date_fin ?: $start->copy()->addMonthsNoOverflow(11))->startOfMonth();

        $allowed = collect(range(0, $monthsCount - 1))
            ->map(fn (int $offset) => $start->copy()->addMonthsNoOverflow($offset)->startOfMonth())
            ->filter(fn (Carbon $date) => $date->lte($end))
            ->map(fn (Carbon $date) => $date->format('Y-m'))
            ->contains($monthStart->format('Y-m'));

        return $allowed ? $monthlySalary : 0.0;
    }

    private function firstSalaryActivityMonth(Enseignant $enseignant, string $source, AnneeScolaire $annee): ?Carbon
    {
        if ($source === 'cours_lmd') {
            $date = \App\Models\LmdSeance::withoutGlobalScopes()->where('id_enseignant', $enseignant->id_enseignant)->where('valide', true)
                ->where('id_annee', $annee->id_anneeScolaire)->min('date_seance');

            return $date ? Carbon::parse($date)->startOfMonth() : null;
        }
        $relation = $source === 'presence' ? $enseignant->presences() : $enseignant->emargements();
        $dateColumn = $source === 'presence' ? 'date_presence' : 'date_emargement';
        $date = $relation
            ->where('valide', 1)
            ->where('id_anneeScolaire', $annee->id_anneeScolaire)
            ->min($dateColumn);

        return $date ? Carbon::parse($date)->startOfMonth() : null;
    }

    private function teacherHasSalaryActivity(Enseignant $enseignant, string $source, AnneeScolaire $annee): bool
    {
        if ($source === 'cours_lmd') {
            return \App\Models\LmdSeance::withoutGlobalScopes()->where('id_enseignant', $enseignant->id_enseignant)->where('valide', true)
                ->where('id_annee', $annee->id_anneeScolaire)->exists();
        }
        $relation = $source === 'presence' ? $enseignant->presences() : $enseignant->emargements();

        return $relation
            ->where('valide', 1)
            ->where('id_anneeScolaire', $annee->id_anneeScolaire)
            ->exists();
    }

    protected function mapFields(array $data): array
    {
        // Seuls le nom et le téléphone sont obligatoires : le reste peut manquer.
        $data['type_contrat'] = ($data['type_contrat'] ?? null) ?: null;
        $isPublic = $data['type_contrat'] === 'FONCTIONNAIRE';
        $isSalariedPrivateContract = in_array($data['type_contrat'], ['CDI', 'CDD'], true);

        $mapped = [
            'nom_prenom_enseignant' => $data['nom_prenom'],
            'genre_enseignant' => ($data['genre'] ?? null) === 'Féminin' ? 'Feminin' : (($data['genre'] ?? null) ?: null),
            'email_enseignant' => ($data['email'] ?? null) ?: null,
            'telephone_enseignant' => $data['telephone'],
            'date_naissance_enseignant' => ($data['date_naissance'] ?? null) ?: null,
            'lieu_naissance_enseignant' => ($data['lieu_naissance'] ?? null) ?: null,
            'diplome_enseignant' => ($data['diplome'] ?? null) ?: null,
            'type_contrat_enseignant' => $data['type_contrat'],
            'matricule' => $data['matricule'],
            'salaire_enseignant' => $isSalariedPrivateContract ? ($data['salaire'] ?? null) : null,
            // Colonne NOT NULL (défaut 12 en base) : on garde une valeur même hors CDI/CDD,
            // où le champ n'est simplement pas exploité ailleurs (cf. monthlySalaryDue()).
            'salaire_mois_mode' => $isSalariedPrivateContract ? (int) ($data['salaire_mois_mode'] ?? 12) : 12,
            'duree_contrat' => (!$isPublic && $data['type_contrat'] === 'CDD') ? ($data['duree_contrat'] ?? null) : null,
            'nombre_heure' => (!$isPublic && $data['type_contrat'] === 'VCT') ? ($data['nombre_heure'] ?? null) : null,
            'prix_heure' => (!$isPublic && $data['type_contrat'] === 'VCT') ? ($data['prix_heure'] ?? null) : null,
            'specialite' => $data['specialite'] ?? null,
            'statut_matrimonial' => $isPublic ? ($data['statut_matrimonial'] ?? null) : null,
            'nombre_enfants' => $isPublic ? ($data['nombre_enfants'] ?? 0) : null,
            'pere_nom_prenom' => $isPublic ? ($data['pere_nom_prenom'] ?? null) : null,
            'mere_nom_prenom' => $isPublic ? ($data['mere_nom_prenom'] ?? null) : null,
            'service_employeur' => $isPublic ? ($data['service_employeur'] ?? null) : null,
            'anciennete_annees' => $isPublic ? ($data['anciennete_annees'] ?? 0) : null,
        ];

        // Taux de l'heure supplémentaire (CDI/CDD d'un IFP privé) : seulement si le formulaire l'a envoyé.
        if (array_key_exists('taux_heure_sup', $data) && \App\Support\SchemaExiste::colonne('enseignants', 'taux_heure_sup')) {
            $mapped['taux_heure_sup'] = $isSalariedPrivateContract && $data['taux_heure_sup'] !== null && $data['taux_heure_sup'] !== '' ? (int) $data['taux_heure_sup'] : null;
        }

        // Grade universitaire (supérieur) : seulement si le formulaire l'a envoyé.
        if (array_key_exists('grade_universitaire', $data) && \App\Support\SchemaExiste::colonne('enseignants', 'grade_universitaire')) {
            $mapped['grade_universitaire'] = $data['grade_universitaire'] ?: null;
        }

        foreach (['avatar_enseignant', 'pwd', 'id_ecole'] as $optionalField) {
            if (array_key_exists($optionalField, $data)) {
                $mapped[$optionalField] = $data[$optionalField];
            }
        }

        return $mapped;
    }

    protected function generateMatricule(array $data): string
    {
        // Date, genre, lieu et contrat sont facultatifs : on complète ce qui manque.
        $age = !empty($data['date_naissance']) ? \Carbon\Carbon::parse($data['date_naissance'])->age : '';
        $genre = strtoupper(substr((string) ($data['genre'] ?? ''), 0, 1)) ?: 'X';
        $lieu = strtoupper(substr(preg_replace('/\s+/', '', (string) ($data['lieu_naissance'] ?? '')), 0, 3)) ?: 'XXX';
        $contrat = strtoupper(substr((string) ($data['type_contrat'] ?? ''), 0, 3)) ?: 'ENS';
        $matricule = 'Mle' . $age . $genre . '-' . $lieu . '-' . $contrat;

        // Le matricule est unique : suffixe si déjà pris.
        $base = $matricule;
        for ($i = 2; Enseignant::withoutGlobalScopes()->where('matricule', $matricule)->exists(); $i++) {
            $matricule = $base . '-' . $i;
        }

        return $matricule;
    }

    protected function storeAvatar(Request $request, ?string $currentAvatar = null): ?string
    {
        if (!$request->hasFile('avatar')) {
            return $currentAvatar ?: 'assets/images/avatars/avatar-1.png';
        }

        $directory = public_path('images_enseignant');
        if (!File::exists($directory)) {
            File::makeDirectory($directory, 0755, true);
        }

        $file = $request->file('avatar');
        $name = \App\Support\FichierTeleverse::nom($file, 'enseignant_', \App\Support\FichierTeleverse::IMAGES, 'avatar');
        $file->move($directory, $name);

        return 'images_enseignant/' . $name;
    }

    protected function authorizeEnseignant(Enseignant $enseignant): void
    {
        $user = Auth::user();
        if ($user->droit === 'SupAdmin') {
            return;
        }

        if ($user->droit === 'DAE') {
            $school = \App\Models\Ecole::withoutGlobalScopes()->find($enseignant->id_ecole);
            if ($school && $school->id_academie === $user->id_academie) {
                return;
            }
        }

        if ($user->droit === 'DCAP') {
            $school = \App\Models\Ecole::withoutGlobalScopes()->find($enseignant->id_ecole);
            if ($school && $school->id_cap === $user->id_cap) {
                return;
            }
        }

        if ($user->id_enseignant === $enseignant->id_enseignant) {
            return;
        }

        if (in_array($user->droit, ['Admin', 'Gestionnaire'], true) && (session('idEcole') ?: $user->idEcole) === $enseignant->id_ecole) {
            return;
        }

        abort(403, 'Accès non autorisé');
    }

    protected function authorizeTeacherManagement(string $action): void
    {
        $user = Auth::user();

        if ($user->droit === 'SupAdmin') {
            return;
        }

        $permissions = [
            'create' => ['enseignants_creation', 'enseignants_création'],
            'update' => ['enseignants_modification'],
            'archive' => ['enseignants_archiver_ou_reactiver', 'enseignants_archiver ou réactiver'],
            'delete' => ['enseignants_supprimer'],
        ][$action] ?? [];

        if ($user->userHasAnyPermission($permissions)) {
            return;
        }

        abort(403, 'Permission insuffisante.');
    }
}
