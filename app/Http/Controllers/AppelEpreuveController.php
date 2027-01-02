<?php

namespace App\Http\Controllers;

use App\Support\SchemaExiste;
use App\Models\AnneeScolaire;
use App\Models\AppelEpreuve;
use App\Models\AppNotification;
use App\Models\Classe;
use App\Models\Controle;
use App\Models\Ecole;
use App\Models\Eleve;
use App\Models\LigneClasse;
use App\Models\Matiere;
use App\Models\Trimestre;
use App\Models\User;
use App\Services\ConductNoteService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use App\Mail\AppelNotification;
use Illuminate\Support\Facades\Mail;

class AppelEpreuveController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::user();
        $this->authorizeAccess(['controle_apercu', 'controle_creation', 'controle_création']);

        $schoolId = session('idEcole') ?: $user->idEcole;
        $filters = $request->only(['id_classe', 'id_matiere', 'id_annee_scolaire', 'id_trimestre', 'nom_eleve', 'date_debut', 'date_fin']);
        $formData = $this->formData($user, $schoolId);
        $hasFilters = collect($filters)->filter(fn ($value) => filled($value))->isNotEmpty();

        if ($hasFilters) {
            $appels = AppelEpreuve::withoutGlobalScope('school')
                ->with(['eleve', 'classe', 'matiere', 'annee', 'trimestre', 'statutControle'])
                ->join('eleve', 'eleve.id_eleve', '=', 'controle_eleve.id_eleve')
                ->when($user->droit !== 'SupAdmin', function ($query) use ($user, $schoolId) {
                    // Replicates BelongsToSchool's own DAE/DCAP branching,
                    // since this query opts out of the global scope above —
                    // without it, a DAE/DCAP user with no school selected
                    // (the normal "overview" mode) saw every school's data.
                    if ($schoolId) {
                        $query->where('controle_eleve.id_ecole', $schoolId);
                        return;
                    }
                    if ($user->droit === 'DAE' && $user->id_academie) {
                        $query->whereIn('controle_eleve.id_ecole', Ecole::withoutGlobalScopes()->where('id_academie', $user->id_academie)->pluck('idEcole'));
                        return;
                    }
                    if ($user->droit === 'DCAP' && $user->id_cap) {
                        $query->whereIn('controle_eleve.id_ecole', Ecole::withoutGlobalScopes()->where('id_cap', $user->id_cap)->pluck('idEcole'));
                        return;
                    }
                    $query->whereRaw('1 = 0');
                })
                ->when($filters['id_classe'] ?? null, fn ($query, $value) => $query->where('controle_eleve.id_classe', $value))
                ->when($filters['id_matiere'] ?? null, fn ($query, $value) => $query->where('controle_eleve.id_matiere', $value))
                ->when($filters['id_annee_scolaire'] ?? null, fn ($query, $value) => $query->where('controle_eleve.id_annee_scolaire', $value))
                ->when($filters['id_trimestre'] ?? null, fn ($query, $value) => $query->where('controle_eleve.id_trimestre', $value))
                ->when(filled($filters['date_debut'] ?? null), fn ($query) => $query->whereDate('controle_eleve.date', '>=', $filters['date_debut']))
                ->when(filled($filters['date_fin'] ?? null), fn ($query) => $query->whereDate('controle_eleve.date', '<=', $filters['date_fin']))
                ->when(filled($filters['nom_eleve'] ?? null), function ($query) use ($filters) {
                    $term = '%' . $filters['nom_eleve'] . '%';
                    $query->where(fn ($q) => $q->where('eleve.nom_eleve', 'like', $term)->orWhere('eleve.prenom_eleve', 'like', $term));
                })
                ->orderBy('eleve.nom_eleve')
                ->orderBy('eleve.prenom_eleve')
                ->orderByDesc('controle_eleve.date')
                ->select('controle_eleve.*')
                ->paginate(30)
                ->withQueryString();
            $this->attachConductProgress($appels, $schoolId);
        } else {
            $appels = AppelEpreuve::query()->whereRaw('1 = 0')->paginate(30);
        }

        $peutModifier = $user->droit === 'SupAdmin' || $user->userHasPermission('controle_modification');

        return view('appels-epreuves.index', array_merge($formData, compact('appels', 'filters', 'hasFilters', 'peutModifier')));
    }

    public function create(Request $request)
    {
        $user = Auth::user();
        $this->authorizeAccess(['controle_creation', 'controle_création']);

        $schoolId = session('idEcole') ?: $user->idEcole;
        $formData = $this->formData($user, $schoolId);
        $selectedClasse = $request->integer('id_classe') ?: null;
        $selectedAnnee = $request->integer('id_annee_scolaire') ?: optional($formData['annees']->first())->id_anneeScolaire;
        $eleves = collect();

        if ($selectedClasse && $selectedAnnee) {
            $eleves = Eleve::where('id_classe', $selectedClasse)
                ->where('id_annee', $selectedAnnee)
                ->where('etat_dossier', 0)
                ->when($schoolId && $user->droit !== 'SupAdmin', fn ($query) => $query->where('id_ecole', $schoolId))
                ->orderBy('nom_eleve')->orderBy('prenom_eleve')
                ->get();
        }

        return view('appels-epreuves.create', array_merge($formData, compact('selectedClasse', 'selectedAnnee', 'eleves')));
    }

    public function store(Request $request)
    {
        $user = Auth::user();
        $this->authorizeAccess(['controle_creation', 'controle_création']);
        \App\Support\GrilleEmploiDuTemps::normaliserHeuresRequete($request);

        $schoolId = session('idEcole') ?: $user->idEcole;
        $data = $request->validate([
            'id_classe' => 'required|integer|exists:classe,id_classe',
            'id_matiere' => 'required|integer|exists:matiere,id_matiere',
            'id_annee_scolaire' => 'required|integer|exists:anneescolaire,id_anneeScolaire',
            'id_trimestre' => 'required|integer|exists:trimestre,id_trimestre',
            'date' => 'required|date',
            'libelle' => 'required|string|max:255',
            'heure_debut' => 'required|date_format:H:i',
            'heure_fin' => 'required|date_format:H:i|after:heure_debut',
            'notifier_parent' => 'nullable|boolean',
            'statuts' => 'required|array|min:1',
            'statuts.*' => 'required|integer|exists:controle,id_controle',
        ]);

        $this->authorizeClass((int) $data['id_classe'], $schoolId, $user);
        \App\Support\MatiereClasse::verifier((int) $data['id_classe'], $data['id_matiere']);
        $notifier = $request->boolean('notifier_parent');

        DB::transaction(function () use ($data, $schoolId, $notifier) {
            foreach ($data['statuts'] as $studentId => $controlStatusId) {
                AppelEpreuve::create([
                    'id_eleve' => (int) $studentId,
                    'id_classe' => $data['id_classe'],
                    'id_matiere' => $data['id_matiere'],
                    'id_annee_scolaire' => $data['id_annee_scolaire'],
                    'id_trimestre' => $data['id_trimestre'],
                    'id_ecole' => $schoolId,
                    'date' => $data['date'],
                    'libelle' => $data['libelle'],
                    'heure_debut' => $data['heure_debut'],
                    'heure_fin' => $data['heure_fin'],
                    'notifier_parent' => $notifier,
                    'id_controle' => $controlStatusId,
                ]);
            }

            app(ConductNoteService::class)->syncClass($data['id_classe'], $data['id_annee_scolaire'], $data['id_trimestre'], $schoolId);
        });

        if ($notifier) {
            foreach ($data['statuts'] as $studentId => $controlStatusId) {
                $this->notifyParents((int) $studentId, (int) $controlStatusId, $data, $schoolId);
            }
        }

        return redirect()->route('appels-epreuves.index')
            ->with('success', 'Appel d’épreuve enregistré. Les notes de conduite ont été recalculées.');
    }

    /** Modifier un appel : l'appel entier (tous les élèves de la même séance), permission « controle_modification ». */
    public function edit(int $id)
    {
        $user = Auth::user();
        $this->authorizeAccess(['controle_modification']);
        $schoolId = session('idEcole') ?: $user->idEcole;
        $lignes = $this->seance($id, $schoolId, $user);
        $appel = $lignes->first();

        return view('appels-epreuves.edit', [
            'appel' => $appel,
            'lignes' => $lignes,
            'statuts' => $this->formData($user, $schoolId)['statuts'],
        ]);
    }

    public function update(Request $request, int $id)
    {
        $user = Auth::user();
        $this->authorizeAccess(['controle_modification']);
        \App\Support\GrilleEmploiDuTemps::normaliserHeuresRequete($request);
        $schoolId = session('idEcole') ?: $user->idEcole;
        $lignes = $this->seance($id, $schoolId, $user);
        $appel = $lignes->first();

        $data = $request->validate([
            'date' => 'required|date',
            'libelle' => 'required|string|max:255',
            'heure_debut' => 'required|date_format:H:i',
            'heure_fin' => 'required|date_format:H:i|after:heure_debut',
            'notifier_parent' => 'nullable|boolean',
            'statuts' => 'required|array',
            'statuts.*' => 'required|integer',
        ]);
        // Seulement les statuts de l'école (ceux proposés dans la liste).
        $statutsPermis = $this->formData($user, $schoolId)['statuts']->pluck('id_controle')->map(fn ($v) => (int) $v)->flip();

        $changes = [];
        DB::transaction(function () use ($lignes, $data, $statutsPermis, &$changes) {
            foreach ($lignes as $ligne) {
                $nouveau = (int) ($data['statuts'][$ligne->id_controle_eleve] ?? $ligne->id_controle);
                if (!isset($statutsPermis[$nouveau])) {
                    $nouveau = (int) $ligne->id_controle;
                }
                if ($nouveau !== (int) $ligne->id_controle) {
                    $changes[(int) $ligne->id_eleve] = $nouveau;
                }
                AppelEpreuve::withoutGlobalScope('school')->whereKey($ligne->id_controle_eleve)->update([
                    'date' => $data['date'],
                    'libelle' => $data['libelle'],
                    'heure_debut' => $data['heure_debut'],
                    'heure_fin' => $data['heure_fin'],
                    'id_controle' => $nouveau,
                ]);
            }
        });
        app(ConductNoteService::class)->syncClass($appel->id_classe, $appel->id_annee_scolaire, $appel->id_trimestre, (int) ($appel->id_ecole ?: $schoolId));

        // Parents prévenus seulement pour les élèves dont le statut a changé, si demandé.
        if ($request->boolean('notifier_parent')) {
            foreach ($changes as $studentId => $controlStatusId) {
                $this->notifyParents($studentId, $controlStatusId, $data, (int) ($appel->id_ecole ?: $schoolId));
            }
        }

        return redirect()->route('appels-epreuves.index', [
            'id_classe' => $appel->id_classe, 'id_annee_scolaire' => $appel->id_annee_scolaire,
            'date_debut' => $data['date'], 'date_fin' => $data['date'],
        ])->with('success', 'Appel modifié : '.count($changes).' statut(s) changé(s). Les notes de conduite ont été recalculées.');
    }

    /** Lignes de la même séance d'appel que la ligne donnée (même classe, matière, période, date, libellé et heure). */
    protected function seance(int $id, ?int $schoolId, $user)
    {
        $ligne = AppelEpreuve::withoutGlobalScope('school')
            ->when($user->droit !== 'SupAdmin', fn ($q) => $q->where('id_ecole', $schoolId))
            ->findOrFail($id);
        $this->authorizeClass((int) $ligne->id_classe, $schoolId, $user);

        return AppelEpreuve::withoutGlobalScope('school')->with(['eleve', 'classe', 'matiere', 'annee', 'trimestre'])
            ->where('controle_eleve.id_ecole', $ligne->id_ecole)
            ->where('controle_eleve.id_classe', $ligne->id_classe)
            ->where('controle_eleve.id_matiere', $ligne->id_matiere)
            ->where('controle_eleve.id_annee_scolaire', $ligne->id_annee_scolaire)
            ->where('controle_eleve.id_trimestre', $ligne->id_trimestre)
            ->whereDate('controle_eleve.date', $ligne->date)
            ->where('controle_eleve.libelle', $ligne->libelle)
            ->where('controle_eleve.heure_debut', $ligne->heure_debut)
            ->join('eleve', 'eleve.id_eleve', '=', 'controle_eleve.id_eleve')
            ->orderBy('eleve.nom_eleve')->orderBy('eleve.prenom_eleve')
            ->select('controle_eleve.*')
            ->get();
    }

    protected function formData($user, ?int $schoolId): array
    {
        $classes = Classe::query()
            ->when($schoolId && $user->droit !== 'SupAdmin', fn ($query) => $query->where('idEcole', $schoolId))
            ->when($user->droit === 'enseignant', function ($query) use ($user) {
                $query->whereIn('id_classe', LigneClasse::where('id_enseignants', $user->id_enseignant)->pluck('id_classe'));
            })
            ->orderBy('nom_classe')
            ->get();
        $classes = \App\Support\ClassesAnnee::pourListe($classes, request('id_classe'));

        $matieres = Matiere::query()
            ->when($user->droit === 'enseignant', function ($query) use ($user) {
                $query->whereIn('id_matiere', LigneClasse::where('id_enseignants', $user->id_enseignant)->pluck('id_matiere'));
            })
            // Les autres : matières des classes de l'école seulement.
            ->when($user->droit !== 'enseignant' && $user->droit !== 'SupAdmin', fn ($query) => $query->whereIn('id_matiere', LigneClasse::whereIn('id_classe', $classes->pluck('id_classe'))->pluck('id_matiere')))
            ->orderBy('nom_matiere')
            ->get();

        return [
            'classes' => $classes,
            'matieres' => $matieres,
            'annees' => AnneeScolaire::orderByDesc('id_anneeScolaire')->get(),
            'trimestres' => Trimestre::orderBy('id_trimestre')->get(),
            'statuts' => Controle::when($schoolId && $user->droit !== 'SupAdmin', fn ($query) => $query->where('id_ecole', $schoolId))->orderBy('type_controle')->get(),
        ];
    }

    protected function attachConductProgress($appels, ?int $schoolId): void
    {
        $service = app(ConductNoteService::class);
        foreach ($appels->getCollection() as $appel) {
            $appelSchoolId = (int) ($appel->id_ecole ?: $schoolId);
            if (!$appelSchoolId) {
                continue;
            }

            $penaltyAfter = $service->penaltyForStudent(
                (int) $appel->id_eleve,
                (int) $appel->id_classe,
                (int) $appel->id_annee_scolaire,
                (int) $appel->id_trimestre,
                $appelSchoolId,
                $appel->date?->format('Y-m-d') ?? (string) $appel->date,
                (int) $appel->id_controle_eleve
            );
            $currentPenalty = abs((float) ($appel->statutControle?->penalite_conduite ?? 0));

            $appel->note_conduite_avant = $service->noteFromPenalty(max(0, $penaltyAfter - $currentPenalty));
            $appel->note_conduite_apres = $service->noteFromPenalty($penaltyAfter);
        }
    }

    /** Avertit les parents d'un statut (utilisé aussi par le billet d'entrée des retards). */
    public function notifierParents(int $studentId, int $controlStatusId, array $data, ?int $schoolId): void
    {
        $this->notifyParents($studentId, $controlStatusId, $data, $schoolId);
    }

    protected function notifyParents(int $studentId, int $controlStatusId, array $data, ?int $schoolId): void
    {
        $eleve = Eleve::with('parents')->find($studentId);
        $status = Controle::find($controlStatusId);
        $emailEnabled = $this->schoolAllowsParentEmails($schoolId);

        if (!$eleve || !$status || $status->alertControle !== 'oui') {
            return;
        }

        $message = "Votre enfant {$eleve->prenom_eleve} {$eleve->nom_eleve} a été marqué \"{$status->type_controle}\" pendant l’appel {$data['libelle']} du " . date('d/m/Y', strtotime($data['date'])) . '.';
        // WhatsApp : seulement pour une absence (« Absence », « Absent », « Absence injustifiée »…), si l'école le permet.
        $whatsapp = $this->schoolAllowsParentWhatsApp($schoolId) && preg_match('/absen/iu', (string) $status->type_controle)
            ? app(\App\Services\Notifications\WhatsApp::class) : null;
        if ($whatsapp && !$whatsapp->actif()) {
            $whatsapp = null;
        }
        $nomEcole = (string) (Ecole::withoutGlobalScopes()->whereKey($schoolId)->value('nomEcole') ?: session('nomEcole', 'KalanNet'));

        foreach ($eleve->parents as $parent) {
            if (($parent->pivot->informer ?? 'Non') !== 'Oui') {
                continue;
            }

            if (SchemaExiste::table('app_notifications')) {
                User::where('id_parent', $parent->id_parent)->get()->each(function (User $user) use ($message, $eleve) {
                    AppNotification::create([
                        'user_id' => $user->idUtilisateur,
                        'type' => 'controle',
                        'title' => 'Appel de présence',
                        'message' => $message,
                        'link' => route('dashboard', [], false) . '#appel-presence-parent',
                        'data' => ['event' => 'EXAM_CALL_STATUS', 'id_eleve' => $eleve->id_eleve],
                    ]);
                });
            }

            if ($whatsapp && $parent->telephone_parent
                && ($numero = \App\Services\Notifications\WhatsApp::numeroInternational((string) $parent->telephone_parent, $schoolId))) {
                $contenu = [
                    'eleve' => trim($eleve->prenom_eleve.' '.$eleve->nom_eleve),
                    'statut' => (string) $status->type_controle,
                    'appel' => (string) $data['libelle'],
                    'date' => date('d/m/Y', strtotime($data['date'])),
                    'ecole' => $nomEcole,
                ];
                // Envoyé une fois la page affichée : l'enregistrement de l'appel n'attend pas WhatsApp.
                app()->terminating(fn () => $whatsapp->envoyerAbsence($numero, $contenu));
            }

            if ($emailEnabled && $parent->email_parent) {
                try {
                    Mail::to($parent->email_parent)->send(new AppelNotification(
                        prenomEleve:    $eleve->prenom_eleve,
                        nomEleve:       $eleve->nom_eleve,
                        statutControle: $status->type_controle,
                        libelleAppel:   $data['libelle'],
                        dateAppel:      date('d/m/Y', strtotime($data['date'])),
                        nomEcole:       session('nomEcole', 'KalanNet'),
                    ));
                } catch (\Throwable $exception) {
                    report($exception);
                }
            }
        }
    }

    protected function schoolAllowsParentWhatsApp(?int $schoolId): bool
    {
        if (!$schoolId || !SchemaExiste::colonne('ecole', 'notification_whatsapp')) {
            return (bool) $schoolId;
        }

        return (bool) Ecole::withoutGlobalScopes()->where('idEcole', $schoolId)->value('notification_whatsapp');
    }

    protected function schoolAllowsParentEmails(?int $schoolId): bool
    {
        if (!$schoolId || !SchemaExiste::colonne('ecole', 'notification_email')) {
            return true;
        }

        return (bool) Ecole::withoutGlobalScopes()
            ->where('idEcole', $schoolId)
            ->value('notification_email');
    }

    protected function authorizeAccess(array $permissions): void
    {
        $user = Auth::user();
        if (!$user || ($user->droit !== 'SupAdmin' && !$user->userHasAnyPermission($permissions))) {
            abort(403);
        }
    }

    protected function authorizeClass(int $classId, ?int $schoolId, $user): void
    {
        $classe = Classe::findOrFail($classId);

        if ($user->droit !== 'SupAdmin' && (int) $classe->idEcole !== (int) $schoolId) {
            abort(403);
        }

        if ($user->droit === 'enseignant') {
            $allowed = LigneClasse::where('id_enseignants', $user->id_enseignant)
                ->where('id_classe', $classId)
                ->exists();

            if (!$allowed) {
                abort(403);
            }
        }
    }
}
