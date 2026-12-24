<?php

namespace App\Http\Controllers;

use App\Models\AffectationModule;
use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\CycleFormation;
use App\Models\Enseignant;
use App\Models\Filiere;
use App\Models\ModuleFormation;
use App\Models\NoteModule;
use App\Models\SessionModule;
use App\Support\ClassesAnnee;
use App\Support\Modulaire\Acces;
use App\Support\Modulaire\CalculModulaire;
use App\Support\Modulaire\FraisCorrection;
use App\Support\Modulaire\ResultatsCohorte;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Formation modulaire, lot 2 : saisie des notes par module et par session, arrêt des résultats, modules évalués.
 *
 * Une session se saisit, puis s'arrête (le responsable pédagogique fige les notes) ; les apprenants restés
 * sous le seuil sont alors convoqués à la session suivante, autant de fois qu'il faut.
 */
class NotesModulairesController extends Controller
{
    public function index(Request $request)
    {
        $this->autoriser();
        $toutes = Classe::query()->where('mode_evaluation', Classe::MODE_MODULAIRE)
            ->orderByDesc('promotion')->orderBy('nom_classe')->get();
        // Promotions en formation l'année en cours par défaut ; une autre année ou toutes au choix.
        $idEcole = session('idEcole') ?: Auth::user()->idEcole;
        $annee = ClassesAnnee::choisie($request->query('annee'), $idEcole ? (int) $idEcole : null);
        $cohortes = ClassesAnnee::filtrer($toutes, $annee);
        $effectifs = $cohortes->pluck('effectif_annee', 'id_classe');
        $annees = ClassesAnnee::annees();
        $masquees = $toutes->count() - $cohortes->count();

        $idEnseignant = Auth::user()->id_enseignant;
        $mesModules = $idEnseignant
            ? AffectationModule::with(['classe', 'module'])->where('id_enseignant', $idEnseignant)->whereIn('id_classe', $cohortes->pluck('id_classe'))->get()
                ->sortBy(fn ($a) => [$a->classe?->nom_classe, $a->module?->numero])->values()
            : collect();

        return view('modulaire.index', compact('cohortes', 'effectifs', 'mesModules', 'annees', 'annee', 'masquees'));
    }

    /** Opérations sur une cohorte : modules évalués, en cours, pas encore commencés. */
    public function classe(int $id)
    {
        $this->autoriser();
        $classe = $this->cohorte($id);
        $resultats = new ResultatsCohorte($classe);
        $apprenants = ResultatsCohorte::apprenants($classe);
        $ids = $apprenants->pluck('id_eleve');

        $lignes = $resultats->modules->map(function (ModuleFormation $module) use ($resultats, $ids) {
            $derniere = $resultats->derniereSession($module->id_module);
            $evalue = $resultats->evalue($module->id_module);

            return [
                'module' => $module,
                'etat' => !$derniere ? 'non_commence' : ($derniere->estArretee() ? 'arrete' : 'en_cours'),
                'session' => $derniere?->numero,
                'evalue' => $evalue,
                'bilan' => $evalue ? $resultats->bilan($module->id_module, $ids) : null,
            ];
        });

        return view('modulaire.classe', [
            'classe' => $classe,
            'filiere' => Filiere::find($classe->id_filiere),
            'cycle' => CycleFormation::find($classe->id_cycle),
            'lignes' => $lignes->groupBy(fn ($l) => $l['module']->annee_formation ?? 0)->sortKeys(),
            'effectif' => $apprenants->count(),
            'apprenants' => $apprenants,
            'formateurs' => AffectationModule::where('id_classe', $classe->id_classe)->with('enseignant:id_enseignant,nom_prenom_enseignant')->get()
                ->mapWithKeys(fn ($a) => [$a->id_module => $a->enseignant?->nom_prenom_enseignant]),
            'nbEvalues' => $lignes->where('evalue', true)->count(),
            'transmissions' => DB::table('transmissions_modulaires')->where('id_classe', $classe->id_classe)->orderByDesc('created_at')->limit(4)->get(['titre', 'created_at']),
            // Changement de groupe ou de promotion : les autres cohortes de la même filière.
            'autresCohortes' => Acces::peutParametrer()
                ? Classe::where('mode_evaluation', Classe::MODE_MODULAIRE)->where('id_filiere', $classe->id_filiere)
                    ->where('id_classe', '!=', $classe->id_classe)->orderByDesc('promotion')->orderBy('nom_classe')->get(['id_classe', 'nom_classe'])
                : collect(),
        ]);
    }

