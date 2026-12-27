<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\AbonnementController as WebAbonnementController;
use App\Models\Abonnement;
use App\Models\AbonnementOffre;
use App\Models\AbonnementPaiement;
use App\Models\Ecole;
use App\Services\Abonnements\AbonnementPaymentService;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * The payment-provider webhook is a server-to-server callback, not a
 * mobile concern, and stays only on the web routes. Online checkout
 * (payer) below hands the mobile client a URL to open in an in-app
 * browser instead of doing a server-side redirect.
 */
class AbonnementController extends WebAbonnementController
{
    public function payer(Request $request, AbonnementPaymentService $payments)
    {
        $user = $request->user();
        $schoolId = session('idEcole') ?: $user->idEcole;

        if (!$this->canManageAbonnements($user)) {
            abort(403);
        }

        $data = $request->validate([
            'offre_id' => 'required|integer|exists:abonnement_offres,id',
            'fournisseur' => 'required|string|in:' . implode(',', array_keys(AbonnementPaymentService::PROVIDERS)),
            'numero_payeur' => 'nullable|string|max:40',
        ]);

        $offre = AbonnementOffre::where('actif', true)->findOrFail($data['offre_id']);
        abort_if($offre->duree_jours <= 0, 422, "Cette offre n'est pas disponible à la souscription en ligne.");
        $ecole = $schoolId ? Ecole::withoutGlobalScopes()->find($schoolId) : null;
        abort_unless($this->offreMatchesEcole($offre, $ecole), 422, "Cette offre n'est pas disponible pour votre école.");
        $paiement = $payments->initiate($schoolId, $offre, $data['fournisseur'], $data['numero_payeur'] ?? null);

        return response()->json([
            'reference' => $paiement->reference,
            'checkout_url' => $paiement->checkout_url,
        ], 201);
    }

    public function index(AbonnementPaymentService $payments)
    {
        $request = request();
        $user = $request->user();
        $schoolId = session('idEcole') ?: $user->idEcole;

        if (!$this->canManageAbonnements($user)) {
            abort(403);
        }

        $ecole = $schoolId ? Ecole::withoutGlobalScopes()->find($schoolId) : null;
        $allOffres = AbonnementOffre::orderBy('montant')->get();
        // Meme filtre que le web : type d'ecole (public/prive) et, si l'ecole
        // a un revendeur, uniquement les formules qu'il lui a ouvertes.
        $offres = $allOffres->where('actif', true)->where('duree_jours', '>', 0)
            ->filter(fn (AbonnementOffre $offre) => $this->offreMatchesEcole($offre, $ecole))
            ->values();
        $offres->each(function (AbonnementOffre $offre) use ($payments, $schoolId) {
            $offre->montant_effectif = $schoolId ? $payments->montantAPayer((int) $schoolId, $offre) : (float) $offre->montant;
            // Somme due et son détail, pour comparer avec le montant lu sur le reçu.
            $offre->montant_du_detail = $schoolId ? $payments->montantDu((int) $schoolId, $offre)['detail'] : null;
        });
        $abonnement = Abonnement::with('offre')->where('ecole_id', $schoolId)->orderByDesc('id')->first();
        $paiements = AbonnementPaiement::with('offre')->where('ecole_id', $schoolId)->orderByDesc('id')->limit(12)->get();
        $canReview = $this->canReviewAbonnements($user);
        $adminPaiements = collect();

        if ($canReview) {
            $adminPaiements = AbonnementPaiement::with(['offre', 'ecole'])
                ->when($request->get('status'), fn ($query, $status) => $query->where('statut', $status))
                ->orderByRaw("CASE WHEN statut = 'en_attente' THEN 0 ELSE 1 END")
                ->orderByDesc('id')
                ->limit(80)
                ->get()
                ->each(function (AbonnementPaiement $p) {
                    $p->setAttribute('controle_montant', $p->controleMontant());
                    $p->setAttribute('detail_montant_du', $p->detail_montant_du);
                });
        }

        return response()->json([
            'offres' => $offres,
            'all_offres' => $allOffres,
            'abonnement' => $abonnement,
            'paiements' => $paiements,
            'can_configure' => $this->canConfigureAbonnements($user),
            'can_review' => $canReview,
            'admin_paiements' => $adminPaiements,
            'manual_modes' => $payments->manualModesFor($ecole),
            'manual_numbers' => $payments->manualPaymentNumbers($ecole),
            // Canaux de dépôt actifs : type « numero » ou « marchand », valeur, code QR (adresse complète) ou null.
            'manual_canaux' => array_values(array_map(fn ($canal) => [
                'canal' => $canal['canal'],
                'libelle' => $canal['libelle'],
                'mode' => $canal['mode'],
                'type' => $canal['type'],
                'valeur' => $canal['valeur'],
                'qr' => $canal['qr'] ? asset($canal['qr']) : null,
            ], $payments->canauxDepot($ecole))),
        ]);
    }

