<?php

namespace App\Http\Controllers;

use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\Evaluation;
use App\Models\LigneClasse;
use App\Models\LigneEvaluation;
use App\Models\Note;
use App\Models\Trimestre;
use App\Support\Ordres;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saisie rapide des notes : une fois les fiches de notes remplies au bic, toutes les matières d'une classe se
 * saisissent à la suite, comme sur la fiche imprimée (élèves dans le même ordre), pour un devoir ou une composition
 * d'une période. Chaque matière notée devient une évaluation : celle qui existe déjà pour ce devoir (ou cette
 * composition) et cette période est complétée, sinon elle est créée. Mêmes règles que la saisie classique : barème
 * du type de note, élèves de la LV2, matières de l'enseignant connecté, validation des notes dans le privé.
 */
class SaisieRapideNotesController extends EvaluationController
{
    private function autoriser(): void
    {
        $user = Auth::user();
        abort_unless($user && ($user->droit === 'SupAdmin' || $user->userHasPermission('evaluation_modification')), 403, 'Permission insuffisante.');
    }

    /**
     * Choix de la saisie rapide pour l'application mobile : classes (celles de l'enseignant connecté seulement), avec
     * leurs périodes permises (mêmes règles que choix()), années et types de note (devoir, composition, puis les autres).
     */
    public function options()
    {
        $this->autoriser();
        $context = $this->evaluationContext();
        $user = Auth::user();
        $idEcole = (int) (session('idEcole') ?: $user->idEcole);
        $trimestres = Trimestre::orderBy('id_trimestre')->get();
        $moisAnnee = [9, 10, 11, 12, 1, 2, 3, 4, 5, 6];

        $classes = $context['classes']->reject(fn ($classe) => Ordres::sansNotes($classe->ordreEnseignement))
            ->map(function ($classe) use ($trimestres, $moisAnnee) {
                $ordre = $classe->ordreEnseignement;
                $avecMois = Ordres::surDix($ordre) || $ordre === 'fondamentale2';
                $avecTrimestre = !Ordres::surDix($ordre) || \App\Support\TrimestreFondamental1::concerne($classe);
                $periodes = collect();
                if ($avecTrimestre) {
                    $periodes = $periodes->merge($trimestres->map(fn ($t) => ['value' => 't'.$t->id_trimestre, 'label' => $t->nom_trimestre]));
                }
                if ($avecMois) {
                    $periodes = $periodes->merge(collect($moisAnnee)->map(fn ($m) => ['value' => 'm'.$m, 'label' => self::MOIS[$m]]));
                }

                return ['id_classe' => (int) $classe->id_classe, 'nom_classe' => $classe->nom_classe, 'periodes' => $periodes->values()];
            })->values();

        $ordreType = fn ($n) => array_search(strtolower((string) $n->typeNote), ['devoir', 'composition'], true);
        $types = $context['notes']->unique(fn ($n) => strtolower((string) $n->typeNote))
            ->sortBy(fn ($n) => [$ordreType($n) === false ? 9 : $ordreType($n), (string) $n->typeNote])
            ->map(fn ($n) => [
                'id_note' => (int) $n->id_note,
                'libelle' => ucfirst(strtolower((string) $n->typeNote)),
                'sur' => (float) ($n->valeur ?: 20),
                'devoir' => $this->estDevoir($n),
            ])->values();

        return response()->json([
            'classes' => $classes,
            'annees' => $context['annees']->map(fn ($a) => ['id_annee_scolaire' => (int) $a->id_anneeScolaire, 'annee' => $a->annee])->values(),
            'annee_en_cours' => AnneeScolaire::enCours($idEcole ?: null)?->id_anneeScolaire,
            'types' => $types,
            'peut_creer' => $user->droit === 'SupAdmin' || $user->userHasPermission('evaluation_creation'),
        ]);
    }

