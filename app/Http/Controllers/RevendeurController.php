<?php

namespace App\Http\Controllers;

use App\Models\Abonnement;
use App\Models\AbonnementOffre;
use App\Models\AbonnementPaiement;
use App\Models\Ecole;
use App\Models\Permission;
use App\Models\Revendeur;
use App\Models\RevendeurOffre;
use App\Models\User;
use App\Rules\PaysPhone;
use App\Support\Telephone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class RevendeurController extends Controller
{
    /**
     * Permissions accordées automatiquement à tout compte revendeur créé —
     * strictement le périmètre abonnement de ses propres écoles, jamais leurs
     * données pédagogiques ou financières internes.
     */
    protected const DEFAULT_PERMISSIONS = ['revendeur_apercu', 'revendeur_tarifs', 'profiles_apercu', 'profiles_modification'];

    /*
    |--------------------------------------------------------------------
    | Côté SupAdmin : gestion des fiches revendeur
    |--------------------------------------------------------------------
    */

    public function index()
    {
        $this->authorizeSupAdminOnly();

        $revendeurs = Revendeur::with(['utilisateur', 'offres.offre'])
            ->withCount('ecoles')
            ->orderBy('nom')
            ->get();

        $offres = AbonnementOffre::orderBy('montant')->get();

        // Un revendeur encaisse le prix de revente sur ses propres numéros —
        // le développeur reste créancier du prix de gros pour chaque paiement
        // validé, tant que ce n'est pas marqué reversé.
        $reversements = AbonnementPaiement::with(['offre', 'ecole'])
            ->whereNotNull('reverse_statut')
            // Abonnement annulé par le SupAdmin : le reversement qui restait dû n'existe plus.
            ->where('reverse_statut', '!=', 'annule')
            ->whereHas('ecole', fn ($q) => $q->whereNotNull('id_revendeur'))
            ->orderByDesc('paye_at')
            ->get()
            ->groupBy(fn (AbonnementPaiement $p) => $p->ecole->id_revendeur);

        // Paiements encaissés par la plateforme (revendeur non autorisé) : commission due au revendeur.
        $commissions = \App\Support\SchemaExiste::colonne('abonnement_paiements', 'commission_statut')
            ? AbonnementPaiement::with(['offre', 'ecole'])
                ->whereNotNull('commission_statut')
                ->where('commission_statut', '!=', 'annule')
                ->whereHas('ecole', fn ($q) => $q->whereNotNull('id_revendeur'))
                ->orderByRaw("CASE WHEN commission_statut = 'a_verser' THEN 0 ELSE 1 END")
                ->orderByDesc('paye_at')
                ->get()
                ->groupBy(fn (AbonnementPaiement $p) => $p->ecole->id_revendeur)
            : collect();

        return view('configuration.revendeurs.index', compact('revendeurs', 'offres', 'reversements', 'commissions'));
    }

    /** Le SupAdmin confirme avoir versé, hors application, la commission due au revendeur pour ce paiement. */
    public function markCommissionVersee(AbonnementPaiement $paiement)
    {
        $this->authorizeSupAdminOnly();

        if ($paiement->commission_statut !== 'a_verser') {
            return back()->with('error', 'Ce paiement n’a pas de commission à verser.');
        }

        $paiement->update([
            'commission_statut' => 'versee',
            'commission_versee_at' => now(),
            'commission_versee_par' => Auth::id(),
        ]);

        return back()->with('success', 'Commission marquée comme versée.');
    }

    /**
     * Le SupAdmin confirme avoir reçu, hors application, la part de gros que
     * le revendeur lui devait pour ce paiement.
     */
    public function markReversementRecu(AbonnementPaiement $paiement)
    {
        $this->authorizeSupAdminOnly();

        if ($paiement->reverse_statut !== 'en_attente') {
            return back()->with('error', 'Ce paiement n’a pas de reversement en attente.');
        }

        $paiement->update([
            'reverse_statut' => 'recu',
            'reverse_at' => now(),
            'reverse_par' => Auth::id(),
        ]);

        return back()->with('success', 'Reversement marqué comme reçu.');
    }

    public function store(Request $request)
    {
        $this->authorizeSupAdminOnly();

        $data = $request->validate([
            'nom' => 'required|string|max:150',
            'nomPrenom' => 'required|string|max:150',
            'email' => ['required', 'email', 'max:150', Rule::unique('utilisateurs', 'email')],
            'telephone' => ['required', 'string', 'max:20', new PaysPhone()],
            'pwd' => 'required|string|min:8',
            'numero_orange_wave' => 'nullable|string|max:30',
            'numero_mobicash' => 'nullable|string|max:30',
            'peut_valider_paiements' => 'nullable|boolean',
            'commission_pourcent' => 'nullable|numeric|min:0|max:100',
        ]);

        $revendeur = Revendeur::create([
            'nom' => $data['nom'],
            'numero_orange_wave' => $data['numero_orange_wave'] ?? null,
            'numero_mobicash' => $data['numero_mobicash'] ?? null,
            'actif' => true,
        ] + $this->autorisationValidation($request));

        $user = User::create([
            'nomPrenom' => $data['nomPrenom'],
            'email' => $data['email'],
            'telephone' => Telephone::normalize($data['telephone']),
            // Mot de passe choisi par le SupAdmin : à remplacer à la 1re connexion, valable 72 heures.
            ...\App\Support\MotDePasse::champsTemporaire($data['pwd']),
            'droit' => 'revendeur',
            'id_revendeur' => $revendeur->id,
            'statut' => 1,
        ]);

        $permissionIds = Permission::whereIn('name', self::DEFAULT_PERMISSIONS)->pluck('id');
        $user->permissions()->syncWithoutDetaching($permissionIds);

        return back()->with('success', 'Revendeur créé avec succès.');
    }

    public function update(Request $request, Revendeur $revendeur)
    {
        $this->authorizeSupAdminOnly();
        $revendeur->loadMissing('utilisateur');

        $data = $request->validate([
            'nom' => 'required|string|max:150',
            'numero_orange_wave' => 'nullable|string|max:30',
            'numero_mobicash' => 'nullable|string|max:30',
            'nomPrenom' => 'required|string|max:150',
            'email' => ['required', 'email', 'max:150', Rule::unique('utilisateurs', 'email')->ignore($revendeur->utilisateur?->idUtilisateur, 'idUtilisateur')],
            'telephone' => ['required', 'string', 'max:20', new PaysPhone()],
            'pwd' => 'nullable|string|min:8',
            'peut_valider_paiements' => 'nullable|boolean',
            'commission_pourcent' => 'nullable|numeric|min:0|max:100',
        ]);

        $revendeur->update([
            'nom' => $data['nom'],
            'numero_orange_wave' => $data['numero_orange_wave'] ?? null,
            'numero_mobicash' => $data['numero_mobicash'] ?? null,
        ] + $this->autorisationValidation($request));

        if ($revendeur->utilisateur) {
            $userPayload = [
                'nomPrenom' => $data['nomPrenom'],
                'email' => $data['email'],
                'telephone' => Telephone::normalize($data['telephone']),
            ];
            if (!empty($data['pwd'])) {
                $userPayload['pwd'] = Hash::make($data['pwd']);
                $userPayload['doit_changer_mdp'] = true;
            }
            $revendeur->utilisateur->update($userPayload);
        }

        return back()->with('success', 'Revendeur modifié avec succès.');
    }

    /** Autorisation de valider les paiements de ses écoles : accordée par le SupAdmin seul (case décochée par défaut). */
    protected function autorisationValidation(Request $request): array
    {
        if (!\App\Support\SchemaExiste::colonne('revendeurs', 'peut_valider_paiements')) {
            return [];
        }
        $champs = ['peut_valider_paiements' => $request->boolean('peut_valider_paiements')];
        if ($request->has('commission_pourcent') && \App\Support\SchemaExiste::colonne('revendeurs', 'commission_pourcent')) {
            // Commission versée par la plateforme quand elle encaisse : réglée par le SupAdmin seul.
            $champs['commission_pourcent'] = round((float) $request->input('commission_pourcent', 0), 2);
        }

        return $champs;
    }

    public function toggle(Revendeur $revendeur)
    {
        $this->authorizeSupAdminOnly();

        $revendeur->update(['actif' => !$revendeur->actif]);

        return back()->with('success', $revendeur->actif ? 'Revendeur activé.' : 'Revendeur désactivé.');
    }

    /**
     * Ouvre (ou met à jour) une formule pour un revendeur, au prix de gros du
     * catalogue par défaut — le revendeur ajustera ensuite son propre prix de
     * revente depuis son espace.
     */
    public function storeOffre(Request $request, Revendeur $revendeur)
    {
        $this->authorizeSupAdminOnly();

        $data = $request->validate([
            'id_offre' => 'required|integer|exists:abonnement_offres,id',
            'montant_revente' => 'required|numeric|min:0',
        ]);

        RevendeurOffre::updateOrCreate(
            ['id_revendeur' => $revendeur->id, 'id_offre' => $data['id_offre']],
            ['montant_revente' => $data['montant_revente'], 'actif' => true]
        );

        return back()->with('success', 'Formule ouverte pour ce revendeur.');
    }

    public function toggleOffre(RevendeurOffre $revendeurOffre)
    {
        $this->authorizeSupAdminOnly();

        $revendeurOffre->update(['actif' => !$revendeurOffre->actif]);

        return back()->with('success', 'Disponibilité de la formule mise à jour.');
    }

    /*
    |--------------------------------------------------------------------
    | Côté revendeur : espace en libre-service
    |--------------------------------------------------------------------
    */

    public function dashboard()
    {
        $revendeur = $this->currentRevendeur();

        $ecoles = Ecole::withoutGlobalScopes()
            ->where('id_revendeur', $revendeur->id)
            ->orderBy('nomEcole')
            ->get();

        // Abonnements et paiements annulés par le SupAdmin : ils ne comptent plus, le revendeur ne les voit pas.
        $abonnementsByEcole = Abonnement::with('offre')
            ->whereIn('ecole_id', $ecoles->pluck('idEcole'))
            ->where('statut', '!=', 'annule')
            ->orderByRaw("CASE WHEN statut = 'actif' THEN 0 ELSE 1 END")
            ->orderByDesc('id')
            ->get()
            ->groupBy('ecole_id');

        $paiementsByEcole = AbonnementPaiement::with('offre')
            ->whereIn('ecole_id', $ecoles->pluck('idEcole'))
            ->where('statut', '!=', 'annule')
            ->orderByDesc('id')
            ->get()
            ->groupBy('ecole_id');

        $rows = $ecoles->map(function (Ecole $ecole) use ($abonnementsByEcole, $paiementsByEcole) {
            return [
                'ecole' => $ecole,
                'abonnement' => $abonnementsByEcole->get($ecole->idEcole, collect())->first(),
                'paiements' => $paiementsByEcole->get($ecole->idEcole, collect())->take(10),
            ];
        });

        // Paiements de ses écoles en attente. Le SupAdmin les valide ; le revendeur seulement
        // si le SupAdmin l'y a autorisé.
        $pendingValidations = AbonnementPaiement::with(['offre', 'ecole'])
            ->whereIn('ecole_id', $ecoles->pluck('idEcole'))
            ->where('statut', 'en_attente')
            ->orderByDesc('id')
            ->get();

        // Valider ou rejeter : seulement avec l'autorisation du SupAdmin (désactivée par défaut).
        $peutValider = (bool) ($revendeur->peut_valider_paiements ?? false);

        // Commissions que la plateforme lui doit (paiements qu'elle a encaissés) : à recevoir et reçues.
        $commissions = \App\Support\SchemaExiste::colonne('abonnement_paiements', 'commission_statut')
            ? AbonnementPaiement::with(['offre', 'ecole'])
                ->whereIn('ecole_id', $ecoles->pluck('idEcole'))
                ->whereNotNull('commission_statut')
                ->where('commission_statut', '!=', 'annule')
                ->orderByRaw("CASE WHEN commission_statut = 'a_verser' THEN 0 ELSE 1 END")
                ->orderByDesc('paye_at')
                ->limit(30)
                ->get()
            : collect();

        return view('revendeur.dashboard', compact('revendeur', 'rows', 'pendingValidations', 'peutValider', 'commissions'));
    }

    public function updateNumeros(Request $request)
    {
        $revendeur = $this->currentRevendeur();

        $data = $request->validate([
            'numero_orange_wave' => 'nullable|string|max:30',
            'numero_mobicash' => 'nullable|string|max:30',
        ]);

        $revendeur->update($data);

        return back()->with('success', 'Numéros de dépôt mis à jour.');
    }

    public function tarifs()
    {
        $revendeur = $this->currentRevendeur();

        $offres = RevendeurOffre::with('offre')
            ->where('id_revendeur', $revendeur->id)
            ->get();

        return view('revendeur.tarifs', compact('revendeur', 'offres'));
    }

    public function updateTarif(Request $request, RevendeurOffre $revendeurOffre)
    {
        $revendeur = $this->currentRevendeur();

        if ((int) $revendeurOffre->id_revendeur !== (int) $revendeur->id) {
            abort(403);
        }

        $data = $request->validate([
            'montant_revente' => 'required|numeric|min:0',
        ]);

        $revendeurOffre->update(['montant_revente' => $data['montant_revente']]);

        return back()->with('success', 'Tarif de revente mis à jour.');
    }

    protected function currentRevendeur(): Revendeur
    {
        $user = Auth::user();

        if ($user->droit !== 'revendeur' || !$user->id_revendeur) {
            abort(403);
        }

        return Revendeur::findOrFail($user->id_revendeur);
    }

    protected function authorizeSupAdminOnly(): void
    {
        if (Auth::user()->droit !== 'SupAdmin') {
            abort(403);
        }
    }
}