    public function saisie(Request $request, int $id, int $idModule)
    {
        $this->autoriser();
        $classe = $this->cohorte($id);
        $module = $this->module($classe, $idModule);
        $resultats = new ResultatsCohorte($classe);
        $apprenants = ResultatsCohorte::apprenants($classe);
        $sessions = $resultats->sessionsDe($module->id_module);
        $courante = $sessions->last();

        // Session affichée : la dernière ouverte, ou une précédente choisie pour consultation.
        $numero = (int) $request->query('session', $courante?->numero ?? 1);
        $session = $sessions->firstWhere('numero', $numero);
        if (!$session && $numero !== 1) {
            $numero = $courante?->numero ?? 1;
            $session = $courante;
        }

        $convoques = $resultats->convoques($module->id_module, $numero, $apprenants->pluck('id_eleve'));
        $notesSession = $session
            ? NoteModule::withoutGlobalScopes()->where('id_session_module', $session->id_session_module)->get()->keyBy('id_eleve')
            : collect();

        $arretee = $session?->estArretee() ?? false;
        $peutEcrire = $arretee ? Acces::peutModifierArretees() : Acces::peutSaisirNotes();
        $peutEcrire = $peutEcrire && $this->correcteurAutorise($session, $classe, $module);

        return view('modulaire.saisie', [
            'classe' => $classe,
            'module' => $module,
            'resultats' => $resultats,
            'apprenants' => $apprenants,
            'sessions' => $sessions,
            'session' => $session,
            'numero' => $numero,
            'convoques' => array_flip($convoques),
            'notesSession' => $notesSession,
            'arretee' => $arretee,
            'peutEcrire' => $peutEcrire,
            'peutArreter' => Acces::peutArreter() && $session && !$arretee && $session->is($courante),
            'peutOuvrirSuivante' => Acces::peutArreter() && $arretee && $session->is($courante)
                && $resultats->convoques($module->id_module, $numero + 1, $apprenants->pluck('id_eleve')) !== [],
            'enseignants' => Enseignant::query()->where('is_deleted', 0)->orderBy('nom_prenom_enseignant')->get(['id_enseignant', 'nom_prenom_enseignant']),
            'libelles' => CalculModulaire::LIBELLES,
        ]);
    }

