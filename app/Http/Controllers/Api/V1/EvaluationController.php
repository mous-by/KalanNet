<?php

namespace App\Http\Controllers\Api\V1;

use App\Support\SchemaExiste;
use App\Http\Controllers\EvaluationController as WebEvaluationController;
use App\Models\Classe;
use App\Models\Evaluation;
use App\Models\LigneEvaluation;
use App\Models\Matiere;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EvaluationController extends WebEvaluationController
{
    public function index(Request $request)
    {
        $this->authorizePermission('evaluation_apercu');
        $context = $this->evaluationContext();
        $filters = $request->only(['id_classe', 'id_matiere', 'id_annee_scolaire', 'id_trimestre', 'mois']);

        $validationSelect = SchemaExiste::colonne('ligne_evaluation', 'validation_status')
            ? "MIN(COALESCE(ligne_evaluation.validation_status, 'valide')) as validation_status"
            : "'valide' as validation_status";

        $user = $request->user();
        $idEcole = session('idEcole') ?: $user->idEcole;

        $evaluations = LigneEvaluation::query()
            ->with(['evaluation', 'classe', 'matiere', 'trimestre'])
            ->selectRaw("MIN(ligne_evaluation.id_ligneEvaluation) as id_ligneEvaluation, ligne_evaluation.id_evaluation, ligne_evaluation.id_classe, ligne_evaluation.id_matiere, ligne_evaluation.id_annee_scolaire, ligne_evaluation.id_trimestre, ligne_evaluation.mois, {$validationSelect}")
            ->join('evaluation as e', 'e.id_evaluation', '=', 'ligne_evaluation.id_evaluation')
            ->when($user->droit !== 'SupAdmin', fn ($q) => $q->whereIn(
                'ligne_evaluation.id_classe',
                Classe::withoutGlobalScopes()->where('idEcole', $idEcole)->select('id_classe')
            ))
            ->when($user->id_enseignant, fn ($q, $teacherId) => $q->where('ligne_evaluation.id_enseignant', $teacherId))
            ->when($filters['id_classe'] ?? null, fn ($q, $value) => $q->where('ligne_evaluation.id_classe', $value))
            ->when($filters['id_matiere'] ?? null, fn ($q, $value) => $q->where('ligne_evaluation.id_matiere', $value))
            ->when($filters['id_annee_scolaire'] ?? null, fn ($q, $value) => $q->where('ligne_evaluation.id_annee_scolaire', $value))
            ->when($filters['mois'] ?? null, fn ($q, $value) => $q->where('ligne_evaluation.mois', $value))
            ->when(empty($filters['mois']) && !empty($filters['id_trimestre']), fn ($q) => $q->where('ligne_evaluation.id_trimestre', $filters['id_trimestre']))
            ->groupBy('ligne_evaluation.id_evaluation', 'ligne_evaluation.id_classe', 'ligne_evaluation.id_matiere', 'ligne_evaluation.id_annee_scolaire', 'ligne_evaluation.id_trimestre', 'ligne_evaluation.mois')
            ->orderByDesc('e.date_evaluation')
            ->paginate(20)
            ->withQueryString();

        return response()->json($context + ['evaluations' => $evaluations]);
    }

    public function store(Request $request)
    {
        $this->authorizePermission('evaluation_creation');
        $data = $this->validateProgramme($request);
        $idEnseignant = $this->enseignantDeLEvaluation($request, $data);

        $students = $this->studentsForEvaluation($data['id_classe'], $data['id_annee_scolaire'], $data['id_matiere'])->pluck('id_eleve')->all();
        if (empty($students)) {
            throw ValidationException::withMessages(['id_classe' => 'Aucun élève trouvé pour cette classe, cette année scolaire et — le cas échéant — cette langue LV2.']);
        }

        $evaluation = DB::transaction(function () use ($data, $idEnseignant, $students) {
            $evaluation = Evaluation::create([
                'libeller' => $data['libeller'],
                'date_evaluation' => $data['date_evaluation'],
                'heure_debut' => $data['heure_debut'],
                'heure_fin' => $data['heure_fin'],
            ]);

            foreach ($students as $idEleve) {
                LigneEvaluation::create([
                    'id_evaluation' => $evaluation->id_evaluation,
                    'id_classe' => $data['id_classe'],
                    'id_matiere' => $data['id_matiere'],
                    'id_annee_scolaire' => $data['id_annee_scolaire'],
                    'id_trimestre' => $data['id_trimestre'] ?? null,
                    'id_note' => $data['id_note'],
                    'id_eleve' => $idEleve,
                    'note' => null,
                    'id_enseignant' => $idEnseignant,
                    'mois' => $data['mois'] ?? null,
                ]);
            }

            return $evaluation;
        });

        return response()->json($evaluation, 201);
    }

    public function show($id)
    {
        $this->authorizePermission('evaluation_apercu');
        $evaluation = Evaluation::findOrFail($id);

        $details = LigneEvaluation::with(['eleve', 'matiere', 'classe', 'noteType', 'trimestre'])
            ->where('id_evaluation', $evaluation->id_evaluation)
            ->orderBy('id_classe')
            ->orderBy('id_matiere')
            ->orderBy('id_eleve')
            ->get();
        $details = $this->triParNom($details);
        $this->authorizeEvaluationLines($details);

        $firstLine = $details->first();
        $classe = $firstLine?->classe ?? new Classe(['nom_classe' => 'Non renseignée']);
        $this->authorizeClasse($classe);

        $verrou = $firstLine ? $this->verrouNotes($firstLine->classe, (int) $firstLine->id_annee_scolaire, $firstLine->id_trimestre ? (int) $firstLine->id_trimestre : null, $firstLine->mois ? (int) $firstLine->mois : null) : '';
        $verrouillees = $details->filter(fn ($l) => $this->noteVerrouillee($verrou, $l))->pluck('id_ligneEvaluation')->map(fn ($v) => (int) $v)->values();

        return response()->json([
            'evaluation' => $evaluation,
            // Notes que l'utilisateur ne peut plus modifier (validées dans le privé, bulletin publié).
            'verrouillees' => $verrouillees,
            'message_verrou' => $verrouillees->isNotEmpty() ? $this->messageVerrou($verrou) : null,
            'note_classe' => $firstLine ? $this->noteClasseInfo($evaluation, $firstLine->loadMissing('noteType')) : null,
            'details' => $details,
            'matiere' => $firstLine?->matiere ?? new Matiere(['nom_matiere' => 'Non renseignée']),
            'classe' => $classe,
        ]);
    }

    public function updateProgramme(Request $request, int $id)
    {
        $this->authorizePermission('evaluation_modification');
        $evaluation = Evaluation::findOrFail($id);
        $details = LigneEvaluation::with('classe')->where('id_evaluation', $evaluation->id_evaluation)->get();

        abort_if($details->isEmpty(), 404);
        $this->authorizeEvaluationLines($details);
        $this->authorizeClasse($details->first()->classe);

        $data = $this->validateProgramme($request);
        $students = $this->studentsForEvaluation($data['id_classe'], $data['id_annee_scolaire'], $data['id_matiere'])->pluck('id_eleve')->all();
        if (empty($students)) {
            throw ValidationException::withMessages(['id_classe' => 'Aucun élève trouvé pour cette classe, cette année scolaire et — le cas échéant — cette langue LV2.']);
        }
        $idEnseignant = $this->enseignantDeLEvaluation($request, $data, (int) $details->first()->id_enseignant ?: null);

        DB::transaction(function () use ($evaluation, $data, $students, $idEnseignant) {
            $evaluation->update([
                'libeller' => $data['libeller'],
                'date_evaluation' => $data['date_evaluation'],
                'heure_debut' => $data['heure_debut'],
                'heure_fin' => $data['heure_fin'],
                'updated_at' => now(),
            ]);

            $existingNotes = LigneEvaluation::where('id_evaluation', $evaluation->id_evaluation)
                ->pluck('note', 'id_eleve');

            LigneEvaluation::where('id_evaluation', $evaluation->id_evaluation)->delete();

            foreach ($students as $idEleve) {
                LigneEvaluation::create([
                    'id_evaluation' => $evaluation->id_evaluation,
                    'id_classe' => $data['id_classe'],
                    'id_matiere' => $data['id_matiere'],
                    'id_annee_scolaire' => $data['id_annee_scolaire'],
                    'id_trimestre' => $data['id_trimestre'] ?? null,
                    'id_note' => $data['id_note'],
                    'id_eleve' => $idEleve,
                    'note' => $existingNotes[$idEleve] ?? null,
                    'id_enseignant' => $idEnseignant,
                    'mois' => $data['mois'] ?? null,
                ]);
            }
        });

        return response()->json(['success' => true]);
    }

    public function update(Request $request, int $id)
    {
        $this->authorizePermission('evaluation_modification');
        $evaluation = Evaluation::findOrFail($id);
        $details = LigneEvaluation::with(['classe.ecole', 'noteType', 'matiere', 'eleve'])->where('id_evaluation', $evaluation->id_evaluation)->get();
        abort_if($details->isEmpty(), 404);
        $this->authorizeEvaluationLines($details);
        $this->authorizeClasse($details->first()->classe);

        $maxNote = $this->maxNoteFor($details->first()->noteType, $details->first()->classe, $details->first()->mois);
        $data = $request->validate([
            'id_ligneEvaluation' => 'required|array|min:1',
            'id_ligneEvaluation.*' => 'required|integer|exists:ligne_evaluation,id_ligneEvaluation',
            'note' => 'required|array|min:1',
            'note.*' => 'nullable|numeric|min:0|max:' . $maxNote,
        ]);

        // Defense en profondeur : voir le meme controle dans le
        // controleur web (EvaluationController::update()) — a garder
        // synchronise, ce controleur duplique la methode plutot que d'en
        // heriter.
        $linesById = $details->keyBy('id_ligneEvaluation');
        foreach ($data['id_ligneEvaluation'] as $lineId) {
            $line = $linesById->get($lineId);
            if ($line && $line->matiere?->est_lv2 && (int) $line->eleve?->id_matiere_lv2 !== (int) $line->id_matiere) {
                throw ValidationException::withMessages([
                    'id_ligneEvaluation' => "La langue LV2 de {$line->eleve?->prenom_eleve} {$line->eleve?->nom_eleve} ne correspond plus à la matière de cette évaluation.",
                ]);
            }
        }

        // Notes verrouillées (validées dans le privé, bulletin publié) : refusées si elles changent.
        $premiere = $details->first();
        $verrou = $this->verrouNotes($premiere->classe, (int) $premiere->id_annee_scolaire, $premiere->id_trimestre ? (int) $premiere->id_trimestre : null, $premiere->mois ? (int) $premiere->mois : null);
        $envoi = [];
        foreach ($data['id_ligneEvaluation'] as $index => $lineId) {
            $envoi[(int) $lineId] = $this->normalizeNote($data['note'][$index] ?? null);
        }
        $gardees = $this->retirerNotesVerrouillees($verrou, $linesById, $envoi);
        $data['id_ligneEvaluation'] = array_keys($gardees);
        $data['note'] = array_values($gardees);

        DB::transaction(function () use ($evaluation, $data, $details) {
            $validationStatus = $this->saisieAValider($details->first()->classe) ? 'en_attente' : 'valide';
            $validationColumns = $this->validationColumns($validationStatus);
            // Notes actuelles, lues sous verrou : l'application envoie toute la liste.
            $actuelles = LigneEvaluation::where('id_evaluation', $evaluation->id_evaluation)->lockForUpdate()->pluck('note', 'id_ligneEvaluation');

            foreach ($data['id_ligneEvaluation'] as $index => $lineId) {
                $note = $this->normalizeNote($data['note'][$index] ?? null);
                // Case vide : pas de note saisie, jamais un effacement (une note saisie
                // ailleurs depuis l'ouverture de l'écran, ou en attente hors réseau, resterait perdue).
                // Note inchangée : rien n'est réécrit, et une note validée le reste.
                if ($note === null || !$actuelles->has($lineId)
                    || ($actuelles[$lineId] !== null && (float) $actuelles[$lineId] === (float) $note)) {
                    continue;
                }
                LigneEvaluation::where('id_evaluation', $evaluation->id_evaluation)
                    ->where('id_ligneEvaluation', $lineId)
                    ->update(array_merge(['note' => $note], $validationColumns));
            }
        });

        $this->notifyNoteValidators($evaluation);

        return response()->json(['success' => true]);
    }

    public function validateNotes(int $id)
    {
        $this->authorizeNoteValidation();

        $evaluation = Evaluation::findOrFail($id);
        $details = LigneEvaluation::with(['classe'])->where('id_evaluation', $evaluation->id_evaluation)->get();

        abort_if($details->isEmpty(), 404);
        $this->authorizeClasse($details->first()->classe);

        LigneEvaluation::where('id_evaluation', $evaluation->id_evaluation)
            ->update($this->validationColumns('valide'));

        return response()->json(['success' => true]);
    }

    public function destroy(int $id)
    {
        $this->authorizePermission('evaluation_supprimer');
        $evaluation = Evaluation::findOrFail($id);
        $firstLine = LigneEvaluation::with('classe')->where('id_evaluation', $evaluation->id_evaluation)->first();
        if ($firstLine) {
            $this->authorizeEvaluationLines(collect([$firstLine]));
            // Classe d'une autre école : filtrée (null) par BelongsToSchool, donc 404.
            $this->authorizeClasse($firstLine->classe);
        }
        // Notes verrouillées (validées dans le privé, bulletin publié) : l'évaluation ne se supprime plus.
        if ($firstLine) {
            $verrou = $this->verrouNotes($firstLine->classe, (int) $firstLine->id_annee_scolaire, $firstLine->id_trimestre ? (int) $firstLine->id_trimestre : null, $firstLine->mois ? (int) $firstLine->mois : null);
            $bloquee = $verrou !== '' && LigneEvaluation::where('id_evaluation', $evaluation->id_evaluation)->get()->contains(fn ($l) => $this->noteVerrouillee($verrou, $l));
            if ($bloquee) {
                return response()->json(['message' => 'Suppression impossible. '.$this->messageVerrou($verrou)], 422);
            }
        }

        DB::transaction(function () use ($evaluation) {
            LigneEvaluation::where('id_evaluation', $evaluation->id_evaluation)->delete();
            $evaluation->delete();
        });

        return response()->json(['success' => true]);
    }

    /** Note de classe de la matière pour la période de ce devoir (application mobile). */
    public function noteClasseApi(Request $request, int $id)
    {
        $message = $this->appliquerNoteClasse($request, $id);
        $evaluation = Evaluation::findOrFail($id);
        $ligne = LigneEvaluation::with('noteType')->where('id_evaluation', $id)->first();

        return response()->json(['message' => $message, 'note_classe' => $this->noteClasseInfo($evaluation, $ligne)]);
    }
}