    /** Classe, année, type de note, période et rang du devoir demandés, contrôlés comme pour une évaluation programmée. */
    private function choix(Request $request): array
    {
        $data = $request->validate([
            'id_classe' => 'required|integer',
            'id_annee_scolaire' => 'required|integer|exists:anneescolaire,id_anneeScolaire',
            'id_note' => 'required|integer',
            'periode' => ['required', 'regex:/^[tm]\d{1,2}$/'],
            'rang' => 'nullable|integer|min:1|max:5',
        ], ['periode.required' => 'Choisissez la période.']);

        $classe = Classe::with(['ligneClasses.matiere', 'ligneClasses.enseignant'])->find((int) $data['id_classe']);
        $this->authorizeClasse($classe);
        abort_if(Ordres::sansNotes($classe->ordreEnseignement), 422, 'Cette classe n\'a pas de notes.');
        $note = Note::find((int) $data['id_note']);
        if (!$note) {
            throw ValidationException::withMessages(['id_note' => 'Type de note inconnu pour cette école.']);
        }

        $type = $data['periode'][0];
        $numero = (int) substr($data['periode'], 1);
        $ordre = $classe->ordreEnseignement;
        $avecMois = Ordres::surDix($ordre) || $ordre === 'fondamentale2';
        // Fondamental I : trimestres seulement en 6e année (en plus des compositions mensuelles).
        $avecTrimestre = !Ordres::surDix($ordre) || \App\Support\TrimestreFondamental1::concerne($classe);
        if (($type === 'm' && (!$avecMois || !isset(self::MOIS[$numero]))) || ($type === 't' && (!$avecTrimestre || !Trimestre::whereKey($numero)->exists()))) {
            throw ValidationException::withMessages(['periode' => 'Cette période ne convient pas à cette classe.']);
        }

        return [
            'classe' => $classe,
            'annee' => AnneeScolaire::findOrFail((int) $data['id_annee_scolaire']),
            'note' => $note,
            'id_trimestre' => $type === 't' ? $numero : null,
            'mois' => $type === 'm' ? $numero : null,
            // Une composition est unique pour la période ; les devoirs sont numérotés comme sur la fiche (Devoir 1, 2…).
            'rang' => $this->estDevoir($note) ? (int) ($data['rang'] ?? 1) : 1,
        ];
    }

    private function verrouDeLaSaisie(array $c): string
    {
        return $this->verrouNotes($c['classe'], (int) $c['annee']->id_anneeScolaire, $c['id_trimestre'], $c['mois']);
    }

    /** Évaluation déjà existante pour cette matière, ce type de note, cette période et ce rang (sinon null). */
    private function evaluationExistante(array $c, int $idMatiere): ?int
    {
        $ids = LigneEvaluation::query()
            ->join('evaluation as e', 'e.id_evaluation', '=', 'ligne_evaluation.id_evaluation')
            ->where('ligne_evaluation.id_classe', $c['classe']->id_classe)
            ->where('ligne_evaluation.id_matiere', $idMatiere)
            ->where('ligne_evaluation.id_annee_scolaire', $c['annee']->id_anneeScolaire)
            ->where('ligne_evaluation.id_note', $c['note']->id_note)
            ->when($c['id_trimestre'], fn ($q) => $q->where('ligne_evaluation.id_trimestre', $c['id_trimestre']), fn ($q) => $q->whereNull('ligne_evaluation.id_trimestre'))
            ->when($c['mois'], fn ($q) => $q->where('ligne_evaluation.mois', $c['mois']), fn ($q) => $q->whereNull('ligne_evaluation.mois'))
            ->groupBy('ligne_evaluation.id_evaluation', 'e.date_evaluation', 'e.libeller')
            ->orderBy('e.date_evaluation')->orderBy('ligne_evaluation.id_evaluation')
            ->get(['ligne_evaluation.id_evaluation', 'e.libeller']);

        if (!$this->estDevoir($c['note'])) {
            return $ids->isNotEmpty() ? (int) $ids->first()->id_evaluation : null;
        }

        // Devoir n : d'abord celui qui porte ce numéro (« Devoir 2 - … »), sinon le n-ième par date parmi ceux qui
        // n'ont pas de numéro (un « Devoir 3 » déjà créé ne devient jamais le devoir 1).
        $numero = fn ($libelle) => preg_match('/^\s*devoir\s*n?°?\s*(\d+)/iu', (string) $libelle, $m) ? (int) $m[1] : null;
        $nomme = $ids->first(fn ($e) => $numero($e->libeller) === $c['rang']);
        if ($nomme) {
            return (int) $nomme->id_evaluation;
        }
        $sansNumero = $ids->filter(fn ($e) => $numero($e->libeller) === null)->values();

        return isset($sansNumero[$c['rang'] - 1]) ? (int) $sansNumero[$c['rang'] - 1]->id_evaluation : null;
    }