    public function enregistrer(Request $request, int $id, int $idModule)
    {
        $this->autoriser();
        $classe = $this->cohorte($id);
        $module = $this->module($classe, $idModule);
        $data = $request->validate([
            'session' => 'required|integer|min:1',
            'notes' => 'nullable|array',
            'notes.*' => 'nullable|numeric|min:0|max:100',
            'absent' => 'nullable|array',
            'date_session' => 'nullable|date',
            'id_enseignant' => ['nullable', 'integer', \Illuminate\Validation\Rule::exists('enseignants', 'id_enseignant')->where('id_ecole', $classe->idEcole)],
            'motif' => 'nullable|string|max:255',
        ], ['notes.*.max' => 'Les notes sont sur 100.', 'notes.*.min' => 'Une note ne peut pas être négative.']);

        $resultats = new ResultatsCohorte($classe);
        $sessions = $resultats->sessionsDe($module->id_module);
        $numero = (int) $data['session'];
        $session = $sessions->firstWhere('numero', $numero);

        // Seule la session 1 se crée à la première saisie ; les suivantes s'ouvrent après l'arrêt.
        if (!$session && !($numero === 1 && $sessions->isEmpty())) {
            abort(422, 'Cette session n\'est pas ouverte.');
        }
        $arretee = $session?->estArretee() ?? false;
        abort_unless($arretee ? Acces::peutModifierArretees() : Acces::peutSaisirNotes(), 403, 'Permission insuffisante.');
        abort_unless($this->correcteurAutorise($session, $classe, $module), 403, 'Ce module est corrigé par un autre enseignant.');
        if ($arretee && blank($data['motif'] ?? null)) {
            throw ValidationException::withMessages(['motif' => 'Session arrêtée : indiquez le motif de la modification.']);
        }

        $apprenants = ResultatsCohorte::apprenants($classe)->pluck('id_eleve');
        $convoques = array_flip($resultats->convoques($module->id_module, $numero, $apprenants));
        $user = Auth::user();
        $bilan = ['saisies' => 0, 'modifiees' => 0];

        DB::transaction(function () use ($data, $classe, $module, $numero, &$session, $convoques, $user, $arretee, &$bilan, $request) {
            $session ??= SessionModule::create([
                'id_ecole' => $classe->idEcole, 'id_classe' => $classe->id_classe, 'id_module' => $module->id_module, 'numero' => $numero,
                'id_annee' => AnneeScolaire::enCours((int) $classe->idEcole)?->id_anneeScolaire,
            ]);
            $session->fill([
                'date_session' => $data['date_session'] ?? $session->date_session ?? now()->toDateString(),
                // Correcteur : choisi, sinon celui de la session, sinon le formateur affecté, sinon l'enseignant qui saisit.
                'id_enseignant' => $data['id_enseignant'] ?? $session->id_enseignant ?? AffectationModule::formateur($classe->id_classe, $module->id_module)
                    ?? (in_array($user->droit, ['SupAdmin', 'Admin'], true) ? null : $user->id_enseignant),
            ])->save();

            $existantes = NoteModule::withoutGlobalScopes()->where('id_session_module', $session->id_session_module)->get()->keyBy('id_eleve');
            $absents = array_map('intval', array_keys(array_filter($data['absent'] ?? [])));
            $saisis = array_unique(array_merge(array_keys(array_filter($data['notes'] ?? [], fn ($v) => $v !== null && $v !== '')), $absents));

            foreach ($saisis as $idEleve) {
                $idEleve = (int) $idEleve;
                if (!isset($convoques[$idEleve]) && !$existantes->has($idEleve)) {
                    continue; // pas convoqué à cette session
                }
                $absent = in_array($idEleve, $absents, true);
                $note = $absent ? null : round((float) $data['notes'][$idEleve], 2);
                $ancienne = $existantes->get($idEleve);

                if ($ancienne && ($ancienne->note === null ? null : (float) $ancienne->note) === $note && $ancienne->absent === $absent) {
                    continue;
                }
                if ($ancienne) {
                    if ($arretee) {
                        DB::table('notes_modules_historique')->insert([
                            'id_ecole' => $classe->idEcole, 'id_note_module' => $ancienne->id_note_module,
                            'ancienne_note' => $ancienne->note, 'ancien_absent' => $ancienne->absent,
                            'nouvelle_note' => $note, 'nouvel_absent' => $absent,
                            'motif' => mb_substr((string) $request->input('motif'), 0, 255),
                            'id_utilisateur' => $user->idUtilisateur, 'created_at' => now(),
                        ]);
                    }
                    $ancienne->update(['note' => $note, 'absent' => $absent, 'saisie_par' => $user->idUtilisateur]);
                    $bilan['modifiees']++;
                } else {
                    NoteModule::create([
                        'id_ecole' => $classe->idEcole, 'id_session_module' => $session->id_session_module, 'id_eleve' => $idEleve,
                        'note' => $note, 'absent' => $absent, 'saisie_par' => $user->idUtilisateur,
                    ]);
                    $bilan['saisies']++;
                }
            }

            // Après l'arrêt, une note ajoutée ou retirée change le nombre de copies corrigées.
            if ($arretee) {
                FraisCorrection::recompter($session);
            }

            // Note effacée (session non arrêtée) : la ligne disparaît.
            if (!$arretee) {
                foreach ($existantes as $idEleve => $ancienne) {
                    if (!in_array($idEleve, $saisis) && array_key_exists($idEleve, $data['notes'] ?? [])) {
                        $ancienne->delete();
                        $bilan['modifiees']++;
                    }
                }
            }
        });

        return redirect()->route('modulaire.saisie', [$classe->id_classe, $module->id_module, 'session' => $numero])
            ->with('success', "Notes enregistrées : {$bilan['saisies']} nouvelle(s), {$bilan['modifiees']} modifiée(s).");
    }

