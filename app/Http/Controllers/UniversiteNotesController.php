<?php

namespace App\Http\Controllers;

use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\LmdEcue;
use App\Models\LmdNote;
use App\Models\LmdParcours;
use App\Support\AnneeAffichee;
use App\Support\Universite\Acces;
use App\Support\Universite\ResultatsLmd;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Enseignement supérieur (LMD), lot 3 : saisie des notes par élément constitutif (devoir, examen, rattrapage) et
 * résultats de la classe (moyennes d'UE, de semestre et d'année, crédits acquis, décision, rang).
 */
class UniversiteNotesController extends Controller
{
    public function index(Request $request)
    {
        $this->autoriser();
        $annee = $this->annee($request);
        $classes = Classe::query()->where('mode_evaluation', Classe::MODE_LMD)->orderBy('niveau_lmd')->orderBy('nom_classe')->get();
        $effectifs = DB::table('eleve')->whereIn('id_classe', $classes->pluck('id_classe'))->where('id_annee', $annee?->id_anneeScolaire)
            ->where('etat_dossier', 0)->groupBy('id_classe')->selectRaw('id_classe, count(*) as n')->pluck('n', 'id_classe');

        return view('universite.index', [
            'classes' => $classes,
            'parcours' => LmdParcours::query()->get()->keyBy('id_parcours'),
            'effectifs' => $effectifs,
            'annee' => $annee,
            'annees' => AnneeAffichee::annees(),
        ]);
    }

    /** Une classe : ses UE et éléments constitutifs des deux semestres, avec l'avancement de la saisie. */
    public function classe(Request $request, int $id)
    {
        $this->autoriser();
        $classe = $this->classeLmd($id);
        $annee = $this->annee($request);
        $resultats = new ResultatsLmd($classe, (int) $annee?->id_anneeScolaire);
        $saisies = LmdNote::query()->where('id_classe', $classe->id_classe)->where('id_annee', $annee?->id_anneeScolaire)
            ->where(fn ($q) => $q->whereNotNull('examen')->orWhereNotNull('rattrapage'))
            ->groupBy('id_ecue')->selectRaw('id_ecue, count(*) as n')->pluck('n', 'id_ecue');

        return view('universite.classe', [
            'classe' => $classe,
            'parcours' => LmdParcours::find($classe->id_lmd_parcours),
            'annee' => $annee,
            'annees' => AnneeAffichee::annees(),
            'resultats' => $resultats,
            'saisies' => $saisies,
            'effectif' => $resultats->etudiants->count(),
        ]);
    }

    public function saisie(Request $request, int $id, int $idEcue)
    {
        $this->autoriser();
        $classe = $this->classeLmd($id);
        $ecue = $this->ecue($classe, $idEcue);
        $annee = $this->annee($request);
        $resultats = new ResultatsLmd($classe, (int) $annee?->id_anneeScolaire);
        $dette = $this->estDette($classe, $ecue);
        $ecues = ($dette ? $resultats->uesEnDette() : $resultats->ues->flatten(1))->flatMap->ecues->values();
        $rang = $ecues->search(fn ($e) => (int) $e->id_ecue === (int) $ecue->id_ecue);

        return view('universite.saisie', [
            'classe' => $classe,
            'ecue' => $ecue,
            'annee' => $annee,
            'resultats' => $resultats,
            'etudiants' => $this->etudiantsDe($resultats, $classe, $ecue),
            'dette' => $dette,
            'peutSaisir' => Acces::peutSaisirNotes() && !$resultats->estArretee(),
            'precedent' => $rang !== false && $rang > 0 ? $ecues[$rang - 1] : null,
            'suivant' => $rang !== false ? $ecues->get($rang + 1) : null,
        ]);
    }

