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
use App\Support\Modulaire\SuiviCohorte;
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
        $suivis = SuiviCohorte::resumes($cohortes);

        $idEnseignant = Auth::user()->id_enseignant;
        $mesModules = $idEnseignant
            ? AffectationModule::with(['classe', 'module'])->where('id_enseignant', $idEnseignant)->whereIn('id_classe', $cohortes->pluck('id_classe'))->get()
                ->sortBy(fn ($a) => [$a->classe?->nom_classe, $a->module?->numero])->values()
            : collect();

        return view('modulaire.index', compact('cohortes', 'effectifs', 'mesModules', 'annees', 'annee', 'masquees', 'suivis'));
    }

    /** Opérations sur une cohorte : modules évalués, en cours, pas encore commencés. */
    public function classe(int $id)
    {
        $this->autoriser();
        $classe = $this->cohorte($id);
        $resultats = new ResultatsCohorte($classe);
        $apprenants = ResultatsCohorte::apprenants($classe);
        $ids = $apprenants->pluck('id_eleve');

        $formateurs = AffectationModule::where('id_classe', $classe->id_classe)->with('enseignant:id_enseignant,nom_prenom_enseignant')->get()
            ->mapWithKeys(fn ($a) => [$a->id_module => $a->enseignant?->nom_prenom_enseignant]);
        $niveau = SuiviCohorte::niveau($classe);

        $lignes = $resultats->modules->map(function (ModuleFormation $module) use ($resultats, $ids, $formateurs, $niveau) {
            $derniere = $resultats->derniereSession($module->id_module);
            $evalue = $resultats->evalue($module->id_module);

            return [
                'module' => $module,
                'etat' => !$derniere ? 'non_commence' : ($derniere->estArretee() ? 'arrete' : 'en_cours'),
                'session' => $derniere?->numero,
                'evalue' => $evalue,
                'bilan' => $evalue ? $resultats->bilan($module->id_module, $ids) : null,
            ] + SuiviCohorte::etat($resultats, $module, $ids, $formateurs->has($module->id_module), $niveau);
        });
        $filiere = Filiere::find($classe->id_filiere);

        return view('modulaire.classe', [
            'classe' => $classe,
            'filiere' => $filiere,
            'niveau' => $niveau,
            'aFaire' => $lignes->countBy('suivi'),
            'cycle' => CycleFormation::find($classe->id_cycle),
            'lignes' => $lignes->groupBy(fn ($l) => $l['module']->annee_formation ?? 0)->sortKeys(),
            'effectif' => $apprenants->count(),
            'apprenants' => $apprenants,
            'formateurs' => $formateurs,
            'nbEvalues' => $lignes->where('evalue', true)->count(),
            'transmissions' => DB::table('transmissions_modulaires')->where('id_classe', $classe->id_classe)->orderByDesc('created_at')->limit(4)->get(['titre', 'created_at']),
            // Changement de groupe ou de promotion : les autres cohortes de la même filière (toutes les cohortes
            // pour une « Filière à préciser »).
            'autresCohortes' => Acces::peutParametrer() ? $this->cohortesCibles($classe)->load('filiere:id_filiere,code,nom_filiere') : collect(),
            'filiereAPreciser' => $this->filiereAPreciser($filiere),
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

        // Modules de la cohorte dans l'ordre de la page de la classe (année, puis numéro) : passer au suivant sans sortir.
        $modulesCohorte = $resultats->modules->groupBy(fn ($m) => $m->annee_formation ?? 0)->sortKeys()->flatten(1)->values();
        $rang = $modulesCohorte->search(fn ($m) => (int) $m->id_module === (int) $module->id_module);

        return view('modulaire.saisie', [
            'classe' => $classe,
            'module' => $module,
            'modulesCohorte' => $modulesCohorte,
            'modulePrecedent' => $rang !== false && $rang > 0 ? $modulesCohorte[$rang - 1] : null,
            'moduleSuivant' => $rang !== false ? $modulesCohorte->get($rang + 1) : null,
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
            // Notes retirées : case vidée ou « Abs. » décoché par la personne qui saisit (une case vide seule ne retire rien).
            'effacer' => 'nullable|array',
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
        $bilan = ['saisies' => 0, 'modifiees' => 0, 'retirees' => 0];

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

            // Note saisie par erreur (mauvais apprenant, absent coché à tort) : retirée ; en session arrêtée, tracée avec le motif.
            $gardes = array_map('intval', $saisis);
            foreach (array_map('intval', array_keys(array_filter($data['effacer'] ?? []))) as $idEleve) {
                $ancienne = $existantes->get($idEleve);
                if (!$ancienne || in_array($idEleve, $gardes, true)) {
                    continue;
                }
                if ($arretee) {
                    DB::table('notes_modules_historique')->insert([
                        'id_ecole' => $classe->idEcole, 'id_note_module' => $ancienne->id_note_module,
                        'ancienne_note' => $ancienne->note, 'ancien_absent' => $ancienne->absent,
                        'nouvelle_note' => null, 'nouvel_absent' => false,
                        'motif' => mb_substr((string) $request->input('motif'), 0, 255),
                        'id_utilisateur' => $user->idUtilisateur, 'created_at' => now(),
                    ]);
                }
                $ancienne->delete();
                $bilan['retirees']++;
            }

            // Après l'arrêt, une note ajoutée ou retirée change le nombre de copies corrigées.
            if ($arretee) {
                FraisCorrection::recompter($session);
            }

            // Date de la session mise à jour : les calculs mémorisés (tableau de bord) voient le changement.
            $session->touch();
        });

        $message = "Notes enregistrées : {$bilan['saisies']} nouvelle(s), {$bilan['modifiees']} modifiée(s)"
            .($bilan['retirees'] ? ", {$bilan['retirees']} retirée(s)" : '').'.';

        // Enregistrement automatique (page de saisie) : réponse JSON avec les résultats recalculés de chaque apprenant.
        if ($request->expectsJson()) {
            $recalcul = new ResultatsCohorte($classe);
            $lignes = [];
            foreach ($apprenants as $idEleve) {
                $r = $recalcul->resultat((int) $idEleve, $module->id_module);
                $lignes[$idEleve] = [
                    'session1' => $r['session1'], 'session2' => $r['session2'],
                    'observation' => $r['observation'], 'libelle' => CalculModulaire::LIBELLES[$r['observation']] ?? $r['observation'],
                ];
            }

            return response()->json(['message' => $message, 'bilan' => $bilan, 'resultats' => $lignes, 'heure' => now()->format('H:i')]);
        }

        return redirect()->route('modulaire.saisie', [$classe->id_classe, $module->id_module, 'session' => $numero])
            ->with('success', $message);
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
        // Un apprenant (id_eleve) ou plusieurs (id_eleves[]).
        if ($request->filled('id_eleve') && !$request->has('id_eleves')) {
            $request->merge(['id_eleves' => [$request->input('id_eleve')]]);
        }
        $data = $request->validate([
            'id_eleves' => 'required|array|min:1|max:2000', 'id_eleves.*' => 'integer', 'id_cible' => 'required|integer',
        ], ['id_eleves.required' => 'Cochez au moins un apprenant.'], ['id_cible' => 'nouvelle cohorte', 'id_eleves' => 'apprenants']);

        $presents = ResultatsCohorte::apprenants($classe)->keyBy('id_eleve');
        $choisis = collect($data['id_eleves'])->map(fn ($v) => (int) $v)->unique()->values();
        if ($choisis->contains(fn ($v) => !$presents->has($v))) {
            throw \Illuminate\Validation\ValidationException::withMessages(['id_eleves' => 'Un des apprenants cochés n\'est pas dans la cohorte.']);
        }
        $cible = $this->cohortesCibles($classe)->firstWhere('id_classe', (int) $data['id_cible'])
            ?? throw \Illuminate\Validation\ValidationException::withMessages(['id_cible' => $this->filiereAPreciser(Filiere::find($classe->id_filiere))
                ? 'Choisissez une autre cohorte de formation modulaire.' : 'Choisissez une autre cohorte de la même filière.']);
        $corriger = $this->filiereAPreciser(Filiere::find($classe->id_filiere));

        DB::transaction(function () use ($choisis, $classe, $cible, $corriger) {
            DB::table('eleve')->whereIn('id_eleve', $choisis)->where('id_ecole', $classe->idEcole)->where('id_classe', $classe->id_classe)
                ->update(['id_classe' => $cible->id_classe]);
            // Sortie de « Filière à préciser » : une erreur de données, corrigée aussi dans les inscriptions de chaque année.
            if ($corriger) {
                DB::table('ligne_inscription')->whereIn('id_eleve', $choisis)->where('id_classe', $classe->id_classe)->update(['id_classe' => $cible->id_classe]);
            }
        });

        if ($choisis->count() === 1) {
            $a = $presents->get($choisis->first());

            return redirect()->route('modulaire.classe', $cible->id_classe)
                ->with('success', \App\Support\NomEleve::complet($a)." passe dans la cohorte {$cible->nom_classe} ; ses modules validés restent acquis.");
        }

        // Plusieurs : on reste sur la cohorte de départ pour continuer à répartir les autres.
        return redirect()->to(route('modulaire.classe', $classe->id_classe).'#changement')
            ->with('success', "{$choisis->count()} apprenants passent dans la cohorte {$cible->nom_classe} ; leurs modules validés restent acquis.");
    }

    /** « Filière à préciser » (créée à la reprise de l'historique quand la filière d'un apprenant manquait). */
    private function filiereAPreciser(?Filiere $filiere): bool
    {
        return $filiere !== null && strtoupper((string) $filiere->code) === 'NR';
    }

    /** Cohortes où l'on peut envoyer les apprenants : même filière, ou toutes depuis une « Filière à préciser ». */
    private function cohortesCibles(Classe $classe): \Illuminate\Support\Collection
    {
        return Classe::where('mode_evaluation', Classe::MODE_MODULAIRE)->where('id_classe', '!=', $classe->id_classe)
            ->when(!$this->filiereAPreciser(Filiere::find($classe->id_filiere)), fn ($q) => $q->where('id_filiere', $classe->id_filiere))
            ->orderByDesc('promotion')->orderBy('nom_classe')->get(['id_classe', 'nom_classe', 'id_filiere', 'promotion', 'id_cycle']);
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
