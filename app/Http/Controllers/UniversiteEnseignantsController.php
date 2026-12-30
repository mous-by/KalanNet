<?php

namespace App\Http\Controllers;

use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\Ecole;
use App\Models\Enseignant;
use App\Models\LmdEcue;
use App\Models\LmdSeance;
use App\Models\LmdUe;
use App\Support\AnneeAffichee;
use App\Support\Universite\Acces;
use App\Support\Universite\ServiceEnseignants;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Enseignement supérieur (LMD), lot 4 : grade universitaire des enseignants, séances de cours (CM, TD, TP) par élément
 * constitutif, leur validation, le service de l'année (équivalent TD, heures dues, complémentaires, vacations) et
 * l'avancement des enseignements par rapport à la maquette. La paie lit les séances validées (source « Cours de licence »).
 */
class UniversiteEnseignantsController extends Controller
{
    public function index(Request $request)
    {
        $this->autoriser();
        $annee = $this->annee($request);
        $ecole = $this->ecole();
        $grille = ServiceEnseignants::grille($ecole);
        $enseignants = $this->enseignants();

        // Avancement : heures validées par élément, classe et type, face au volume de la maquette.
        $faites = LmdSeance::query()->where('id_annee', $annee?->id_anneeScolaire)->where('valide', true)
            ->groupBy('id_classe', 'id_ecue', 'type')->selectRaw('id_classe, id_ecue, type, sum(heures) as h')->get()
            ->groupBy(fn ($r) => $r->id_classe.'-'.$r->id_ecue);

        return view('universite.enseignants', [
            'annee' => $annee,
            'annees' => AnneeAffichee::annees(),
            'grille' => $grille,
            'enseignants' => $enseignants,
            'bilans' => $annee ? $enseignants->mapWithKeys(fn ($e) => [$e->id_enseignant => ServiceEnseignants::bilan($e, $annee, $grille)]) : collect(),
            'elements' => $this->elementsParClasse(),
            'faites' => $faites,
            'peutValider' => Acces::peutValiderSeances(),
        ]);
    }

    /** Grades universitaires des enseignants (tous à la fois). */
    public function grades(Request $request)
    {
        $this->autoriser(true);
        $data = $request->validate([
            'grades' => 'nullable|array',
            'grades.*' => 'nullable|string|in:'.implode(',', array_keys(ServiceEnseignants::GRADES)),
        ]);
        $ids = $this->enseignants()->pluck('id_enseignant')->flip();
        $n = 0;
        foreach ($data['grades'] ?? [] as $id => $grade) {
            if ($ids->has((int) $id)) {
                $n += Enseignant::query()->whereKey((int) $id)->update(['grade_universitaire' => $grade ?: null]);
            }
        }

        return back()->with('success', "Grades enregistrés ({$n} enseignant(s)).");
    }

    public function seances(Request $request)
    {
        $this->autoriserSaisie();
        $annee = $this->annee($request);
        $filtres = [
            'mois' => $request->filled('mois') && preg_match('/^\d{4}-\d{2}$/', (string) $request->query('mois')) ? (string) $request->query('mois') : null,
            'enseignant' => $request->integer('enseignant') ?: null,
            'classe' => $request->integer('classe') ?: null,
            'statut' => in_array($request->query('statut'), ['a_valider', 'validees'], true) ? $request->query('statut') : null,
        ];
        $seances = LmdSeance::query()->with(['enseignant', 'ecue.ue', 'classe'])->where('id_annee', $annee?->id_anneeScolaire)
            ->when($filtres['mois'], fn ($q, $m) => $q->whereBetween('date_seance', [Carbon::parse($m.'-01')->toDateString(), Carbon::parse($m.'-01')->endOfMonth()->toDateString()]))
            ->when($filtres['enseignant'], fn ($q, $id) => $q->where('id_enseignant', $id))
            ->when($filtres['classe'], fn ($q, $id) => $q->where('id_classe', $id))
            ->when($filtres['statut'] === 'a_valider', fn ($q) => $q->where('valide', false))
            ->when($filtres['statut'] === 'validees', fn ($q) => $q->where('valide', true))
            ->orderByDesc('date_seance')->orderByDesc('id_seance')->paginate(50)->withQueryString();

        return view('universite.seances', [
            'annee' => $annee,
            'annees' => AnneeAffichee::annees(),
            'seances' => $seances,
            'filtres' => $filtres,
            'enseignants' => $this->enseignants(),
            'elements' => $this->elementsParClasse(),
            'peutValider' => Acces::peutValiderSeances(),
        ]);
    }