    public function enregistrer(Request $request, int $id, int $idEcue)
    {
        $this->autoriser();
        abort_unless(Acces::peutSaisirNotes(), 403, 'Permission insuffisante.');
        $classe = $this->classeLmd($id);
        $ecue = $this->ecue($classe, $idEcue);
        $annee = $this->annee($request);
        abort_unless($annee, 422, 'Aucune année universitaire.');
        $data = $request->validate([
            'notes' => 'nullable|array',
            'notes.*.devoir' => 'nullable|numeric|min:0|max:20',
            'notes.*.examen' => 'nullable|numeric|min:0|max:20',
            'notes.*.rattrapage' => 'nullable|numeric|min:0|max:20',
        ], [
            'notes.*.*.max' => 'Les notes sont sur 20.',
            'notes.*.*.min' => 'Une note ne peut pas être négative.',
            'notes.*.*.numeric' => 'Une note est un nombre (ex. 12,5).',
        ]);

        $resultats = new ResultatsLmd($classe, (int) $annee->id_anneeScolaire);
        if ($resultats->estArretee()) {
            return back()->with('error', 'La délibération de cette classe est arrêtée : les notes ne se modifient plus. Rouvrez-la d\'abord.');
        }
        $inscrits = $this->etudiantsDe($resultats, $classe, $ecue)->pluck('id_eleve')->flip();
        $bilan = ['saisies' => 0, 'retirees' => 0];
        DB::transaction(function () use ($data, $classe, $ecue, $annee, $inscrits, &$bilan) {
            foreach ($data['notes'] ?? [] as $idEleve => $valeurs) {
                if (!$inscrits->has((int) $idEleve)) {
                    continue;
                }
                $valeurs = array_map(fn ($v) => $v === null || $v === '' ? null : round((float) str_replace(',', '.', (string) $v), 2),
                    array_intersect_key($valeurs + ['devoir' => null, 'examen' => null, 'rattrapage' => null], array_flip(['devoir', 'examen', 'rattrapage'])));
                $cle = ['id_eleve' => (int) $idEleve, 'id_ecue' => $ecue->id_ecue, 'id_annee' => $annee->id_anneeScolaire];
                $existante = LmdNote::query()->where($cle)->first();
                if (array_filter($valeurs, fn ($v) => $v !== null) === []) {
                    if ($existante) {
                        $existante->delete();
                        $bilan['retirees']++;
                    }

                    continue;
                }
                $valeurs += ['id_classe' => $classe->id_classe, 'id_ecole' => $classe->idEcole, 'saisie_par' => Auth::id()];
                if ($existante) {
                    $existante->fill($valeurs);
                    if ($existante->isDirty(['devoir', 'examen', 'rattrapage'])) {
                        $existante->save();
                        $bilan['saisies']++;
                    }
                } else {
                    LmdNote::create($cle + $valeurs);
                    $bilan['saisies']++;
                }
            }
        });

        return redirect()->route('universite.saisie', ['id' => $classe->id_classe, 'ecue' => $ecue->id_ecue, 'annee' => $annee->id_anneeScolaire])
            ->with('success', "Notes enregistrées : {$bilan['saisies']} étudiant(s) mis à jour".($bilan['retirees'] ? ", {$bilan['retirees']} note(s) retirée(s)" : '').'.');
    }

    /** Résultats de la classe : un semestre (UE et moyenne) ou l'année (crédits, décision, rang). */
    public function resultats(Request $request, int $id)
    {
        $this->autoriser();
        $classe = $this->classeLmd($id);
        $annee = $this->annee($request);
        $resultats = new ResultatsLmd($classe, (int) $annee?->id_anneeScolaire);
        $vue = $request->query('vue');
        $vue = in_array((int) $vue, $resultats->semestres, true) ? (int) $vue : 'annee';

        return view('universite.resultats', [
            'classe' => $classe,
            'annee' => $annee,
            'resultats' => $resultats,
            'calcul' => $resultats->tous(),
            'vue' => $vue,
        ]);
    }

    private function annee(Request $request): ?AnneeScolaire
    {
        $idEcole = (int) (session('idEcole') ?: Auth::user()?->idEcole);

        return ($request->filled('annee') ? AnneeScolaire::find($request->integer('annee')) : null) ?? AnneeAffichee::annee($idEcole);
    }

    private function classeLmd(int $id): Classe
    {
        return Classe::query()->where('mode_evaluation', Classe::MODE_LMD)->findOrFail($id);
    }

    /** Élément constitutif d'une UE du parcours de la classe : de ses deux semestres, ou d'un niveau inférieur (dettes). */
    private function ecue(Classe $classe, int $idEcue): LmdEcue
    {
        $ecue = LmdEcue::query()->with('ue')->findOrFail($idEcue);
        abort_unless((int) $ecue->ue?->id_parcours === (int) $classe->id_lmd_parcours
            && (int) $ecue->ue->semestre <= max(UniversiteController::semestres((int) $classe->niveau_lmd)), 404);

        return $ecue;
    }

    private function estDette(Classe $classe, LmdEcue $ecue): bool
    {
        return (int) $ecue->ue->semestre < min(UniversiteController::semestres((int) $classe->niveau_lmd));
    }

    /** Étudiants notés à cet élément : toute la classe, ou ceux qui ont son UE en dette. */
    private function etudiantsDe(ResultatsLmd $resultats, Classe $classe, LmdEcue $ecue)
    {
        return $this->estDette($classe, $ecue) ? $resultats->etudiantsEnDette((int) $ecue->id_ue) : $resultats->etudiants;
    }

    protected function autoriser(): void
    {
        abort_unless(Acces::ecoleCourante(), 404);
        abort_unless(Acces::peutVoirNotes(), 403, 'Permission insuffisante.');
    }
}