    public function manualSubmit(Request $request, AbonnementPaymentService $payments)
    {
        $user = $request->user();
        $schoolId = session('idEcole') ?: $user->idEcole;

        if (!$this->canManageAbonnements($user) || !$schoolId) {
            abort(403);
        }

        $data = $request->validate([
            'offre_id' => 'required|integer|exists:abonnement_offres,id',
            // Seuls les canaux actifs de l'école (réglés par le SupAdmin, ou numéros du revendeur).
            'mode_paiement' => ['required', 'string', \Illuminate\Validation\Rule::in(array_keys($payments->manualModesFor(Ecole::withoutGlobalScopes()->find($schoolId))))],
            'transaction_ref' => 'nullable|string|max:120',
            'owner_note' => 'nullable|string|max:1000',
            'receipt' => 'required|image|mimes:jpg,jpeg,png,webp|max:5120',
            'montant_lu' => 'nullable|numeric|min:0|max:100000000',
            'montant_conteste' => 'nullable|boolean',
        ]);
        $data['montant_conteste'] = $request->boolean('montant_conteste');

        $offre = AbonnementOffre::where('actif', true)->findOrFail($data['offre_id']);
        abort_if($offre->duree_jours <= 0, 422, "Cette offre n'est pas disponible à la souscription en ligne.");
        $ecole = Ecole::withoutGlobalScopes()->find($schoolId);
        abort_unless($this->offreMatchesEcole($offre, $ecole), 422, "Cette offre n'est pas disponible pour votre école.");
        // Avant d'enregistrer la photo : un reçu qui montre moins que la somme due est refusé (sauf contestation).
        $refus = $payments->refusMontantInsuffisant($payments->montantDu((int) $schoolId, $offre), $data['montant_lu'] ?? null, $data['montant_conteste']);
        if ($refus) {
            return response()->json(['message' => $refus, 'montant_insuffisant' => true], 422);
        }
        $data['preuve_url'] = $this->storeReceipt($request);

        try {
            $paiement = $payments->initiateManual($schoolId, $offre, $data);
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json($paiement, 201);
    }

    public function paiement($reference)
    {
        $user = request()->user();
        $schoolId = session('idEcole') ?: $user->idEcole;

        if (!$this->canManageAbonnements($user)) {
            abort(403);
        }

        $paiement = AbonnementPaiement::with(['offre', 'abonnement'])
            ->where('ecole_id', $schoolId)
            ->where('reference', $reference)
            ->firstOrFail();

        return response()->json($paiement);
    }

    public function approvePaiement(Request $request, AbonnementPaiement $paiement, AbonnementPaymentService $payments)
    {
        if (!$this->canReviewAbonnements($request->user())) {
            abort(403);
        }
        $this->authorizePaiementReview($request->user(), $paiement);

        $data = $request->validate(['review_note' => 'nullable|string|max:1000']);

        try {
            $payments->approveManualPayment($paiement, $request->user()->idUtilisateur, $data['review_note'] ?? null);
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['success' => true]);
    }

    public function rejectPaiement(Request $request, AbonnementPaiement $paiement, AbonnementPaymentService $payments)
    {
        if (!$this->canReviewAbonnements($request->user())) {
            abort(403);
        }
        $this->authorizePaiementReview($request->user(), $paiement);

        $data = $request->validate(['review_note' => 'nullable|string|max:1000']);

        try {
            $payments->rejectManualPayment($paiement, $request->user()->idUtilisateur, $data['review_note'] ?? null);
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['success' => true]);
    }

    public function storeOffre(Request $request)
    {
        if (!$this->canConfigureAbonnements($request->user())) {
            abort(403);
        }

        $offre = AbonnementOffre::create($this->validatedOffre($request));

        return response()->json($offre, 201);
    }

    public function updateOffre(Request $request, AbonnementOffre $offre)
    {
        if (!$this->canConfigureAbonnements($request->user())) {
            abort(403);
        }

        $offre->update($this->validatedOffre($request, $offre->id));

        return response()->json($offre->fresh());
    }

    public function toggleOffre(AbonnementOffre $offre)
    {
        if (!$this->canConfigureAbonnements(request()->user())) {
            abort(403);
        }

        $offre->update(['actif' => !$offre->actif]);

        return response()->json($offre->fresh());
    }
}