    public function enregistrer(Request $request)
    {
        $this->autoriserSaisie();
        $annee = $this->annee($request);
        abort_unless($annee, 422, 'Aucune année universitaire.');
        $data = $request->validate([
            'id_enseignant' => 'required|integer',
            'element' => ['required', 'string', 'regex:/^\d+:\d+$/'],
            'type' => 'required|in:'.implode(',', array_keys(ServiceEnseignants::TYPES)),
            'date_seance' => 'required|date',
            'heures' => 'required|numeric|min:0.25|max:12',
            'observation' => 'nullable|string|max:255',
        ], ['heures.max' => 'Une séance dure au plus 12 heures.', 'element.required' => 'Choisissez la classe et l\'élément constitutif.']);

        abort_unless($this->enseignants()->contains('id_enseignant', (int) $data['id_enseignant']), 422, 'Enseignant inconnu.');
        [$idClasse, $idEcue] = array_map('intval', explode(':', $data['element']));
        abort_unless(isset($this->elementsParClasse()[$idClasse]['ecues'][$idEcue]), 422, 'Élément constitutif inconnu pour cette classe.');
        $date = Carbon::parse($data['date_seance']);
        if (($annee->date_debut && $date->lt(Carbon::parse($annee->date_debut))) || ($annee->date_fin && $date->gt(Carbon::parse($annee->date_fin)))) {
            return back()->withInput()->with('error', "La date doit être dans l'année universitaire {$annee->annee}.");
        }

        $valider = $request->boolean('valider') && Acces::peutValiderSeances();
        LmdSeance::create([
            'id_ecole' => $this->ecole()->idEcole, 'id_annee' => $annee->id_anneeScolaire, 'id_enseignant' => (int) $data['id_enseignant'],
            'id_classe' => $idClasse, 'id_ecue' => $idEcue, 'type' => $data['type'], 'date_seance' => $date->toDateString(),
            'heures' => round((float) $data['heures'], 2), 'observation' => $data['observation'] ?? null,
            'valide' => $valider, 'valide_par' => $valider ? Auth::id() : null, 'saisi_par' => Auth::id(),
        ]);

        return redirect()->route('universite.seances', ['annee' => $annee->id_anneeScolaire] + array_filter($request->only(['mois', 'enseignant', 'classe'])))
            ->withInput($request->only(['id_enseignant', 'element', 'type', 'date_seance', 'heures']))
            ->with('success', $valider ? 'Séance enregistrée et validée.' : 'Séance enregistrée : elle sera payée une fois validée.');
    }

    /** Valider ou dévalider plusieurs séances. */
    public function valider(Request $request)
    {
        $this->autoriser();
        abort_unless(Acces::peutValiderSeances(), 403, 'Permission insuffisante.');
        $data = $request->validate(['ids' => 'required|array', 'ids.*' => 'integer', 'action' => 'required|in:valider,devalider']);
        $valide = $data['action'] === 'valider';
        $n = LmdSeance::query()->whereIn('id_seance', $data['ids'])->update(['valide' => $valide, 'valide_par' => $valide ? Auth::id() : null]);

        return back()->with('success', $valide ? "{$n} séance(s) validée(s)." : "{$n} séance(s) remise(s) à valider.");
    }

    public function supprimer(int $id)
    {
        $this->autoriserSaisie();
        $seance = LmdSeance::query()->findOrFail($id);
        if ($seance->valide) {
            return back()->with('error', 'Une séance validée ne se supprime pas : remettez-la d\'abord à valider.');
        }
        $seance->delete();

        return back()->with('success', 'Séance supprimée.');
    }

    /** Classes de licence et leurs éléments constitutifs (semestres de leur niveau) : [id_classe => [classe, ecues]]. */
    private function elementsParClasse(): array
    {
        return once(function () {
            $classes = Classe::query()->where('mode_evaluation', Classe::MODE_LMD)->orderBy('niveau_lmd')->orderBy('nom_classe')->get();
            $ues = LmdUe::query()->with('ecues')->whereIn('id_parcours', $classes->pluck('id_lmd_parcours')->filter()->unique())->orderBy('semestre')->orderBy('ordre')->get();
            $resultat = [];
            foreach ($classes as $c) {
                $semestres = UniversiteController::semestres((int) $c->niveau_lmd);
                $ecues = [];
                foreach ($ues->where('id_parcours', $c->id_lmd_parcours)->whereIn('semestre', $semestres) as $ue) {
                    foreach ($ue->ecues as $ecue) {
                        $ecues[$ecue->id_ecue] = $ecue->setRelation('ue', $ue);
                    }
                }
                $resultat[$c->id_classe] = ['classe' => $c, 'ecues' => $ecues];
            }

            return $resultat;
        });
    }

    private function enseignants()
    {
        return once(fn () => Enseignant::query()->where(fn ($q) => $q->whereNull('is_deleted')->orWhere('is_deleted', 0))
            ->orderBy('nom_prenom_enseignant')->get());
    }

    private function ecole(): Ecole
    {
        return Ecole::withoutGlobalScopes()->findOrFail((int) (session('idEcole') ?: Auth::user()->idEcole));
    }

    private function annee(Request $request): ?AnneeScolaire
    {
        return ($request->filled('annee') ? AnneeScolaire::find($request->integer('annee')) : null) ?? AnneeAffichee::annee($this->ecole()->idEcole);
    }

    private function autoriser(bool $parametrer = false): void
    {
        abort_unless(Acces::ecoleCourante(), 404);
        abort_unless(Acces::peutSaisirSeances() || Acces::peutVoirNotes(), 403, 'Permission insuffisante.');
        if ($parametrer) {
            abort_unless(Acces::peutParametrer() || Acces::peutValiderSeances(), 403, 'Permission insuffisante.');
        }
    }

    private function autoriserSaisie(): void
    {
        abort_unless(Acces::ecoleCourante(), 404);
        abort_unless(Acces::peutSaisirSeances(), 403, 'Permission insuffisante.');
    }
}
