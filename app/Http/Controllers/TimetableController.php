<?php

namespace App\Http\Controllers;

use App\Support\GrilleEmploiDuTemps;
use App\Models\EmploiDuTemps;
use App\Models\Classe;
use App\Models\Enseignant;
use App\Models\Matiere;
use App\Models\AnneeScolaire;
use App\Models\Ecole;
use App\Models\LigneClasse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Barryvdh\DomPDF\Facade\Pdf;

class TimetableController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::user();
        $idEcole = session('idEcole') ?: $user->idEcole;
        $isTeacher = $user->droit === 'enseignant';
        $canEditTimetable = !$isTeacher && ($user->droit === 'SupAdmin' || $user->userHasPermission('planning_creation'));

        // Reset filter if requested
        if ($request->has('reset')) {
            session()->forget(['timetable_id_classe', 'timetable_id_annee']);
            return redirect()->route('pedagogie.timetable');
        }

        // Store selected options in session when coming from filter POST form
        if ($request->isMethod('post')) {
            if ($request->filled('id_classe')) {
                $this->authorizeClasseForTimetable((int) $request->input('id_classe'));
                session(['timetable_id_classe' => $request->input('id_classe')]);
            }
            if ($request->has('id_annee')) {
                session(['timetable_id_annee' => $request->input('id_annee')]);
            }
            return redirect()->route('pedagogie.timetable');
        }

        $id_classe = session('timetable_id_classe');
        $id_annee = session('timetable_id_annee') ?: \App\Support\AnneeAffichee::id();

        $classes = Classe::query()
            ->when($isTeacher, function ($query) use ($user) {
                $query->whereIn('id_classe', LigneClasse::where('id_enseignants', $user->id_enseignant)->pluck('id_classe')
                    ->merge(\App\Models\AffectationModule::where('id_enseignant', $user->id_enseignant)->pluck('id_classe')));
            })
            ->when($user->droit !== 'SupAdmin', fn ($query) => $query->where('idEcole', $idEcole))
            ->orderBy('nom_classe')
            ->get();
        // Cohortes modulaires de l'année de la grille seulement (pas les promotions sorties).
        $classes = \App\Support\ClassesAnnee::pourListe($classes, $id_classe, $id_annee);
        $annees = AnneeScolaire::orderByDesc('date_debut')->get();
        // Seulement les matières des classes de l'école (catalogue franco-arabe,
        // classique ou École de Santé selon l'école).
        $matieres = Matiere::query()
            ->when($user->droit !== 'SupAdmin', fn ($query) => $query->whereIn('id_matiere', LigneClasse::whereIn('id_classe', $classes->pluck('id_classe'))->pluck('id_matiere')))
            ->orderBy('nom_matiere')
            ->get();
        $enseignants = Enseignant::query()
            ->where('is_deleted', 0)
            ->when($user->droit !== 'SupAdmin', fn ($query) => $query->where('id_ecole', $idEcole))
            ->orderBy('nom_prenom_enseignant')
            ->get();
        $ecole = $idEcole ? Ecole::withoutGlobalScopes()->find($idEcole) : null;

        if ($isTeacher) {
            if (!$id_classe && $classes->isNotEmpty()) {
                $id_classe = $classes->first()->id_classe;
                session(['timetable_id_classe' => $id_classe]);
            }
            if (!$id_annee && $annees->isNotEmpty()) {
                $id_annee = (\App\Support\AnneeAffichee::annee() ?? $annees->first())->id_anneeScolaire;
                session(['timetable_id_annee' => $id_annee]);
            }
        }

        $timetable = [];
        $selectedClasse = $id_classe ? $classes->firstWhere('id_classe', (int) $id_classe) : null;
        if ($isTeacher && !$selectedClasse && $classes->isNotEmpty()) {
            $id_classe = $classes->first()->id_classe;
            session(['timetable_id_classe' => $id_classe]);
            $selectedClasse = $classes->first();
        }
        $selectedAnnee = $id_annee ? $annees->firstWhere('id_anneeScolaire', (int) $id_annee) : null;
        $lignesClasse = collect();
        $matieresForGrid = $matieres;
        $teacherSuggestionMap = [];

        if ($selectedClasse && $selectedClasse->estModulaire()) {
            // Cohorte modulaire : les modules de la filière (valeur « M{id} »), formateur proposé.
            [$matieresForGrid, $teacherSuggestionMap] = $this->coursDeLaCohorte($selectedClasse, $isTeacher ? (int) $user->id_enseignant : null);
        } elseif ($selectedClasse) {
            $lignesClasse = LigneClasse::with(['matiere', 'enseignant'])
                ->where('id_classe', $selectedClasse->id_classe)
                ->when($isTeacher, fn ($query) => $query->where('id_enseignants', $user->id_enseignant))
                ->orderBy('id_ligneclasse')
                ->get();

            // Seulement les matières de la classe (rien d'autre si elle n'en a pas encore).
            $matieresForGrid = $lignesClasse
                ->pluck('matiere')
                ->filter()
                ->unique('id_matiere')
                ->values();

            if ($lignesClasse->isNotEmpty()) {

                $teacherSuggestionMap = $lignesClasse
                    ->filter(fn ($ligne) => $ligne->id_matiere && $ligne->id_enseignants)
                    ->mapWithKeys(fn ($ligne) => [(string) $ligne->id_matiere => (string) $ligne->id_enseignants])
                    ->all();
            }
        }

        if ($id_classe && $id_annee) {
            $timetable = EmploiDuTemps::with(['matiere', 'module', 'enseignant'])
                ->where('id_classe', $id_classe)
                ->where('id_annee_scolaire', $id_annee)
                ->when($isTeacher, fn ($query) => $query->where('id_enseignant', $user->id_enseignant))
                ->get()
                ->groupBy('jour');
        }

        // Also fetch all courses for inline list edit
        $coursesList = collect();
        if ($id_classe && $id_annee) {
            $coursesList = EmploiDuTemps::with(['matiere', 'module', 'enseignant'])
                ->where('id_classe', $id_classe)
                ->where('id_annee_scolaire', $id_annee)
                ->when($isTeacher, fn ($query) => $query->where('id_enseignant', $user->id_enseignant))
                ->get();
        }

        // Un cours déjà placé garde sa matière dans la liste (même retirée depuis de la classe),
        // sinon l'enregistrement de la grille l'effacerait.
        if ($selectedClasse && !$selectedClasse->estModulaire()) {
            $matieresForGrid = $matieresForGrid->merge($coursesList->pluck('matiere')->filter())->unique('id_matiere')->values();
        }

        // Grille : horaires des lignes et récréations enregistrés en base, et une case pour chaque cours
        // (y compris ceux saisis sur l'application mobile, à des heures libres).
        $disposition = $id_classe && $id_annee
            ? GrilleEmploiDuTemps::disposer((int) $id_classe, (int) $id_annee, collect($timetable)->flatten(1))
            : ['lignes' => array_fill_keys(array_slice(GrilleEmploiDuTemps::LIGNES, 0, GrilleEmploiDuTemps::LIGNES_MIN), []), 'horaires' => [], 'recreations' => [], 'placement' => []];
        $recesses = $disposition['recreations'];
        $recessesJours = $disposition['recreations_jours'] ?? [];
        $storedHourRows = $disposition['horaires'];
        $lignesGrille = array_keys($disposition['lignes']);
        $placement = $disposition['placement'];

        // Impressions groupées (formation modulaire) : filières qui ont des cohortes.
        $filieresEdt = !$isTeacher && $idEcole ? \App\Models\Filiere::where('id_ecole', $idEcole)
            ->whereIn('id_filiere', Classe::where('idEcole', $idEcole)->where('mode_evaluation', Classe::MODE_MODULAIRE)->whereNotNull('id_filiere')->pluck('id_filiere'))
            ->orderBy('nom_filiere')->get(['id_filiere', 'nom_filiere', 'code']) : collect();

        $edtIndividuel = \App\Support\EmploiDuTempsIndividuel::concerne($idEcole ? (int) $idEcole : null);

        // Affectation des enseignants par matière, en une fois (emplois du temps importés sans enseignants).
        $matieresEdt = $canEditTimetable && !$isTeacher && $selectedClasse && $selectedAnnee && !$selectedClasse->estModulaire() && $coursesList->isNotEmpty()
            ? app(\App\Services\EmploiDuTemps\ImportEmploiDuTemps::class)->matieresDeLEmploi($selectedClasse, (int) (is_object($selectedAnnee) ? $selectedAnnee->id_anneeScolaire : $selectedAnnee))
            : [];

        return view('pedagogie.timetable', compact('matieresEdt', 'edtIndividuel', 'filieresEdt', 'classes', 'annees', 'timetable', 'coursesList', 'matieres', 'matieresForGrid', 'enseignants', 'selectedClasse', 'selectedAnnee', 'ecole', 'recesses', 'recessesJours', 'storedHourRows', 'lignesGrille', 'placement', 'lignesClasse', 'teacherSuggestionMap', 'canEditTimetable', 'isTeacher'));
    }

    public function store(Request $request)
    {
        $this->normaliserHeures($request);
        $this->ensureCanManageTimetable();

        $data = $request->validate([
            'id_classe' => 'required',
            'id_matiere' => 'required',
            'id_enseignant' => 'nullable',
            'id_annee_scolaire' => 'required',
            'jour' => 'required',
            'heure_debut' => 'required|date_format:H:i',
            'heure_fin' => 'required|date_format:H:i|after:heure_debut',
        ]);

        $classe = $this->authorizeClasseForTimetable((int) $data['id_classe']);
        $data = $this->coursValide($classe, $data);

        $course = EmploiDuTemps::create($data);

        if ($request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Cours ajouté à l\'emploi du temps.',
                'course' => $course->load(['matiere', 'module', 'enseignant'])
            ]);
        }

        return back()->with('success', 'Cours ajouté à l\'emploi du temps.');
    }

    public function update(Request $request, $id)
    {
        $this->normaliserHeures($request);
        $this->ensureCanManageTimetable();

        $data = $request->validate([
            'id_classe' => 'required',
            'id_matiere' => 'required',
            'id_enseignant' => 'nullable',
            'id_annee_scolaire' => 'required',
            'jour' => 'required',
            'heure_debut' => 'required|date_format:H:i',
            'heure_fin' => 'required|date_format:H:i|after:heure_debut',
        ]);

        $course = $this->authorizeCourseForTimetable((int) $id);
        $classe = $this->authorizeClasseForTimetable((int) $data['id_classe']);
        $course->update($this->coursValide($classe, $data));

        if ($request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Cours mis à jour.',
                'course' => $course->load(['matiere', 'module', 'enseignant'])
            ]);
        }

        return back()->with('success', 'Cours mis à jour.');
    }

    public function destroy(Request $request, $id)
    {
        $this->ensureCanManageTimetable();

        $this->authorizeCourseForTimetable((int) $id);
        EmploiDuTemps::destroy($id);

        if ($request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Cours supprimé.'
            ]);
        }

        return back()->with('success', 'Cours supprimé.');
    }

    public function saveGrid(Request $request)
    {
        $this->ensureCanManageTimetable();

        $id_classe = session('timetable_id_classe');
        $id_annee = session('timetable_id_annee') ?: \App\Support\AnneeAffichee::id();

        if (!$id_classe || !$id_annee) {
            return back()->with('error', 'Sélectionnez d\'abord une classe et une année scolaire.');
        }

        $classeGrille = $this->authorizeClasseForTimetable((int) $id_classe);

        $slots = $request->input('slots', []);
        if ($erreur = $this->verifierCoursGrille($classeGrille, (int) $id_annee, (array) $slots)) {
            return back()->with('error', $erreur);
        }

        $hourRows = [];

        foreach ($slots as $jour => $heuresData) {
            foreach ($heuresData as $heureKey => $data) {
                $id = $data['id'] ?? null;
                $id_matiere = $data['id_matiere'] ?? null;
                $id_enseignant = $data['id_enseignant'] ?? null;
                // Cohorte : « M{id} » désigne un module ; la matière reste vide.
                $id_module = \App\Support\Modulaire\Cours::module($id_matiere);
                $colonnesCours = $id_module ? ['id_matiere' => null, 'id_module' => $id_module] : ['id_matiere' => $id_matiere, 'id_module' => null];
                $heure_debut = GrilleEmploiDuTemps::normaliserHeure($data['heure_debut'] ?? null);
                $heure_fin = GrilleEmploiDuTemps::normaliserHeure($data['heure_fin'] ?? null);

                if (!empty($id_matiere) && $heure_debut && $heure_fin && !isset($hourRows[$heureKey])) {
                    $hourRows[$heureKey] = [
                        'debut' => $heure_debut,
                        'fin' => $heure_fin,
                    ];
                }

                if ($id) {
                    // Ignore any slot id that doesn't actually belong to the
                    // classe this grid was verified for above — a forged
                    // payload could otherwise smuggle in a foreign course id.
                    $course = EmploiDuTemps::find($id);
                    if (!$course || (int) $course->id_classe !== (int) $id_classe) {
                        continue;
                    }

                    if (empty($id_matiere)) {
                        // User cleared the slot
                        $course->delete();
                    } else {
                        // Update existing slot
                        $course->update($colonnesCours + [
                            'id_enseignant' => $id_enseignant ?: null,
                            'heure_debut' => $heure_debut,
                            'heure_fin' => $heure_fin,
                        ]);
                    }
                } else {
                    if (!empty($id_matiere)) {
                        // Create new slot
                        EmploiDuTemps::create($colonnesCours + [
                            'id_classe' => $id_classe,
                            'id_annee_scolaire' => $id_annee,
                            'id_enseignant' => $id_enseignant ?: null,
                            'jour' => $jour,
                            'heure_debut' => $heure_debut,
                            'heure_fin' => $heure_fin,
                        ]);
                    }
                }
            }
        }

        // Horaire d'une ligne : celui de la colonne Horaire s'il est envoyé (une case
        // décalée par une récréation d'un seul jour ne change pas l'heure de la ligne).
        foreach ((array) $request->input('lignes', []) as $cle => $ligne) {
            if (!isset($hourRows[$cle]) || !is_array($ligne)) {
                continue;
            }
            $debut = GrilleEmploiDuTemps::normaliserHeure($ligne['debut'] ?? null);
            $fin = GrilleEmploiDuTemps::normaliserHeure($ligne['fin'] ?? null);
            if ($debut && $fin) {
                $hourRows[$cle] = ['debut' => $debut, 'fin' => $fin];
            }
        }

        // Lignes sans cours gardées (une heure vidée ne disparaît plus de la grille), sauf celles retirées.
        foreach ((array) $request->input('lignes', []) as $cle => $ligne) {
            if (isset($hourRows[$cle]) || !is_array($ligne) || empty($ligne['garder'])) {
                continue;
            }
            $debut = GrilleEmploiDuTemps::normaliserHeure($ligne['debut'] ?? null);
            $fin = GrilleEmploiDuTemps::normaliserHeure($ligne['fin'] ?? null);
            if ($debut && $fin) {
                $hourRows[$cle] = ['debut' => $debut, 'fin' => $fin];
            }
        }

        // Récréation d'une ligne absente de la grille : ignorée (elle irait sinon à la ligne ajoutée).
        $recreations = array_intersect_key((array) $request->input('recesses', []), $hourRows);
        // Récréation de certains jours seulement (« Mercredi,Jeudi ») ; vide = tous les jours.
        $recreationsJours = GrilleEmploiDuTemps::joursValides(array_intersect_key((array) $request->input('recesses_jours', []), $hourRows));
        $message = 'Emploi du temps enregistré avec succès.';
        if ($apres = $request->input('inserer_apres')) {
            $ajout = GrilleEmploiDuTemps::insererApres($hourRows, $recreations, (string) $apres, $request->input('inserer_position') === 'avant_pause');
            if ($ajout === null) {
                GrilleEmploiDuTemps::enregistrer((int) $id_classe, (int) $id_annee, $hourRows, $recreations, $recreationsJours);

                return back()->with('error', 'Impossible d\'ajouter une heure : la grille compte déjà '.count(GrilleEmploiDuTemps::LIGNES).' lignes.');
            }
            [$hourRows, $nouvelle, $recreationsApres, $cleNouvelle] = $ajout;
            // Avant la pause : la pause (et ses jours) passe après la nouvelle heure.
            if (!isset($recreationsApres[$apres]) && isset($recreationsJours[$apres])) {
                $recreationsJours[$cleNouvelle] = $recreationsJours[$apres];
                unset($recreationsJours[$apres]);
            }
            $recreations = $recreationsApres;
            GrilleEmploiDuTemps::enregistrer((int) $id_classe, (int) $id_annee, $hourRows, $recreations, $recreationsJours);

            // La page revient en modification, sur la nouvelle heure : on continue directement.
            return back()->with('edt_edition', ['debut' => $nouvelle['debut'], 'fin' => $nouvelle['fin']]);
        }

        GrilleEmploiDuTemps::enregistrer((int) $id_classe, (int) $id_annee, $hourRows, $recreations, $recreationsJours);

        return back()->with('success', $message);
    }

    public function downloadPDF(Request $request)
    {
        $id_classe = session('timetable_id_classe');
        $id_annee = session('timetable_id_annee') ?: \App\Support\AnneeAffichee::id();
        
        if (!$id_classe || !$id_annee) {
            return back()->with('error', "Veuillez d'abord sélectionner une classe et une année scolaire.");
        }

        $user = Auth::user();
        $idEcole = session('idEcole') ?: $user->idEcole;

        $selectedClasse = Classe::findOrFail($id_classe);
        $selectedAnnee = AnneeScolaire::findOrFail($id_annee);
        $ecole = $idEcole ? Ecole::withoutGlobalScopes()->find($idEcole) : null;

        $pdf = Pdf::loadView('pdf.timetable', $this->donneesPdfCohorte($selectedClasse, $selectedAnnee, $ecole, $request,
            $user->droit === 'enseignant' ? (int) $user->id_enseignant : null));
        $pdf->setPaper('a4', 'landscape');
        
        $fichier = 'Emploi_du_temps_' . str_replace(' ', '_', $selectedClasse->nom_classe) . '.pdf';

        // ?affichage=1 : affiché dans la page (aperçu d'un modèle, impression directe).
        return $request->boolean('affichage') ? $pdf->stream($fichier) : $pdf->download($fichier);
    }

    /**
     * Emploi du temps individuel d'un enseignant (toutes ses classes) et son nombre d'heures par semaine.
     * Un enseignant ne voit que le sien ; les autres comptes, ceux des enseignants de leur école.
     */
    public function individuel(Request $request, int $id)
    {
        $user = Auth::user();
        $idEcole = session('idEcole') ?: $user->idEcole;
        abort_unless(in_array($user->droit, ['SupAdmin', 'Admin', 'Gestionnaire', 'enseignant'], true), 403, 'Permission insuffisante.');
        abort_if($user->droit === 'enseignant' && (int) $user->id_enseignant !== $id, 403, 'Permission insuffisante.');
        $enseignant = Enseignant::query()->when($user->droit !== 'SupAdmin', fn ($q) => $q->where('id_ecole', $idEcole))->findOrFail($id);
        abort_unless(\App\Support\EmploiDuTempsIndividuel::concerne((int) $enseignant->id_ecole), 404);
        $idAnnee = (int) ($request->query('annee') ?: session('timetable_id_annee') ?: \App\Support\AnneeAffichee::id((int) $enseignant->id_ecole));
        $annee = AnneeScolaire::findOrFail($idAnnee);
        $ecole = Ecole::withoutGlobalScopes()->find($enseignant->id_ecole);
        $edt = new \App\Support\EmploiDuTempsIndividuel($enseignant, $idAnnee);

        $pdf = Pdf::loadView('pdf.timetable_individuel', [
            'enseignant' => $enseignant, 'annee' => $annee, 'ecole' => $ecole, 'edt' => $edt,
            'signataire' => mb_substr(trim((string) $request->query('signataire', '')), 0, 80) ?: 'Le Directeur des Études',
            'periode' => self::libellePeriode($request->query('du'), $request->query('au')),
        ])->setPaper('a4', 'landscape');
        $fichier = 'EDT_individuel_'.\Illuminate\Support\Str::slug($enseignant->nom_prenom_enseignant).'.pdf';

        return $request->boolean('affichage') ? $pdf->stream($fichier) : $pdf->download($fichier);
    }

    /** Données de la page PDF d'une classe ou cohorte (grille, récréations, modèle, période, signataire). */
    protected function donneesPdfCohorte(Classe $selectedClasse, AnneeScolaire $selectedAnnee, ?Ecole $ecole, Request $request, ?int $seulEnseignant = null, ?Collection $courses = null): array
    {
        $courses ??= EmploiDuTemps::with(['matiere', 'module', 'enseignant'])
            ->where('id_classe', $selectedClasse->id_classe)
            ->where('id_annee_scolaire', $selectedAnnee->id_anneeScolaire)
            ->when($seulEnseignant, fn ($query) => $query->where('id_enseignant', $seulEnseignant))
            ->orderBy('heure_debut')
            ->get();
        $disposition = GrilleEmploiDuTemps::disposer((int) $selectedClasse->id_classe, (int) $selectedAnnee->id_anneeScolaire, $courses);

        return [
            'selectedClasse' => $selectedClasse, 'selectedAnnee' => $selectedAnnee, 'ecole' => $ecole,
            'timetable' => $courses->groupBy('jour'), 'recesses' => $disposition['recreations'], 'recessesJours' => $disposition['recreations_jours'] ?? [],
            'jours' => ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi'],
            'heures' => $disposition['horaires'], 'placement' => $disposition['placement'],
            'modele' => \App\Support\ModelesEdt::normaliser($request->query('modele')), 'couleur' => $request->boolean('couleur'),
            'signataireChoisi' => mb_substr(trim((string) $request->query('signataire', '')), 0, 80) ?: null,
            'periode' => $this->periode($request, $selectedClasse),
        ];
    }

    /**
     * Emploi du temps annuel d'une filière (ou de toutes) : les cohortes en formation l'année choisie, une page
     * chacune, en un seul PDF. Rien à saisir : ce sont les grilles des cohortes.
     */
    public function filiere(Request $request)
    {
        $user = Auth::user();
        abort_unless(in_array($user->droit, ['SupAdmin', 'Admin', 'Gestionnaire'], true), 403, 'Permission insuffisante.');
        $idEcole = (int) (session('idEcole') ?: $user->idEcole);
        abort_unless($idEcole, 404);
        $annee = AnneeScolaire::query()->findOrFail((int) ($request->query('annee') ?: session('timetable_id_annee') ?: \App\Support\AnneeAffichee::id($idEcole)));
        $idFiliere = $request->query('filiere') === 'toutes' ? null : (int) $request->query('filiere');
        $filiere = $idFiliere ? \App\Models\Filiere::where('id_ecole', $idEcole)->findOrFail($idFiliere) : null;
        $ecole = Ecole::withoutGlobalScopes()->find($idEcole);

        $cohortes = \App\Support\ClassesAnnee::pourListe(Classe::with('filiere')->where('idEcole', $idEcole)
            ->where('mode_evaluation', Classe::MODE_MODULAIRE)
            ->when($filiere, fn ($q) => $q->where('id_filiere', $filiere->id_filiere))
            ->orderBy('nom_classe')->get(), null, $annee);
        $cours = EmploiDuTemps::with(['matiere', 'module', 'enseignant'])
            ->whereIn('id_classe', $cohortes->pluck('id_classe'))->where('id_annee_scolaire', $annee->id_anneeScolaire)
            ->orderBy('heure_debut')->get()->groupBy('id_classe');
        $cohortes = $cohortes->filter(fn ($c) => $cours->has($c->id_classe))
            ->sortBy(fn ($c) => [$c->filiere?->nom_filiere ?? '', -(int) $c->promotion, $c->nom_classe])->values();
        if ($cohortes->isEmpty()) {
            return back()->with('error', "Aucune cohorte de cette filière n'a d'emploi du temps pour l'année ".$annee->annee.'.');
        }

        @set_time_limit(180);
        $style = '';
        $pages = [];
        foreach ($cohortes as $cohorte) {
            $html = view('pdf.timetable', $this->donneesPdfCohorte($cohorte, $annee, $ecole, $request, null, $cours->get($cohorte->id_classe)))->render();
            if ($style === '' && preg_match('#<style>(.*?)</style>#s', $html, $m)) {
                $style = $m[1];
            }
            $pages[] = preg_match('#<body[^>]*>(.*)</body>#s', $html, $m) ? $m[1] : '';
        }
        $titre = 'Emploi du temps annuel '.($filiere?->nom_filiere ?? 'toutes filières').' '.$annee->annee;
        $pdf = Pdf::loadView('pdf.timetable_lot', ['titre' => $titre, 'style' => $style, 'pages' => $pages])->setPaper('a4', 'landscape');
        $fichier = \Illuminate\Support\Str::slug($titre, '_').'.pdf';

        return $request->boolean('affichage') ? $pdf->stream($fichier) : $pdf->download($fichier);
    }

    /**
     * Emplois du temps individuels de tous les enseignants qui ont des cours l'année choisie, en un seul PDF :
     * un récapitulatif des heures, puis une page par enseignant (calculée à partir des grilles des classes).
     */
    public function individuels(Request $request)
    {
        $user = Auth::user();
        abort_unless(in_array($user->droit, ['SupAdmin', 'Admin', 'Gestionnaire'], true), 403, 'Permission insuffisante.');
        $idEcole = (int) (session('idEcole') ?: $user->idEcole);
        abort_unless($idEcole && \App\Support\EmploiDuTempsIndividuel::concerne($idEcole), 404);
        $annee = AnneeScolaire::query()->findOrFail((int) ($request->query('annee') ?: session('timetable_id_annee') ?: \App\Support\AnneeAffichee::id($idEcole)));
        $ecole = Ecole::withoutGlobalScopes()->find($idEcole);
        $ids = EmploiDuTemps::query()->where('id_annee_scolaire', $annee->id_anneeScolaire)->whereNotNull('id_enseignant')
            ->whereHas('classe', fn ($q) => $q->where('idEcole', $idEcole))->distinct()->pluck('id_enseignant');
        $enseignants = Enseignant::query()->where('id_ecole', $idEcole)->whereIn('id_enseignant', $ids)->orderBy('nom_prenom_enseignant')->get();
        if ($enseignants->isEmpty()) {
            return back()->with('error', "Aucun enseignant n'a de cours dans les emplois du temps de l'année ".$annee->annee.'.');
        }

        @set_time_limit(180);
        $edts = $enseignants->map(fn ($e) => new \App\Support\EmploiDuTempsIndividuel($e, (int) $annee->id_anneeScolaire));
        $pdf = Pdf::loadView('pdf.timetable_individuels', [
            'edts' => $edts, 'annee' => $annee, 'ecole' => $ecole,
            'signataire' => mb_substr(trim((string) $request->query('signataire', '')), 0, 80) ?: 'Le Directeur des Études',
            'periode' => self::libellePeriode($request->query('du'), $request->query('au')),
        ])->setPaper('a4', 'landscape');
        $fichier = 'EDT_individuels_'.\Illuminate\Support\Str::slug($annee->annee, '_').'.pdf';

        return $request->boolean('affichage') ? $pdf->stream($fichier) : $pdf->download($fichier);
    }

    /** Période d'application (« du … au … ») de l'emploi du temps d'une cohorte modulaire. */
    protected function periode(Request $request, Classe $classe): ?string
    {
        return $classe->estModulaire() ? self::libellePeriode($request->query('du'), $request->query('au')) : null;
    }

    public static function libellePeriode(mixed $du, mixed $au): ?string
    {
        $date = fn ($v) => $v && is_string($v) && strtotime($v) ? date('d/m/Y', strtotime($v)) : null;
        [$du, $au] = [$date($du), $date($au)];

        return match (true) {
            $du && $au => 'du '.$du.' au '.$au,
            (bool) $du => 'à partir du '.$du,
            (bool) $au => 'jusqu\'au '.$au,
            default => null,
        };
    }

    protected function ensureCanManageTimetable(): void
    {
        $user = Auth::user();
        if (!$user || $user->droit === 'enseignant' || ($user->droit !== 'SupAdmin' && !$user->userHasPermission('planning_creation'))) {
            abort(403, 'Permission insuffisante.');
        }
    }

    /**
     * Verifies a classe belongs to the current user's school before it is
     * used to create/modify an EmploiDuTemps row — EmploiDuTemps has no
     * school column/scope of its own, so without this check any account
     * with planning_creation could read or write another school's timetable
     * just by passing a foreign id_classe or a foreign course id.
     */
    protected function authorizeClasseForTimetable(int $idClasse): Classe
    {
        $user = Auth::user();
        if ($user->droit === 'SupAdmin') {
            return Classe::findOrFail($idClasse);
        }

        $idEcole = session('idEcole') ?: $user->idEcole;

        return Classe::where('idEcole', $idEcole)->findOrFail($idClasse);
    }

    /**
     * Cours d'une cohorte modulaire pour la grille : ses modules sous la forme des matières de la grille
     * (id « M{id} »), et le formateur de chaque module comme enseignant proposé. Un enseignant ne voit que ses modules.
     *
     * @return array{0: \Illuminate\Support\Collection, 1: array<string, string>}
     */
    protected function coursDeLaCohorte(Classe $classe, ?int $idEnseignant): array
    {
        $formateurs = \App\Models\AffectationModule::where('id_classe', $classe->id_classe)->pluck('id_enseignant', 'id_module');
        $modules = \App\Models\ModuleFormation::withoutGlobalScopes()->where('id_filiere', $classe->id_filiere)->where('actif', true)
            ->orderBy('annee_formation')->orderBy('numero')->get()
            ->when($idEnseignant, fn ($m) => $m->filter(fn ($module) => (int) ($formateurs[$module->id_module] ?? 0) === $idEnseignant));
        $cours = $modules->map(fn ($m) => \App\Support\Modulaire\Cours::commeMatiere((int) $m->id_module, \App\Support\Modulaire\Cours::libelle($m)))->values();
        $suggestions = $modules->filter(fn ($m) => isset($formateurs[$m->id_module]))
            ->mapWithKeys(fn ($m) => [\App\Support\Modulaire\Cours::cle((int) $m->id_module) => (string) $formateurs[$m->id_module]])->all();

        return [$cours, $suggestions];
    }

    /**
     * Grille complète : chaque case porte une matière de la classe, ou, pour une cohorte, un de ses modules (« M{id} »).
     * Renvoie le message d'erreur d'une case non admise (cohorte), ou null ; une matière non admise lève une ValidationException.
     */
    protected function verifierCoursGrille(Classe $classe, int $idAnnee, array $slots): ?string
    {
        if (!$classe->estModulaire()) {
            \App\Support\MatiereClasse::verifierGrille((int) $classe->id_classe, $idAnnee, $slots);

            return null;
        }
        $permis = array_flip(\App\Models\ModuleFormation::withoutGlobalScopes()->where('id_filiere', $classe->id_filiere)->pluck('id_module')->map(fn ($id) => (int) $id)->all());
        foreach ($slots as $heures) {
            foreach ((array) $heures as $case) {
                $valeur = $case['id_matiere'] ?? null;
                if (!empty($valeur) && !isset($permis[(int) \App\Support\Modulaire\Cours::module($valeur)])) {
                    return 'Un module choisi n\'appartient pas à cette cohorte.';
                }
            }
        }

        return null;
    }

    /** Matière de la classe, ou module de la cohorte (« M{id} ») : colonnes id_matiere / id_module à enregistrer. */
    protected function coursValide(Classe $classe, array $data): array
    {
        if ($idModule = \App\Support\Modulaire\Cours::module($data['id_matiere'])) {
            \App\Support\Modulaire\Cours::verifier($classe, $idModule, null);

            return ['id_matiere' => null, 'id_module' => $idModule] + $data;
        }
        if ($classe->estModulaire()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['id_matiere' => 'Cohorte modulaire : choisissez un module.']);
        }
        \App\Support\MatiereClasse::verifier((int) $classe->id_classe, $data['id_matiere']);

        return ['id_module' => null] + $data;
    }

    protected function authorizeCourseForTimetable(int $id): EmploiDuTemps
    {
        $course = EmploiDuTemps::findOrFail($id);
        $this->authorizeClasseForTimetable($course->id_classe);

        return $course;
    }

    /** Heures saisies librement (application mobile : « 8:00 », « 8h00 ») ramenées au format 08:00. */
    protected function normaliserHeures(Request $request): void
    {
        GrilleEmploiDuTemps::normaliserHeuresRequete($request);
    }
}
