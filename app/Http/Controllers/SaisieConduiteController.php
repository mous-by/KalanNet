<?php

namespace App\Http\Controllers;

use App\Models\AnneeScolaire;
use App\Models\Trimestre;
use App\Services\ConductNoteService;
use App\Support\Ordres;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saisie des notes de conduite, comme la saisie rapide des notes : classe -> année -> trimestre -> tous les élèves à
 * la suite. Une note saisie ici est « manuelle » : elle l'emporte sur la note calculée d'après les contrôles
 * (18 moins les pénalités) et n'est plus recalculée. Vider le champ rend la main au calcul automatique.
 * Conduite au trimestre seulement, hors Fondamental I (notes sur 10, sans conduite) et Jardin.
 */
class SaisieConduiteController extends EvaluationController
{
    public const SUR = 20;

    /** Permission « Saisir les notes de conduite » : l'Admin par défaut, il la délègue (pas aux enseignants d'office). */
    public static function autorise(?\App\Models\User $user): bool
    {
        return $user && ($user->droit === 'SupAdmin' || $user->userHasPermission('conduite_saisie'));
    }

    private function autoriser(): void
    {
        abort_unless(self::autorise(Auth::user()), 403, 'Permission insuffisante.');
    }

    private function choix(Request $request): array
    {
        $data = $request->validate([
            'id_classe' => 'required|integer',
            'id_annee_scolaire' => 'required|integer|exists:anneescolaire,id_anneeScolaire',
            'id_trimestre' => 'required|integer|exists:trimestre,id_trimestre',
        ], ['id_trimestre.required' => 'Choisissez le trimestre.']);

        // Mêmes classes que la saisie des notes (celles de l'enseignant connecté seulement).
        $classe = $this->evaluationContext()['classes']->firstWhere('id_classe', (int) $data['id_classe']);
        abort_if(!$classe, 404);
        $this->authorizeClasse($classe);
        if (Ordres::surDix($classe->ordreEnseignement) || Ordres::sansNotes($classe->ordreEnseignement)) {
            throw ValidationException::withMessages(['id_classe' => 'Cette classe n\'a pas de note de conduite.']);
        }

        return ['classe' => $classe, 'annee' => AnneeScolaire::findOrFail((int) $data['id_annee_scolaire']), 'id_trimestre' => (int) $data['id_trimestre']];
    }

    /** Élèves de la classe avec leur note de conduite actuelle et d'où elle vient. */
    public function charger(Request $request)
    {
        $this->autoriser();
        $c = $this->choix($request);
        $idEcole = (int) $c['classe']->idEcole;
        $eleves = $this->studentsForEvaluation($c['classe']->id_classe, $c['annee']->id_anneeScolaire);
        $ids = $eleves->pluck('id_eleve');

        $enregistrees = DB::table('conduite')->where('id_classe', $c['classe']->id_classe)->where('id_annee_scolaire', $c['annee']->id_anneeScolaire)
            ->where('id_trimestre', $c['id_trimestre'])->whereIn('id_eleve', $ids)->get()->keyBy('id_eleve');
        $penalites = DB::table('controle_eleve')->leftJoin('controle', 'controle.id_controle', '=', 'controle_eleve.id_controle')
            ->where('controle_eleve.id_classe', $c['classe']->id_classe)->where('controle_eleve.id_annee_scolaire', $c['annee']->id_anneeScolaire)
            ->where('controle_eleve.id_trimestre', $c['id_trimestre'])->where('controle_eleve.id_ecole', $idEcole)->whereIn('controle_eleve.id_eleve', $ids)
            ->groupBy('controle_eleve.id_eleve')
            ->selectRaw('controle_eleve.id_eleve as id_eleve, SUM(ABS(COALESCE(controle.penalite_conduite, 0))) as penalite')
            ->pluck('penalite', 'id_eleve');
        $service = app(ConductNoteService::class);
        $format = fn ($n) => $n === null ? '' : rtrim(rtrim(number_format((float) $n, 2, ',', ''), '0'), ',');

        return response()->json([
            'classe' => $c['classe']->nom_classe,
            'trimestre' => Trimestre::find($c['id_trimestre'])?->nom_trimestre,
            'sur' => self::SUR,
            'eleves' => $eleves->map(function ($e) use ($enregistrees, $penalites, $service, $format) {
                $ligne = $enregistrees->get($e->id_eleve);
                $manuelle = $ligne && !empty($ligne->saisie_manuelle);
                $calculee = isset($penalites[$e->id_eleve]) ? $service->noteFromPenalty((float) $penalites[$e->id_eleve]) : null;
                // Même règle que le bulletin : manuelle, sinon calculée d'après les contrôles, sinon déjà enregistrée.
                [$note, $source] = match (true) {
                    $manuelle => [$ligne->note_conduite, 'manuelle'],
                    $calculee !== null => [$calculee, 'controles'],
                    $ligne && $ligne->note_conduite !== null => [$ligne->note_conduite, 'enregistree'],
                    default => [null, 'aucune'],
                };

                return [
                    'id_eleve' => (int) $e->id_eleve,
                    'nom' => trim($e->prenom_eleve.' '.$e->nom_eleve),
                    'matricule' => $e->matricule,
                    'note' => $format($note),
                    'source' => $source,
                    'calculee' => $format($calculee),
                    'penalite' => isset($penalites[$e->id_eleve]) ? $format($penalites[$e->id_eleve]) : null,
                ];
            })->values(),
        ]);
    }

