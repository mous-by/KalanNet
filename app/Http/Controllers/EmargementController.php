<?php

namespace App\Http\Controllers;

use App\Support\ProgrammeLecons;
use App\Support\SchemaExiste;
use App\Models\AnneeScolaire;
use App\Models\AppNotification;
use App\Models\Classe;
use App\Models\Emargement;
use App\Models\EmploiDuTemps;
use App\Models\Enseignant;
use App\Models\LigneClasse;
use App\Models\Matiere;
use App\Models\Permission;
use App\Models\ProgrammeClasse;
use App\Models\ProgrammeLecon;
use App\Models\ProgrammeOfficiel;
use App\Models\Trimestre;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EmargementController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::user();
        $idEcole = session('idEcole') ?: $user->idEcole;

        $this->authorizePermission('emargement_faire');

        $query = $this->scopeForUser(
            Emargement::with(['enseignant', 'classe', 'matiere', 'module', 'trimestre', 'anneeScolaire', 'lecon']),
            $user,
            $idEcole
        );

        // Année affichée (barre du haut) par défaut ; « Toutes » (valeur vide) ou une autre année au choix.
        $anneeFiltre = $request->has('id_annee')
            ? (is_scalar($request->input('id_annee')) && (int) $request->input('id_annee') > 0 ? (int) $request->input('id_annee') : null)
            : \App\Support\AnneeAffichee::id($idEcole ? (int) $idEcole : null);

        $query
            ->when($anneeFiltre, fn ($q, $id) => $q->where('id_anneeScolaire', $id))
            ->when($request->filled('id_enseignant'), fn ($q) => $q->where('id_enseignant', $request->id_enseignant))
            ->when($request->filled('id_classe'), fn ($q) => $q->where('id_classe', $request->id_classe))
            ->when($request->filled('id_matiere'), fn ($q) => $q->where('id_matiere', $request->id_matiere))
            ->when($request->filled('valide'), fn ($q) => $q->where('valide', $request->valide))
            ->when($request->filled('date_debut'), fn ($q) => $q->whereDate('date_emargement', '>=', $request->date_debut))
            ->when($request->filled('date_fin'), fn ($q) => $q->whereDate('date_emargement', '<=', $request->date_fin));

        $summaryRows = (clone $query)->with('enseignant')->get();
        $emargementSummary = [
            'total' => $summaryRows->count(),
            'pending' => $summaryRows->where('valide', false)->count(),
            'validated_hours' => $summaryRows->where('valide', true)->sum('nombre_heure'),
            'lessons' => $summaryRows->pluck('id_lecon')->filter()->unique()->count(),
            'vct_amount' => $summaryRows
                ->where('valide', true)
                ->filter(fn ($emargement) => $emargement->enseignant?->type_contrat_enseignant === 'VCT')
                ->sum(fn ($emargement) => (float) $emargement->nombre_heure * (float) ($emargement->enseignant?->prix_heure ?? 0)),
        ];

        $emargements = $query
            ->orderByDesc('date_emargement')
            ->paginate(20)
            ->withQueryString();

        return view('enseignants.emargements', [
            'emargements' => $emargements,
            'enseignants' => $this->enseignantsForUser($user, $idEcole)->orderBy('nom_prenom_enseignant')->get(),
            'classes' => \App\Support\ClassesAnnee::pourListe($this->classesForUser($user, $idEcole)->orderBy('nom_classe')->get(), $request->input('id_classe'), $anneeFiltre),
            'matieres' => $this->matieresForUser($user, $idEcole)->orderBy('nom_matiere')->get(),
            'trimestres' => Trimestre::orderBy('id_trimestre')->get(),
            'annees' => AnneeScolaire::orderByDesc('date_debut')->orderByDesc('id_anneeScolaire')->get(),
            'anneeFiltre' => $anneeFiltre,
            // Les lecons du programme officiel sont partagees par pays, pas
            // globalement -- un enseignant ne doit voir que celles du pays de
            // son ecole (jamais le programme malien depuis une ecole guineenne).
            'lecons' => ProgrammeLecon::whereHas(
                'programmeClasse.classeOfficielle',
                fn ($q) => $q->where('id_pays', \App\Support\Devise::resolvePays($idEcole)->id)
            )->orderBy('numero')->orderBy('titre')->get(),
            'emargementFormData' => $this->emargementFormData($user, $idEcole),
            'emargementPermissions' => $this->emargementPermissions($user),
            'emargementSummary' => $emargementSummary,
            'currentAcademicYearId' => $this->currentAcademicYearId(),
            'smartSuggestion' => $this->smartSuggestion($user, $idEcole),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizePermission('emargement_faire');

        DB::transaction(function () use ($request) {
            $data = $this->validatedData($request);
            $data['id_ecole'] = session('idEcole') ?: Auth::user()->idEcole;
            $data['valide'] = 0;

            $emargement = Emargement::create($data);
            $this->notifyEmargementValidators($emargement);
        });

        return redirect()->route('enseignants.emargements')->with('success', 'Émargement enregistré avec succès.');
    }

    public function update(Request $request, int $id)
    {
        $this->authorizePermission($this->emargementActionPermission('edit'));
        $emargement = Emargement::findOrFail($id);
        $this->authorizeEmargement($emargement);

        if ($emargement->valide) {
            return redirect()->route('enseignants.emargements')->with('error', 'Un émargement validé ne peut plus être modifié.');
        }

        DB::transaction(function () use ($request, $emargement) {
            $emargement->update($this->validatedData($request, $emargement->id_emargement));
        });

        return redirect()->route('enseignants.emargements')->with('success', 'Émargement modifié avec succès.');
    }

    public function validateEmargement(int $id)
    {
        $this->authorizePermission('emargement_validation_admin');
        $emargement = Emargement::findOrFail($id);
        $this->authorizeEmargement($emargement, true);

        $emargement->update(['valide' => 1]);

        return redirect()->route('enseignants.emargements')->with('success', 'Émargement validé avec succès.');
    }

    public function destroy(int $id)
    {
        $this->authorizePermission($this->emargementActionPermission('delete'));
        $emargement = Emargement::findOrFail($id);
        $this->authorizeEmargement($emargement);

        if ($emargement->valide) {
            return redirect()->route('enseignants.emargements')->with('error', 'Impossible de supprimer un émargement validé.');
        }

        $deleted = Emargement::query()
            ->whereKey($emargement->getKey())
            ->where('valide', 0)
            ->delete();

        if (!$deleted) {
            return redirect()->route('enseignants.emargements')->with('error', 'Impossible de supprimer un émargement déjà validé.');
        }

        return redirect()->route('enseignants.emargements')->with('success', 'Émargement supprimé avec succès.');
    }

    protected function validatedData(Request $request, ?int $ignoreId = null): array
    {
        // Option « + Autre leçon » du formulaire : la leçon est créée depuis new_lecon_titre (voir resolveLessonId).
        if ($request->input('id_lecon') === 'nouvelle') {
            $request->merge(['id_lecon' => null]);
        }

        // Un enseignant émarge pour lui-même : sa fiche, même si le formulaire (application mobile) ne l'envoie pas.
        if (strcasecmp((string) Auth::user()?->droit, 'enseignant') === 0 && Auth::user()->id_enseignant) {
            $request->merge(['id_enseignant' => Auth::user()->id_enseignant]);
        }

        $data = $request->validate([
            'id_enseignant' => 'required|integer|exists:enseignants,id_enseignant',
            'id_classe' => 'required|integer|exists:classe,id_classe',
            // Matière (id) ou module d'une cohorte (« M{id} », voir Cours).
            'id_matiere' => ['required', 'regex:/^M?\d{1,10}$/'],
            'chapitre' => 'nullable|string|max:255',
            'id_lecon' => 'nullable|integer|exists:programme_lecons,id_lecon',
            'new_lecon_titre' => 'nullable|string|max:255',
            'nombre_heure' => 'required|numeric|min:0.1667|max:24',
            'id_trimestre' => 'nullable|integer|exists:trimestre,id_trimestre',
            'id_anneeScolaire' => 'required|integer|exists:anneescolaire,id_anneeScolaire',
            'date_emargement' => 'required|date',
        ]);

        $user = Auth::user();
        if ($user->droit === 'enseignant') {
            $data['id_enseignant'] = $user->id_enseignant;
        }

        // La classe doit être une classe de l'école (portée de l'école) ; un id d'une autre école est refusé.
        $classe = Classe::find((int) $data['id_classe']) ?? throw ValidationException::withMessages(['id_classe' => 'Classe introuvable.']);

        if ($idModule = \App\Support\Modulaire\Cours::module($data['id_matiere'])) {
            // Séance d'un module : pas de leçon du programme officiel ni de trimestre ; le contenu de la séance est noté.
            \App\Support\Modulaire\Cours::verifier($classe, $idModule, (int) $data['id_enseignant']);
            $contenu = trim((string) (($data['new_lecon_titre'] ?? '') ?: ($data['chapitre'] ?? '')));
            if ($contenu === '') {
                throw ValidationException::withMessages(['new_lecon_titre' => 'Indiquez le contenu de la séance.']);
            }
            $data['id_module'] = $idModule;
            $data['id_matiere'] = null;
            $data['id_lecon'] = null;
            $data['chapitre'] = mb_substr($contenu, 0, 255);
        } else {
            if (!ctype_digit((string) $data['id_matiere']) || !Matiere::whereKey((int) $data['id_matiere'])->exists()) {
                throw ValidationException::withMessages(['id_matiere' => 'Matière introuvable.']);
            }
            if ($classe->estModulaire()) {
                throw ValidationException::withMessages(['id_matiere' => 'Cohorte modulaire : choisissez un module.']);
            }
            if (empty($data['id_trimestre'])) {
                throw ValidationException::withMessages(['id_trimestre' => 'Le trimestre est obligatoire.']);
            }
            $data['id_matiere'] = (int) $data['id_matiere'];
            $data['id_module'] = null;

            $assigned = LigneClasse::query()
                ->where('id_enseignants', $data['id_enseignant'])
                ->where('id_classe', $data['id_classe'])
                ->where('id_matiere', $data['id_matiere'])
                ->exists();

            if (!$assigned) {
                throw ValidationException::withMessages([
                    'id_matiere' => 'Cette matière n’est pas assignée à cet enseignant pour cette classe.',
                ]);
            }

            $data['id_lecon'] = $this->resolveLessonId($data);
        }
        $this->ensureWeeklyVctLimit($data, $ignoreId);

        unset($data['new_lecon_titre']);

        return $data;
    }

    private function ensureWeeklyVctLimit(array $data, ?int $ignoreId = null): void
    {
        $enseignant = Enseignant::find($data['id_enseignant']);
        if (!$enseignant || $enseignant->type_contrat_enseignant !== 'VCT' || (float) ($enseignant->nombre_heure ?? 0) <= 0) {
            return;
        }

        $date = \Carbon\Carbon::parse($data['date_emargement']);
        $weekStart = $date->copy()->startOfWeek();
        $weekEnd = $date->copy()->endOfWeek();
        $weeklyLimit = (float) $enseignant->nombre_heure;
        $currentHours = Emargement::where('id_enseignant', $enseignant->id_enseignant)
            ->whereBetween('date_emargement', [$weekStart, $weekEnd])
            ->when($ignoreId, fn ($query) => $query->where('id_emargement', '!=', $ignoreId))
            ->sum('nombre_heure');
        $newTotal = (float) $currentHours + (float) $data['nombre_heure'];

        if ($newTotal > $weeklyLimit) {
            throw ValidationException::withMessages([
                'nombre_heure' => 'Volume hebdomadaire VCT dépassé : ' . number_format($newTotal, 2, ',', ' ') . ' h demandées pour une limite de ' . number_format($weeklyLimit, 2, ',', ' ') . ' h/semaine.',
            ]);
        }
    }

    protected function scopeForUser($query, $user, ?int $idEcole)
    {
        if ($user->droit === 'SupAdmin') {
            return $query;
        }

        if ($user->droit === 'enseignant') {
            return $query->where('id_enseignant', $user->id_enseignant);
        }

        return $query->where('id_ecole', $idEcole);
    }

    protected function enseignantsForUser($user, ?int $idEcole)
    {
        $query = Enseignant::query();

        if ($user->droit === 'SupAdmin') {
            return $query;
        }

        if ($user->droit === 'enseignant') {
            return $query->where('id_enseignant', $user->id_enseignant);
        }

        return $query->where('id_ecole', $idEcole);
    }

    protected function classesForUser($user, ?int $idEcole)
    {
        $query = Classe::query();

        if ($user->droit === 'SupAdmin') {
            return $query;
        }

        return $query->where('idEcole', $idEcole);
    }

    protected function matieresForUser($user, ?int $idEcole)
    {
        $query = Matiere::query();

        if ($user->droit === 'enseignant') {
            return $query->whereIn('id_matiere', LigneClasse::where('id_enseignants', $user->id_enseignant)->pluck('id_matiere'));
        }

        if ($user->droit === 'SupAdmin') {
            return $query;
        }

        return $query->whereIn('id_matiere', LigneClasse::whereHas('classe', fn ($classe) => $classe->where('idEcole', $idEcole))->pluck('id_matiere'));
    }

    protected function authorizeEmargement(Emargement $emargement, bool $validation = false): void
    {
        $user = Auth::user();

        if ($user->droit === 'SupAdmin') {
            return;
        }

        if ($validation && $user->droit === 'enseignant') {
            abort(403);
        }

        if ($user->droit === 'enseignant' && $emargement->id_enseignant === $user->id_enseignant) {
            return;
        }

        if ($emargement->id_ecole === (session('idEcole') ?: $user->idEcole)) {
            return;
        }

        abort(403);
    }

    protected function emargementFormData($user, ?int $idEcole): array
    {
        $assignments = $this->ligneClasseForUser($user, $idEcole)
            ->with(['enseignant', 'classe', 'matiere'])
            ->get()
            ->filter(fn ($line) => $line->enseignant && $line->classe && $line->matiere);
        $currentAcademicYearId = $this->currentAcademicYearId();
        $timetableCourses = EmploiDuTemps::query()
            ->when($currentAcademicYearId, fn ($query) => $query->where('id_annee_scolaire', $currentAcademicYearId))
            ->whereIn('id_enseignant', $assignments->pluck('id_enseignants')->unique()->filter())
            ->get();
        $classesByTeacher = [];
        $matieresByTeacherClasse = [];

        foreach ($assignments as $line) {
            $teacherId = (int) $line->id_enseignants;
            $classId = (int) $line->id_classe;
            $matterId = (int) $line->id_matiere;

            $classesByTeacher[$teacherId][$classId] = [
                'id' => $classId,
                'label' => $line->classe->nom_classe,
            ];

            $matieresByTeacherClasse[$teacherId . '_' . $classId][$matterId] = [
                'id' => $matterId,
                'label' => $line->matiere->nom_matiere,
            ];
        }

        // Formation modulaire : les modules dont l'enseignant est le formateur, à la place des matières (valeur « M{id} »).
        $modules = \App\Support\Modulaire\Cours::affectations(
            $user->droit === 'enseignant' ? (int) $user->id_enseignant : null,
            $user->droit === 'SupAdmin' ? null : $idEcole
        );
        foreach ($modules as $affectation) {
            $teacherId = (int) $affectation->id_enseignant;
            $classId = (int) $affectation->id_classe;
            $classesByTeacher[$teacherId][$classId] = ['id' => $classId, 'label' => $affectation->classe->nom_classe];
            $cle = \App\Support\Modulaire\Cours::cle((int) $affectation->id_module);
            $matieresByTeacherClasse[$teacherId.'_'.$classId][$cle] = [
                'id' => $cle,
                'label' => \App\Support\Modulaire\Cours::libelle($affectation->module),
                'module' => true,
            ];
        }

        // Leçons déjà émargées cette année (une leçon faite l'an dernier reste à faire).
        $completedByClasseMatiere = Emargement::query()
            ->whereIn('id_enseignant', $assignments->pluck('id_enseignants')->unique()->filter())
            ->when($currentAcademicYearId, fn ($query) => $query->where('id_anneeScolaire', $currentAcademicYearId))
            ->get(['id_classe', 'id_matiere', 'id_lecon'])
            ->groupBy(fn ($emargement) => $emargement->id_classe . '_' . $emargement->id_matiere)
            ->map(fn ($items) => $items->pluck('id_lecon')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all())
            ->all();

        // Leçons du programme officiel de chaque classe/matière attribuée (matières en double comprises).
        $rawLeconsByClasseMatiere = ProgrammeLecons::parClasseMatiere($assignments);

        $leconsByClasseMatiere = $rawLeconsByClasseMatiere
            ->map(function ($items, $key) use ($completedByClasseMatiere) {
                $completedLessonIds = $completedByClasseMatiere[$key] ?? [];

                return $items->map(function ($lecon) use ($completedLessonIds) {
                    $done = in_array((int) $lecon->id_lecon, $completedLessonIds, true);

                    return [
                        'id' => (int) $lecon->id_lecon,
                        'label' => trim(($lecon->numero ? $lecon->numero . ' - ' : '') . $lecon->titre),
                        'done' => $done,
                    ];
                })->values();
            })
            ->toArray();

        $progressByClasseMatiere = $rawLeconsByClasseMatiere
            ->map(function ($items, $key) use ($completedByClasseMatiere) {
                $completedLessonIds = $completedByClasseMatiere[$key] ?? [];
                $total = $items->count();
                $completed = $items->filter(fn ($lecon) => in_array((int) $lecon->id_lecon, $completedLessonIds, true))->count();
                $next = $items->first(fn ($lecon) => !in_array((int) $lecon->id_lecon, $completedLessonIds, true));

                return [
                    'total' => $total,
                    'completed' => $completed,
                    'percent' => $total > 0 ? round(($completed / $total) * 100, 1) : 0,
                    'next_lecon_id' => $next ? (int) $next->id_lecon : null,
                ];
            })
            ->toArray();

        return [
            'classesByTeacher' => collect($classesByTeacher)->map(fn ($items) => array_values($items))->toArray(),
            'matieresByTeacherClasse' => collect($matieresByTeacherClasse)->map(fn ($items) => array_values($items))->toArray(),
            'leconsByClasseMatiere' => $leconsByClasseMatiere,
            'progressByClasseMatiere' => $progressByClasseMatiere,
            'hasTimetableCourses' => $timetableCourses->isNotEmpty(),
            'hasAssignments' => $assignments->isNotEmpty() || $modules->isNotEmpty(),
            'hasModules' => $modules->isNotEmpty(),
        ];
    }

    private function ligneClasseForUser($user, ?int $idEcole)
    {
        $query = LigneClasse::query();

        if ($user->droit === 'enseignant') {
            return $query->where('id_enseignants', $user->id_enseignant);
        }

        if ($user->droit !== 'SupAdmin') {
            return $query->whereHas('classe', fn ($classe) => $classe->where('idEcole', $idEcole));
        }

        return $query;
    }

    protected function currentAcademicYearId(): ?int
    {
        $today = now()->toDateString();

        return AnneeScolaire::query()
            ->whereDate('date_debut', '<=', $today)
            ->whereDate('date_fin', '>=', $today)
            ->value('id_anneeScolaire');
    }

    private function resolveLessonId(array $data): int
    {
        $programmeIds = ProgrammeLecons::programmesPour((int) $data['id_classe'], (int) $data['id_matiere']);

        if (!empty($data['id_lecon'])) {
            $leconExists = ProgrammeLecon::query()
                ->whereIn('id_programme_classe', $programmeIds)
                ->whereKey($data['id_lecon'])
                ->exists();

            if ($leconExists) {
                return (int) $data['id_lecon'];
            }

            throw ValidationException::withMessages([
                'id_lecon' => 'Cette leçon ne correspond pas à la classe et à la matière sélectionnées.',
            ]);
        }

        if (blank($data['new_lecon_titre'] ?? null)) {
            throw ValidationException::withMessages([
                'id_lecon' => 'Sélectionnez une leçon ou créez la leçon effectuée.',
            ]);
        }

        $programmeClasse = $this->resolveProgrammeClasse((int) $data['id_classe'], (int) $data['id_matiere'], $programmeIds);
        $normalizedTitle = $this->normalizeLessonTitle($data['new_lecon_titre']);

        // Pas de doublon : la leçon peut déjà exister dans l'un des programmes de cette classe/matière.
        $existing = ProgrammeLecon::query()
            ->whereIn('id_programme_classe', $programmeIds->push((int) $programmeClasse->id_programme_classe)->unique())
            ->get()
            ->first(fn ($lecon) => $this->normalizeLessonTitle($lecon->titre) === $normalizedTitle);

        if ($existing) {
            return (int) $existing->id_lecon;
        }

        $nextNumber = ((int) $programmeClasse->lecons()->max('numero')) + 1;

        return (int) ProgrammeLecon::create([
            'id_programme_classe' => $programmeClasse->id_programme_classe,
            'numero' => $nextNumber,
            'titre' => trim($data['new_lecon_titre']),
        ])->id_lecon;
    }

    private function resolveProgrammeClasse(int $idClasse, int $idMatiere, $programmeIds): ProgrammeClasse
    {
        $classe = Classe::with('classeOfficielle')->findOrFail($idClasse);

        if (!$classe->id_classe_officielle) {
            throw ValidationException::withMessages([
                'id_classe' => 'Cette classe n’est pas associée à une classe officielle.',
            ]);
        }

        // La leçon saisie rejoint le programme existant (même matière, ou matière de même nom).
        if ($programmeIds->isNotEmpty()) {
            return ProgrammeClasse::findOrFail($programmeIds->first());
        }

        $programme = ProgrammeOfficiel::create([
            'date_creation' => now(),
            'id_utilisateur' => Auth::id(),
            'officiel' => 1,
        ]);

        return ProgrammeClasse::create([
            'id_programme' => $programme->id_programme,
            'id_classe' => $classe->id_classe_officielle,
            'id_matiere' => $idMatiere,
            'pour_toutes_ecoles' => 1,
        ]);
    }

    private function normalizeLessonTitle(?string $title): string
    {
        return Str::of($title ?? '')
            ->ascii()
            ->lower()
            ->replaceMatches('/[^a-z0-9]+/', ' ')
            ->squish()
            ->toString();
    }

    private function smartSuggestion($user, ?int $idEcole): array
    {
        if (!$user->id_enseignant) {
            return [];
        }

        $currentAcademicYearId = $this->currentAcademicYearId();
        $jour = $this->currentFrenchDayName();
        $now = now()->format('H:i:s');

        $course = EmploiDuTemps::query()
            ->where('id_enseignant', $user->id_enseignant)
            ->when($currentAcademicYearId, fn ($query) => $query->where('id_annee_scolaire', $currentAcademicYearId))
            ->where('jour', $jour)
            ->whereTime('heure_debut', '<=', $now)
            ->whereTime('heure_fin', '>=', $now)
            ->orderBy('heure_debut')
            ->first();

        if (!$course) {
            $course = EmploiDuTemps::query()
                ->where('id_enseignant', $user->id_enseignant)
                ->when($currentAcademicYearId, fn ($query) => $query->where('id_annee_scolaire', $currentAcademicYearId))
                ->where('jour', $jour)
                ->whereTime('heure_debut', '>=', $now)
                ->orderBy('heure_debut')
                ->first();
        }

        if (!$course) {
            return [];
        }

        $start = \Carbon\Carbon::parse($course->heure_debut);
        $end = \Carbon\Carbon::parse($course->heure_fin);

        return [
            'teacher' => (int) $course->id_enseignant,
            'classe' => (int) $course->id_classe,
            'matiere' => (int) $course->id_matiere,
            'nombre_heure' => max(0.1667, round($start->diffInMinutes($end) / 60, 4)),
            'source' => 'emploi_du_temps',
        ];
    }

    private function currentFrenchDayName(): string
    {
        return [
            1 => 'Lundi',
            2 => 'Mardi',
            3 => 'Mercredi',
            4 => 'Jeudi',
            5 => 'Vendredi',
            6 => 'Samedi',
            7 => 'Dimanche',
        ][(int) now()->isoWeekday()];
    }

    protected function emargementPermissions($user): array
    {
        return [
            'create' => $this->hasPermission($user, 'emargement_faire'),
            'validate' => $this->hasPermission($user, 'emargement_validation_admin'),
            'edit' => $this->hasPermission($user, $this->emargementActionPermission('edit')),
            'delete' => $this->hasPermission($user, $this->emargementActionPermission('delete')),
            'payment' => $this->hasPermission($user, 'emargement_paiement enseignant'),
            'payment_state' => $this->hasPermission($user, 'emargement_etat de payement'),
        ];
    }

    protected function notifyEmargementValidators(Emargement $emargement): void
    {
        if (!SchemaExiste::table('app_notifications')) {
            return;
        }

        $emargement->loadMissing(['enseignant', 'classe', 'matiere']);
        $schoolId = $emargement->id_ecole ?: (session('idEcole') ?: Auth::user()?->idEcole);
        $validators = User::with('permissions')
            ->where('idEcole', $schoolId)
            ->whereIn('droit', ['Admin', 'Gestionnaire'])
            ->get()
            ->filter(fn ($user) => $user->userHasAnyPermission(['emargement_validation_admin', 'valider_emargement']));

        foreach ($validators as $validator) {
            AppNotification::create([
                'user_id' => $validator->idUtilisateur,
                'type' => 'emargement_validation',
                'title' => 'Émargement à valider',
                'message' => trim(($emargement->enseignant?->nom_prenom_enseignant ?? 'Un enseignant')
                    . ' a émargé'
                    . ' - ' . ($emargement->classe?->nom_classe ?? 'Classe')
                    . ' / ' . ($emargement->libelle_cours ?: 'Matière')),
                'link' => route('enseignants.emargements', ['valide' => 0], false),
                'data' => [
                    'id_emargement' => $emargement->id_emargement,
                    'id_enseignant' => $emargement->id_enseignant,
                    'id_classe' => $emargement->id_classe,
                    'id_matiere' => $emargement->id_matiere,
                ],
            ]);
        }
    }

    protected function emargementActionPermission(string $action): string
    {
        $permission = [
            'edit' => 'emargement_modification',
            'delete' => 'emargement_supprimer',
        ][$action];

        if (Permission::where('name', $permission)->exists()) {
            return $permission;
        }

        return 'emargement_faire';
    }

    protected function hasPermission($user, string $permission): bool
    {
        if ($user->droit === 'enseignant' && $permission === 'emargement_faire') {
            return true;
        }

        return $user->droit === 'SupAdmin' || $user->userHasPermission($permission);
    }

    protected function authorizePermission(string $permission): void
    {
        if (!$this->hasPermission(Auth::user(), $permission)) {
            abort(403);
        }
    }
}