    /** Matières saisissables : celles de la fiche ; au trimestre d'une 6e année du Fondamental I, les matières composées. */
    private function matieresDeLaSaisie(array $c)
    {
        $lignes = $this->matieresPourFiches($c['classe']);
        if (\App\Support\TrimestreFondamental1::trimestre($c['classe'], $c['mois'])) {
            $lignes = $lignes->filter(fn ($l) => \App\Support\TrimestreFondamental1::matiereComposee($c['classe'], (int) $l->id_matiere))->values();
        }

        return $lignes;
    }

    /** Matières de la classe (celles de l'enseignant connecté seulement), élèves et notes déjà saisies. */
    public function charger(Request $request)
    {
        $this->autoriser();
        $c = $this->choix($request);

        // Trimestre de 6e (Fondamental I) : coefficient de chaque matière, rappelé si une note dépasse 10.
        $coefsF1 = \App\Support\TrimestreFondamental1::trimestre($c['classe'], $c['mois']) && \App\Support\TrimestreFondamental1::concerne($c['classe'])
            ? \App\Support\TrimestreFondamental1::coefficients((int) $c['classe']->id_classe) : null;
        $verrou = $this->verrouDeLaSaisie($c);
        $matieres = $this->matieresDeLaSaisie($c)->map(function (LigneClasse $ligne) use ($c, $coefsF1, $verrou) {
            $idEvaluation = $this->evaluationExistante($c, (int) $ligne->id_matiere);
            $lignesEval = $idEvaluation ? LigneEvaluation::where('id_evaluation', $idEvaluation)->get()->keyBy('id_eleve') : collect();
            $notes = $lignesEval->map(fn ($l) => $l->note);

            return [
                'id_matiere' => (int) $ligne->id_matiere,
                'nom' => $ligne->matiere->nom_matiere,
                'enseignant' => $ligne->enseignant?->nom_prenom_enseignant,
                'coef_trimestre' => $coefsF1 === null ? null : (float) ($coefsF1[(int) $ligne->id_matiere] ?? 1),
                'id_evaluation' => $idEvaluation,
                'eleves' => $this->studentsForEvaluation($c['classe']->id_classe, $c['annee']->id_anneeScolaire, (int) $ligne->id_matiere)
                    ->map(fn ($e) => [
                        'id_eleve' => (int) $e->id_eleve,
                        'nom' => trim($e->prenom_eleve.' '.$e->nom_eleve),
                        'matricule' => $e->matricule,
                        'note' => isset($notes[$e->id_eleve]) && $notes[$e->id_eleve] !== null ? rtrim(rtrim(number_format((float) $notes[$e->id_eleve], 2, ',', ''), '0'), ',') : '',
                        // Validée dans le privé, ou bulletin publié : plus modifiable par cet utilisateur.
                        'verrouillee' => $verrou === 'publie' || $this->noteVerrouillee($verrou, $lignesEval->get($e->id_eleve)),
                    ])->values(),
            ];
        })->filter(fn ($m) => $m['eleves']->isNotEmpty())->values();

        return response()->json([
            'classe' => $c['classe']->nom_classe,
            'sur' => $this->maxNoteFor($c['note'], $c['classe'], $c['mois']),
            'matieres' => $matieres,
            'a_valider' => $this->saisieAValider($c['classe']),
            'verrou' => $verrou,
            'message_verrou' => $verrou === 'publie' ? $this->messageVerrou($verrou) : null,
        ]);
    }