    /** Arrêt de la session : les convoqués sans note sont notés absents (0), puis plus rien ne change sans droit et sans trace. */
    public function arreter(int $id, int $idModule)
    {
        $this->autoriser();
        abort_unless(Acces::peutArreter(), 403, 'Permission insuffisante.');
        $classe = $this->cohorte($id);
        $module = $this->module($classe, $idModule);
        $resultats = new ResultatsCohorte($classe);
        $session = $resultats->derniereSession($module->id_module);
        abort_if(!$session || $session->estArretee(), 422, 'Aucune session ouverte pour ce module.');

        $convoques = $resultats->convoques($module->id_module, $session->numero, ResultatsCohorte::apprenants($classe)->pluck('id_eleve'));
        $notees = NoteModule::withoutGlobalScopes()->where('id_session_module', $session->id_session_module)->pluck('id_eleve')->all();
        $manquants = array_diff($convoques, $notees);

        DB::transaction(function () use ($session, $manquants, $classe) {
            foreach ($manquants as $idEleve) {
                NoteModule::create([
                    'id_ecole' => $classe->idEcole, 'id_session_module' => $session->id_session_module, 'id_eleve' => $idEleve,
                    'note' => null, 'absent' => true, 'saisie_par' => Auth::id(),
                ]);
            }
            $session->update(['arretee_par' => Auth::id(), 'arretee_le' => now()]);
            FraisCorrection::figer($session);
        });

        $message = "Session {$session->numero} du module {$module->numero} arrêtée.";
        if ($manquants) {
            $message .= ' '.count($manquants).' apprenant(s) sans note ont été notés absents (0).';
        }
        // Les parents voient le résultat dès l'arrêt ; un échec de l'avis n'annule pas l'arrêt.
        try {
            if ($avises = \App\Support\Modulaire\EspaceParent::notifierArret($session->fresh())) {
                $message .= " {$avises} parent(s) avisé(s) dans l'application.";
            }
        } catch (\Throwable $e) {
            report($e);
        }

        return redirect()->route('modulaire.saisie', [$classe->id_classe, $module->id_module, 'session' => $session->numero])->with('success', $message);
    }

