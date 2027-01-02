<?php

namespace App\Http\Controllers;

use App\Support\SchemaExiste;
use App\Models\Caisse;
use App\Models\Banque;
use App\Models\AppNotification;
use App\Models\Classe;
use App\Models\Paiement;
use App\Models\Encaissement;
use App\Models\Decaissement;
use App\Models\Ecole;
use App\Models\Eleve;
use App\Models\FraisScolaire;
use App\Models\LignePaiementEleve;
use App\Models\ParentModel;
use App\Models\Planification;
use App\Models\PlanificationTranche;
use App\Models\ReductionPaiementConfig;
use App\Models\Retrait;
use App\Models\Trimestre;
use App\Models\AnneeScolaire;
use App\Models\User;
use App\Models\Versement;
use App\Services\Paiements\EcheanceService;
use App\Services\Paiements\JournalPaiement;
use App\Services\Paiements\OperationUnique;
use App\Services\Paiements\PaiementGroupeService;
use App\Support\ModeReglement;
use App\Services\Paiements\PaiementEleveReportService;
use App\Services\Paiements\PaiementEleveService;
use App\Services\Paiements\PlanificationTrancheService;
use App\Services\Paiements\ReferencePaiementService;
use App\Rules\PaysPhone;
use App\Support\Telephone;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FinanceController extends Controller
{
    public function __construct(
        protected readonly PaiementEleveService $paiementService,
        protected readonly PaiementEleveReportService $reportService,
        protected readonly ReferencePaiementService $referenceService,
    ) {
    }

    public function index()
    {
        $this->ensureAnyPermission(['finances_planifications_apercu', 'paiements_apercu', 'paiements_faire', 'subventions_etat_apercu',
            'historique_paiement_apercu', 'caisses_apercu', 'decaissements_apercu', 'banques_apercu', 'versements_apercu', 'retraits_apercu']);
        $idEcole = session('idEcole');
        
        $caisse = Caisse::where('id_ecole', $idEcole)->where('status', 1)->first();
        
        $recentPaiements = Paiement::with(['eleve', 'classe'])
            ->where('idEcole', $idEcole)
            ->orderBy('date_paiement', 'desc')
            ->limit(10)
            ->get();

        $totalRecettes = Paiement::where('idEcole', $idEcole)
            ->where('statut', 'valide')
            ->sum(DB::raw('COALESCE(montant_paye, montant)'));
        $totalDepenses = Decaissement::whereHas('caisse', function($q) use ($idEcole) {
                $q->where('id_ecole', $idEcole);
            })->where('valide', 1)->sum('montant_decaissement');

        return view('finances.index', compact('caisse', 'recentPaiements', 'totalRecettes', 'totalDepenses'));
    }

    public function listePaiements(Request $request)
    {
        $idEcole = session('idEcole');
        $this->ensurePermission('paiements_apercu');

        $storedFilters = session('finances_paiements_filters', []);
        $requestFilters = $request->only(['id_classe', 'id_annee', 'id_trimestre', 'date_paiement', 'type_planification']);

        if ($request->isMethod('post')) {
            $filters = $requestFilters;
            session(['finances_paiements_filters' => $filters]);
        } else {
            $filters = $storedFilters;
        }

        $paiements = Paiement::with(['eleve', 'classe', 'echeance'])
            ->where('idEcole', $idEcole)
            ->orderBy('date_paiement', 'desc')
            ->paginate(20);

        $classes = \App\Support\ClassesAnnee::pourListe(Classe::where('idEcole', $idEcole)->orderBy('nom_classe')->get(), $filters['id_classe'] ?? null, $filters['id_annee'] ?? null);
        $annees = AnneeScolaire::orderByDesc('id_anneeScolaire')->get();
        $trimestres = Trimestre::withoutGlobalScopes()
            ->where(function ($query) use ($idEcole) {
                $query->where('id_ecole', $idEcole)->orWhereNull('id_ecole');
            })
            ->orderBy('id_trimestre')
            ->get();
        $caisse = Caisse::where('id_ecole', $idEcole)->where('status', 1)->first();
        $ecole = Ecole::find($idEcole);
        $isPublicSchool = $this->isPublicSchool($ecole);
        $cooperativeConfigured = false;
        $paymentRows = collect();

        if (!empty($filters['id_classe']) && !empty($filters['id_annee'])) {
            Classe::where('idEcole', $idEcole)->findOrFail($filters['id_classe']);
            $cooperativeConfigured = !$isPublicSchool || Planification::where('id_classe', $filters['id_classe'])
                ->where('id_annee', $filters['id_annee'])
                ->whereRaw('LOWER(motif) = ?', ['cooperative'])
                ->exists();
            $paymentRows = $this->legacyPaymentRows(
                (int) $filters['id_classe'],
                (int) $filters['id_annee'],
                (string) ($filters['type_planification'] ?? ''),
                $isPublicSchool
            );
        }
        $newRef = $this->nextPaiementReference();
        // Mois de l'année scolaire, pour que le caissier choisisse le ou les mois payés.
        $elevesSansFormule = $this->elevesSansFormule;
        $moisOptions = !empty($filters['id_annee']) ? \App\Support\MoisPayes::options(AnneeScolaire::find($filters['id_annee'])) : [];

        return view('finances.paiements', compact(
            'moisOptions',
            'elevesSansFormule',
            'paiements',
            'classes',
            'annees',
            'trimestres',
            'caisse',
            'ecole',
            'isPublicSchool',
            'filters',
            'paymentRows',
            'cooperativeConfigured',
            'newRef'
        ));
    }

    public function filterPaiements(Request $request)
    {
        $this->ensurePermission('paiements_apercu');

        $filters = $request->only(['id_classe', 'id_annee', 'id_trimestre', 'date_paiement', 'type_planification']);
        session(['finances_paiements_filters' => $filters]);

        return redirect()->route('finances.paiements');
    }

    public function storePaiement(Request $request)
    {
        $this->ensurePermission('paiements_faire');

        try {
            $paiement = $this->encaisserEcheance($request);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            report($exception);
            return redirect()->route('finances.paiements')
                ->withInput()
                ->with('error', 'Impossible d’enregistrer le paiement. Veuillez réessayer.');
        }

        return redirect()
            ->route('finances.paiements')
            ->with('success', "Règlement enregistré. Reçu N° {$paiement->numero_recu} prêt à imprimer.")
            ->with('created_payment_ids', [$paiement->id_paiement]);
    }

    /** Paiement d'une échéance (web et application) : validé, jamais enregistré deux fois pour le même envoi. */
    protected function encaisserEcheance(Request $request): Paiement
    {
        $idEcole = (int) session('idEcole');
        if ($request->filled('telephone')) {
            $request->merge(['telephone' => Telephone::normalize($request->input('telephone'), $idEcole)]);
        }

        $data = $request->validate([
            'echeance_id' => 'required|exists:echeances_paiement,id',
            'date_paiement' => 'required|date|before_or_equal:tomorrow',
            'motif' => 'nullable|string|max:50',
            'montant_paye' => 'required|numeric|min:1',
            'mode_reglement' => 'required|string|max:40',
            'parent_id' => 'nullable|exists:parents,id_parent',
            'nom_payeur' => 'nullable|string|max:100',
            'telephone' => ['nullable', 'string', 'max:20', new PaysPhone($idEcole)],
            'cle_operation' => 'nullable|string|max:64',
        ], [
            'date_paiement.before_or_equal' => 'La date du paiement ne peut pas être dans le futur.',
        ]);
        $data['mode_reglement'] = $this->modeReglementValide($data['mode_reglement']);

        $resultat = app(OperationUnique::class)->executer(
            $idEcole,
            $data['cle_operation'] ?? null,
            fn () => ['id_paiement' => (int) $this->paiementService->encaisser($data)->id_paiement]
        )['resultat'];

        return Paiement::with(['eleve', 'classe', 'echeance', 'encaissement'])
            ->where('idEcole', $idEcole)
            ->findOrFail($resultat['id_paiement'] ?? 0);
    }

    public function listeLegacyPlanifications(Request $request)
    {
        $idEcole = (int) session('idEcole');
        $this->ensurePermission('finances_planifications_apercu');

        $classes = \App\Support\ClassesAnnee::pourListe(Classe::where('idEcole', $idEcole)->orderBy('nom_classe')->get(), $request->input('id_classe'), $request->input('id_annee'));
        $annees = AnneeScolaire::orderByDesc('id_anneeScolaire')->get();
        $ecole = Ecole::find($idEcole);
        $isPublicSchool = $this->isPublicSchool($ecole);
        $filters = $request->only(['id_classe', 'id_annee']);
        $planifications = collect();

        if (!empty($filters['id_classe']) && !empty($filters['id_annee'])) {
            Classe::where('idEcole', $idEcole)->findOrFail($filters['id_classe']);
            $planifications = Planification::with('tranches')
                ->where('id_classe', $filters['id_classe'])
                ->where('id_annee', $filters['id_annee'])
                ->orderBy('motif')
                ->get();
        }

        $linkedCounts = $planifications->isEmpty()
            ? collect()
            : DB::table('ligne_inscription')
                ->whereIn('id_planification', $planifications->pluck('id_planification'))
                ->selectRaw('id_planification, COUNT(*) as total')
                ->groupBy('id_planification')
                ->pluck('total', 'id_planification');

        return view('finances.planifications.index', compact('classes', 'annees', 'filters', 'planifications', 'isPublicSchool', 'linkedCounts'));
    }

    public function createLegacyPlanification()
    {
        $idEcole = (int) session('idEcole');
        $this->ensureAnyPermission(['finances_planifications_creation', 'paiements_faire']);

        $classes = \App\Support\ClassesAnnee::pourListe(Classe::where('idEcole', $idEcole)->orderBy('nom_classe')->get(), request('id_classe'), request('id_annee'));
        $ecole = Ecole::find($idEcole);
        $isPublicSchool = $this->isPublicSchool($ecole);
        $annees = AnneeScolaire::query()
            ->orderByDesc('date_debut')
            ->orderByDesc('id_anneeScolaire')
            ->get();

        return view('finances.planifications.create', compact('classes', 'annees', 'isPublicSchool'));
    }

    public function storeLegacyPlanification(Request $request)
    {
        $this->ensureAnyPermission(['finances_planifications_creation', 'paiements_faire']);

        $data = $request->validate($this->reglesCreationPlanification());

        $idEcole = (int) session('idEcole');
        $isPublicSchool = $this->isPublicSchool(Ecole::find($idEcole));

        try {
            ['created' => $created, 'errors' => $errors] = $this->creerPlanifications($data, $idEcole);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (\Throwable) {
            return redirect()->route('finances.planifications.create')
                ->withInput()
                ->with('error', $isPublicSchool ? 'Impossible d’enregistrer la coopérative.' : 'Impossible d’enregistrer la planification du paiement.');
        }

        $message = $created > 0
            ? ($isPublicSchool ? "{$created} coopérative(s) insérée(s) avec succès." : "{$created} planification(s) insérée(s) avec succès.")
            : ($isPublicSchool ? 'Aucune coopérative insérée.' : 'Aucune planification insérée.');
        return redirect()->route('finances.planifications.create')
            ->with($created > 0 ? 'success' : 'error', $message)
            ->with('planification_errors', $errors);
    }

    /** Règles de validation de la création des formules (web et mobile). */
    protected function reglesCreationPlanification(): array
    {
        return [
            'id_classes' => 'required|array|min:1',
            'id_classes.*' => 'required|integer|exists:classe,id_classe',
            'id_annee' => 'required|exists:anneescolaire,id_anneeScolaire',
            'motif' => 'required|array|min:1',
            'motif.*' => 'required|string|max:255',
            'date_debut' => 'required|array|min:1',
            'date_debut.*' => 'required|date',
            'date_fin' => 'required|array|min:1',
            'date_fin.*' => 'required|date',
            'montant' => 'required|array|min:1',
            'montant.*' => 'required|numeric|min:1',
            'row_key' => 'nullable|array',
            'row_key.*' => 'nullable|string|max:20',
            'tranches' => 'nullable|array',
            'tranches.*.montant' => 'nullable|array|max:' . PlanificationTranche::MAX_TRANCHES,
            'tranches.*.montant.*' => 'required|numeric|min:1',
            'tranches.*.date_limite' => 'nullable|array|max:' . PlanificationTranche::MAX_TRANCHES,
            'tranches.*.date_limite.*' => 'required|date',
        ];
    }

    /**
     * Création des formules de paiement (web et mobile) : mêmes règles partout.
     *
     * @return array{created: int, errors: string[]}
     */
    protected function creerPlanifications(array $data, int $idEcole): array
    {
        $isPublicSchool = $this->isPublicSchool(Ecole::find($idEcole));
        $classeIds = collect($data['id_classes'])->map(fn ($id) => (int) $id)->unique()->values();
        $allowedClasseIds = Classe::where('idEcole', $idEcole)
            ->whereIn('id_classe', $classeIds)
            ->pluck('id_classe')
            ->map(fn ($id) => (int) $id);

        if ($allowedClasseIds->count() !== $classeIds->count()) {
            throw ValidationException::withMessages([
                'id_classes' => 'Une ou plusieurs classes sélectionnées n’appartiennent pas à votre école.',
            ]);
        }

        $errors = [];
        $created = 0;

        // Les lignes "par tranche" sont analysees une seule fois (et non une
        // fois par classe) pour ne pas dupliquer les messages d'erreur.
        $tranchesByRow = [];
        $invalidRows = [];
        if (!$isPublicSchool) {
            foreach ($data['motif'] as $index => $rawMotif) {
                if (strtolower(trim((string) $rawMotif)) !== 'par_tranche') {
                    continue;
                }

                $parsed = $this->parseTrancheRow($data, (int) $index);
                if (isset($parsed['error'])) {
                    $errors[] = $parsed['error'];
                    $invalidRows[$index] = true;
                    continue;
                }
                $tranchesByRow[$index] = $parsed;
            }
        }

        DB::transaction(function () use ($data, $allowedClasseIds, $isPublicSchool, $tranchesByRow, $invalidRows, &$errors, &$created) {
            $classNames = Classe::whereIn('id_classe', $allowedClasseIds)
                ->pluck('nom_classe', 'id_classe');

            foreach ($allowedClasseIds as $classeId) {
                $existing = Planification::where('id_classe', $classeId)
                    ->where('id_annee', $data['id_annee'])
                    ->pluck('motif')
                    ->map(fn ($motif) => strtolower(trim((string) $motif)))
                    ->all();
                $requiredTypes = $isPublicSchool ? ['cooperative'] : ['annuelle', 'mensuelle', 'trimestrielle'];

                if (empty(array_diff($requiredTypes, $existing)) && empty($tranchesByRow)) {
                    $errors[] = $isPublicSchool
                        ? "La coopérative existe déjà pour la classe {$classNames[$classeId]}."
                        : "La classe {$classNames[$classeId]} est déjà planifiée avec les trois types.";
                    continue;
                }

                foreach ($data['motif'] as $index => $motif) {
                    if (isset($invalidRows[$index])) {
                        continue;
                    }

                    $tranche = $tranchesByRow[$index] ?? null;
                    $motif = $isPublicSchool ? 'cooperative' : strtolower(trim((string) $motif));
                    $dateDebut = $data['date_debut'][$index] ?? null;
                    $dateFin = $data['date_fin'][$index] ?? null;
                    $montant = $data['montant'][$index] ?? null;

                    if ($tranche) {
                        // Le total et la date de fin de la formule sont
                        // toujours deduits des tranches (source de verite),
                        // ce qui garde intact tout le code qui lit
                        // montant_planification / date_fin.
                        $motif = count($tranche['lignes']) . ' tranches';
                        $dateFin = $tranche['date_fin'];
                        $montant = $tranche['total'];
                    }

                    if (strtotime((string) $dateFin) <= strtotime((string) $dateDebut)) {
                        $errors[] = 'La date de fin doit être strictement postérieure à la date de début à la ligne ' . ($index + 1) . '.';
                        continue;
                    }
                    if (in_array($motif, $existing, true)) {
                        $label = $isPublicSchool ? 'La coopérative' : "Le type de planification '{$motif}'";
                        $errors[] = "{$label} existe déjà pour {$classNames[$classeId]} à la ligne " . ($index + 1) . '.';
                        continue;
                    }

                    $planification = Planification::create([
                        'motif' => $motif,
                        'id_classe' => $classeId,
                        'id_annee' => $data['id_annee'],
                        'date_debut' => $dateDebut,
                        'date_fin' => $dateFin,
                        'montant_planification' => $montant,
                    ]);

                    if ($tranche) {
                        foreach ($tranche['lignes'] as $position => $ligne) {
                            PlanificationTranche::create([
                                'id_planification' => $planification->id_planification,
                                'numero' => $position + 1,
                                'libelle' => PlanificationTranche::libelleFor($position + 1),
                                'montant' => $ligne['montant'],
                                'date_limite' => $ligne['date_limite'],
                            ]);
                        }
                    }

                    $existing[] = $motif;
                    $created++;
                }
            }
        });

        return ['created' => $created, 'errors' => $errors];
    }

    /**
     * Extrait et verifie les tranches d'une ligne "par tranche" du formulaire.
     * Retourne ['lignes' => [...], 'total' => float, 'date_fin' => 'Y-m-d']
     * ou ['error' => message].
     */
    protected function parseTrancheRow(array $data, int $index): array
    {
        $line = $index + 1;
        $key = $data['row_key'][$index] ?? null;
        $input = $key !== null ? ($data['tranches'][$key] ?? null) : null;
        $montants = array_values($input['montant'] ?? []);
        $dates = array_values($input['date_limite'] ?? []);
        $count = count($montants);

        if ($count < PlanificationTranche::MIN_TRANCHES
            || $count > PlanificationTranche::MAX_TRANCHES
            || $count !== count($dates)) {
            return ['error' => 'Une formule par tranche doit avoir entre ' . PlanificationTranche::MIN_TRANCHES
                . ' et ' . PlanificationTranche::MAX_TRANCHES . " tranches complètes (montant et date limite) à la ligne {$line}."];
        }

        $lignes = [];
        $previousDate = null;
        foreach ($montants as $position => $montant) {
            $date = (string) $dates[$position];
            if ($previousDate !== null && strtotime($date) <= strtotime($previousDate)) {
                return ['error' => "Les dates limites des tranches doivent être strictement croissantes à la ligne {$line}."];
            }

            $lignes[] = ['montant' => round((float) $montant, 2), 'date_limite' => $date];
            $previousDate = $date;
        }

        return [
            'lignes' => $lignes,
            'total' => round(array_sum(array_column($lignes, 'montant')), 2),
            'date_fin' => $previousDate,
        ];
    }

    public function updateLegacyPlanification(Request $request, $id)
    {
        $this->ensureAnyPermission(['finances_planifications_modification', 'paiements_faire']);
        $idEcole = (int) session('idEcole');

        $planification = Planification::with('tranches')->findOrFail($id);
        Classe::where('idEcole', $idEcole)->findOrFail($planification->id_classe);

        $listRoute = fn (string $type, string $message) => redirect()
            ->route('finances.planifications', ['id_classe' => $planification->id_classe, 'id_annee' => $planification->id_annee])
            ->with($type, $message);

        try {
            $this->modifierPlanification($planification, $request);
        } catch (ValidationException $exception) {
            return $listRoute('error', collect($exception->errors())->flatten()->first());
        } catch (\Throwable) {
            return $listRoute('error', 'Impossible de modifier cette formule de paiement.');
        }

        return $listRoute('success', $this->isPublicSchool(Ecole::find($idEcole)) ? 'Coopérative modifiée.' : 'Formule de paiement modifiée.');
    }

    /**
     * Modification d'une formule (web et mobile) : dates, montant ou tranches,
     * jamais sous ce qu'un élève a déjà versé. Lève une ValidationException.
     */
    protected function modifierPlanification(Planification $planification, Request $request): void
    {
        $isTranche = $planification->tranches->isNotEmpty();
        $count = $planification->tranches->count();

        $rules = ['date_debut' => 'required|date'];
        if ($isTranche) {
            $rules += [
                'tranche_montant' => 'required|array|size:' . $count,
                'tranche_montant.*' => 'required|numeric|min:1',
                'tranche_date' => 'required|array|size:' . $count,
                'tranche_date.*' => 'required|date',
            ];
        } else {
            $rules += [
                'date_fin' => 'required|date|after:date_debut',
                'montant_planification' => 'required|numeric|min:1',
            ];
        }

        $this->appliquerModificationPlanification($planification, $request->validate($rules));
    }

    /** Cœur de la modification (une formule seule ou en groupe), données déjà validées. */
    protected function appliquerModificationPlanification(Planification $planification, array $data): void
    {
        $isTranche = $planification->tranches->isNotEmpty();
        if (!$isTranche && strtotime((string) $data['date_fin']) <= strtotime((string) $data['date_debut'])) {
            throw ValidationException::withMessages(['date_fin' => 'La date de fin doit être postérieure à la date de début.']);
        }

        $tranches = [];
        if ($isTranche) {
            $previousDate = null;
            foreach (array_values($data['tranche_montant']) as $position => $montant) {
                $date = (string) array_values($data['tranche_date'])[$position];
                if ($previousDate !== null && strtotime($date) <= strtotime($previousDate)) {
                    throw ValidationException::withMessages(['tranche_date' => 'Les dates limites des tranches doivent être strictement croissantes.']);
                }
                $tranches[] = ['montant' => round((float) $montant, 2), 'date_limite' => $date];
                $previousDate = $date;
            }
            if (strtotime($previousDate) <= strtotime($data['date_debut'])) {
                throw ValidationException::withMessages(['date_debut' => 'La date de début doit être antérieure à la dernière tranche.']);
            }

            $data['date_fin'] = $previousDate;
            $data['montant_planification'] = round(array_sum(array_column($tranches, 'montant')), 2);
        }

        // Ne jamais descendre sous ce qu'un eleve a deja verse sur cette formule.
        $maxPaid = Paiement::where('id_planification', $planification->id_planification)
            ->where(function ($q) {
                $q->whereNull('statut')->orWhere('statut', 'valide');
            })
            ->groupBy('id_eleve')
            ->selectRaw('SUM(COALESCE(montant_paye, montant, 0)) as total')
            ->get()
            ->max('total') ?? 0;
        if ((float) $data['montant_planification'] + 0.001 < (float) $maxPaid) {
            throw ValidationException::withMessages([
                'montant_planification' => 'Le total ne peut pas être inférieur aux versements déjà enregistrés sur cette formule ('
                    . number_format((float) $maxPaid, 0, ',', ' ') . ' F).',
            ]);
        }

        DB::transaction(function () use ($planification, $data, $tranches, $isTranche) {
            $planification->update([
                'date_debut' => $data['date_debut'],
                'date_fin' => $data['date_fin'],
                'montant_planification' => $data['montant_planification'],
            ]);

            if ($isTranche) {
                foreach ($planification->tranches as $position => $tranche) {
                    $tranche->update($tranches[$position]);
                }
            }
        });
    }

    /** Modification en groupe : les mêmes formules changées d'un coup dans plusieurs classes (comme la création). */
    public function editGroupePlanifications(Request $request)
    {
        $this->ensureAnyPermission(['finances_planifications_modification', 'paiements_faire']);
        $idEcole = (int) session('idEcole');

        $classes = Classe::where('idEcole', $idEcole)->orderBy('nom_classe')->get();
        $isPublicSchool = $this->isPublicSchool(Ecole::find($idEcole));
        $annees = AnneeScolaire::query()->orderByDesc('date_debut')->orderByDesc('id_anneeScolaire')->get();

        // Formules existantes, pour pré-remplir les lignes avec les valeurs actuelles.
        $existantes = [];
        Planification::with('tranches')->whereIn('id_classe', $classes->pluck('id_classe'))->get()
            ->each(function (Planification $p) use (&$existantes) {
                $existantes[$p->id_annee][$p->id_classe][strtolower(trim((string) $p->motif))] = [
                    'date_debut' => substr((string) $p->date_debut, 0, 10),
                    'date_fin' => substr((string) $p->date_fin, 0, 10),
                    'montant' => (float) $p->montant_planification,
                    'tranches' => $p->tranches->map(fn ($t) => ['montant' => (float) $t->montant, 'date_limite' => $t->date_limite->format('Y-m-d')])->values()->all(),
                ];
            });

        $mode = 'modification';
        $classes = \App\Support\ClassesAnnee::pourListe($classes, $request->input('id_classes'), $request->input('id_annee'));

        return view('finances.planifications.create', compact('classes', 'annees', 'isPublicSchool', 'existantes', 'mode'));
    }

    public function updateGroupePlanifications(Request $request)
    {
        $this->ensureAnyPermission(['finances_planifications_modification', 'paiements_faire']);
        $idEcole = (int) session('idEcole');
        $isPublicSchool = $this->isPublicSchool(Ecole::find($idEcole));
        $data = $request->validate($this->reglesCreationPlanification());

        $classes = Classe::where('idEcole', $idEcole)->whereIn('id_classe', $data['id_classes'])->pluck('nom_classe', 'id_classe');
        if ($classes->count() !== collect($data['id_classes'])->unique()->count()) {
            throw ValidationException::withMessages(['id_classes' => 'Une ou plusieurs classes sélectionnées n’appartiennent pas à votre école.']);
        }

        $errors = [];
        $modifiees = 0;
        foreach ($data['motif'] as $index => $rawMotif) {
            $ligne = $index + 1;
            $motif = $isPublicSchool ? 'cooperative' : strtolower(trim((string) $rawMotif));
            $valeurs = ['date_debut' => $data['date_debut'][$index] ?? null];

            if (!$isPublicSchool && $motif === 'par_tranche') {
                $parsed = $this->parseTrancheRow($data, (int) $index);
                if (isset($parsed['error'])) {
                    $errors[] = $parsed['error'];
                    continue;
                }
                $motif = count($parsed['lignes']).' tranches';
                $valeurs['tranche_montant'] = array_column($parsed['lignes'], 'montant');
                $valeurs['tranche_date'] = array_column($parsed['lignes'], 'date_limite');
            } else {
                $valeurs['date_fin'] = $data['date_fin'][$index] ?? null;
                $valeurs['montant_planification'] = $data['montant'][$index] ?? null;
            }

            foreach ($classes as $idClasse => $nomClasse) {
                $planification = Planification::with('tranches')->where('id_classe', $idClasse)->where('id_annee', $data['id_annee'])
                    ->get()->first(fn ($p) => strtolower(trim((string) $p->motif)) === $motif);
                if (!$planification) {
                    $errors[] = "{$nomClasse} : pas de formule « {$motif} » cette année (ligne {$ligne}), rien n’a été changé. Créez-la avec « Ajouter ».";
                    continue;
                }
                try {
                    $this->appliquerModificationPlanification($planification, $valeurs);
                    $modifiees++;
                } catch (ValidationException $e) {
                    $errors[] = "{$nomClasse} ({$motif}) : ".collect($e->errors())->flatten()->first();
                }
            }
        }

        $message = $modifiees > 0
            ? ($isPublicSchool ? "{$modifiees} coopérative(s) modifiée(s)." : "{$modifiees} formule(s) de paiement modifiée(s).")
            : 'Aucune formule modifiée.';

        return redirect()->route('finances.planifications.groupe.edit')
            ->withInput($request->only('id_annee', 'id_classes'))
            ->with($modifiees > 0 ? 'success' : 'error', $message)
            ->with('planification_errors', $errors);
    }

    /**
     * Changer la formule d'élèves déjà inscrits (classe et année) : leur inscription pointe vers la nouvelle formule.
     * Un élève qui a déjà payé sur son ancienne formule n'est pas changé (ses versements y restent attachés).
     */
    public function formuleEleves(Request $request)
    {
        $this->ensureAnyPermission(['finances_planifications_modification', 'paiements_faire']);
        $idEcole = (int) session('idEcole');
        $classes = Classe::where('idEcole', $idEcole)->orderBy('nom_classe')->get();
        $annees = AnneeScolaire::orderByDesc('date_debut')->orderByDesc('id_anneeScolaire')->get();
        $idClasse = (int) $request->query('id_classe');
        $idAnnee = (int) ($request->query('id_annee') ?: \App\Support\AnneeAffichee::id($idEcole));
        $classes = \App\Support\ClassesAnnee::pourListe($classes, $idClasse, $idAnnee);
        $isPublicSchool = $this->isPublicSchool(Ecole::find($idEcole));

        $formules = collect();
        $eleves = collect();
        if ($idClasse && $idAnnee) {
            Classe::where('idEcole', $idEcole)->findOrFail($idClasse);
            $formules = Planification::where('id_classe', $idClasse)->where('id_annee', $idAnnee)->orderBy('motif')->get()->keyBy('id_planification');
            $eleves = $this->elevesEtFormules($idEcole, $idClasse, $idAnnee);
        }

        return view('finances.planifications.eleves', compact('classes', 'annees', 'idClasse', 'idAnnee', 'formules', 'eleves', 'isPublicSchool'));
    }

    public function changerFormuleEleves(Request $request)
    {
        $this->ensureAnyPermission(['finances_planifications_modification', 'paiements_faire']);
        $idEcole = (int) session('idEcole');
        $data = $request->validate([
            'id_classe' => 'required|integer',
            'id_annee' => 'required|integer|exists:anneescolaire,id_anneeScolaire',
            'id_planification' => 'required|integer',
            'eleves' => 'required|array|min:1',
            'eleves.*' => 'integer',
        ], ['eleves.required' => 'Cochez au moins un élève.', 'id_planification.required' => 'Choisissez la nouvelle formule.']);

        Classe::where('idEcole', $idEcole)->findOrFail($data['id_classe']);
        $formule = Planification::where('id_classe', $data['id_classe'])->where('id_annee', $data['id_annee'])->findOrFail($data['id_planification']);
        $lignes = $this->elevesEtFormules($idEcole, (int) $data['id_classe'], (int) $data['id_annee'])->keyBy(fn ($l) => (int) $l->eleve->id_eleve);

        $changes = 0;
        $refus = [];
        DB::transaction(function () use ($data, $formule, $lignes, &$changes, &$refus) {
            foreach (array_unique(array_map('intval', $data['eleves'])) as $idEleve) {
                $ligne = $lignes->get($idEleve);
                if (!$ligne || $ligne->pris_en_charge) {
                    continue; // autre classe, autre école, ou élève pris en charge par l'État
                }
                $nom = trim($ligne->eleve->prenom_eleve.' '.$ligne->eleve->nom_eleve);
                if ((int) $ligne->id_planification === (int) $formule->id_planification) {
                    continue;
                }
                if ($ligne->deja_paye > 0) {
                    $refus[] = "{$nom} : a déjà payé ".number_format($ligne->deja_paye, 0, ',', ' ')." F sur sa formule actuelle, elle n'a pas été changée.";
                    continue;
                }
                $existe = DB::table('ligne_inscription')->where('id_eleve', $idEleve)->where('id_annee', $data['id_annee'])->exists();
                if ($existe) {
                    DB::table('ligne_inscription')->where('id_eleve', $idEleve)->where('id_annee', $data['id_annee'])
                        ->update(['id_classe' => $data['id_classe'], 'id_planification' => $formule->id_planification]);
                } else {
                    DB::table('ligne_inscription')->insert(['id_eleve' => $idEleve, 'id_classe' => $data['id_classe'], 'id_annee' => $data['id_annee'],
                        'id_planification' => $formule->id_planification, 'date_inscription' => now()->toDateString()]);
                }
                $changes++;
            }
        });

        return redirect()->route('finances.planifications.eleves', ['id_classe' => $data['id_classe'], 'id_annee' => $data['id_annee']])
            ->with($changes > 0 ? 'success' : 'error', $changes > 0 ? "{$changes} élève(s) passé(s) à la formule « {$formule->motif} »." : 'Aucun élève changé.')
            ->with('planification_errors', $refus);
    }

    /** Élèves de la classe et de l'année, avec leur formule actuelle et ce qu'ils ont déjà payé dessus. */
    private function elevesEtFormules(int $idEcole, int $idClasse, int $idAnnee)
    {
        $eleves = Eleve::where('id_ecole', $idEcole)->where('id_classe', $idClasse)->where('id_annee', $idAnnee)->where('etat_dossier', 0)
            ->orderBy('nom_eleve')->orderBy('prenom_eleve')->get();
        $ids = $eleves->pluck('id_eleve')->map(fn ($id) => (int) $id)->all();
        $inscriptions = DB::table('ligne_inscription')->where('id_annee', $idAnnee)->whereIn('id_eleve', $ids)->pluck('id_planification', 'id_eleve');
        $payes = DB::table('paiement')->where('id_annee', $idAnnee)->whereIn('id_eleve', $ids)
            ->where(fn ($q) => $q->whereNull('statut')->orWhere('statut', 'valide'))
            ->selectRaw('id_eleve, id_planification, SUM(COALESCE(montant_paye, montant, 0)) as total')
            ->groupBy('id_eleve', 'id_planification')->get()
            ->groupBy('id_eleve');
        $prisEnCharge = \App\Support\SubventionEtat::elevesPrisEnCharge($idAnnee, $ids);

        return $eleves->map(function ($eleve) use ($inscriptions, $payes, $prisEnCharge) {
            $idPlanification = $inscriptions[$eleve->id_eleve] ?? null;

            return (object) [
                'eleve' => $eleve,
                'id_planification' => $idPlanification ? (int) $idPlanification : null,
                'deja_paye' => (float) optional($payes->get($eleve->id_eleve)?->firstWhere('id_planification', $idPlanification))->total,
                'pris_en_charge' => isset($prisEnCharge[(int) $eleve->id_eleve]),
            ];
        });
    }

    public function deleteLegacyPlanification($id)
    {
        $this->ensureAnyPermission(['finances_planifications_supprimer', 'paiements_faire']);

        $planification = Planification::findOrFail($id);
        Classe::where('idEcole', session('idEcole'))->findOrFail($planification->id_classe);

        $linked = DB::table('ligne_inscription')->where('id_planification', $planification->id_planification)->count();
        if ($linked > 0) {
            return redirect()
                ->route('finances.planifications', ['id_classe' => $planification->id_classe, 'id_annee' => $planification->id_annee])
                ->with('error', 'Impossible de supprimer : des élèves sont liés à cette planification.');
        }

        DB::transaction(function () use ($planification) {
            PlanificationTranche::where('id_planification', $planification->id_planification)->delete();
            $planification->delete();
        });

        return redirect()
            ->route('finances.planifications', ['id_classe' => $planification->id_classe, 'id_annee' => $planification->id_annee])
            ->with('success', 'Suppression réussie.');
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
            'alert' => 'required|array|min:1',
            'alert.*' => 'integer',
            'id_eleve' => 'required|array',
            'id_planification' => 'required|array',
            'motif' => 'required|array',
            'montant_recu' => 'required|array',
            'parent_id' => 'nullable|array',
            'autre_personne_nom' => 'nullable|array',
            'autre_personne_telephone' => 'nullable|array',
            'mois_payes' => 'nullable|array',
            'mois_payes.*' => 'nullable|array',
            'mois_payes.*.*' => 'nullable|string|max:7',
        ], [
            'alert.required' => 'Cochez au moins un élève avant de valider.',
            'date_paiement.before_or_equal' => 'La date du paiement ne peut pas être dans le futur.',
        ]);

        $idEcole = (int) session('idEcole');
        Classe::where('idEcole', $idEcole)->findOrFail($data['id_classe']);
        $data['mode_reglement'] = $this->modeReglementValide($data['mode_reglement'] ?? null);
        $selected = collect($data['alert'])->map(fn ($id) => (int) $id)->flip();
        $lignes = [];
        foreach ($data['id_eleve'] as $index => $eleveId) {
            if (!$selected->has((int) $eleveId)) {
                continue;
            }
            $lignes[] = [
                'id_eleve' => (int) $eleveId,
                'id_planification' => $data['id_planification'][$index] ?? 0,
                'motif' => $data['motif'][$index] ?? '',
                'montant_recu' => $data['montant_recu'][$index] ?? 0,
                'parent_id' => $data['parent_id'][$index] ?? null,
                'autre_personne_nom' => $data['autre_personne_nom'][$index] ?? null,
                'autre_personne_telephone' => $data['autre_personne_telephone'][$index] ?? null,
                // Mois payés choisis par le caissier, par élève.
                'mois_payes' => $data['mois_payes'][(int) $eleveId] ?? [],
            ];
        }

        ['resultat' => $resultat, 'deja_traite' => $deja] = app(OperationUnique::class)->executer(
            $idEcole,
            $data['cle_operation'] ?? null,
            fn () => app(PaiementGroupeService::class)->enregistrer($idEcole, $data, $lignes)
        );
        $createdIds = $resultat['created_payment_ids'] ?? [];
        $errors = $resultat['errors'] ?? [];

        $message = $deja
            ? 'Ces paiements étaient déjà enregistrés : rien n’a été compté deux fois.'
            : count($createdIds) . ' paiement(s) enregistré(s).';
        if ($errors && !$deja) {
            $message .= ' ' . count($errors) . ' ligne(s) non enregistrée(s) : voir ci-dessous.';
        }

        return redirect()
            ->route('finances.paiements')
            ->with($createdIds ? 'success' : 'error', $message)
            ->with('payment_errors', $errors)
            ->with('created_payment_ids', $createdIds);
    }

    /** Mode de règlement reconnu, « espèces » s'il n'est pas donné ; refus s'il est inconnu. */
    protected function modeReglementValide(?string $mode): string
    {
        if (trim((string) $mode) === '') {
            return 'especes';
        }

        return ModeReglement::normaliser($mode) ?? throw ValidationException::withMessages([
            'mode_reglement' => 'Mode de règlement inconnu : choisissez espèces, mobile money, chèque ou virement.',
        ]);
    }

    public function updatePaiement(Request $request, $id)
    {
        $this->ensurePermission('paiements_faire');
        $paiement = $this->modifierPaiement($request, (int) $id);

        return redirect()
            ->route('finances.paiements')
            ->with('success', "Paiement #{$paiement->numero_recu} modifié avec succès.");
    }

    /**
     * Seules la référence, la date et le motif d'un paiement valide se corrigent ;
     * l'ancienne valeur est gardée dans le journal. Le montant, l'élève, la classe
     * et l'année ne changent pas : pour cela, on annule et on refait le paiement.
     */
    protected function modifierPaiement(Request $request, int $id): Paiement
    {
        $idEcole = (int) session('idEcole');
        $data = $request->validate([
            'reference' => 'required|string|max:100',
            'date_paiement' => 'required|date|before_or_equal:tomorrow',
            'motif' => 'required|string|max:50',
            'id_classe' => 'nullable|integer',
            'id_annee' => 'nullable|integer',
        ], [
            'date_paiement.before_or_equal' => 'La date du paiement ne peut pas être dans le futur.',
        ]);

        return DB::transaction(function () use ($data, $id, $idEcole) {
            $paiement = Paiement::where('idEcole', $idEcole)->lockForUpdate()->findOrFail($id);
            if ($paiement->statut === 'annule') {
                throw ValidationException::withMessages(['paiement' => 'Ce paiement est annulé : il ne peut plus être modifié.']);
            }
            foreach (['id_classe', 'id_annee'] as $champ) {
                if (!empty($data[$champ]) && (int) $data[$champ] !== (int) $paiement->{$champ}) {
                    throw ValidationException::withMessages([$champ => 'La classe et l’année d’un paiement ne se modifient pas : annulez-le puis refaites-le dans la bonne classe.']);
                }
            }
            $reference = trim($data['reference']);
            if ($reference !== $paiement->reference
                && Paiement::where('reference', $reference)->whereKeyNot($paiement->getKey())->exists()) {
                throw ValidationException::withMessages(['reference' => 'Cette référence est déjà utilisée par un autre paiement.']);
            }

            $avant = [
                'reference' => $paiement->reference,
                'date_paiement' => optional($paiement->date_paiement)->toDateString(),
                'motif' => $paiement->motif,
            ];
            $apres = [
                'reference' => $reference,
                'date_paiement' => \Illuminate\Support\Carbon::parse($data['date_paiement'])->toDateString(),
                'motif' => trim($data['motif']),
            ];
            if ($avant === $apres) {
                return $paiement;
            }

            $paiement->update($apres);
            if ($paiement->encaissement_id && $avant['date_paiement'] !== $apres['date_paiement']) {
                Encaissement::whereKey($paiement->encaissement_id)->update(['date_encaissement' => $apres['date_paiement']]);
            }
            JournalPaiement::noter((int) $paiement->id_paiement, $idEcole, 'modification', $avant, $apres);

            return $paiement;
        });
    }

    public function contexteEleve(Request $request, $id)
    {
        $this->ensurePermission('paiements_apercu');
        $data = $request->validate([
            'annee_scolaire_id' => 'nullable|exists:anneescolaire,id_anneeScolaire',
        ]);

        $this->eleveDeLEcole((int) $id);
        $context = $this->paiementService->studentContext((int) $id, $data['annee_scolaire_id'] ?? null);
        $plan = $context['plan'];

        return response()->json([
            'eleve' => [
                'id' => $context['eleve']->id_eleve,
                'nom' => trim($context['eleve']->prenom_eleve . ' ' . $context['eleve']->nom_eleve),
                'statut_paiement' => $context['eleve']->statut_paiement ?? 'normal',
            ],
            'parents' => $context['eleve']->parents()->get(['parents.id_parent', 'parents.nom_prenom_parent'])->map(fn ($parent) => [
                'id_parent' => $parent->id_parent,
                'nom_prenom_parent' => $parent->nom_prenom_parent,
            ]),
            'ecole' => [
                'id' => $context['ecole']?->idEcole,
                'nom' => $context['ecole']?->nomEcole,
                'type' => $context['type_ecole'],
            ],
            'classe' => [
                'id' => $context['classe']?->id_classe,
                'nom' => $context['classe']?->nom_classe,
            ],
            'frais' => $context['frais']->map(fn ($frais) => [
                'id' => $frais->id,
                'type_frais' => $frais->type_frais,
                'montant' => (float) $frais->montant,
                'obligatoire' => (bool) $frais->obligatoire,
            ]),
            'plan' => $plan ? [
                'id' => $plan->id,
                'mode_paiement' => $plan->mode_paiement,
                'montant_total' => (float) $plan->montant_total,
                'reduction' => (float) $plan->reduction,
                'montant_final' => (float) $plan->montant_final,
                'payeur_type' => $plan->payeur_type,
                'payeur_libelle' => $plan->payeur_libelle,
                'echeances' => $plan->echeances->map(fn ($echeance) => [
                    'id' => $echeance->id,
                    'libelle' => $echeance->libelle,
                    'montant_prevu' => (float) $echeance->montant_prevu,
                    'reste' => $this->paiementService->remainingForEcheance($echeance),
                    'date_limite' => $echeance->date_limite->toDateString(),
                    'statut' => $echeance->statut,
                ]),
            ] : null,
            'resume' => $context['resume'],
        ]);
    }

    public function storeFraisScolaire(Request $request)
    {
        $this->ensurePermission('paiements_faire');
        $idEcole = session('idEcole');

        $data = $request->validate([
            'classe_id' => 'nullable|exists:classe,id_classe',
            'annee_scolaire_id' => 'required|exists:anneescolaire,id_anneeScolaire',
            'type_frais' => 'required|string|max:80',
            'montant' => 'required|numeric|min:0',
            'obligatoire' => 'nullable|boolean',
        ]);

        $ecole = Ecole::findOrFail($idEcole);
        $isPublicSchool = str_contains(strtolower((string) $ecole->typeEcole), 'public');

        if ($isPublicSchool) {
            if (!in_array($data['type_frais'], PaiementEleveService::PUBLIC_FEE_TYPES, true)) {
                return redirect()->route('finances.paiements')
                    ->withInput()
                    ->with('error', 'Cette cotisation n’est pas autorisée pour une école publique.');
            }
            $data['classe_id'] = null;
        } else {
            if (empty($data['classe_id'])) {
                return redirect()->route('finances.paiements')
                    ->withInput()
                    ->with('error', 'La classe est obligatoire pour configurer un frais d’école privée.');
            }
            Classe::where('idEcole', $idEcole)->findOrFail($data['classe_id']);
        }

        FraisScolaire::updateOrCreate(
            [
                'ecole_id' => $idEcole,
                'classe_id' => $data['classe_id'] ?? null,
                'annee_scolaire_id' => $data['annee_scolaire_id'],
                'type_frais' => trim($data['type_frais']),
            ],
            [
                'montant' => $data['montant'],
                'obligatoire' => $request->boolean('obligatoire', true),
                'actif' => true,
            ]
        );

        return redirect()->route('finances.paiements')->with('success', 'Frais scolaire enregistré.');
    }

    public function storeReductionConfig(Request $request)
    {
        $this->ensurePermission('paiements_faire');
        $idEcole = session('idEcole');
        $ecole = Ecole::findOrFail($idEcole);
        if ($ecole->estPublique()) {
            return redirect()->route('finances.paiements')
                ->with('error', 'Les réductions de frais scolaires ne concernent pas les écoles publiques.');
        }

        $data = $request->validate([
            'annee_scolaire_id' => 'nullable|exists:anneescolaire,id_anneeScolaire',
            'statut_paiement' => 'required|string|max:40',
            'type_reduction' => 'required|string|max:40',
            'valeur' => 'required|numeric|min:0',
            'payeur_libelle' => 'nullable|string|max:120',
        ]);

        ReductionPaiementConfig::updateOrCreate(
            [
                'ecole_id' => $idEcole,
                'annee_scolaire_id' => $data['annee_scolaire_id'] ?? null,
                'statut_paiement' => $data['statut_paiement'],
            ],
            [
                'type_reduction' => $data['type_reduction'],
                'valeur' => $data['valeur'],
                'payeur_libelle' => $data['payeur_libelle'] ?? null,
                'actif' => true,
            ]
        );

        return redirect()->route('finances.paiements')->with('success', 'Règle de réduction enregistrée.');
    }

    public function generatePlanPaiement(Request $request)
    {
        $this->ensurePermission('paiements_faire');
        $data = $request->validate([
            'eleve_id' => 'required|exists:eleve,id_eleve',
            'annee_scolaire_id' => 'required|exists:anneescolaire,id_anneeScolaire',
            'mode_paiement' => 'required|in:' . implode(',', EcheanceService::MODES),
            'echeances' => 'nullable|array',
            'echeances.*.libelle' => 'required_with:echeances|string|max:120',
            'echeances.*.montant_prevu' => 'required_with:echeances|numeric|min:0',
            'echeances.*.date_limite' => 'required_with:echeances|date',
        ]);

        $this->eleveDeLEcole((int) $data['eleve_id']);

        try {
            $plan = $this->paiementService->createOrUpdatePlan(
                (int) $data['eleve_id'],
                (int) $data['annee_scolaire_id'],
                $data['mode_paiement'],
                $data['echeances'] ?? null,
            );
        } catch (\Throwable) {
            return redirect()->route('finances.paiements')
                ->withInput()
                ->with('error', 'Impossible de générer les échéances. Vérifiez les frais configurés.');
        }

        return redirect()->route('finances.paiements')
            ->with('success', "Plan de paiement généré pour {$plan->eleve->prenom_eleve} {$plan->eleve->nom_eleve}.");
    }

    public function cancelPaiement(Request $request, $id)
    {
        $this->ensurePermission('paiements_annuler');
        $data = $request->validate([
            'motif_annulation' => 'required|string|min:5|max:255',
        ], [
            'motif_annulation.required' => 'Écrivez pourquoi ce paiement est annulé.',
            'motif_annulation.min' => 'Expliquez en quelques mots pourquoi ce paiement est annulé.',
        ]);

        $paiement = Paiement::where('idEcole', session('idEcole'))->findOrFail($id);

        try {
            $this->paiementService->cancelPayment($paiement, $data['motif_annulation']);
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (\Throwable) {
            return back()->with('error', 'Impossible d’annuler ce paiement.');
        }

        return back()->with('success', __('finances.paiement_annule'));
    }

    public function showCaisse()
    {
        $this->ensurePermission('caisses_apercu');
        $idEcole = session('idEcole');
        $caisse = Caisse::where('id_ecole', $idEcole)->first();
        $annees = AnneeScolaire::orderByDesc('id_anneeScolaire')->get();
        
        if (!$caisse) {
            return view('finances.caisse', ['caisse' => null, 'mouvements' => [], 'annees' => $annees]);
        }

        // Combine encaissements and decaissements for a ledger view
        $encaissements = Encaissement::where('id_caisse', $caisse->id_caisse)->get()->map(function($item) {
            $item->type = 'RECETTE';
            $item->date = $item->date_encaissement;
            $item->montant = $item->montant_encaissement;
            $item->motif = $item->motif_encaissement;
            return $item;
        });

        $decaissements = Decaissement::with('utilisateur')->where('id_caisse', $caisse->id_caisse)->get()->map(function($item) {
            $item->type = 'DEPENSE';
            $item->date = $item->date_decaissement;
            $item->montant = $item->montant_decaissement;
            $item->motif = $item->motif_decaissement;
            return $item;
        });

        $mouvements = $encaissements->concat($decaissements)->sortByDesc('date');

        return view('finances.caisse', compact('caisse', 'mouvements', 'annees'));
    }

    public function depenses()
    {
        $this->ensurePermission('decaissements_apercu');
        $idEcole = session('idEcole');
        $caisse = Caisse::where('id_ecole', $idEcole)->where('status', 1)->first();
        $annees = AnneeScolaire::orderByDesc('id_anneeScolaire')->get();
        $depenses = collect();

        if ($caisse) {
            $depenses = Decaissement::with(['caisse', 'utilisateur', 'validateur'])
                ->where('id_caisse', $caisse->id_caisse)
                ->orderBy('valide')
                ->orderByDesc('date_decaissement')
                ->orderByDesc('id_decaissement')
                ->get();
        }

        return view('finances.depenses', compact('caisse', 'annees', 'depenses'));
    }

    public function subventionsEtat(Request $request)
    {
        $this->ensureAnyPermission(['subventions_etat_apercu', 'paiements_apercu']);
        $idEcole = (int) session('idEcole');
        if ($redirect = $this->refuseSubventionsForPublicSchool($idEcole)) {
            return $redirect;
        }
        $annees = AnneeScolaire::orderByDesc('id_anneeScolaire')->get();
        $filters = $request->only(['annee_scolaire_id', 'classe_id']);
        $classes = \App\Support\ClassesAnnee::pourListe(Classe::where('idEcole', $idEcole)->orderBy('nom_classe')->get(), $filters['classe_id'] ?? null, $filters['annee_scolaire_id'] ?? null);
        $caisse = Caisse::where('id_ecole', $idEcole)->where('status', 1)->first();

        // Sans année choisie : toutes les années encore dues, car l'État
        // paie souvent avec plusieurs années de retard.
        $subventionRows = $this->stateSubventionRows(
            !empty($filters['annee_scolaire_id']) ? (int) $filters['annee_scolaire_id'] : null,
            !empty($filters['classe_id']) ? (int) $filters['classe_id'] : null
        );
        $resumeParAnnee = $subventionRows
            ->groupBy('id_annee')
            ->map(fn ($rows) => (object) [
                'annee' => $rows->first()->annee,
                'eleves' => $rows->count(),
                'recu' => $rows->sum('deja_paye'),
            ])
            ->sortKeys()
            ->values();

        return view('finances.subventions-etat', compact('annees', 'classes', 'caisse', 'filters', 'subventionRows', 'resumeParAnnee'));
    }

    public function storeSubventionEtat(Request $request)
    {
        $this->ensureAnyPermission(['subventions_etat_encaisser', 'paiements_faire']);
        $data = $request->validate([
            'annee_scolaire_id' => 'required|exists:anneescolaire,id_anneeScolaire',
            'classe_id' => 'nullable|exists:classe,id_classe',
            'date_paiement' => 'required|date',
            'montant_recu' => 'required|numeric|min:1',
            'reference_etat' => 'nullable|string|max:100',
            'observation' => 'nullable|string|max:255',
        ]);

        $idEcole = (int) session('idEcole');
        if ($redirect = $this->refuseSubventionsForPublicSchool($idEcole)) {
            return $redirect;
        }
        if (!empty($data['classe_id'])) {
            Classe::where('idEcole', $idEcole)->findOrFail($data['classe_id']);
        }

        try {
            $result = DB::transaction(function () use ($data, $idEcole) {
                $caisse = Caisse::where('id_ecole', $idEcole)->where('status', 1)->lockForUpdate()->firstOrFail();
                $anneeId = (int) $data['annee_scolaire_id'];
                $anneeLibelle = AnneeScolaire::find($anneeId)?->annee ?? (string) $anneeId;
                $montantGlobal = round((float) $data['montant_recu'], 2);
                $reference = trim((string) ($data['reference_etat'] ?? '')) ?: $this->nextSubventionReference();
                // Chaque part élève porte « référence-001 », « -002 »… (paiement.reference
                // est unique) : une référence déjà présente signale un virement déjà saisi.
                if (Paiement::where('reference', 'like', addcslashes($reference, '%_\\') . '-%')->exists()) {
                    throw ValidationException::withMessages([
                        'reference_etat' => __('finances.subvention_reference_deja_utilisee', ['reference' => $reference]),
                    ]);
                }
                $rows = $this->stateSubventionRows($anneeId, !empty($data['classe_id']) ? (int) $data['classe_id'] : null)
                    ->values();
                $allocations = [];

                // Il n'y a pas de créance calculée à partir d'une formule :
                // chaque versement global est partagé également entre les élèves.
                $partsDejaRecuesCentimes = $rows
                    ->map(fn ($row) => (int) round($row->deja_paye * 100))
                    ->all();
                $partsCentimes = \App\Support\SubventionEtat::repartirEgalement(
                    $montantGlobal,
                    $rows->count(),
                    $partsDejaRecuesCentimes
                );
                foreach ($rows as $index => $row) {
                    $partCentimes = $partsCentimes[$index] ?? 0;
                    if ($partCentimes > 0) {
                        $allocations[] = ['row' => $row, 'amount' => $partCentimes / 100];
                    }
                }

                if (empty($allocations)) {
                    throw ValidationException::withMessages([
                        'montant_recu' => __('finances.aucun_montant_du_etat'),
                    ]);
                }

                $allocatedTotal = collect($allocations)->sum('amount');
                $observation = trim((string) ($data['observation'] ?? ''));
                $encaissement = Encaissement::create([
                    'type_operation' => 'Subvention État',
                    'date_encaissement' => $data['date_paiement'],
                    'motif_encaissement' => 'Subvention État ' . $anneeLibelle . ' - ' . $reference . ($observation !== '' ? ' (' . $observation . ')' : ''),
                    'montant_encaissement' => $allocatedTotal,
                    'id_annee_scolaire' => $anneeId,
                    'id_caisse' => $caisse->id_caisse,
                    'idUtilisateur' => Auth::id(),
                    'statut' => 'valide',
                ]);

                foreach ($allocations as $numeroPart => $allocation) {
                    $row = $allocation['row'];
                    $amount = $allocation['amount'];

                    $paiement = Paiement::create([
                        'date_paiement' => $data['date_paiement'],
                        'mode_reglement' => 'virement_etat',
                        'reference' => $reference . '-' . str_pad((string) ($numeroPart + 1), 3, '0', STR_PAD_LEFT),
                        'id_classe' => $row->classe?->id_classe,
                        'id_annee' => $anneeId,
                        'id_eleve' => $row->eleve?->id_eleve,
                        'motif' => 'Subvention État ' . $anneeLibelle . ' - part élève',
                        'montant' => $amount,
                        'montant_paye' => $amount,
                        'parent' => null,
                        'nom_payeur' => 'État',
                        'telephone' => '',
                        'id_trimestre' => 0,
                        'idEcole' => $idEcole,
                        'id_utilisateur' => Auth::id(),
                        'id_caisse' => $caisse->id_caisse,
                        'numero_recu' => $this->referenceService->nextReceiptNumber($idEcole),
                        'id_planification' => 0,
                        'statut' => 'valide',
                        'encaissement_id' => $encaissement->id_encaissement,
                    ]);

                    LignePaiementEleve::create([
                        'id_classe' => $row->classe?->id_classe,
                        'id_annee' => $anneeId,
                        'id_paiement' => $paiement->id_paiement,
                        'id_eleve' => $row->eleve?->id_eleve,
                        'id_trimestre' => 0,
                        'idEcole' => $idEcole,
                    ]);

                    if (!$encaissement->paiement_id) {
                        $encaissement->paiement_id = $paiement->id_paiement;
                        $encaissement->save();
                    }
                }

                $caisse->montant_net = (float) $caisse->montant_net + $allocatedTotal;
                $caisse->save();

                return [
                    'allocated' => $allocatedTotal,
                    'remaining' => 0,
                    'count' => count($allocations),
                    'reference' => $reference,
                ];
            });
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            report($exception);
            return redirect()->route('finances.subventions-etat', $request->only(['annee_scolaire_id', 'classe_id']))
                ->withInput()
                ->with('error', __('finances.subvention_enregistrement_erreur'));
        }

        $message = __('finances.subvention_enregistree', [
            'montant' => \App\Support\Devise::format($result['allocated']),
            'count' => $result['count'],
            'reference' => $result['reference'],
        ]);

        if ($result['remaining'] > 0) {
            $message .= ' ' . __('finances.subvention_reliquat', ['montant' => \App\Support\Devise::format($result['remaining'])]);
        }

        return redirect()->route('finances.subventions-etat', $request->only(['annee_scolaire_id', 'classe_id']))
            ->with('success', $message);
    }

    public function storeCaisse(Request $request)
    {
        $this->ensurePermission('caisses_creation');
        $idEcole = session('idEcole');

        $request->validate([
            'libelle' => 'required|string|max:255',
            'montant_initial' => 'required|numeric|min:0',
            'status' => 'required|in:0,1',
        ]);

        if (Caisse::where('id_ecole', $idEcole)->exists()) {
            return redirect()->route('finances.caisse')->with('error', 'Une caisse existe déjà pour cet établissement.');
        }

        $ecole = Ecole::find($idEcole);
        $prefix = 'CS';
        if ($ecole) {
            $prefix .= '-' . substr(preg_replace('/\s+/', '', strtoupper($ecole->nomEcole)), 0, 2);
        }

        Caisse::create([
            'reference' => $prefix . '-' . random_int(1000, 9999),
            'libelle' => $request->libelle,
            'montant_initial' => $request->montant_initial,
            'montant_net' => $request->montant_initial,
            'id_ecole' => $idEcole,
            'status' => $request->status,
            'created_at' => now()->toDateString(),
        ]);

        return redirect()->route('finances.caisse')->with('success', 'Caisse ajoutée avec succès.');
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

        DB::transaction(function () use ($data, $caisse) {
            Encaissement::create([
                'type_operation' => $data['type_operation'],
                'date_encaissement' => $data['date_encaissement'],
                'motif_encaissement' => $data['motif_encaissement'],
                'montant_encaissement' => $data['montant_encaissement'],
                'id_annee_scolaire' => $data['id_annee_scolaire'],
                'id_caisse' => $caisse->id_caisse,
                'idUtilisateur' => Auth::id(),
            ]);

            $caisse->increment('montant_net', $data['montant_encaissement']);
        });

        return redirect()->route('finances.caisse')->with('success', 'Encaissement ajouté avec succès.');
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
            return redirect()->route('finances.caisse')->with('error', 'Solde insuffisant pour effectuer cette sortie.');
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

        return redirect()->route('finances.caisse')->with(
            'success',
            $shouldValidateNow
                ? 'Décaissement validé et déduit de la caisse.'
                : 'Dépense soumise en attente de validation.'
        );
    }

    public function validateDecaissement($id)
    {
        if (!$this->canValidateDecaissement(Auth::user())) {
            abort(403, 'Permission insuffisante.');
        }
        $idEcole = session('idEcole');

        try {
            DB::transaction(function () use ($id, $idEcole) {
                $decaissement = Decaissement::with('caisse')
                    ->whereHas('caisse', fn ($query) => $query->where('id_ecole', $idEcole))
                    ->lockForUpdate()
                    ->findOrFail($id);

                if ((int) $decaissement->valide === 1) {
                    return;
                }

                $caisse = Caisse::where('id_ecole', $idEcole)
                    ->whereKey($decaissement->id_caisse)
                    ->lockForUpdate()
                    ->firstOrFail();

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
        } catch (ValidationException $exception) {
            throw $exception;
        } catch (\Throwable) {
            return redirect()->route('finances.caisse')->with('error', 'Impossible de valider cette dépense.');
        }

        return redirect()->route('finances.caisse')->with('success', 'Dépense validée et déduite de la caisse.');
    }

    public function banques()
    {
        $this->ensurePermission('banques_apercu');
        $idEcole = session('idEcole');
        $banques = Banque::where('id_ecole', $idEcole)->orderByDesc('id_banques')->get();
        $caisse = Caisse::where('id_ecole', $idEcole)->where('status', 1)->first();

        return view('finances.banques.index', compact('banques', 'caisse'));
    }

    public function storeBanque(Request $request)
    {
        $this->ensurePermission('banques_création');
        $data = $request->validate([
            'numero_compte' => 'required|string|max:255',
            'nom_banque' => 'required|string|max:255',
            'montant_initial' => 'required|numeric|min:0',
        ]);

        Banque::create([
            'numero_compte' => $data['numero_compte'],
            'nom_banque' => $data['nom_banque'],
            'solde' => $data['montant_initial'],
            'id_ecole' => session('idEcole'),
            'date_creation' => now()->toDateString(),
        ]);

        return redirect()->route('finances.banques')->with('success', 'Banque ajoutée avec succès.');
    }

    public function updateBanque(Request $request, $id)
    {
        $this->ensurePermission('banques_modification');
        $banque = Banque::where('id_ecole', session('idEcole'))->findOrFail($id);
        $data = $request->validate([
            'numero_compte' => 'required|string|max:255',
            'nom_banque' => 'required|string|max:255',
            'solde' => 'required|numeric|min:0',
        ]);
        $banque->update($data + ['updated_at' => now()->toDateString()]);

        return redirect()->route('finances.banques')->with('success', 'Banque modifiée avec succès.');
    }

    public function versements()
    {
        $this->ensurePermission('versements_apercu');
        $idEcole = session('idEcole');
        $versements = Versement::with(['banque', 'utilisateur'])
            ->whereHas('banque', fn ($q) => $q->where('id_ecole', $idEcole))
            ->orderByDesc('date_versement')
            ->get();
        $banques = Banque::where('id_ecole', $idEcole)->orderBy('nom_banque')->get();
        $caisse = Caisse::where('id_ecole', $idEcole)->where('status', 1)->first();

        return view('finances.banques.versements', compact('versements', 'banques', 'caisse'));
    }

    public function storeVersement(Request $request)
    {
        $this->ensurePermission('versements_création');
        $data = $request->validate([
            'id_banque' => 'required|exists:banques,id_banques',
            'montant_versement' => 'required|numeric|min:1',
            'motif_versement' => 'required|string|max:255',
        ]);

        $idEcole = session('idEcole');
        $annee = $this->currentSchoolYear();

        try {
            DB::transaction(function () use ($data, $idEcole, $annee) {
                $caisse = Caisse::where('id_ecole', $idEcole)->where('status', 1)->lockForUpdate()->firstOrFail();
                $banque = Banque::where('id_ecole', $idEcole)->lockForUpdate()->findOrFail($data['id_banque']);
                $montant = (float) $data['montant_versement'];

                if ((float) $caisse->montant_net < $montant) {
                    throw ValidationException::withMessages(['montant_versement' => 'Montant insuffisant dans la caisse.']);
                }

                Versement::create([
                    'date_versement' => now()->toDateString(),
                    'motif_versement' => $data['motif_versement'],
                    'montant_versement' => $montant,
                    'id_annee_scolaire' => $annee->id_anneeScolaire,
                    'id_banque' => $banque->id_banques,
                    'idUtilisateur' => Auth::id(),
                ]);

                $banque->solde = (float) $banque->solde + $montant;
                $banque->save();
                $caisse->montant_net = (float) $caisse->montant_net - $montant;
                $caisse->save();
            });
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable) {
            return redirect()->route('finances.versements')->with('error', 'Erreur lors du versement.');
        }

        return redirect()->route('finances.versements')->with('success', 'Versement effectué avec succès.');
    }

    public function retraits()
    {
        $this->ensurePermission('retraits_apercu');
        $idEcole = session('idEcole');
        $retraits = Retrait::with(['banque', 'utilisateur'])
            ->whereHas('banque', fn ($q) => $q->where('id_ecole', $idEcole))
            ->orderByDesc('date_retrait')
            ->get();
        $banques = Banque::where('id_ecole', $idEcole)->orderBy('nom_banque')->get();

        return view('finances.banques.retraits', compact('retraits', 'banques'));
    }

    public function storeRetrait(Request $request)
    {
        $this->ensurePermission('retraits_création');
        $data = $request->validate([
            'id_banque' => 'required|exists:banques,id_banques',
            'date_retrait' => 'required|date',
            'montant_retrait' => 'required|numeric|min:1',
            'motif_retrait' => 'required|string|max:255',
        ]);

        $idEcole = session('idEcole');
        $annee = $this->currentSchoolYear();
        $isAdmin = Auth::user()?->droit === 'Admin';

        try {
            DB::transaction(function () use ($data, $idEcole, $annee, $isAdmin) {
                $banque = Banque::where('id_ecole', $idEcole)->lockForUpdate()->findOrFail($data['id_banque']);
                $montant = (float) $data['montant_retrait'];

                if ($isAdmin && (float) $banque->solde < $montant) {
                    throw ValidationException::withMessages(['montant_retrait' => 'Solde insuffisant dans la banque.']);
                }

                Retrait::create([
                    'id_banque' => $banque->id_banques,
                    'date_retrait' => $data['date_retrait'],
                    'montant_retrait' => $montant,
                    'motif_retrait' => $data['motif_retrait'],
                    'id_annee_scolaire' => $annee->id_anneeScolaire,
                    'idUtilisateur' => Auth::id(),
                    'created_at' => now(),
                    'valide' => $isAdmin,
                ]);

                if ($isAdmin) {
                    $banque->solde = (float) $banque->solde - $montant;
                    $banque->save();
                }
            });
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable) {
            return redirect()->route('finances.retraits')->with('error', 'Erreur lors du retrait.');
        }

        return redirect()->route('finances.retraits')->with('success', $isAdmin ? 'Retrait effectué avec succès.' : 'Retrait soumis en attente de validation.');
    }

    public function validateRetrait($id)
    {
        $this->ensurePermission('retraits_validation');
        $idEcole = session('idEcole');

        try {
            DB::transaction(function () use ($id, $idEcole) {
                $retrait = Retrait::with('banque')
                    ->whereHas('banque', fn ($q) => $q->where('id_ecole', $idEcole))
                    ->lockForUpdate()
                    ->findOrFail($id);

                if ($retrait->valide) {
                    return;
                }

                $banque = Banque::whereKey($retrait->id_banque)->lockForUpdate()->firstOrFail();
                if ((float) $banque->solde < (float) $retrait->montant_retrait) {
                    throw ValidationException::withMessages(['retrait' => 'Solde insuffisant dans la banque.']);
                }

                $banque->solde = (float) $banque->solde - (float) $retrait->montant_retrait;
                $banque->save();
                $retrait->valide = 1;
                $retrait->save();
            });
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable) {
            return redirect()->route('finances.retraits')->with('error', 'Impossible de valider ce retrait.');
        }

        return redirect()->route('finances.retraits')->with('success', 'Retrait validé avec succès.');
    }

    public function downloadRecu($id)
    {
        $idEcole = session('idEcole');
        $paiement = Paiement::with(['eleve', 'classe', 'echeance'])
            ->where('idEcole', $idEcole)
            ->findOrFail($id);
        $this->authorizePaymentReceipt($paiement);

        return $this->reportService
            ->receiptPdf($paiement)
            // ?imprimer=1 : affiché dans la page pour être imprimé directement.
            ->{request()->boolean('imprimer') ? 'stream' : 'download'}('Recu_Paiement_' . $paiement->numero_recu . '.pdf');
    }

    public function downloadRecuThermique($id)
    {
        $idEcole = session('idEcole');
        $paiement = Paiement::with(['eleve', 'classe'])
            ->where('idEcole', $idEcole)
            ->findOrFail($id);
        $this->authorizePaymentReceipt($paiement);

        return $this->reportService
            ->thermalReceiptPdf($paiement)
            // ?imprimer=1 : affiché dans la page pour être imprimé directement.
            ->{request()->boolean('imprimer') ? 'stream' : 'download'}('Recu_Thermique_' . $paiement->numero_recu . '.pdf');
    }

    /**
     * Reçus de plusieurs paiements (paiement global) dans un seul PDF, au format A4 ou thermique,
     * affiché pour être imprimé d'un coup. ?ids=1,2,3&format=thermique
     */
    public function imprimerRecus(Request $request)
    {
        $idEcole = session('idEcole');
        $ids = collect(explode(',', (string) $request->query('ids')))->map(fn ($id) => (int) $id)->filter()->unique()->take(200)->values();
        abort_if($ids->isEmpty(), 404);
        $paiements = Paiement::with(['eleve', 'classe', 'echeance'])
            ->where('idEcole', $idEcole)
            ->whereIn('id_paiement', $ids)
            ->get()
            ->sortBy(fn ($p) => $ids->search($p->id_paiement))
            ->values();
        abort_if($paiements->count() !== $ids->count(), 404);
        $paiements->each(fn ($p) => $this->authorizePaymentReceipt($p));
        $thermique = $request->query('format') === 'thermique';

        return $this->reportService
            ->recusPdf($paiements, $thermique)
            ->stream(($thermique ? 'Recus_Thermiques_' : 'Recus_Paiement_') . now()->format('Ymd_His') . '.pdf');
    }

    public function historiquePaiements(Request $request)
    {
        $this->ensurePermission('historique_paiement_apercu');
        $idEcole = session('idEcole');
        // SupAdmin sans école sélectionnée : l'historique est propre à une école.
        if (!$idEcole) {
            return redirect()->route('dashboard')->with('error', 'Sélectionnez d’abord une école pour voir l’historique de ses paiements.');
        }

        $storedFilters = session('finances_historique_paiements_filters', []);
        if ($request->isMethod('post')) {
            $storedFilters = $request->only(['classe_id', 'annee_scolaire_id', 'statut']);
            session(['finances_historique_paiements_filters' => $storedFilters]);
        }

        $filters = $storedFilters;
        $paiements = $this->reportService->legacyHistoryQuery($idEcole, $filters)
            ->paginate(25);

        $classes = \App\Support\ClassesAnnee::pourListe(Classe::where('idEcole', $idEcole)->orderBy('nom_classe')->get(), $filters['classe_id'] ?? null, $filters['annee_scolaire_id'] ?? null);
        $annees = AnneeScolaire::orderByDesc('id_anneeScolaire')->get();

        return view('finances.paiements.historique', compact('paiements', 'classes', 'annees', 'filters'));
    }

    public function exportHistoriquePaiements(Request $request)
    {
        $this->ensurePermission('historique_paiement_export');
        $idEcole = session('idEcole');
        $format = strtolower($request->query('format', 'xlsx'));
        $filters = session('finances_historique_paiements_filters', []);
        $paiements = $this->reportService->legacyHistoryQuery($idEcole, $filters)->get();

        if ($format === 'pdf') {
            return $this->reportService->legacyHistoryPdf($paiements)->download('historique_paiements_eleves.pdf');
        }

        if ($format === 'csv') {
            return $this->reportService->legacyCsv($paiements);
        }

        return $this->reportService->legacyXlsx($paiements);
    }

    /** Élèves de la dernière liste de paiement sans formule de leur classe (plusieurs possibles) : à compléter dans leur fiche. */
    protected array $elevesSansFormule = [];

    protected function legacyPaymentRows(int $classeId, int $anneeId, string $typePlanification = '', bool $isPublicSchool = false)
    {
        $idEcole = (int) session('idEcole');
        $planifications = Planification::with('tranches')
            ->where('id_classe', $classeId)
            ->where('id_annee', $anneeId)
            ->get()
            ->keyBy('id_planification');
        $cooperativePlanification = $isPublicSchool
            ? $planifications->first(fn ($planification) => $this->legacyPlanType($planification->motif) === 'cooperative')
            : null;
        $trancheService = app(PlanificationTrancheService::class);
        $students = Eleve::with('parents')
            ->where('id_ecole', $idEcole)
            ->where('id_classe', $classeId)
            ->where('id_annee', $anneeId)
            ->where('etat_dossier', 0)
            ->orderBy('nom_eleve')->orderBy('prenom_eleve')
            ->get();

        $studentIds = $students->pluck('id_eleve')->map(fn ($id) => (int) $id)->values()->all();
        $planificationIds = $planifications->keys()->map(fn ($id) => (int) $id)->values()->all();
        $paidByStudentAndPlan = collect();

        if (!empty($studentIds) && !empty($planificationIds)) {
            $paidByStudentAndPlan = DB::table('paiement as p')
                ->where('p.id_annee', $anneeId)
                ->whereIn('p.id_eleve', $studentIds)
                ->whereIn('p.id_planification', $planificationIds)
                ->where(function ($query) {
                    $query->whereNull('p.statut')->orWhere('p.statut', 'valide');
                })
                ->selectRaw('p.id_eleve, p.id_planification, SUM(COALESCE(p.montant_paye, p.montant, 0)) as total_paye')
                ->groupBy('p.id_eleve', 'p.id_planification')
                ->get()
                ->groupBy('id_eleve')
                ->map(fn ($payments) => $payments->keyBy('id_planification')->map(fn ($payment) => (float) $payment->total_paye));
        }

        // Ligne d'inscription de l'année : celle de la classe d'abord (un élève changé de classe peut n'avoir que l'ancienne).
        $inscriptions = DB::table('ligne_inscription')
            ->where('id_annee', $anneeId)
            ->whereIn('id_eleve', $students->pluck('id_eleve'))
            ->get()
            ->sortByDesc(fn ($ligne) => (int) $ligne->id_classe === $classeId)
            ->unique('id_eleve')
            ->keyBy('id_eleve');
        $this->elevesSansFormule = [];
        $subventionnes = \App\Support\SubventionEtat::elevesPrisEnCharge($anneeId, $students->pluck('id_eleve')->map(fn ($id) => (int) $id)->all());

        return $students->map(function ($student) use ($inscriptions, $planifications, $cooperativePlanification, $isPublicSchool, $typePlanification, $anneeId, $trancheService, $subventionnes, $paidByStudentAndPlan) {
            $inscription = $inscriptions->get($student->id_eleve);
            $planification = $inscription ? $planifications->get($inscription->id_planification) : null;
            $prisEnChargeEtat = isset($subventionnes[(int) $student->id_eleve]);

            if ($prisEnChargeEtat) {
                return (object) [
                    'eleve' => $student,
                    'planification' => null,
                    'montant_total' => 0.0,
                    'montant_deja_paye' => 0.0,
                    'reste_a_payer' => 0.0,
                    'parents' => $student->parents,
                    'tranche' => null,
                    'a_payer_maintenant' => 0.0,
                    'pris_en_charge_etat' => true,
                    'cas_social' => null,
                    'row_class' => '',
                ];
            }

            if (!$planification && $isPublicSchool) {
                $planification = $cooperativePlanification;
            }
            // Élève sans formule de cette classe (aucune, ou celle d'une autre classe après un changement) :
            // la seule formule possible de la classe pour l'onglet choisi ; sinon il est signalé, pas caché en silence.
            $formuleDeduite = false;
            if (!$planification && !$isPublicSchool) {
                $possibles = $planifications->filter(fn ($p) => $this->legacyPlanType($p->motif) !== 'cooperative'
                    && $this->legacyPlanMatchesType($p->motif, $typePlanification));
                if ($possibles->count() === 1) {
                    $planification = $possibles->first();
                    $formuleDeduite = true;
                } else {
                    if ($possibles->isNotEmpty()) {
                        $this->elevesSansFormule[] = trim($student->prenom_eleve . ' ' . $student->nom_eleve);
                    }

                    return null;
                }
            }
            if (!$planification || !$this->legacyPlanMatchesType($planification->motif, $typePlanification)) {
                return null;
            }

            // Cas social « Autre » : le frais fixé par l'école remplace la formule.
            $casSocial = \App\Support\CasSocial::aUnFrais($inscription) && (int) $inscription->id_planification === (int) $planification->id_planification;
            $total = \App\Support\CasSocial::montantPourLigne($planification, $inscription);
            $paid = $planification
                ? (float) ($paidByStudentAndPlan->get((int) $student->id_eleve, collect())->get((int) $planification->id_planification, 0.0))
                : 0.0;
            $remaining = max(0, $total - $paid);
            if ($remaining <= 0) {
                return null;
            }

            // Les tranches de la formule ne valent plus pour un montant réduit.
            $tranche = $casSocial ? null : $trancheService->summarize($planification, $paid);

            return (object) [
                'eleve' => $student,
                'planification' => $planification,
                'montant_total' => $total,
                'montant_deja_paye' => $paid,
                'reste_a_payer' => $remaining,
                'parents' => $student->parents,
                'tranche' => $tranche,
                // Pour une formule par tranche, on propose par defaut de solder
                // la tranche en cours (le caissier peut saisir plus).
                'a_payer_maintenant' => min($remaining, (float) ($tranche['courante']['reste'] ?? $remaining)),
                // Frais payés en totalité par l'État : pas de paiement parent.
                'pris_en_charge_etat' => false,
                'formule_deduite' => $formuleDeduite,
                'cas_social' => $casSocial ? $inscription->cas_social_nature : null,
                'row_class' => $tranche
                    ? $trancheService->delayClass($tranche)
                    : $this->legacyPaymentDelayClass($planification),
            ];
        })->filter()->values();
    }

    protected function legacyRemainingForPlan(int $eleveId, Planification $planification, int $anneeId, ?string $date = null): float
    {
        $paid = $this->legacyPaidForPlan($eleveId, $planification, $anneeId, $date);

        return max(0, \App\Support\CasSocial::montantDu($planification, $eleveId, $anneeId) - $paid);
    }

    private function legacyPaidForPlan(int $eleveId, Planification $planification, int $anneeId, ?string $date = null): float
    {
        $query = Paiement::where('id_eleve', $eleveId)
            ->where('id_planification', $planification->id_planification)
            ->where('id_annee', $anneeId)
            ->where(function ($q) {
                $q->whereNull('statut')->orWhere('statut', 'valide');
            });

        return (float) $query->sum(DB::raw('COALESCE(montant_paye, montant, 0)'));
    }

    private function legacyPlanMatchesType(?string $motif, string $typePlanification): bool
    {
        if (trim($typePlanification) === '') {
            return true;
        }

        return $this->legacyPlanType($motif) === $this->legacyPlanType($typePlanification);
    }

    private function legacyPlanType(?string $value): string
    {
        $value = strtolower(trim((string) $value));
        if (str_contains($value, 'mensuel')) {
            return 'mensuel';
        }
        if (str_contains($value, 'trimestr')) {
            return 'trimestriel';
        }
        if (str_contains($value, 'tranche')) {
            return 'tranche';
        }
        if (str_contains($value, 'cooper') || str_contains($value, 'coop')) {
            return 'cooperative';
        }
        if (str_contains($value, 'annuel')) {
            return 'annuel';
        }

        return $value;
    }

    private function legacyPaymentDelayClass(Planification $planification): string
    {
        if (!$planification->date_fin) {
            return '';
        }

        $end = \Illuminate\Support\Carbon::parse($planification->date_fin)->endOfDay();
        if (now()->greaterThan($end)) {
            return 'table-danger';
        }
        if (now()->diffInDays($end, false) <= 7) {
            return 'table-warning';
        }

        return '';
    }

    protected function isPublicSchool(?Ecole $ecole): bool
    {
        return (bool) $ecole?->estPublique();
    }

    protected function refuseSubventionsForPublicSchool(int $idEcole): ?\Illuminate\Http\RedirectResponse
    {
        if (!$this->isPublicSchool(Ecole::find($idEcole))) {
            return null;
        }

        return redirect()->route('finances.paiements')
            ->with('error', __('finances.subventions_non_applicables_public'));
    }

    protected function resolveLegacyPayer(Eleve $eleve, $parentId, ?string $otherName, ?string $otherPhone): array
    {
        return app(PaiementGroupeService::class)->payeur($eleve, $parentId, $otherName, $otherPhone);
    }

    /** L'élève appartient à l'école en cours (sinon : page introuvable, rien n'est révélé). */
    protected function eleveDeLEcole(int $id): Eleve
    {
        $user = Auth::user();
        $query = Eleve::query()->whereKey($id);
        if ($user?->droit !== 'SupAdmin' || session('idEcole')) {
            $query->where('id_ecole', (int) session('idEcole'));
        }

        return $query->firstOrFail();
    }

    protected function canValidateDecaissement(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        return $user->droit === 'SupAdmin'
            || $user->droit === 'Admin'
            || $user->userHasPermission('decaissements_validation');
    }

    protected function notifyDecaissementValidators(Decaissement $decaissement): void
    {
        if (!SchemaExiste::table('app_notifications')) {
            return;
        }

        $caisse = $decaissement->caisse;
        if (!$caisse) {
            return;
        }

        $validators = User::with('permissions')
            ->where('idEcole', $caisse->id_ecole)
            ->where('statut', 1)
            ->where('idUtilisateur', '!=', Auth::id())
            ->get()
            ->filter(fn ($user) => $this->canValidateDecaissement($user));

        foreach ($validators as $validator) {
            $alreadyNotified = AppNotification::where('user_id', $validator->idUtilisateur)
                ->whereNull('read_at')
                ->where('type', 'decaissement_validation')
                ->where(function ($query) use ($decaissement) {
                    $query->where('data->id_decaissement', $decaissement->id_decaissement)
                        ->orWhere('link', route('finances.depenses', [], false) . '#decaissement-' . $decaissement->id_decaissement);
                })
                ->exists();

            if ($alreadyNotified) {
                continue;
            }

            AppNotification::create([
                'user_id' => $validator->idUtilisateur,
                'type' => 'decaissement_validation',
                'title' => 'Dépense à valider',
                'message' => 'Une sortie de caisse de '
                    . \App\Support\Devise::format((float) $decaissement->montant_decaissement)
                    . ' attend votre validation.',
                'link' => route('finances.depenses', [], false) . '#decaissement-' . $decaissement->id_decaissement,
                'data' => [
                    'id_decaissement' => $decaissement->id_decaissement,
                    'id_caisse' => $decaissement->id_caisse,
                    'montant' => (float) $decaissement->montant_decaissement,
                ],
            ]);
        }
    }

    /** Bénéficiaires et parts déjà reçues, sans créance calculée par formule. */
    private function stateSubventionRows(?int $anneeId, ?int $classeId = null)
    {
        $idEcole = (int) session('idEcole');
        $subventions = DB::table('subvention_etat_eleve')
            ->where('id_ecole', $idEcole)
            ->when($anneeId, fn ($query) => $query->where('id_annee', $anneeId))
            ->when($classeId, fn ($query) => $query->where('id_classe', $classeId))
            ->get();

        if ($subventions->isEmpty()) {
            return collect();
        }

        $eleveIds = $subventions->pluck('id_eleve')->unique()->all();
        $anneeIds = $subventions->pluck('id_annee')->unique()->all();
        $classeIds = $subventions->pluck('id_classe')->unique()->all();

        $eleves = Eleve::withoutGlobalScopes()->whereIn('id_eleve', $eleveIds)->get()->keyBy('id_eleve');
        $classes = Classe::withoutGlobalScopes()->whereIn('id_classe', $classeIds)->get()->keyBy('id_classe');
        $annees = AnneeScolaire::whereIn('id_anneeScolaire', $anneeIds)->get()->keyBy('id_anneeScolaire');
        $partsRecues = DB::table('paiement')
            ->where('idEcole', $idEcole)
            ->where('mode_reglement', 'virement_etat')
            ->whereIn('id_eleve', $eleveIds)
            ->whereIn('id_annee', $anneeIds)
            ->where(fn ($query) => $query->whereNull('statut')->orWhere('statut', 'valide'))
            ->selectRaw('id_eleve, id_annee, SUM(COALESCE(montant_paye, montant, 0)) as montant_recu')
            ->groupBy('id_eleve', 'id_annee')
            ->get()
            ->keyBy(fn ($payment) => $payment->id_eleve . '-' . $payment->id_annee);

        return $subventions->map(function ($subvention) use ($eleves, $classes, $annees, $partsRecues) {
            $part = $partsRecues->get($subvention->id_eleve . '-' . $subvention->id_annee);
            $montantRecu = (float) ($part->montant_recu ?? 0);
            return (object) [
                'eleve' => $eleves->get($subvention->id_eleve),
                'classe' => $classes->get($subvention->id_classe),
                'annee' => $annees->get($subvention->id_annee),
                'id_annee' => (int) $subvention->id_annee,
                'planification' => null,
                'libelle' => null,
                'montant_prevu' => 0.0,
                'deja_paye' => $montantRecu,
                'reste' => 0.0,
            ];
        })->filter()->sortBy([
            fn ($a, $b) => $a->id_annee <=> $b->id_annee,
            fn ($a, $b) => strcmp((string) ($a->classe?->nom_classe ?? ''), (string) ($b->classe?->nom_classe ?? '')),
            fn ($a, $b) => strcmp((string) ($a->eleve?->nom_eleve ?? ''), (string) ($b->eleve?->nom_eleve ?? '')),
            fn ($a, $b) => strcmp((string) ($a->eleve?->prenom_eleve ?? ''), (string) ($b->eleve?->prenom_eleve ?? '')),
        ])->values();
    }

    private function nextSubventionReference(): string
    {
        return 'SUBV-ETAT-' . now()->format('Ymd-His');
    }

    protected function getOwnedCaisse(int $id): Caisse
    {
        return Caisse::where('id_ecole', session('idEcole'))->findOrFail($id);
    }

    private function currentSchoolYear(): AnneeScolaire
    {
        return AnneeScolaire::whereDate('date_debut', '<=', now())
            ->whereDate('date_fin', '>=', now())
            ->firstOrFail();
    }

    protected function nextPaiementReference(): string
    {
        $lastReference = Paiement::where('reference', 'like', 'PAIEMENT-%')
            ->orderByDesc('id_paiement')
            ->value('reference');

        $lastNumber = 0;
        if ($lastReference && preg_match('/^PAIEMENT-(\d+)$/', $lastReference, $matches)) {
            $lastNumber = (int) $matches[1];
        }

        return 'PAIEMENT-' . str_pad((string) ($lastNumber + 1), 3, '0', STR_PAD_LEFT);
    }

    protected function ensurePermission(string $permission): void
    {
        $user = Auth::user();
        if (!$user) {
            abort(401);
        }
        if ($user->droit !== 'SupAdmin' && !$user->userHasPermission($permission)) {
            abort(403, 'Permission insuffisante.');
        }
    }

    private function authorizePaymentReceipt(Paiement $paiement): void
    {
        $user = Auth::user();
        if (!$user) {
            abort(401);
        }

        if ($user->droit === 'SupAdmin' || $user->userHasPermission('paiements_apercu')) {
            return;
        }

        if ($user->droit === 'parent') {
            $parentId = $user->id_parent ?: $user->parent?->id_parent;
            if ($parentId && $paiement->eleve?->parents()->where('parents.id_parent', $parentId)->exists()) {
                return;
            }
        }

        abort(403, 'Permission insuffisante.');
    }

    protected function ensureAnyPermission(array $permissions): void
    {
        $user = Auth::user();
        if (!$user) {
            abort(401);
        }
        if ($user->droit === 'SupAdmin') {
            return;
        }
        foreach ($permissions as $permission) {
            if ($user->userHasPermission($permission)) {
                return;
            }
        }

        abort(403, 'Permission insuffisante.');
    }
}
