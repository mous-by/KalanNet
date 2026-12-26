<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\DashboardController as WebDashboardController;
use App\Models\Abonnement;
use App\Models\AbonnementPaiement;
use App\Models\Ecole;
use App\Models\Revendeur;
use App\Support\Api\Authorizer;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class DashboardController extends WebDashboardController
{
    public function index(?Request $request = null)
    {
        $request ??= request();
        $user = $request->user();
        $schoolId = Authorizer::resolveEcoleId($user, $request);

        if ($user->droit === 'enseignant') {
            return response()->json($this->teacherDashboardData($user, $schoolId));
        }

        if ($user->droit === 'parent') {
            return response()->json($this->parentDashboardData($user, $schoolId));
        }

        if ($user->droit === 'SupAdmin') {
            // Vue globale des écoles : une page de 15 en liste (les écoles suivantes
            // via /dashboard/ecoles) — jamais toutes d'un coup, l'écran ne le supporterait pas.
            $data = $this->supAdminDashboardData($user);
            $page = $data['subscriptionOverview'];
            $data['subscriptionOverview'] = array_values($page->items());
            $data['ecolesPage'] = ['page' => $page->currentPage(), 'derniere' => $page->lastPage(), 'total' => $page->total()];

            return response()->json($data);
        }

        if ($user->droit === 'revendeur') {
            return response()->json($this->revendeurDashboardData($user));
        }

        return response()->json($this->adminDashboardData($user, $schoolId));
    }

    /** Vue globale des écoles du SupAdmin, page par page (recherche par nom et état de l'abonnement). */
    public function ecoles(Request $request)
    {
        abort_unless($request->user()->droit === 'SupAdmin', 403);
        $request->validate([
            'q' => 'nullable|string|max:100',
            'etat' => 'nullable|string|in:'.implode(',', array_keys(self::ETATS_ABONNEMENT)),
            'page' => 'nullable|integer|min:1',
        ]);
        $q = Str::lower(Str::ascii(trim((string) $request->input('q'))));
        $etat = $request->input('etat');
        $lignes = $this->subscriptionOverview()
            ->when($etat, fn ($c) => $c->where('etat', $etat))
            ->when($q !== '', fn ($c) => $c->filter(fn ($row) => str_contains(Str::lower(Str::ascii((string) $row['ecole']->nomEcole)), $q)))
            ->values();
        $derniere = max(1, (int) ceil($lignes->count() / 15));
        $page = min(max(1, (int) $request->input('page', 1)), $derniere);

        return response()->json([
            'data' => $lignes->forPage($page, 15)->map(fn ($row) => [
                'ecole' => ['idEcole' => $row['ecole']->idEcole, 'nomEcole' => $row['ecole']->nomEcole],
                'abonnement' => $row['abonnement'],
                'days_remaining' => $row['days_remaining'],
                'etat' => $row['etat'],
            ])->values(),
            'page' => $page,
            'derniere' => $derniere,
            'total' => $lignes->count(),
            'etats' => self::ETATS_ABONNEMENT,
        ]);
    }

    /**
     * Meme perimetre que RevendeurController::dashboard() (web) : uniquement
     * les ecoles apportees par ce revendeur — jamais les donnees des autres
     * ecoles de la plateforme (contrairement a adminDashboardData(), qui
     * suppose toujours un idEcole de session et ne convient pas ici).
     */
    protected function revendeurDashboardData($user): array
    {
        if (!$user->id_revendeur) {
            return ['ecoles' => [], 'total_ecoles' => 0, 'abonnements_actifs' => 0, 'paiements_en_attente' => 0];
        }

        $revendeur = Revendeur::find($user->id_revendeur);
        $ecoles = Ecole::withoutGlobalScopes()->where('id_revendeur', $user->id_revendeur)->orderBy('nomEcole')->get();
        $ecoleIds = $ecoles->pluck('idEcole');

        $abonnementsActifs = Abonnement::whereIn('ecole_id', $ecoleIds)->where('statut', 'actif')->count();
        $pendingValidations = AbonnementPaiement::with(['offre', 'ecole'])
            ->whereIn('ecole_id', $ecoleIds)
            ->where('statut', 'en_attente')
            ->orderByDesc('id')
            ->get();

        return [
            'revendeur' => $revendeur,
            'ecoles' => $ecoles,
            'total_ecoles' => $ecoles->count(),
            'abonnements_actifs' => $abonnementsActifs,
            'paiements_en_attente' => $pendingValidations,
        ];
    }

    public function updateSubscriptionDates(Request $request, Abonnement $abonnement)
    {
        if ($request->user()?->droit !== 'SupAdmin') {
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

        return response()->json($abonnement->fresh(['ecole', 'offre']));
    }
}
