<?php

namespace App\Http\Controllers\Api\V1;

use App\Support\SchemaExiste;
use App\Http\Controllers\FinanceController as WebFinanceController;
use App\Models\AnneeScolaire;
use App\Models\Caisse;
use App\Models\Classe;
use App\Models\Decaissement;
use App\Models\Ecole;
use App\Models\Encaissement;
use App\Models\Paiement;
use App\Models\Trimestre;
use App\Rules\PaysPhone;
use App\Services\Paiements\OperationUnique;
use App\Services\Paiements\PaiementGroupeService;
use App\Support\Telephone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FinanceController extends WebFinanceController
{
    public function paiements(Request $request)
    {
        $idEcole = session('idEcole');
        $this->ensurePermission('paiements_apercu');

        $paiements = Paiement::with(['eleve', 'classe', 'echeance'])
            ->where('idEcole', $idEcole)
            ->when($request->filled('id_classe'), fn ($q) => $q->where('id_classe', $request->id_classe))
            ->when($request->filled('id_annee'), fn ($q) => $q->where('id_annee', $request->id_annee))
            ->orderBy('date_paiement', 'desc')
            ->paginate(20);

        $ecole = Ecole::find($idEcole);

        $rows = null;
        if ($request->filled('id_classe') && $request->filled('id_annee')) {
            Classe::where('idEcole', $idEcole)->findOrFail($request->integer('id_classe'));
            $rows = $this->legacyPaymentRows(
                $request->integer('id_classe'),
                $request->integer('id_annee'),
                (string) $request->input('type_planification', '')
            )->map(fn ($row) => [
                'eleve' => [
                    'id_eleve' => $row->eleve->id_eleve,
                    'prenom_eleve' => $row->eleve->prenom_eleve,
                    'nom_eleve' => $row->eleve->nom_eleve,
                ],
                'id_planification' => $row->planification?->id_planification,
                'motif' => $row->planification?->motif,
                'montant_total' => $row->montant_total,
                'montant_deja_paye' => $row->montant_deja_paye,
                'reste_a_payer' => $row->reste_a_payer,
                'a_payer_maintenant' => $row->a_payer_maintenant,
                'pris_en_charge_etat' => $row->pris_en_charge_etat,
                'cas_social' => $row->cas_social,
                'tranche' => $row->tranche ? [
                    'soldees' => $row->tranche['soldees'],
                    'total' => $row->tranche['total'],
                    'en_retard' => $row->tranche['en_retard'],
                    'courante' => $row->tranche['courante'],
                ] : null,
                'parents' => $row->parents->map(fn ($parent) => [
                    'id_parent' => $parent->id_parent,
                    'nom_prenom_parent' => $parent->nom_prenom_parent,
                    'telephone_parent' => $parent->telephone_parent,
                ]),
            ]);
        }

        return response()->json([
            'paiements' => $paiements,
            'classes' => Classe::where('idEcole', $idEcole)->orderBy('nom_classe')->get(),
            'annees' => AnneeScolaire::orderByDesc('id_anneeScolaire')->get(),
            'trimestres' => Trimestre::withoutGlobalScopes()
                ->where(fn ($q) => $q->where('id_ecole', $idEcole)->orWhereNull('id_ecole'))
                ->orderBy('id_trimestre')
                ->get(),
            'caisse' => Caisse::where('id_ecole', $idEcole)->where('status', 1)->first(),
            'is_public_school' => $this->isPublicSchool($ecole),
            'next_reference' => $this->nextPaiementReference(),
            'rows' => $rows,
        ]);
    }

    public function storePaiementsGroupes(Request $request)
    {
        $this->ensurePermission('paiements_faire');

        $data = $request->validate([
            'id_classe' => 'required|exists:classe,id_classe',
            'id_annee' => 'required|exists:anneescolaire,id_anneeScolaire',
            'id_trimestre' => 'required|exists:trimestre,id_trimestre',
            'date_paiement' => 'required|date|before_or_equal:tomorrow',
            'type_planification' => 'nullable|string|max:40',
            'mode_reglement' => 'nullable|string|max:40',
            'cle_operation' => 'nullable|string|max:64',
            'rows' => 'required|array|min:1',
            'rows.*.id_eleve' => 'required|integer',
            'rows.*.id_planification' => 'required|integer',
            'rows.*.motif' => 'nullable|string|max:255',
            'rows.*.montant_recu' => 'required|numeric|min:1',
            'rows.*.parent_id' => 'nullable',
            'rows.*.autre_personne_nom' => 'nullable|string|max:100',
            'rows.*.autre_personne_telephone' => 'nullable|string|max:20',
            // Mois payés (« 2026-10 »…), facultatifs : imprimés sur le reçu.
            'rows.*.mois_payes' => 'nullable|array',
            'rows.*.mois_payes.*' => 'nullable|string|max:7',
        ], [
            'date_paiement.before_or_equal' => 'La date du paiement ne peut pas être dans le futur.',
        ]);

        $idEcole = (int) session('idEcole');
        Classe::where('idEcole', $idEcole)->findOrFail($data['id_classe']);
        $data['mode_reglement'] = $this->modeReglementValide($data['mode_reglement'] ?? null);

        ['resultat' => $resultat, 'deja_traite' => $deja] = app(OperationUnique::class)->executer(
            $idEcole,
            $data['cle_operation'] ?? null,
            fn () => app(PaiementGroupeService::class)->enregistrer($idEcole, $data, $data['rows'])
        );
        $createdIds = $resultat['created_payment_ids'] ?? [];

        return response()->json([
            'created' => count($createdIds),
            'created_payment_ids' => $createdIds,
            'errors' => $resultat['errors'] ?? [],
            'deja_traite' => $deja,
        ], $createdIds ? 201 : 422);
    }

    public function storePaiement(Request $request)
    {
        $this->ensurePermission('paiements_faire');
        $paiement = $this->encaisserEcheance($request);

        return response()->json($paiement->fresh(['eleve', 'classe']), 201);
    }

    public function updatePaiement(Request $request, $id)
    {
        $this->ensurePermission('paiements_faire');
        $paiement = $this->modifierPaiement($request, (int) $id);

        return response()->json($paiement->fresh(['eleve', 'classe']));
    }

    public function cancelPaiement(Request $request, $id)
    {
        $this->ensurePermission('paiements_annuler');
        $data = $request->validate(['motif_annulation' => 'required|string|min:5|max:255'], [
            'motif_annulation.required' => 'Écrivez pourquoi ce paiement est annulé.',
            'motif_annulation.min' => 'Expliquez en quelques mots pourquoi ce paiement est annulé.',
        ]);

        $paiement = Paiement::where('idEcole', session('idEcole'))->findOrFail($id);
        $this->paiementService->cancelPayment($paiement, $data['motif_annulation']);

        return response()->json(['success' => true]);
    }

    public function caisse()
    {
        $this->ensurePermission('caisses_apercu');
        $idEcole = session('idEcole');
        $caisse = Caisse::where('id_ecole', $idEcole)->first();
        $annees = AnneeScolaire::orderByDesc('id_anneeScolaire')->get();

        if (!$caisse) {
            return response()->json(['caisse' => null, 'mouvements' => [], 'annees' => $annees]);
        }

        $encaissements = Encaissement::where('id_caisse', $caisse->id_caisse)->get()->map(function ($item) {
            $item->type = 'RECETTE';
            $item->date = $item->date_encaissement;
            $item->montant = $item->montant_encaissement;
            $item->motif = $item->motif_encaissement;
            return $item;
        });

        $decaissements = Decaissement::with('utilisateur')->where('id_caisse', $caisse->id_caisse)->get()->map(function ($item) {
            $item->type = 'DEPENSE';
            $item->date = $item->date_decaissement;
            $item->montant = $item->montant_decaissement;
            $item->motif = $item->motif_decaissement;
            return $item;
        });

        return response()->json([
            'caisse' => $caisse,
            'mouvements' => $encaissements->concat($decaissements)->sortByDesc('date')->values(),
            'annees' => $annees,
        ]);
    }

    public function storeEncaissement(Request $request)
    {
        $this->ensurePermission('encaissement_creation');
        $data = $request->validate([
            'id_caisse' => 'required|exists:caisse,id_caisse',
            'id_annee_scolaire' => 'required|exists:anneescolaire,id_anneeScolaire',
            'type_operation' => 'required|string|max:255',
            'date_encaissement' => 'required|date',
            'motif_encaissement' => 'required|string|max:255',
            'montant_encaissement' => 'required|numeric|min:1',
        ]);

        $caisse = $this->getOwnedCaisse($data['id_caisse']);

        $encaissement = DB::transaction(function () use ($data, $caisse) {
            $encaissement = Encaissement::create([
                'type_operation' => $data['type_operation'],
                'date_encaissement' => $data['date_encaissement'],
                'motif_encaissement' => $data['motif_encaissement'],
                'montant_encaissement' => $data['montant_encaissement'],
                'id_annee_scolaire' => $data['id_annee_scolaire'],
                'id_caisse' => $caisse->id_caisse,
                'idUtilisateur' => Auth::id(),
            ]);

            $caisse->increment('montant_net', $data['montant_encaissement']);

            return $encaissement;
        });

        return response()->json($encaissement, 201);
    }

    public function storeDecaissement(Request $request)
    {
        $this->ensurePermission('decaissements_creation');
        $data = $request->validate([
            'id_caisse' => 'required|exists:caisse,id_caisse',
            'id_annee_scolaire' => 'required|exists:anneescolaire,id_anneeScolaire',
            'date_decaissement' => 'required|date',
            'motif_decaissement' => 'required|string|max:255',
            'montant_decaissement' => 'required|numeric|min:1',
        ]);

        $caisse = $this->getOwnedCaisse($data['id_caisse']);
        $shouldValidateNow = $this->canValidateDecaissement(Auth::user());

        if ($shouldValidateNow && (float) $caisse->montant_net < (float) $data['montant_decaissement']) {
            return response()->json(['message' => 'Solde insuffisant pour effectuer cette sortie.'], 422);
        }

        $decaissement = DB::transaction(function () use ($data, $caisse, $shouldValidateNow) {
            $decaissement = Decaissement::create(array_filter([
                'date_decaissement' => $data['date_decaissement'],
                'motif_decaissement' => $data['motif_decaissement'],
                'montant_decaissement' => $data['montant_decaissement'],
                'id_annee_scolaire' => $data['id_annee_scolaire'],
                'id_caisse' => $caisse->id_caisse,
                'idUtilisateur' => Auth::id(),
                'valide' => $shouldValidateNow ? 1 : 0,
                'validated_by' => $shouldValidateNow && SchemaExiste::colonne('decaissement', 'validated_by') ? Auth::id() : null,
                'validated_at' => $shouldValidateNow && SchemaExiste::colonne('decaissement', 'validated_at') ? now() : null,
            ], fn ($value) => $value !== null));

            if ($shouldValidateNow) {
                $caisse->decrement('montant_net', $data['montant_decaissement']);
            }

            return $decaissement;
        });

        if (!$shouldValidateNow) {
            $this->notifyDecaissementValidators($decaissement);
        }

        return response()->json($decaissement, 201);
    }

    public function validateDecaissement($id)
    {
        if (!$this->canValidateDecaissement(Auth::user())) {
            abort(403, 'Permission insuffisante.');
        }
        $idEcole = session('idEcole');

        DB::transaction(function () use ($id, $idEcole) {
            $decaissement = Decaissement::with('caisse')
                ->whereHas('caisse', fn ($query) => $query->where('id_ecole', $idEcole))
                ->lockForUpdate()
                ->findOrFail($id);

            if ((int) $decaissement->valide === 1) {
                return;
            }

            $caisse = Caisse::where('id_ecole', $idEcole)->whereKey($decaissement->id_caisse)->lockForUpdate()->firstOrFail();

            if ((float) $caisse->montant_net < (float) $decaissement->montant_decaissement) {
                throw ValidationException::withMessages([
                    'decaissement' => 'Solde insuffisant dans la caisse pour valider cette dépense.',
                ]);
            }

            $caisse->montant_net = (float) $caisse->montant_net - (float) $decaissement->montant_decaissement;
            $caisse->save();

            $updates = ['valide' => 1];
            if (SchemaExiste::colonne('decaissement', 'validated_by')) {
                $updates['validated_by'] = Auth::id();
            }
            if (SchemaExiste::colonne('decaissement', 'validated_at')) {
                $updates['validated_at'] = now();
            }
            $decaissement->update($updates);
        });

        return response()->json(['success' => true]);
    }

    // contexteEleve() is already JSON in the web controller and reused unmodified via inheritance.

    /**
     * Formules de paiement (frais scolaires) d'une classe pour une année :
     * même écran que Finances > Planifications sur le web.
     */
    public function planifications(Request $request)
    {
        $this->ensurePermission('finances_planifications_apercu');
        $idEcole = (int) session('idEcole');
        $user = $request->user();

        $annees = AnneeScolaire::orderByDesc('id_anneeScolaire')->get();
        $anneeCourante = $annees->first(fn ($a) => $a->date_debut && $a->date_fin
            && now()->between(\Illuminate\Support\Carbon::parse($a->date_debut), \Illuminate\Support\Carbon::parse($a->date_fin)->endOfDay()));

        $planifications = collect();
        if ($request->filled('id_classe') && $request->filled('id_annee')) {
            Classe::where('idEcole', $idEcole)->findOrFail($request->integer('id_classe'));
            $planifications = \App\Models\Planification::with('tranches')
                ->where('id_classe', $request->integer('id_classe'))
                ->where('id_annee', $request->integer('id_annee'))
                ->orderBy('motif')
                ->get();
        }
        $lies = $planifications->isEmpty() ? collect() : DB::table('ligne_inscription')
            ->whereIn('id_planification', $planifications->pluck('id_planification'))
            ->selectRaw('id_planification, COUNT(*) as total')->groupBy('id_planification')->pluck('total', 'id_planification');

        $peut = fn (string $permission) => $user->droit === 'SupAdmin' || $user->userHasAnyPermission([$permission, 'paiements_faire']);

        return response()->json([
            'classes' => Classe::where('idEcole', $idEcole)->orderBy('nom_classe')->get(['id_classe', 'nom_classe']),
            'annees' => $annees->map(fn ($a) => ['id' => $a->id_anneeScolaire, 'annee' => $a->annee, 'date_debut' => $a->date_debut, 'date_fin' => $a->date_fin]),
            'annee_courante' => $anneeCourante?->id_anneeScolaire,
            'est_publique' => $this->isPublicSchool(Ecole::find($idEcole)),
            'tranches_min' => \App\Models\PlanificationTranche::MIN_TRANCHES,
            'tranches_max' => \App\Models\PlanificationTranche::MAX_TRANCHES,
            'peut' => [
                'creer' => $peut('finances_planifications_creation'),
                'modifier' => $peut('finances_planifications_modification'),
                'supprimer' => $peut('finances_planifications_supprimer'),
            ],
            'planifications' => $planifications->map(fn ($p) => [
                'id' => $p->id_planification,
                'motif' => $p->motif,
                'date_debut' => $p->date_debut,
                'date_fin' => $p->date_fin,
                'montant' => (float) $p->montant_planification,
                'eleves_lies' => (int) ($lies[$p->id_planification] ?? 0),
                'tranches' => $p->tranches->map(fn ($t) => ['libelle' => $t->libelle, 'montant' => (float) $t->montant, 'date_limite' => \Illuminate\Support\Carbon::parse($t->date_limite)->toDateString()]),
            ])->values(),
        ]);
    }

    public function storePlanification(Request $request)
    {
        $this->ensureAnyPermission(['finances_planifications_creation', 'paiements_faire']);
        $data = $request->validate($this->reglesCreationPlanification());

        ['created' => $created, 'errors' => $errors] = $this->creerPlanifications($data, (int) session('idEcole'));

        return response()->json([
            'created' => $created,
            'errors' => $errors,
            'message' => $created > 0 ? "{$created} formule(s) de paiement enregistrée(s)." : 'Aucune formule enregistrée.',
        ], $created > 0 ? 201 : 422);
    }

    public function updatePlanification(Request $request, int $id)
    {
        $this->ensureAnyPermission(['finances_planifications_modification', 'paiements_faire']);
        $planification = \App\Models\Planification::with('tranches')->findOrFail($id);
        Classe::where('idEcole', session('idEcole'))->findOrFail($planification->id_classe);

        $this->modifierPlanification($planification, $request);

        return response()->json(['message' => 'Formule de paiement modifiée.']);
    }

    public function destroyPlanification(int $id)
    {
        $this->ensureAnyPermission(['finances_planifications_supprimer', 'paiements_faire']);
        $planification = \App\Models\Planification::findOrFail($id);
        Classe::where('idEcole', session('idEcole'))->findOrFail($planification->id_classe);

        if (DB::table('ligne_inscription')->where('id_planification', $planification->id_planification)->exists()) {
            return response()->json(['message' => 'Impossible de supprimer : des élèves sont liés à cette formule.'], 422);
        }

        DB::transaction(function () use ($planification) {
            \App\Models\PlanificationTranche::where('id_planification', $planification->id_planification)->delete();
            $planification->delete();
        });

        return response()->json(['message' => 'Formule de paiement supprimée.']);
    }
}
