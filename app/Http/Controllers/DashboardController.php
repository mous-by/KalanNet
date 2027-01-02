<?php

namespace App\Http\Controllers;

use App\Support\SchemaExiste;
use App\Models\Abonnement;
use App\Models\AnneeScolaire;
use App\Models\AppNotification;
use App\Models\AppelEpreuve;
use App\Models\Eleve;
use App\Models\Enseignant;
use App\Models\Classe;
use App\Models\Ecole;
use App\Models\Emargement;
use App\Models\LigneClasse;
use App\Models\LigneEvaluation;
use App\Models\Paiement;
use App\Models\ParentModel;
use App\Models\PlanPaiement;
use App\Models\Presence;
use App\Support\ExamenNational;
use App\Support\ProgrammeLecons;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DashboardController extends Controller
{
    public function index()
    {
        $user = Auth::user();
        $schoolId = session('idEcole') ?: ($user->idEcole ?? null);

        if ($user->droit === 'enseignant') {
            return view('dashboards.teacher', $this->teacherDashboardData($user, $schoolId));
        }

        if ($user->droit === 'parent') {
            return view('dashboards.parent', $this->parentDashboardData($user, $schoolId));
        }

        if ($user->droit === 'revendeur') {
            return redirect()->route('revendeur.dashboard');
        }

        if ($user->droit === 'SupAdmin') {
            return view('dashboards.supadmin', $this->supAdminDashboardData($user));
        }

        // Supervision : académie (DAE) ou CAP (DCAP), sur toutes leurs écoles.
        if (in_array($user->droit, ['DAE', 'DCAP'], true)) {
            return app(TerritoireController::class)->espace();
        }

        return view('dashboard', $this->adminDashboardData($user, $schoolId));
    }

    protected function adminDashboardData($user, ?int $schoolId): array
    {
        $anneeEnCours = AnneeScolaire::when($schoolId, function ($query, $schoolId) {
            $query->where('id_ecole', $schoolId);
        })->whereDate('date_debut', '<=', now()->toDateString())->orderBy('id_anneeScolaire', 'desc')->first();
        // Année choisie dans la barre du haut, s'il y en a une.
        if (session(\App\Support\AnneeAffichee::CLE)) {
            $anneeEnCours = \App\Support\AnneeAffichee::annee($schoolId ? (int) $schoolId : null) ?? $anneeEnCours;
        }
        $idAnnee = $anneeEnCours ? $anneeEnCours->id_anneeScolaire : null;

        // Chaque bloc du tableau de bord n'apparaît qu'avec la permission de voir ce qu'il montre.
        $peut = fn (array $permissions) => $user->droit === 'SupAdmin' || $user->userHasAnyPermission($permissions);
        $voir = [
            'eleves' => $peut(['eleves_apercu', 'inscriptions_apercu', 'eleves_dossier']),
            'enseignants' => $peut(['enseignants_apercu']),
            'classes' => $peut(['classes_apercu']),
            'progression' => $peut(['enseignants_apercu', 'emargement_validation_admin', 'emargement_etat_de_payement']),
            'presences' => $peut(['presence_apercu']),
            'inscriptions' => $peut(['inscriptions_apercu', 'eleves_apercu']),
            'caisse' => $peut(['caisses_apercu']),
            'paiements' => $peut(['paiements_apercu', 'historique_paiement_apercu', 'caisses_apercu']),
        ];

        // General stats : actifs (0), abandons (2) et diplômés (3), filles et garçons, en une requête.
        $genresFilles = ['Féminin', 'Feminin', 'F', 'Fille', 'Femme'];
        $genresGarcons = ['Masculin', 'M', 'Garçon', 'Garcon', 'Homme', 'H'];
        $effectifsParEtat = Eleve::when($schoolId, function ($query, $schoolId) {
            $query->where('id_ecole', $schoolId);
        })->when($idAnnee, function ($query, $idAnnee) {
            $query->where('id_annee', $idAnnee);
        })->whereIn('etat_dossier', [0, 2, 3])
            ->groupBy('etat_dossier')
            ->selectRaw('etat_dossier, COUNT(*) as total, SUM(genre_eleve IN ('.implode(', ', array_fill(0, count($genresFilles), '?')).')) as filles, SUM(genre_eleve IN ('.implode(', ', array_fill(0, count($genresGarcons), '?')).')) as garcons', [...$genresFilles, ...$genresGarcons])
            ->get()
            ->keyBy(fn ($ligne) => (int) $ligne->etat_dossier);

        $totalEleves = (int) ($effectifsParEtat->get(0)->total ?? 0);
        $totalGarcons = (int) ($effectifsParEtat->get(0)->garcons ?? 0);
        $totalFilles = (int) ($effectifsParEtat->get(0)->filles ?? 0);

        $totalEnseignants = Enseignant::when($schoolId, function ($query, $schoolId) {
            $query->where('id_ecole', $schoolId);
        })->count();

        $totalClasses = Classe::when($schoolId, function ($query, $schoolId) {
            $query->where('idEcole', $schoolId);
        })->count();
        
        $totalRecettes = \App\Models\Paiement::when($schoolId, function ($query, $schoolId) {
            $query->where('idEcole', $schoolId);
        })->sum('montant');

        $soldeCaisse = \App\Models\Caisse::when($schoolId, function ($query, $schoolId) {
            $query->where('id_ecole', $schoolId);
        })->where('status', 1)->value('montant_net') ?? 0;

        // Caisse Tenue (école privée qui vend la tenue) : argent encaissé pas encore versé dans la grande caisse.
        $caisseTenue = null;
        if ($schoolId && !\App\Support\ProfilEcole::exclut('tenues', $user)
            && ($user->droit === 'SupAdmin' || $user->userHasAnyPermission(['tenues_apercu', 'tenues_articles', 'tenues_vendre', 'tenues_annuler', 'tenues_caisse', 'tenues_versements_confirmer']))
            && \App\Support\ProfilEcole::estPrive(Ecole::withoutGlobalScopes()->find($schoolId))
            && \App\Support\SchemaExiste::table('tenues_caisses')
            && \Illuminate\Support\Facades\DB::table('tenues_caisses')->where('id_ecole', $schoolId)->exists()) {
            $caisseTenue = app(\App\Services\TenueScolaire\TenueScolaire::class)->soldes((int) $schoolId);
        }

        $recouvrement = $this->recouvrementAnnee($user, $schoolId ? (int) $schoolId : null, $idAnnee ? (int) $idAnnee : null);
        $elevesParEnseignant = $totalEnseignants > 0 ? round($totalEleves / $totalEnseignants, 1) : null;

        // Pedagogical indicators
        $totalAbandons = (int) ($effectifsParEtat->get(2)->total ?? 0);

        $tauxAbandon = $totalEleves > 0 ? round(($totalAbandons / ($totalEleves + $totalAbandons)) * 100, 1) : 0;

        $totalDiplomes = (int) ($effectifsParEtat->get(3)->total ?? 0);

        $typeEcole = $schoolId ? Ecole::withoutGlobalScopes()->find($schoolId)?->typeEcole : null;
        $estSante = $typeEcole === 'École de Santé';
        $niveauxExamens = ExamenNational::niveauxDisponibles($schoolId, $typeEcole);
        $examensLabel = $niveauxExamens ? implode('/', $niveauxExamens) : 'examens nationaux';

        // Class distribution
        $classes = Classe::when($schoolId, function ($query, $schoolId) {
            $query->where('idEcole', $schoolId);
        })->get();

        // Effectifs de toutes les classes en une requête (au lieu de trois par classe).
        $filles = ['Féminin', 'Feminin', 'F', 'Fille', 'Femme'];
        $garcons = ['Masculin', 'M', 'Garçon', 'Garcon', 'Homme', 'H'];
        $marques = fn (array $valeurs) => implode(', ', array_fill(0, count($valeurs), '?'));
        $effectifs = Eleve::query()
            ->whereIn('id_classe', $classes->pluck('id_classe'))
            ->when($idAnnee, fn ($query, $idAnnee) => $query->where('id_annee', $idAnnee))
            ->where('etat_dossier', 0)
            ->groupBy('id_classe')
            ->selectRaw('id_classe, COUNT(*) as total, SUM(genre_eleve IN ('.$marques($filles).')) as filles, SUM(genre_eleve IN ('.$marques($garcons).')) as garcons', [...$filles, ...$garcons])
            ->get()
            ->keyBy('id_classe');

        $classesData = $classes->map(function ($classe) use ($effectifs) {
            $effectif = $effectifs->get($classe->id_classe);

            return [
                'nom' => $classe->nom_classe,
                'total' => (int) ($effectif->total ?? 0),
                'filles' => (int) ($effectif->filles ?? 0),
                'garcons' => (int) ($effectif->garcons ?? 0),
            ];
        })->sortByDesc('total');

        $recentEleves = Eleve::with('classe')
            ->when($schoolId, function ($query, $schoolId) {
                $query->where('id_ecole', $schoolId);
            })
            ->when($idAnnee, function ($query, $idAnnee) {
                $query->where('id_annee', $idAnnee);
            })
            ->where('etat_dossier', 0)
            ->orderBy('id_eleve', 'desc')
            ->limit(5)
            ->get();

        // École entièrement modulaire : avancement des cohortes à la place de la progression par matière.
        $modulaireSeul = $schoolId && \App\Support\Modulaire\Acces::ecoleToutModulaire($user);
        $avancementCohortes = $modulaireSeul ? \App\Support\Modulaire\TableauDeBord::avancement((int) $schoolId) : collect();
        $sansProgrammes = \App\Support\ProfilEcole::exclut('programmes', $user);
        $teacherProgressRows = $sansProgrammes || !$voir['progression'] ? collect() : $this->schoolTeacherProgress($schoolId, $idAnnee);
        $presenceProgressRows = \App\Support\ProfilEcole::exclut('presences', $user) || !$voir['presences'] ? collect() : $this->schoolPresenceProgress($schoolId, $idAnnee);
        $subscriptionOverview = $user->droit === 'SupAdmin' ? $this->subscriptionOverview() : collect();
        // Établissement du supérieur : avancement des notes et délibérations de la licence.
        $licence = $schoolId && \App\Support\Universite\Acces::peutVoirNotes($user)
            ? \App\Support\Universite\TableauDeBord::licence((int) $schoolId, \App\Support\AnneeAffichee::id((int) $schoolId) ?: $idAnnee) : null;
        $superieur = $schoolId && $typeEcole === Ecole::TYPE_SUPERIEUR;

        return compact(
            'voir',
            'recouvrement',
            'elevesParEnseignant',
            'totalEleves',
            'totalGarcons',
            'totalFilles',
            'totalEnseignants',
            'totalClasses',
            'totalRecettes',
            'soldeCaisse',
            'caisseTenue',
            'recentEleves',
            'anneeEnCours',
            'tauxAbandon',
            'totalAbandons',
            'totalDiplomes',
            'examensLabel',
            'estSante',
            'classesData',
            'teacherProgressRows',
            'presenceProgressRows',
            'subscriptionOverview',
            'modulaireSeul',
            'avancementCohortes',
            'sansProgrammes',
            'licence',
            'superieur'
        );
    }

    public function updateSubscriptionDates(Request $request, Abonnement $abonnement)
    {
        if (Auth::user()?->droit !== 'SupAdmin') {
            abort(403);
        }

        $data = $request->validate([
            'debut_at' => 'required|date',
            'fin_at' => 'required|date|after:debut_at',
        ]);

        $abonnement->update([
            'statut' => 'actif',
            'debut_at' => Carbon::parse($data['debut_at'])->startOfDay(),
            'fin_at' => Carbon::parse($data['fin_at'])->endOfDay(),
        ]);

        $this->notifySchoolUsersSubscriptionUpdated($abonnement);

        return back()->with('success', 'Dates de l’abonnement mises à jour.');
    }

    /** SupAdmin : annule un abonnement et ses paiements (motif obligatoire). */
    public function annulerAbonnement(Request $request, Abonnement $abonnement, \App\Services\Abonnements\AnnulationAbonnement $annulation)
    {
        abort_unless(Auth::user()?->droit === 'SupAdmin', 403);
        $data = $request->validate(['motif' => 'required|string|min:3|max:255']);
        try {
            $n = $annulation->annuler($abonnement, trim($data['motif']), (int) Auth::id());
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
        $nom = Ecole::withoutGlobalScopes()->whereKey($abonnement->ecole_id)->value('nomEcole');

        return back()->with('success', "Abonnement de {$nom} annulé".($n ? " ainsi que {$n} paiement(s)" : '').'. Vous pouvez maintenant le supprimer.');
    }

    /** SupAdmin : supprime un abonnement annulé, avec ses paiements et leurs preuves. */
    public function supprimerAbonnement(Abonnement $abonnement, \App\Services\Abonnements\AnnulationAbonnement $annulation)
    {
        abort_unless(Auth::user()?->droit === 'SupAdmin', 403);
        $nom = Ecole::withoutGlobalScopes()->whereKey($abonnement->ecole_id)->value('nomEcole');
        try {
            $n = $annulation->supprimer($abonnement);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Abonnement de {$nom} supprimé".($n ? " avec {$n} paiement(s)" : '').'.');
    }

    protected function teacherDashboardData($user, ?int $schoolId): array
    {
        $teacherId = $user->id_enseignant;
        $enseignant = $user->enseignant;

        $assignments = LigneClasse::with(['classe', 'matiere'])
            ->where('id_enseignants', $teacherId)
            ->when($schoolId, fn ($query) => $query->whereHas('classe', fn ($classe) => $classe->where('idEcole', $schoolId)))
            ->orderBy('id_classe')
            ->get();

        // Classes du Jardin : maître de la classe sans matière.
        $classesJardin = \App\Models\Classe::whereHas('maitres', fn ($q) => $q->where('enseignants.id_enseignant', $teacherId))
            ->when($schoolId, fn ($query) => $query->where('idEcole', $schoolId))
            ->pluck('id_classe');
        $classeIds = $assignments->pluck('id_classe')->concat($classesJardin)->filter()->unique()->values();
        $matiereIds = $assignments->pluck('id_matiere')->filter()->unique()->values();

        $totalClasses = $classeIds->count();
        $totalMatieres = $matiereIds->count();

        $totalEleves = Eleve::whereIn('id_classe', $classeIds)
            ->where('etat_dossier', 0)
            ->count();

        $emargements = Emargement::with(['classe', 'matiere', 'module'])
            ->where('id_enseignant', $teacherId);

        $presences = Presence::with(['classe'])
            ->where('id_enseignant', $teacherId);

        $evaluations = LigneEvaluation::with(['evaluation', 'classe', 'matiere'])
            ->where('id_enseignant', $teacherId);

        $totalEmargements = (clone $emargements)->count();
        $heuresEmargees = (clone $emargements)->sum('nombre_heure');
        $totalPresences = (clone $presences)->count();
        $evaluationsCount = (clone $evaluations)->distinct('id_evaluation')->count('id_evaluation');

        $recentEmargements = (clone $emargements)
            ->orderByDesc('date_emargement')
            ->limit(6)
            ->get();

        $recentPresences = (clone $presences)
            ->orderByDesc('date_presence')
            ->limit(6)
            ->get();

        $recentEvaluations = (clone $evaluations)
            ->latest('id_ligneEvaluation')
            ->limit(6)
            ->get()
            ->unique('id_evaluation')
            ->values();
        $teacherPresenceProgressRows = \App\Support\ProfilEcole::exclut('presences', $user) ? collect() : $this->schoolPresenceProgress($schoolId, null, $teacherId);

        $teacherPermissions = [
            'emargement' => $user->userHasPermission('emargement_faire'),
            'presence' => ($user->droit === 'enseignant' || $user->userHasPermission('presence_apercu')) && !\App\Support\ProfilEcole::exclut('presences', $user),
            'evaluations' => $user->userHasPermission('evaluation_apercu') && !\App\Support\ProfilEcole::exclut('evaluations', $user),
            'programmes' => $user->userHasAnyPermission(['programmes_apercu', 'programmes_pdf', 'voir_pdf_programme']) && !\App\Support\ProfilEcole::exclut('programmes', $user),
            'timetable' => $user->droit === 'enseignant' || $user->userHasPermission('enseignants_emploi') || $user->userHasPermission('classes_apercu'),
            'modulaire' => \App\Support\Modulaire\Acces::peutVoirNotes($user),
        ];
        // Formation modulaire : les modules dont l'enseignant est le formateur, à la place des matières.
        $mesModules = $teacherPermissions['modulaire'] && $user->id_enseignant
            ? \App\Models\AffectationModule::with(['classe:id_classe,nom_classe', 'module:id_module,numero,intitule'])
                ->where('id_enseignant', $user->id_enseignant)->get()
                ->sortBy(fn ($a) => [$a->classe?->nom_classe, $a->module?->numero])->values()
            : collect();

        return compact(
            'enseignant',
            'assignments',
            'totalClasses',
            'totalMatieres',
            'totalEleves',
            'totalEmargements',
            'heuresEmargees',
            'totalPresences',
            'evaluationsCount',
            'recentEmargements',
            'recentPresences',
            'recentEvaluations',
            'teacherPresenceProgressRows',
            'teacherPermissions',
            'mesModules'
        );
    }

    protected function supAdminDashboardData($user): array
    {
        // Vue globale des écoles : filtre (nom, état de l'abonnement) et 15 écoles par page.
        $toutesEcoles = $this->subscriptionOverview();
        $totalEcoles = $toutesEcoles->count();
        $comptesEtats = $toutesEcoles->countBy('etat');
        $filtreEcole = trim((string) request('ecole_q'));
        $filtreEtat = array_key_exists(request('ecole_etat'), self::ETATS_ABONNEMENT) ? request('ecole_etat') : null;
        $filtrees = $toutesEcoles
            ->when($filtreEtat, fn ($c) => $c->where('etat', $filtreEtat))
            ->when($filtreEcole !== '', fn ($c) => $c->filter(fn ($row) => str_contains(
                Str::lower(Str::ascii((string) $row['ecole']->nomEcole)), Str::lower(Str::ascii($filtreEcole))
            )))
            ->values();
        $page = max(1, (int) request('page_ecoles', 1));
        $subscriptionOverview = (new \Illuminate\Pagination\LengthAwarePaginator(
            $filtrees->forPage($page, 15), $filtrees->count(), 15, $page,
            ['path' => request()->url(), 'pageName' => 'page_ecoles']
        ))->withQueryString()->fragment('vue-ecoles');
        $etatsAbonnement = self::ETATS_ABONNEMENT;
        
        // Connected Users (active in the last 15 minutes)
        $connectedUsers = \App\Models\User::with('ecole')
            ->whereNotNull('last_activity')
            ->where('last_activity', '>=', now()->subMinutes(15))
            ->orderByDesc('last_activity')
            ->get();

        // App Health Stats
        $health = [
            'app_env' => config('app.env'),
            'app_debug' => config('app.debug'),
            'php_version' => phpversion(),
            'disk_free_space' => function_exists('disk_free_space') ? round(disk_free_space('/') / 1024 / 1024 / 1024, 2) : 'N/A', // en GB
            'disk_total_space' => function_exists('disk_total_space') ? round(disk_total_space('/') / 1024 / 1024 / 1024, 2) : 'N/A', // en GB
            'db_connection' => 'OK',
        ];

        try {
            DB::connection()->getPdo();
        } catch (\Exception $e) {
            $health['db_connection'] = 'ERREUR';
        }

        // Pending Subscriptions to validate — le SupAdmin voit tout, y compris
        // les écoles d'un revendeur (qui les valide normalement lui-même) :
        // contrôle total conservé, avec juste un rappel de qui s'en occupe.
        $pendingValidations = \App\Models\AbonnementPaiement::with(['offre', 'ecole.revendeur'])
            ->where('statut', 'en_attente')
            ->orderByDesc('id')
            ->get();

        // Part de gros que les revendeurs ont encaissée pour le compte du
        // développeur mais ne lui ont pas encore reversée.
        $reversementsDus = \App\Models\AbonnementPaiement::where('reverse_statut', 'en_attente')->sum('montant_du_developpeur');
        $reversementsDusCount = \App\Models\AbonnementPaiement::where('reverse_statut', 'en_attente')->count();
        $maintenance = \App\Models\MaintenanceMode::current();

        return compact(
            'subscriptionOverview',
            'totalEcoles',
            'comptesEtats',
            'filtreEcole',
            'filtreEtat',
            'etatsAbonnement',
            'connectedUsers',
            'health',
            'pendingValidations',
            'reversementsDus',
            'reversementsDusCount',
            'maintenance'
        );
    }

    /**
     * Abonnement retenu pour chaque école (l'actif d'abord, puis la fin la plus lointaine) :
     * deux requêtes au total, au lieu d'une par école.
     */
    protected function subscriptionOverview()
    {
        $abonnements = Abonnement::with('offre')
            ->orderByRaw("CASE WHEN statut = 'actif' THEN 0 ELSE 1 END")
            ->orderByDesc('fin_at')
            ->orderByDesc('id')
            ->get()
            ->unique('ecole_id')
            ->keyBy('ecole_id');
        $aujourdhui = now()->startOfDay();

        return Ecole::query()
            ->orderBy('nomEcole')
            ->get()
            ->map(function (Ecole $ecole) use ($abonnements, $aujourdhui) {
                $abonnement = $abonnements->get($ecole->idEcole);
                $daysRemaining = $abonnement?->fin_at
                    ? $aujourdhui->diffInDays($abonnement->fin_at->copy()->startOfDay(), false)
                    : null;

                return [
                    'ecole' => $ecole,
                    'abonnement' => $abonnement,
                    'days_remaining' => $daysRemaining,
                    'etat' => self::etatAbonnement($abonnement, $daysRemaining),
                ];
            });
    }

    public const ETATS_ABONNEMENT = [
        'bientot' => 'Fin dans 7 jours ou moins',
        'expire' => 'Expiré',
        'aucun' => 'Sans abonnement',
        'actif' => 'Actif',
    ];

    private static function etatAbonnement(?Abonnement $abonnement, $reste): string
    {
        return match (true) {
            !$abonnement => 'aucun',
            $reste !== null && $reste < 0 => 'expire',
            $reste !== null && $reste <= 7 => 'bientot',
            default => 'actif',
        };
    }

    protected function notifySchoolUsersSubscriptionUpdated(Abonnement $abonnement): void
    {
        if (!SchemaExiste::table('app_notifications')) {
            return;
        }

        $abonnement->loadMissing('ecole', 'offre');
        $message = 'Les dates de votre abonnement ont été mises à jour. Nouvelle fin: '
            . optional($abonnement->fin_at)->format('d/m/Y') . '.';

        $users = \App\Models\User::where('idEcole', $abonnement->ecole_id)
            ->whereIn('droit', ['Admin', 'Gestionnaire'])
            ->get();

        foreach ($users as $target) {
            AppNotification::create([
                'user_id' => $target->idUtilisateur,
                'type' => 'abonnement',
                'title' => 'Abonnement mis à jour',
                'message' => $message,
                'link' => route('abonnements.index', [], false),
                'data' => [
                    'event' => 'SUBSCRIPTION_DATES_UPDATED',
                    'abonnement_id' => $abonnement->id,
                    'ecole_id' => $abonnement->ecole_id,
                ],
            ]);
        }
    }

    protected function parentDashboardData($user, ?int $schoolId): array
    {
        $parent = $user->parent ?: ParentModel::with('ecole')->find($user->id_parent);

        if (!$parent) {
            abort(403, 'Aucun profil parent n’est lié à ce compte.');
        }

        $anneeEnCours = AnneeScolaire::when($schoolId, fn ($query, $id) => $query->where('id_ecole', $id))
            ->whereDate('date_debut', '<=', now()->toDateString())
            ->orderByDesc('id_anneeScolaire')
            ->first();
        if (session(\App\Support\AnneeAffichee::CLE)) {
            $anneeEnCours = \App\Support\AnneeAffichee::annee($schoolId ? (int) $schoolId : null) ?? $anneeEnCours;
        }

        $children = $parent->eleves()
            ->with(['classe', 'plansPaiement.echeances.paiements'])
            ->when($schoolId, fn ($query, $id) => $query->where('eleve.id_ecole', $id))
            ->where('etat_dossier', 0)
            ->orderBy('nom_eleve')
            ->orderBy('prenom_eleve')
            ->get();

        $childIds = $children->pluck('id_eleve')->filter()->values();

        $allPayments = Paiement::with(['eleve', 'classe'])
            ->whereIn('id_eleve', $childIds)
            ->when($schoolId, fn ($query, $id) => $query->where('idEcole', $id))
            ->where(function ($query) {
                $query->whereNull('statut')->orWhere('statut', 'valide');
            })
            ->get();

        $payments = $allPayments
            ->sortByDesc('date_paiement')
            ->take(8)
            ->values();

        $financialRows = $children
            ->map(fn (Eleve $child) => $this->parentFinancialRow($child, $allPayments->where('id_eleve', $child->id_eleve)->values()))
            ->filter(fn (array $row) => $row['attendu'] > 0 || $row['paye'] > 0)
            ->values();

        $totalExpected = $financialRows->sum('attendu');
        $totalPaid = $financialRows->sum('paye');
        $totalRemaining = $financialRows->sum('reste');
        $latePlans = $financialRows->where('retards', '>', 0)->count();
        $annonces = $this->parentAnnouncements($parent, $schoolId);
        $publishedBulletins = $this->parentPublishedBulletins($children);
        $modulaire = \App\Support\Modulaire\EspaceParent::resultats($children, request()->is('api/*'));
        $licence = \App\Support\Universite\EspaceParent::resultats($children, request()->is('api/*'));
        $childrenProgressRows = $this->parentChildrenProgress($children, $anneeEnCours?->id_anneeScolaire);
        $childrenPresenceProgressRows = $this->parentChildrenPresenceProgress($children, $anneeEnCours?->id_anneeScolaire);
        $callPeriod = request('appel_presence_periode', 'today');
        $childrenCallRows = $this->parentChildrenCallRows($children, $callPeriod);

        return compact(
            'parent',
            'children',
            'payments',
            'financialRows',
            'childrenProgressRows',
            'childrenPresenceProgressRows',
            'childrenCallRows',
            'callPeriod',
            'annonces',
            'publishedBulletins',
            'modulaire',
            'licence',
            'anneeEnCours',
            'totalExpected',
            'totalPaid',
            'totalRemaining',
            'latePlans'
        );
    }

    private function schoolTeacherProgress(?int $schoolId, ?int $idAnnee)
    {
        $assignments = LigneClasse::with(['enseignant', 'classe', 'matiere'])
            ->when($schoolId, fn ($query, $id) => $query->whereHas('classe', fn ($classe) => $classe->where('idEcole', $id)))
            ->get()
            ->filter(fn ($line) => $line->enseignant && $line->classe && $line->matiere);

        if ($assignments->isEmpty()) {
            return collect();
        }

        $classIds = $assignments->pluck('id_classe')->filter()->unique()->values();
        $matterIds = $assignments->pluck('id_matiere')->filter()->unique()->values();

        // Leçons du programme officiel, matières en double comprises (même nom, autre id).
        $totalLessons = ProgrammeLecons::parClasseMatiere($assignments)
            ->map(fn ($lecons) => (object) ['total' => $lecons->count()]);

        $completedLessons = Emargement::query()
            ->where('valide', 1)
            ->whereIn('id_enseignant', $assignments->pluck('id_enseignants')->filter()->unique())
            ->whereIn('id_classe', $classIds)
            ->whereIn('id_matiere', $matterIds)
            ->when($idAnnee, fn ($query, $id) => $query->where('id_anneeScolaire', $id))
            ->select(
                'id_enseignant',
                'id_classe',
                'id_matiere',
                DB::raw('COUNT(DISTINCT id_lecon) as completed'),
                DB::raw('SUM(CAST(nombre_heure AS DECIMAL(10,2))) as hours')
            )
            ->groupBy('id_enseignant', 'id_classe', 'id_matiere')
            ->get()
            ->keyBy(fn ($row) => $row->id_enseignant . '_' . $row->id_classe . '_' . $row->id_matiere);

        return $assignments
            ->map(function ($line) use ($totalLessons, $completedLessons) {
                $total = (int) ($totalLessons[$line->id_classe . '_' . $line->id_matiere]->total ?? 0);
                $done = $completedLessons[$line->id_enseignants . '_' . $line->id_classe . '_' . $line->id_matiere] ?? null;
                $completed = min((int) ($done->completed ?? 0), $total);
                $percent = $total > 0 ? round(($completed / $total) * 100) : 0;

                return [
                    'teacher' => $line->enseignant->nom_prenom_enseignant,
                    'classe' => $line->classe->nom_classe,
                    'matiere' => $line->matiere->nom_matiere,
                    'completed' => $completed,
                    'total' => $total,
                    'hours' => (float) ($done->hours ?? 0),
                    'percent' => $percent,
                ];
            })
            ->sortBy('percent')
            ->values()
            ->take(10);
    }

    private function schoolPresenceProgress(?int $schoolId, ?int $idAnnee = null, ?int $teacherId = null)
    {
        return Presence::with(['enseignant', 'classe', 'lecons'])
            ->where('valide', 1)
            ->when($schoolId, fn ($query, $id) => $query->where('id_ecole', $id))
            ->when($idAnnee, fn ($query, $id) => $query->where('id_anneeScolaire', $id))
            ->when($teacherId, fn ($query, $id) => $query->where('id_enseignant', $id))
            ->orderByDesc('date_presence')
            ->limit(20)
            ->get()
            ->flatMap(function (Presence $presence) {
                return $presence->lecons->map(function ($lecon) use ($presence) {
                    return [
                        'teacher' => $presence->enseignant?->nom_prenom_enseignant ?? 'Enseignant',
                        'classe' => $presence->classe?->nom_classe ?? 'Classe',
                        'date' => $presence->date_presence,
                        'titre' => $lecon->titre,
                        'hours' => (float) $lecon->nombre_heure,
                        'percent' => round((float) $lecon->progression, 2),
                    ];
                });
            })
            ->take(30)
            ->values();
    }

    private function parentChildrenProgress($children, ?int $idAnnee)
    {
        $classIds = $children->pluck('id_classe')->filter()->unique()->values();

        if ($classIds->isEmpty()) {
            return collect();
        }

        $assignments = LigneClasse::with(['enseignant', 'classe', 'matiere'])
            ->whereIn('id_classe', $classIds)
            ->get()
            ->filter(fn ($line) => $line->classe && $line->matiere);

        if ($assignments->isEmpty()) {
            return collect();
        }

        $matterIds = $assignments->pluck('id_matiere')->filter()->unique()->values();

        // Leçons du programme officiel, matières en double comprises (même nom, autre id).
        $totalLessons = ProgrammeLecons::parClasseMatiere($assignments)
            ->map(fn ($lecons) => (object) ['total' => $lecons->count()]);

        $completedLessons = Emargement::query()
            ->where('valide', 1)
            ->whereIn('id_classe', $classIds)
            ->whereIn('id_matiere', $matterIds)
            ->when($idAnnee, fn ($query, $id) => $query->where('id_anneeScolaire', $id))
            ->select('id_classe', 'id_matiere', DB::raw('COUNT(DISTINCT id_lecon) as completed'))
            ->groupBy('id_classe', 'id_matiere')
            ->get()
            ->keyBy(fn ($row) => $row->id_classe . '_' . $row->id_matiere);

        return $children
            ->flatMap(function (Eleve $child) use ($assignments, $totalLessons, $completedLessons) {
                return $assignments
                    ->where('id_classe', $child->id_classe)
                    ->map(function ($line) use ($child, $totalLessons, $completedLessons) {
                        $key = $line->id_classe . '_' . $line->id_matiere;
                        $total = (int) ($totalLessons[$key]->total ?? 0);
                        $completed = min((int) ($completedLessons[$key]->completed ?? 0), $total);
                        $percent = $total > 0 ? round(($completed / $total) * 100) : 0;

                        return [
                            'child' => $child,
                            'classe' => $child->classe,
                            'teacher' => $line->enseignant?->nom_prenom_enseignant ?? 'Non assigné',
                            'teacher_phone' => $line->enseignant?->telephone_enseignant,
                            'matiere' => $line->matiere->nom_matiere,
                            'completed' => $completed,
                            'total' => $total,
                            'percent' => $percent,
                        ];
                    });
            })
            ->sortBy(fn ($row) => ($row['child']->prenom_eleve ?? '') . ' ' . ($row['child']->nom_eleve ?? '') . ' ' . $row['matiere'])
            ->values();
    }

    private function parentChildrenPresenceProgress($children, ?int $idAnnee)
    {
        $classIds = $children->pluck('id_classe')->filter()->unique()->values();

        if ($classIds->isEmpty()) {
            return collect();
        }

        $presencesByClass = Presence::with(['enseignant', 'classe', 'lecons'])
            ->where('valide', 1)
            ->whereIn('id_classe', $classIds)
            ->when($idAnnee, fn ($query, $id) => $query->where('id_anneeScolaire', $id))
            ->orderByDesc('date_presence')
            ->get()
            ->groupBy('id_classe');

        return $children
            ->flatMap(function (Eleve $child) use ($presencesByClass) {
                return ($presencesByClass[$child->id_classe] ?? collect())
                    ->flatMap(function (Presence $presence) use ($child) {
                        return $presence->lecons->map(function ($lecon) use ($child, $presence) {
                            return [
                                'child' => $child,
                                'classe' => $child->classe,
                                'teacher' => $presence->enseignant?->nom_prenom_enseignant ?? 'Enseignant',
                                'teacher_phone' => $presence->enseignant?->telephone_enseignant,
                                'date' => $presence->date_presence,
                                'titre' => $lecon->titre,
                                'hours' => (float) $lecon->nombre_heure,
                                'percent' => round((float) $lecon->progression, 2),
                            ];
                        });
                    });
            })
            ->take(40)
            ->values();
    }

    private function parentChildrenCallRows($children, string $period = 'today')
    {
        $childIds = $children->pluck('id_eleve')->filter()->unique()->values();

        if ($childIds->isEmpty()) {
            return collect();
        }

        $query = AppelEpreuve::with(['eleve', 'classe', 'matiere', 'statutControle'])
            ->whereIn('id_eleve', $childIds)
            ->where('notifier_parent', true);

        if ($period === 'today') {
            $query->whereDate('date', now()->toDateString());
        } elseif ($period === '7days') {
            $query->whereDate('date', '>=', now()->subDays(7)->toDateString());
        } elseif ($period === '30days') {
            $query->whereDate('date', '>=', now()->subDays(30)->toDateString());
        }

        return $query
            ->orderByDesc('date')
            ->orderByDesc('id_controle_eleve')
            ->limit($period === 'all' ? 30 : 12)
            ->get()
            ->map(fn (AppelEpreuve $appel) => [
                'child' => $appel->eleve,
                'classe' => $appel->classe,
                'matiere' => $appel->matiere,
                'statut' => $appel->statutControle,
                'date' => $appel->date,
                'libelle' => $appel->libelle,
                'heure_debut' => $appel->heure_debut,
                'heure_fin' => $appel->heure_fin,
            ]);
    }

    private function parentAnnouncements(ParentModel $parent, ?int $schoolId)
    {
        if (!$schoolId || !SchemaExiste::table('annonces_admin_gestionnaire')) {
            return collect();
        }

        return DB::table('annonces_admin_gestionnaire as annonces')
            ->leftJoin('utilisateurs as users', 'users.idUtilisateur', '=', 'annonces.id_utilisateur')
            ->where('annonces.id_ecole', $schoolId)
            ->whereIn('annonces.public_cible', ['tous', 'parents', 'parent'])
            ->when(SchemaExiste::colonne('annonces_admin_gestionnaire', 'statut_annonce'), fn ($query) => $query->where('annonces.statut_annonce', 'publie'))
            ->select([
                'annonces.id_annonce',
                'annonces.titre',
                'annonces.contenu',
                'annonces.public_cible',
                'annonces.fichier_joint',
                'annonces.type_fichier',
                'annonces.date_publication',
                'users.nomPrenom as auteur',
            ])
            ->orderByDesc('annonces.date_publication')
            ->limit(5)
            ->get();
    }

    private function parentPublishedBulletins($children)
    {
        if ($children->isEmpty() || !SchemaExiste::table('bulletin_publications')) {
            return collect();
        }

        $classIds = $children->pluck('id_classe')->filter()->unique()->values();
        $yearIds = $children->pluck('id_annee')->filter()->unique()->values();
        $childrenByClass = $children->groupBy('id_classe');

        $publications = DB::table('bulletin_publications as bp')
            ->leftJoin('trimestre as t', 'bp.id_trimestre', '=', 't.id_trimestre')
            ->whereIn('bp.id_classe', $classIds)
            ->whereIn('bp.id_annee', $yearIds)
            ->whereNotNull('bp.published_at')
            ->select('bp.*', 't.nom_trimestre')
            ->orderByDesc('bp.published_at')
            ->get();

        $moisOptions = [1 => 'Janvier', 2 => 'Février', 3 => 'Mars', 4 => 'Avril', 5 => 'Mai', 6 => 'Juin', 7 => 'Juillet', 8 => 'Août', 9 => 'Septembre', 10 => 'Octobre', 11 => 'Novembre', 12 => 'Décembre'];

        return $publications
            ->flatMap(function ($publication) use ($childrenByClass, $moisOptions) {
                return ($childrenByClass[$publication->id_classe] ?? collect())
                    ->where('id_annee', $publication->id_annee)
                    ->map(function (Eleve $child) use ($publication, $moisOptions) {
                        return [
                            'child' => $child,
                            'periode' => $publication->mois
                                ? ($moisOptions[(int) $publication->mois] ?? 'Mois')
                                : ($publication->nom_trimestre ?? 'Trimestre'),
                            'published_at' => $publication->published_at,
                            'url' => route('pedagogie.bulletins.download', [
                                'id' => $child->id_eleve,
                                'id_annee' => $publication->id_annee,
                                'id_trimestre' => $publication->id_trimestre,
                                'mois' => $publication->mois,
                            ]),
                        ];
                    });
            })
            ->take(10)
            ->values();
    }

    /**
     * Argent de l'année pour le promoteur : encaissé (dont ce mois), reste à
     * recouvrer et élèves à jour. Même calcul que la liste des paiements :
     * montant dû = formule de l'élève (ou son frais de cas social), moins ses
     * paiements validés pour cette formule. Null sans école, sans année ou
     * sans droit de voir les finances.
     */
    private function recouvrementAnnee($user, ?int $schoolId, ?int $idAnnee): ?array
    {
        if (!$schoolId || !$idAnnee
            || !($user->droit === 'SupAdmin' || $user->userHasAnyPermission(['paiements_apercu', 'historique_paiement_apercu', 'caisses_apercu']))
            || !SchemaExiste::table('ligne_inscription') || !SchemaExiste::table('planification')) {
            return null;
        }

        $valide = fn ($query) => $query->where(fn ($q) => $q->whereNull('statut')->orWhere('statut', 'valide'));
        $paiementsAnnee = fn () => DB::table('paiement')->where('idEcole', $schoolId)->where('id_annee', $idAnnee)->where($valide);
        $encaisse = (float) $paiementsAnnee()->sum(DB::raw('COALESCE(montant_paye, montant, 0)'));
        $encaisseMois = (float) $paiementsAnnee()->whereBetween('date_paiement', [now()->startOfMonth(), now()->endOfMonth()])
            ->sum(DB::raw('COALESCE(montant_paye, montant, 0)'));

        $payes = DB::table('paiement')->where('idEcole', $schoolId)->where('id_annee', $idAnnee)->where($valide)
            ->whereNotNull('id_planification')
            ->groupBy('id_eleve', 'id_planification')
            ->selectRaw('id_eleve, id_planification, SUM(COALESCE(montant_paye, montant, 0)) as paye');
        $lignes = DB::table('ligne_inscription as li')
            ->join('eleve as e', 'e.id_eleve', '=', 'li.id_eleve')
            ->join('planification as p', 'p.id_planification', '=', 'li.id_planification')
            ->leftJoinSub($payes, 'pp', fn ($join) => $join->on('pp.id_eleve', '=', 'li.id_eleve')->on('pp.id_planification', '=', 'li.id_planification'))
            ->where('li.id_annee', $idAnnee)
            ->where('e.id_ecole', $schoolId)->where('e.id_annee', $idAnnee)->where('e.etat_dossier', 0)
            ->get([DB::raw('COALESCE(li.montant_cas_social, p.montant_planification) as du'), DB::raw('COALESCE(pp.paye, 0) as paye')]);

        $du = 0.0; $payeSurDu = 0.0; $reste = 0.0; $aJour = 0; $avecFrais = 0;
        foreach ($lignes as $ligne) {
            $montantDu = max(0.0, (float) $ligne->du);
            if ($montantDu <= 0) {
                continue;
            }
            $avecFrais++;
            $du += $montantDu;
            $payeSurDu += min($montantDu, (float) $ligne->paye);
            $resteEleve = max(0.0, $montantDu - (float) $ligne->paye);
            $reste += $resteEleve;
            if ($resteEleve <= 0) {
                $aJour++;
            }
        }

        return [
            'encaisse' => $encaisse,
            'encaisse_mois' => $encaisseMois,
            'reste' => $reste,
            'taux' => $du > 0 ? round($payeSurDu / $du * 100, 1) : null,
            'a_jour' => $aJour,
            'avec_frais' => $avecFrais,
            'doivent' => $avecFrais - $aJour,
        ];
    }

    private function parentFinancialRow(Eleve $child, $payments): array
    {
        $payments = $payments->filter(function ($payment) use ($child) {
            return empty($payment->id_annee) || empty($child->id_annee) || (int) $payment->id_annee === (int) $child->id_annee;
        });

        $plan = $child->plansPaiement
            ->when($child->id_annee, fn ($plans) => $plans->where('annee_scolaire_id', $child->id_annee))
            ->sortByDesc('id')
            ->first();

        $legacyPlanifications = $this->parentLegacyPlanifications($child);
        $legacyExpected = $legacyPlanifications->sum(fn ($planification) => (float) $planification->montant_planification);
        $expected = (float) ($plan?->montant_final ?: $plan?->montant_total ?: 0);
        if ($expected <= 0 && $legacyExpected > 0) {
            $expected = $legacyExpected;
        }

        $paid = $payments->sum(fn ($payment) => (float) ($payment->montant_paye ?? $payment->montant ?? 0));
        $remaining = max($expected - $paid, 0);
        $lateCount = $this->parentLatePaymentsCount($plan, $legacyPlanifications, $payments);

        return [
            'eleve' => $child,
            'classe' => $child->classe,
            'annee' => null,
            'attendu' => $expected,
            'paye' => $paid,
            'reste' => $remaining,
            'retards' => $lateCount,
            'statut' => $remaining <= 0 && $expected > 0 ? 'À jour' : ($lateCount > 0 ? 'Retard' : 'En cours'),
        ];
    }

    private function parentLatePaymentsCount(?PlanPaiement $plan, $legacyPlanifications, $payments): int
    {
        if ($plan) {
            return $plan->echeances->filter(function ($echeance) use ($payments) {
                $paid = $payments
                    ->where('echeance_id', $echeance->id)
                    ->sum(fn ($payment) => (float) ($payment->montant_paye ?? $payment->montant ?? 0));

                return $echeance->date_limite
                    && $echeance->date_limite->isPast()
                    && max((float) $echeance->montant_prevu - $paid, 0) > 0;
            })->count();
        }

        return $legacyPlanifications->filter(function ($planification) use ($payments) {
            if (!$planification->date_fin) {
                return false;
            }

            $paid = $payments
                ->where('id_planification', $planification->id_planification)
                ->sum(fn ($payment) => (float) ($payment->montant_paye ?? $payment->montant ?? 0));

            return \Illuminate\Support\Carbon::parse($planification->date_fin)->endOfDay()->isPast()
                && max((float) $planification->montant_planification - $paid, 0) > 0;
        })->count();
    }

    private function parentLegacyPlanifications(Eleve $child)
    {
        if (!SchemaExiste::table('ligne_inscription') || !SchemaExiste::table('planification')) {
            return collect();
        }

        return DB::table('ligne_inscription as li')
            ->join('planification as p', 'li.id_planification', '=', 'p.id_planification')
            ->where('li.id_eleve', $child->id_eleve)
            ->when($child->id_annee, fn ($query) => $query->where('li.id_annee', $child->id_annee))
            ->select([
                'p.id_planification',
                'p.motif',
                'p.date_fin',
                // Cas social « Autre » : frais fixé par l'école à la place de la formule.
                DB::raw('COALESCE(li.montant_cas_social, p.montant_planification) as montant_planification'),
            ])
            ->get();
    }

    public function markNotificationAsRead(Request $request, $id)
    {
        $notification = AppNotification::where('user_id', Auth::id())->find($id);
        if ($notification) {
            $notification->update(['read_at' => now()]);
        }
        return response()->json(['success' => true]);
    }
}