    /** Session suivante (rattrapage) pour les apprenants restés sous le seuil. */
    public function sessionSuivante(int $id, int $idModule)
    {
        $this->autoriser();
        abort_unless(Acces::peutArreter(), 403, 'Permission insuffisante.');
        $classe = $this->cohorte($id);
        $module = $this->module($classe, $idModule);
        $resultats = new ResultatsCohorte($classe);
        $derniere = $resultats->derniereSession($module->id_module);
        abort_if(!$derniere || !$derniere->estArretee(), 422, 'Arrêtez d\'abord la session en cours.');

        $convoques = $resultats->convoques($module->id_module, $derniere->numero + 1, ResultatsCohorte::apprenants($classe)->pluck('id_eleve'));
        if ($convoques === []) {
            return back()->with('error', 'Tous les apprenants ont validé ce module : pas de session suivante.');
        }

        $session = SessionModule::create([
            'id_ecole' => $classe->idEcole, 'id_classe' => $classe->id_classe, 'id_module' => $module->id_module,
            'numero' => $derniere->numero + 1,
            'id_enseignant' => AffectationModule::formateur($classe->id_classe, $module->id_module) ?? $derniere->id_enseignant,
            'id_annee' => AnneeScolaire::enCours((int) $classe->idEcole)?->id_anneeScolaire,
        ]);

        return redirect()->route('modulaire.saisie', [$classe->id_classe, $module->id_module, 'session' => $session->numero])
            ->with('success', "Session {$session->numero} ouverte : ".count($convoques).' apprenant(s) convoqué(s).');
    }

    /* ---------------- Outils ---------------- */

    /**
     * Changement de groupe ou de promotion d'un apprenant, dans la même filière. Ses notes restent attachées aux
     * sessions de son ancienne cohorte : la nouvelle les reprend (un module validé reste acquis).
     */
    public function changerCohorte(Request $request, int $id)
    {
        $this->autoriser();
        abort_unless(Acces::peutParametrer(), 403, 'Permission insuffisante.');
        $classe = $this->cohorte($id);
        $data = $request->validate(['id_eleve' => 'required|integer', 'id_cible' => 'required|integer'], [], ['id_cible' => 'nouvelle cohorte']);

        $apprenant = ResultatsCohorte::apprenants($classe)->firstWhere('id_eleve', (int) $data['id_eleve'])
            ?? throw \Illuminate\Validation\ValidationException::withMessages(['id_eleve' => 'Cet apprenant n\'est pas dans la cohorte.']);
        $cible = Classe::where('mode_evaluation', Classe::MODE_MODULAIRE)->where('id_filiere', $classe->id_filiere)
            ->where('id_classe', '!=', $classe->id_classe)->find((int) $data['id_cible'])
            ?? throw \Illuminate\Validation\ValidationException::withMessages(['id_cible' => 'Choisissez une autre cohorte de la même filière.']);

        DB::table('eleve')->where('id_eleve', $apprenant->id_eleve)->where('id_ecole', $classe->idEcole)->update(['id_classe' => $cible->id_classe]);

        return redirect()->route('modulaire.classe', $cible->id_classe)
            ->with('success', "{$apprenant->nom_eleve} {$apprenant->prenom_eleve} passe dans la cohorte {$cible->nom_classe} ; ses modules validés restent acquis.");
    }

    protected function autoriser(): void
    {
        abort_unless(Acces::ecoleCourante(), 404);
        abort_unless(Acces::peutVoirNotes(), 403, 'Permission insuffisante.');
    }

    protected function cohorte(int $id): Classe
    {
        return Classe::where('mode_evaluation', Classe::MODE_MODULAIRE)->findOrFail($id);
    }

    protected function module(Classe $classe, int $idModule): ModuleFormation
    {
        return ModuleFormation::where('id_filiere', $classe->id_filiere)->findOrFail($idModule);
    }

    /**
     * Un enseignant ne saisit que les modules dont il est le correcteur : celui de la session, sinon le formateur
     * affecté au module ; un module sans l'un ni l'autre reste ouvert à tout enseignant qui a la permission.
     */
    protected function correcteurAutorise(?SessionModule $session, Classe $classe, ModuleFormation $module): bool
    {
        $user = Auth::user();
        if (in_array($user->droit, ['SupAdmin', 'Admin'], true) || !$user->id_enseignant) {
            return true;
        }
        $correcteur = $session?->id_enseignant ?: AffectationModule::formateur($classe->id_classe, $module->id_module);

        return !$correcteur || (int) $correcteur === (int) $user->id_enseignant;
    }
}