    /** Enregistre les notes de toutes les matières saisies (une matière laissée vide n'est pas touchée). */
    public function enregistrer(Request $request)
    {
        $this->autoriser();
        $c = $this->choix($request);
        $sur = $this->maxNoteFor($c['note'], $c['classe'], $c['mois']);
        $data = $request->validate([
            'date_evaluation' => 'nullable|date',
            'notes' => 'required|array',
            'notes.*' => 'array',
            'notes.*.*' => ['nullable', 'regex:/^\s*\d{1,3}([.,]\d{1,2})?\s*$/'],
        ], ['notes.*.*.regex' => 'Une note n\'est pas un nombre valide (ex. 12 ou 12,5).']);

        $lignes = $this->matieresDeLaSaisie($c)->keyBy('id_matiere');
        $user = Auth::user();
        $aValider = $this->saisieAValider($c['classe']);
        $periode = $c['mois'] ? self::MOIS[$c['mois']] : (Trimestre::find($c['id_trimestre'])?->nom_trimestre ?? '');
        $libelleType = ucfirst(strtolower((string) $c['note']->typeNote));
        $resume = ['matieres' => 0, 'notes' => 0, 'creees' => 0];
        $evaluationsTouchees = [];

        // Contrôle avant tout enregistrement : barème et matières autorisées.
        $aEnregistrer = [];
        foreach ($data['notes'] as $idMatiere => $notesEleves) {
            $notesEleves = array_filter(array_map(fn ($v) => $v === null ? '' : trim((string) $v), $notesEleves), fn ($v) => $v !== '');
            if ($notesEleves === []) {
                continue;
            }
            $ligne = $lignes->get((int) $idMatiere);
            abort_unless($ligne, 403, 'Matière non autorisée pour cette classe.');
            foreach ($notesEleves as $idEleve => $valeur) {
                if ($this->normalizeNote($valeur) > $sur) {
                    throw ValidationException::withMessages(['notes' => "Une note de {$ligne->matiere->nom_matiere} dépasse le barème (sur {$sur})."]);
                }
            }
            $aEnregistrer[(int) $idMatiere] = $notesEleves;
        }
        // Notes verrouillées (validées dans le privé, bulletin publié) : refusées si elles changent, ignorées sinon.
        $verrou = $this->verrouDeLaSaisie($c);
        if ($verrou !== '') {
            foreach ($aEnregistrer as $idMatiere => $notesEleves) {
                $idEvaluation = $this->evaluationExistante($c, $idMatiere);
                $existantes = $idEvaluation ? LigneEvaluation::where('id_evaluation', $idEvaluation)->get()->keyBy('id_eleve') : collect();
                foreach ($notesEleves as $idEleve => $valeur) {
                    $existante = $existantes->get((int) $idEleve);
                    if (!($verrou === 'publie' || $this->noteVerrouillee($verrou, $existante))) {
                        continue;
                    }
                    if (!$existante || $existante->note === null || (float) $existante->note !== $this->normalizeNote($valeur)) {
                        throw ValidationException::withMessages(['notes' => $lignes->get($idMatiere)->matiere->nom_matiere.' : '.$this->messageVerrou($verrou)]);
                    }
                    unset($aEnregistrer[$idMatiere][$idEleve]);
                }
                if ($aEnregistrer[$idMatiere] === []) {
                    unset($aEnregistrer[$idMatiere]);
                }
            }
        }
        if ($aEnregistrer === []) {
            throw ValidationException::withMessages(['notes' => $verrou !== '' ? 'Aucune note modifiable saisie.' : 'Aucune note saisie.']);
        }

        DB::transaction(function () use ($c, $data, $lignes, $user, $aValider, $periode, $libelleType, $aEnregistrer, &$resume, &$evaluationsTouchees) {
            // Deux saisies simultanées sur la même classe (l'enseignant et l'école, deux onglets) passent l'une après
            // l'autre : la seconde retrouve l'évaluation créée par la première au lieu d'en créer une en double.
            DB::table('classe')->where('id_classe', $c['classe']->id_classe)->lockForUpdate()->value('id_classe');
            foreach ($aEnregistrer as $idMatiere => $notesEleves) {
                $ligne = $lignes->get($idMatiere);
                $eleves = $this->studentsForEvaluation($c['classe']->id_classe, $c['annee']->id_anneeScolaire, $idMatiere)->pluck('id_eleve')->map(fn ($id) => (int) $id)->all();
                $idEvaluation = $this->evaluationExistante($c, $idMatiere);
                $idEnseignant = $user->id_enseignant ?: ($ligne->id_enseignants ?: null);

                if (!$idEvaluation) {
                    if ($user->droit !== 'SupAdmin' && !$user->userHasPermission('evaluation_creation')) {
                        throw ValidationException::withMessages(['notes' => "Aucune évaluation n'existe encore en {$ligne->matiere->nom_matiere} pour ce choix, et vous n'avez pas le droit d'en créer."]);
                    }
                    if (!$idEnseignant) {
                        throw ValidationException::withMessages(['notes' => "Aucun enseignant n'est attribué à {$ligne->matiere->nom_matiere} dans cette classe : attribuez-le dans la classe avant de saisir."]);
                    }
                    $idEvaluation = Evaluation::create([
                        'libeller' => trim($libelleType.($this->estDevoir($c['note']) ? ' '.$c['rang'] : '').' - '.$periode),
                        'date_evaluation' => $data['date_evaluation'] ?? now()->toDateString(),
                        'heure_debut' => '08:00',
                        'heure_fin' => '10:00',
                    ])->id_evaluation;
                    $resume['creees']++;
                }

                $existantes = LigneEvaluation::where('id_evaluation', $idEvaluation)->get()->keyBy('id_eleve');
                $idEnseignant = $idEnseignant ?: $existantes->first()?->id_enseignant;
                $validation = $this->validationColumns($aValider ? 'en_attente' : 'valide');
                foreach ($eleves as $idEleve) {
                    $valeur = $notesEleves[$idEleve] ?? null;
                    $ligneEleve = $existantes->get($idEleve);
                    if ($ligneEleve) {
                        if ($valeur !== null) {
                            $ligneEleve->update(['note' => $this->normalizeNote($valeur)] + $validation);
                            $resume['notes']++;
                        }
                        continue;
                    }
                    LigneEvaluation::create([
                        'id_evaluation' => $idEvaluation,
                        'id_classe' => $c['classe']->id_classe,
                        'id_matiere' => $idMatiere,
                        'id_annee_scolaire' => $c['annee']->id_anneeScolaire,
                        'id_trimestre' => $c['id_trimestre'],
                        'id_note' => $c['note']->id_note,
                        'id_eleve' => $idEleve,
                        'note' => $valeur !== null ? $this->normalizeNote($valeur) : null,
                        'id_enseignant' => $idEnseignant,
                        'mois' => $c['mois'],
                    ] + ($valeur !== null ? $validation : []));
                    $resume['notes'] += $valeur !== null ? 1 : 0;
                }
                $resume['matieres']++;
                $evaluationsTouchees[] = $idEvaluation;
            }
        });

        foreach (array_unique($evaluationsTouchees) as $id) {
            $this->notifyNoteValidators(Evaluation::find($id));
        }

        $message = "{$resume['notes']} note(s) enregistrée(s) dans {$resume['matieres']} matière(s)"
            .($resume['creees'] ? " ({$resume['creees']} évaluation(s) créée(s))" : '').'.'
            .($aValider ? ' Elles sont en attente de validation avant bulletin.' : '');

        return response()->json(['message' => $message] + $resume);
    }
}
