<?php

namespace App\Http\Controllers;

use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\Enseignant;
use App\Models\LigneClasse;
use App\Models\Permission;
use App\Models\Presence;
use App\Models\Trimestre;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PresenceController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::user();
        $idEcole = session('idEcole') ?: $user->idEcole;

        $this->authorizePermission('presence_apercu');

        $query = $this->scopeForUser(
            Presence::with(['enseignant', 'classe', 'module', 'trimestre', 'anneeScolaire', 'lecons']),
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
            ->when($request->filled('valide'), fn ($q) => $q->where('valide', $request->valide))
            ->when($request->filled('date_debut'), fn ($q) => $q->whereDate('date_presence', '>=', $request->date_debut))
            ->when($request->filled('date_fin'), fn ($q) => $q->whereDate('date_presence', '<=', $request->date_fin));

        $presences = $query
            ->orderByDesc('date_presence')
            ->paginate(20)
            ->withQueryString();

        return view('enseignants.presences', [
            'presences' => $presences,
            'enseignants' => $this->enseignantsForUser($user, $idEcole)->orderBy('nom_prenom_enseignant')->get(),
            'classes' => \App\Support\ClassesAnnee::pourListe($this->classesForUser($user, $idEcole)->orderBy('nom_classe')->get(), $request->input('id_classe'), $anneeFiltre),
            'trimestres' => Trimestre::orderBy('id_trimestre')->get(),
            'annees' => AnneeScolaire::orderByDesc('date_debut')->orderByDesc('id_anneeScolaire')->get(),
            'anneeFiltre' => $anneeFiltre,
            'presenceFormData' => $this->presenceFormData($user, $idEcole),
            'presencePermissions' => $this->presencePermissions($user),
            'presenceSummary' => $this->presenceSummary(clone $query),
            'currentAcademicYearId' => $this->currentAcademicYearId(),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizePermission('presence_creation');
        $data = $this->validatedData($request);
        $data['id_ecole'] = session('idEcole') ?: Auth::user()->idEcole;
        $data['valide'] = 0;

        DB::transaction(function () use ($request, $data) {
            $presence = Presence::create($data);
            $this->syncLecons($presence, $request);
        });

        return redirect()->route('enseignants.presences')->with('success', 'Présence enregistrée avec succès.');
    }

    public function update(Request $request, int $id)
    {
        $this->authorizePermission($this->presenceActionPermission('edit'));
        $presence = Presence::findOrFail($id);
        $this->authorizePresence($presence);

        if ($presence->valide) {
            return redirect()->route('enseignants.presences')->with('error', 'Une présence validée ne peut plus être modifiée.');
        }

        DB::transaction(function () use ($request, $presence) {
            $presence->update($this->validatedData($request));
            $presence->lecons()->delete();
            $this->syncLecons($presence, $request);
        });

        return redirect()->route('enseignants.presences')->with('success', 'Présence modifiée avec succès.');
    }

    public function validatePresence(int $id)
    {
        $this->authorizePermission($this->presenceActionPermission('validate'));
        $presence = Presence::findOrFail($id);
        $this->authorizePresence($presence, true);

        $presence->update(['valide' => 1]);

        return redirect()->route('enseignants.presences')->with('success', 'Présence validée avec succès.');
    }

    public function destroy(int $id)
    {
        $this->authorizePermission($this->presenceActionPermission('delete'));
        $presence = Presence::findOrFail($id);
        $this->authorizePresence($presence);

        if ($presence->valide) {
            return redirect()->route('enseignants.presences')->with('error', 'Impossible de supprimer une présence validée.');
        }

        DB::transaction(function () use ($presence) {
            $lockedPresence = Presence::query()
                ->whereKey($presence->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedPresence->valide) {
                throw ValidationException::withMessages([
                    'presence' => 'Impossible de supprimer une présence déjà validée.',
                ]);
            }

            $lockedPresence->lecons()->delete();
            $lockedPresence->delete();
        });

        return redirect()->route('enseignants.presences')->with('success', 'Présence supprimée avec succès.');
    }

    protected function validatedData(Request $request): array
    {
        $data = $request->validate([
            'id_enseignant' => 'required|integer|exists:enseignants,id_enseignant',
            'id_classe' => 'required|integer|exists:classe,id_classe',
            'date_presence' => 'required|date',
            'nombre_heure' => 'required|numeric|min:0.1667|max:24',
            'id_trimestre' => 'nullable|integer|exists:trimestre,id_trimestre',
            'id_module' => 'nullable|integer',
            'id_anneeScolaire' => 'required|integer|exists:anneescolaire,id_anneeScolaire',
            'lecons' => 'required|array|min:1',
            'lecons.*.titre' => 'required|string|max:255',
            'lecons.*.nombre_heure' => 'required|numeric|min:0.1667|max:24',
            'lecons.*.progression' => 'nullable|numeric|min:0|max:100',
        ]);

        $user = Auth::user();
        if ($user->droit === 'enseignant') {
            $data['id_enseignant'] = $user->id_enseignant;
        }

        // Classe de l'école (portée de l'école) : un id d'une autre école est refusé.
        $classe = \App\Models\Classe::find((int) $data['id_classe']) ?? throw ValidationException::withMessages(['id_classe' => 'Classe introuvable.']);

        if ($classe->estModulaire()) {
            // Cohorte modulaire : la séance porte sur un module dont l'enseignant est le formateur ; pas de trimestre.
            if (empty($data['id_module'])) {
                throw ValidationException::withMessages(['id_module' => 'Choisissez le module de la séance.']);
            }
            \App\Support\Modulaire\Cours::verifier($classe, (int) $data['id_module'], (int) $data['id_enseignant'], 'id_module');
            $data['id_trimestre'] = null;

            return $data;
        }

        if (empty($data['id_trimestre'])) {
            throw ValidationException::withMessages(['id_trimestre' => 'Le trimestre est obligatoire.']);
        }
        $data['id_module'] = null;

        $assigned = LigneClasse::query()
            ->where('id_enseignants', $data['id_enseignant'])
            ->where('id_classe', $data['id_classe'])
            ->exists()
            || DB::table('classe_maitres')->where('id_enseignant', $data['id_enseignant'])->where('id_classe', $data['id_classe'])->exists();

        if (!$assigned) {
            throw ValidationException::withMessages([
                'id_classe' => 'Cette classe n’est pas affectée à cet enseignant.',
            ]);
        }

        return $data;
    }

    protected function syncLecons(Presence $presence, Request $request): void
    {
        $totalHours = 0;

        foreach ($request->input('lecons', []) as $lecon) {
            $totalHours += (float) $lecon['nombre_heure'];
            $presence->lecons()->create([
                'titre' => $lecon['titre'],
                'nombre_heure' => $lecon['nombre_heure'],
                'progression' => $lecon['progression'] ?? 0,
            ]);
        }

        if (abs((float) $presence->nombre_heure - $totalHours) > 0.01) {
            $presence->update(['nombre_heure' => $totalHours]);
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

    protected function authorizePresence(Presence $presence, bool $validation = false): void
    {
        $user = Auth::user();

        if ($user->droit === 'SupAdmin') {
            return;
        }

        if ($validation && $user->droit === 'enseignant') {
            abort(403);
        }

        if ($user->droit === 'enseignant' && $presence->id_enseignant === $user->id_enseignant) {
            return;
        }

        if ($presence->id_ecole === (session('idEcole') ?: $user->idEcole)) {
            return;
        }

        abort(403);
    }

    protected function presenceFormData($user, ?int $idEcole): array
    {
        $lines = LigneClasse::with(['enseignant', 'classe'])
            ->when($user->droit === 'enseignant', fn ($query) => $query->where('id_enseignants', $user->id_enseignant))
            ->when($user->droit !== 'SupAdmin' && $user->droit !== 'enseignant', fn ($query) => $query->whereHas('classe', fn ($classe) => $classe->where('idEcole', $idEcole)))
            ->get()
            ->filter(fn ($line) => $line->enseignant && $line->classe);

        $classesByTeacher = [];
        foreach ($lines as $line) {
            $teacherId = (int) $line->id_enseignants;
            $classId = (int) $line->id_classe;
            $classesByTeacher[$teacherId][$classId] = [
                'id' => $classId,
                'label' => $line->classe->nom_classe,
            ];
        }

        // Classes du Jardin : leurs maîtres (sans matière).
        DB::table('classe_maitres as cm')->join('classe as c', 'c.id_classe', '=', 'cm.id_classe')
            ->when($user->droit === 'enseignant', fn ($query) => $query->where('cm.id_enseignant', $user->id_enseignant))
            ->when($user->droit !== 'SupAdmin' && $user->droit !== 'enseignant', fn ($query) => $query->where('c.idEcole', $idEcole))
            ->get(['cm.id_enseignant', 'c.id_classe', 'c.nom_classe'])
            ->each(function ($ligne) use (&$classesByTeacher) {
                $classesByTeacher[(int) $ligne->id_enseignant][(int) $ligne->id_classe] = ['id' => (int) $ligne->id_classe, 'label' => $ligne->nom_classe];
            });

        // Formation modulaire : les cohortes et les modules dont l'enseignant est le formateur.
        $modulesByTeacherClasse = [];
        $cohortes = [];
        foreach (\App\Support\Modulaire\Cours::affectations(
            $user->droit === 'enseignant' ? (int) $user->id_enseignant : null,
            $user->droit === 'SupAdmin' ? null : $idEcole
        ) as $a) {
            $classesByTeacher[(int) $a->id_enseignant][(int) $a->id_classe] = ['id' => (int) $a->id_classe, 'label' => $a->classe->nom_classe];
            $modulesByTeacherClasse[$a->id_enseignant.'_'.$a->id_classe][] = ['id' => (int) $a->id_module, 'label' => \App\Support\Modulaire\Cours::libelle($a->module)];
            $cohortes[(int) $a->id_classe] = true;
        }

        return [
            'classesByTeacher' => collect($classesByTeacher)->map(fn ($items) => array_values($items))->toArray(),
            'modulesByTeacherClasse' => $modulesByTeacherClasse,
            'cohortes' => array_keys($cohortes),
        ];
    }

    protected function presenceSummary($query): array
    {
        $rows = $query->with('lecons')->get();

        return [
            'total' => $rows->count(),
            'pending' => $rows->where('valide', false)->count(),
            'validated' => $rows->where('valide', true)->count(),
            'hours' => (float) $rows->sum('nombre_heure'),
            'lessons' => $rows->sum(fn ($presence) => $presence->lecons->count()),
        ];
    }

    protected function currentAcademicYearId(): ?int
    {
        $today = now()->toDateString();

        return AnneeScolaire::query()
            ->whereDate('date_debut', '<=', $today)
            ->whereDate('date_fin', '>=', $today)
            ->value('id_anneeScolaire');
    }

    protected function presencePermissions($user): array
    {
        return [
            'create' => $this->hasPermission($user, 'presence_creation'),
            'validate' => $this->hasPermission($user, $this->presenceActionPermission('validate')),
            'edit' => $this->hasPermission($user, $this->presenceActionPermission('edit')),
            'delete' => $this->hasPermission($user, $this->presenceActionPermission('delete')),
        ];
    }

    protected function presenceActionPermission(string $action): string
    {
        $permission = [
            'validate' => 'presence_validation_admin',
            'edit' => 'presence_modification',
            'delete' => 'presence_supprimer',
        ][$action];

        return Permission::where('name', $permission)->exists() ? $permission : 'presence_modification';
    }

    protected function hasPermission($user, string $permission): bool
    {
        if ($user->droit === 'enseignant' && in_array($permission, ['presence_apercu', 'presence_creation'], true)) {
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