    /** Enregistre les notes saisies (manuelles) ; un champ vidé rend la note au calcul automatique. */
    public function enregistrer(Request $request)
    {
        $this->autoriser();
        $c = $this->choix($request);
        $data = $request->validate([
            'notes' => 'required|array',
            'notes.*' => ['nullable', 'regex:/^\s*\d{1,2}([.,]\d{1,2})?\s*$/'],
        ], ['notes.*.regex' => 'Une note de conduite n\'est pas un nombre valide (ex. 15 ou 15,5).']);

        $ids = $this->studentsForEvaluation($c['classe']->id_classe, $c['annee']->id_anneeScolaire)->pluck('id_eleve')->map(fn ($id) => (int) $id)->flip();
        $cle = fn (int $idEleve) => ['id_annee_scolaire' => $c['annee']->id_anneeScolaire, 'id_classe' => $c['classe']->id_classe, 'id_trimestre' => $c['id_trimestre'], 'id_eleve' => $idEleve];
        $resume = ['enregistrees' => 0, 'automatiques' => 0];

        foreach ($data['notes'] as $idEleve => $valeur) {
            if ($valeur !== null && trim((string) $valeur) !== '' && $this->normalizeNote($valeur) > self::SUR) {
                throw ValidationException::withMessages(['notes' => 'Une note de conduite dépasse 20.']);
            }
        }

        DB::transaction(function () use ($data, $ids, $cle, $c, &$resume) {
            foreach ($data['notes'] as $idEleve => $valeur) {
                $idEleve = (int) $idEleve;
                if (!isset($ids[$idEleve])) {
                    continue;
                }
                if ($valeur === null || trim((string) $valeur) === '') {
                    // Plus de note manuelle : retour au calcul d'après les contrôles.
                    $manuelle = DB::table('conduite')->where($cle($idEleve))->where('saisie_manuelle', true);
                    if ($manuelle->exists()) {
                        $manuelle->delete();
                        // Avec des contrôles, la note calculée est réenregistrée ; sans contrôle, pas de note (comme avant).
                        $avecControles = DB::table('controle_eleve')->where('id_eleve', $idEleve)->where('id_classe', $c['classe']->id_classe)
                            ->where('id_annee_scolaire', $c['annee']->id_anneeScolaire)->where('id_trimestre', $c['id_trimestre'])->exists();
                        if ($avecControles) {
                            app(ConductNoteService::class)->syncStudent($idEleve, $c['classe']->id_classe, $c['annee']->id_anneeScolaire, $c['id_trimestre'], (int) $c['classe']->idEcole);
                        }
                        $resume['automatiques']++;
                    }
                    continue;
                }
                DB::table('conduite')->updateOrInsert($cle($idEleve), ['note_conduite' => $this->normalizeNote($valeur), 'saisie_manuelle' => true]);
                $resume['enregistrees']++;
            }
        });

        $message = "{$resume['enregistrees']} note(s) de conduite enregistrée(s)"
            .($resume['automatiques'] ? ", {$resume['automatiques']} rendue(s) au calcul automatique" : '').'.';

        return response()->json(['message' => $message] + $resume);
    }
}
