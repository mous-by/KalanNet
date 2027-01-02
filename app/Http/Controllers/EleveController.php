<?php

namespace App\Http\Controllers;

use App\Support\SchemaExiste;
use App\Models\Eleve;
use App\Models\Classe;
use App\Models\AnneeScolaire;
use App\Models\Ecole;
use App\Models\Paiement;
use App\Models\User;
use App\Support\ExamenNational;
use Barryvdh\DomPDF\Facade\Pdf;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use App\Support\Ordres;

class EleveController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizePermission('eleves_apercu');
        $idEcole = session('idEcole');
        
        $annees = AnneeScolaire::orderByDesc('date_debut')->orderByDesc('id_anneeScolaire')->get();
        // Année affichée (barre du haut) présélectionnée ; les classes proposées sont celles de l'année choisie.
        // Valeurs non numériques (tableau, texte) ignorées.
        foreach (['id_annee', 'id_classe'] as $champ) {
            if ($request->has($champ) && !is_scalar($request->input($champ))) {
                $request->merge([$champ => null]);
            }
        }
        if (!$request->has('id_annee')) {
            $request->merge(['id_annee' => \App\Support\AnneeAffichee::id($idEcole ? (int) $idEcole : null)]);
        }
        $anneeChoisie = $request->filled('id_annee') ? $annees->firstWhere('id_anneeScolaire', (int) $request->id_annee) : null;
        $classes = \App\Support\ClassesAnnee::filtrer(Classe::where('idEcole', $idEcole)->get(), $anneeChoisie);

        $showList = $request->filled('id_classe') && $request->filled('id_annee');
        $eleves = collect();

        if (!$showList) {
            return view('eleves.index', compact('eleves', 'classes', 'annees', 'showList'));
        }

        $query = Eleve::where('id_ecole', $idEcole)
            ->where('etat_dossier', 0)
            ->with('classe')
            ->where('id_classe', $request->id_classe)
            ->where('id_annee', $request->id_annee);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('nom_eleve', 'LIKE', "%{$search}%")
                    ->orWhere('prenom_eleve', 'LIKE', "%{$search}%")
                    ->orWhere('matricule', 'LIKE', "%{$search}%");
            });
        }

        $eleves = $query->orderBy('nom_eleve')->orderBy('prenom_eleve')
            ->get();

        return view('eleves.index', compact('eleves', 'classes', 'annees', 'showList'));
    }

    public function show($id)
    {
        $user = Auth::user();
        $query = Eleve::with(['classe', 'ecole', 'parents', 'plansPaiement.echeances'])
            ->where('id_ecole', session('idEcole'));

        if ($user?->droit === 'parent') {
            $parentId = $user->id_parent ?: $user->parent?->id_parent;
            if (!$parentId) {
                abort(403, 'Aucun profil parent n’est lié à ce compte.');
            }
            $query->whereHas('parents', fn ($parentQuery) => $parentQuery->where('parents.id_parent', $parentId));
        } elseif (!$this->canOpenStudentDossiers($user)) {
            abort(403, 'Permission insuffisante.');
        }

        $eleve = $query->findOrFail($id);
        $annee = AnneeScolaire::where('id_anneeScolaire', $eleve->id_annee)->first();
        $paiements = Paiement::where('idEcole', session('idEcole'))
            ->where('id_eleve', $eleve->id_eleve)
            ->latest('date_paiement')
            ->get();
        $paiementsRecents = $paiements->take(8);
        $paymentSummary = $this->studentPaymentSummary($eleve, $paiements);
        $echeancesResume = $this->studentEcheancesResume($eleve, $paiements);
        $evaluationsRecentes = $this->studentRecentEvaluations($eleve);
        $moyennes = $this->studentMoyennes($eleve);
        $transferts = $this->studentTransfers($eleve);
        $dossierAlerts = $this->studentDossierAlerts($eleve, $paymentSummary, $echeancesResume);

        return view('eleves.show', compact(
            'eleve',
            'annee',
            'paiementsRecents',
            'paymentSummary',
            'echeancesResume',
            'evaluationsRecentes',
            'moyennes',
            'transferts',
            'dossierAlerts'
        ));
    }

    public function dossiers(Request $request)
    {
        $user = Auth::user();
        if ($user?->droit === 'parent') {
            return redirect()->route('dashboard');
        }
        if (!$this->canOpenStudentDossiers($user)) {
            abort(403, 'Permission insuffisante.');
        }

        $idEcole = session('idEcole');
        $classes = \App\Support\ClassesAnnee::pourListe(Classe::where('idEcole', $idEcole)->orderBy('nom_classe')->get(), $request->input('id_classe'), $request->input('id_annee'));
        $annees = AnneeScolaire::orderByDesc('id_anneeScolaire')->get();
        $status = $request->get('status', 'actifs');
        $showList = $request->filled('id_classe') && $request->filled('id_annee');
        $eleves = collect();

        if (!$showList) {
            return view('eleves.dossiers', compact('eleves', 'classes', 'annees', 'status', 'showList'));
        }

        $query = Eleve::with(['classe', 'parents'])
            ->where('id_ecole', $idEcole);

        if ($status === 'transferes') {
            $query->where('etat_dossier', 1);
        } elseif ($status === 'retires') {
            $query->where('etat_dossier', 2);
        } elseif ($status === 'diplomes') {
            $query->where('etat_dossier', 3);
        } else {
            $query->where('etat_dossier', 0);
        }

        if ($request->filled('id_classe')) {
            $query->where('id_classe', $request->id_classe);
        }

        if ($request->filled('id_annee')) {
            $query->where('id_annee', $request->id_annee);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('nom_eleve', 'LIKE', "%{$search}%")
                    ->orWhere('prenom_eleve', 'LIKE', "%{$search}%")
                    ->orWhere('matricule', 'LIKE', "%{$search}%");
            });
        }

        $eleves = $query->orderBy('nom_eleve')->orderBy('prenom_eleve')
            ->paginate(20)
            ->withQueryString();

        return view('eleves.dossiers', compact('eleves', 'classes', 'annees', 'status', 'showList'));
    }

    public function edit($id)
    {
        $this->authorizePermission('eleves_modification');
        $eleve = Eleve::where('id_ecole', session('idEcole'))->findOrFail($id);
        $classes = \App\Support\ClassesAnnee::pourListe(Classe::where('idEcole', session('idEcole'))->orderBy('nom_classe')->get(), $eleve->id_classe);
        $annees = AnneeScolaire::orderByDesc('id_anneeScolaire')->get();
        $matieresLv2 = \App\Models\Matiere::lv2()->with('ordres')->orderBy('nom_matiere')->get();
        $ecolePublique = (bool) \App\Models\Ecole::find(session('idEcole'))?->estPublique();
        $casSocialLigne = $eleve->id_annee ? \App\Support\CasSocial::ligne((int) $eleve->id_eleve, (int) $eleve->id_annee) : null;
        // Formules de la classe, proposées si l'élève n'en a pas (par exemple s'il n'est plus subventionné).
        $formules = !$ecolePublique && $eleve->id_classe && $eleve->id_annee
            ? \App\Models\Planification::where('id_classe', $eleve->id_classe)->where('id_annee', $eleve->id_annee)->orderBy('motif')->get() : collect();
        $formuleActuelle = $eleve->id_annee ? DB::table('ligne_inscription')->where('id_eleve', $eleve->id_eleve)->where('id_annee', $eleve->id_annee)->value('id_planification') : null;

        return view('eleves.form', compact('eleve', 'classes', 'annees', 'matieresLv2', 'ecolePublique', 'casSocialLigne', 'formules', 'formuleActuelle'));
    }

    public function update(Request $request, $id)
    {
        $this->authorizePermission('eleves_modification');
        $eleve = Eleve::where('id_ecole', session('idEcole'))->findOrFail($id);
        $data = $request->validate([
            'prenom_eleve' => 'required|string|max:255',
            'nom_eleve' => 'required|string|max:255',
            'matricule' => 'nullable|string|max:50',
            'genre_eleve' => 'required|string|in:Masculin,Féminin',
            'date_naissance' => ['nullable', 'string', 'max:30', \App\Support\DateNaissance::regle()],
            'lieu_naiss' => 'nullable|string|max:255',
            'annee_def' => 'nullable|integer|between:1980,'.(date('Y') + 1),
            'adresse_eleve' => 'nullable|string|max:255',
            ...\App\Support\CasSocial::regles(),
            'mode_paiement' => 'nullable|string|max:255',
            'statut_paiement' => 'nullable|string|in:normal,subventionne,boursier,gratuit',
            'id_planification' => 'nullable|integer',
            'id_classe' => 'required|integer|exists:classe,id_classe',
            'id_annee' => 'required|integer|exists:anneescolaire,id_anneeScolaire',
            'date_inscription' => 'nullable|date',
            'id_matiere_lv2' => ['nullable', 'integer', Rule::exists('matiere', 'id_matiere')->where('est_lv2', true)],
            ...\App\Support\PhotoEleve::regles(false),
            // Formation modulaire (ETP) : champs de la fiche prévus au cahier des charges.
            'etp' => 'nullable|array',
            'etp.def_lieu' => 'nullable|string|max:120',
            'etp.def_numero_place' => 'nullable|string|max:30',
            'etp.reoriente' => 'nullable|boolean',
            'etp.etablissement_origine' => 'nullable|string|max:190',
            'etp.cap_origine' => 'nullable|string|max:190',
            'etp.exclusion_motif' => 'nullable|string|max:255',
            'etp.exclusion_annee' => 'nullable|integer|between:1980,'.(date('Y') + 1),
            'etp.pere_prenom' => 'nullable|string|max:120',
            'etp.mere_nom_prenom' => 'nullable|string|max:190',
        ], \App\Support\CasSocial::messages());

        $classe = Classe::where('idEcole', session('idEcole'))->findOrFail($data['id_classe']);
        if ($request->has('etp')) {
            $etp = $data['etp'] ?? [];
            DB::table('eleves_etp')->updateOrInsert(['id_eleve' => $eleve->id_eleve], [
                'id_ecole' => $eleve->id_ecole,
                'def_lieu' => $etp['def_lieu'] ?? null,
                'def_numero_place' => $etp['def_numero_place'] ?? null,
                'reoriente' => !empty($etp['reoriente']),
                'etablissement_origine' => $etp['etablissement_origine'] ?? null,
                'cap_origine' => $etp['cap_origine'] ?? null,
                'exclusion_motif' => $etp['exclusion_motif'] ?? null,
                'exclusion_annee' => $etp['exclusion_annee'] ?? null,
                'updated_at' => now(),
            ] + (\App\Support\SchemaExiste::colonne('eleves_etp', 'pere_prenom') ? [
                'pere_prenom' => $etp['pere_prenom'] ?? null,
                'mere_nom_prenom' => $etp['mere_nom_prenom'] ?? null,
            ] : []));
        }

        // La LV2 ne concerne que le secondaire (champ masqué sinon).
        if (!\App\Support\Lv2::classeConcernee($classe)) {
            $data['id_matiere_lv2'] = null;
        }
        if (!empty($data['id_matiere_lv2'])) {
            $this->ensureMatiereLv2CompatibleWithClasse((int) $data['id_matiere_lv2'], $classe);
        }

        // Ecole publique : jamais de subvention. Sinon, « subventionné » est
        // réservé aux classes du secondaire (l'État paie alors tous les frais).
        $statutPaiement = \App\Models\Ecole::find(session('idEcole'))?->estPublique() ? 'normal' : ($data['statut_paiement'] ?? 'normal');
        if ($statutPaiement === 'subventionne' && !\App\Support\SubventionEtat::classeEligible($classe)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'statut_paiement' => __('eleves.statut_subventionne_non_eligible'),
            ]);
        }

        // Cas social « Autre » : frais de l'année à la place de la formule
        // (pas pour un élève subventionné ni pour une école publique).
        $ligneAnnee = \App\Support\CasSocial::ligne((int) $eleve->id_eleve, (int) $data['id_annee']);
        [$casSocial, $casSocialNature, $casSocialMontant] = \App\Support\CasSocial::depuisFormulaire(
            $data,
            $statutPaiement !== 'subventionne' && !\App\Models\Ecole::find(session('idEcole'))?->estPublique() && $ligneAnnee?->id_planification
        );
        \App\Support\CasSocial::verifierMontant($casSocialMontant, $ligneAnnee?->id_planification ? (int) $ligneAnnee->id_planification : null, (int) $eleve->id_eleve, (int) $data['id_annee']);

        $eleve->update([
            'prenom_eleve' => $data['prenom_eleve'],
            'nom_eleve' => $data['nom_eleve'],
            'matricule' => $data['matricule'] ?: $eleve->matricule,
            'genre_eleve' => $data['genre_eleve'],
            'date_naissance' => \App\Support\DateNaissance::normaliser($data['date_naissance'] ?? null),
            'lieu_naiss' => $data['lieu_naiss'] ?: 'Non renseigné',
            'annee_def' => $data['annee_def'] ?? null,
            'adresse_eleve' => $data['adresse_eleve'] ?? null,
            'cas_social' => $casSocial,
            'mode_paiement' => $data['mode_paiement'] ?? null,
            'statut_paiement' => $statutPaiement,
            'id_classe' => $data['id_classe'],
            'id_annee' => $data['id_annee'],
            'date_inscription' => $data['date_inscription'] ?? $eleve->date_inscription,
            'id_matiere_lv2' => array_key_exists('id_matiere_lv2', $data) ? $data['id_matiere_lv2'] : $eleve->id_matiere_lv2,
        ]);

        if ($statutPaiement === 'subventionne') {
            DB::table('ligne_inscription')
                ->where('id_eleve', $eleve->id_eleve)
                ->where('id_classe', $data['id_classe'])
                ->where('id_annee', $data['id_annee'])
                ->update(['id_planification' => null, 'montant_cas_social' => null]);
        }

        \App\Support\SubventionEtat::synchroniser($eleve->fresh());
        \App\Support\CasSocial::enregistrer((int) $eleve->id_eleve, (int) $data['id_annee'], $casSocialNature, $casSocialMontant);
        $avisFormule = $statutPaiement === 'subventionne' || \App\Models\Ecole::find(session('idEcole'))?->estPublique()
            ? null : $this->attribuerFormuleSiAbsente($eleve->fresh(), isset($data['id_planification']) ? (int) $data['id_planification'] : null);

        if ($request->hasFile('photo')) {
            \App\Support\PhotoEleve::enregistrer($eleve->fresh(), $request->file('photo'));
        }

        return redirect()->route('eleves.index')->with('success', 'Élève modifié avec succès.'.($avisFormule && $avisFormule[0] ? ' '.$avisFormule[1] : ''))
            ->with('error', $avisFormule && !$avisFormule[0] ? $avisFormule[1] : null);
    }

    /**
     * Élève payé par la famille sans formule pour l'année (par exemple qui n'est plus subventionné) : la formule choisie
     * dans la fiche, ou la seule formule de sa classe, lui est attribuée pour qu'il apparaisse dans les paiements.
     *
     * @return array{0: bool, 1: string}|null [attribuée ?, message] ; null s'il avait déjà une formule
     */
    private function attribuerFormuleSiAbsente(Eleve $eleve, ?int $choix): ?array
    {
        if (!$eleve->id_classe || !$eleve->id_annee || \App\Support\SubventionEtat::estPrisEnCharge((int) $eleve->id_eleve, (int) $eleve->id_annee)) {
            return null;
        }
        $ligne = DB::table('ligne_inscription')->where('id_eleve', $eleve->id_eleve)->where('id_annee', $eleve->id_annee)->first();
        if ($ligne?->id_planification) {
            return null;
        }
        $formules = \App\Models\Planification::where('id_classe', $eleve->id_classe)->where('id_annee', $eleve->id_annee)->get();
        $formule = $choix ? $formules->firstWhere('id_planification', $choix) : ($formules->count() === 1 ? $formules->first() : null);
        if (!$formule) {
            return [false, __('eleves.formule_a_choisir')];
        }
        if ($ligne) {
            DB::table('ligne_inscription')->where('id_inscription', $ligne->id_inscription)
                ->update(['id_classe' => $eleve->id_classe, 'id_planification' => $formule->id_planification]);
        } else {
            DB::table('ligne_inscription')->insert(['id_eleve' => $eleve->id_eleve, 'id_classe' => $eleve->id_classe, 'id_annee' => $eleve->id_annee,
                'id_planification' => $formule->id_planification, 'date_inscription' => $eleve->date_inscription ?: now()->toDateString()]);
        }

        return [true, __('eleves.formule_attribuee', ['formule' => $formule->motif])];
    }

    /**
     * Ajoute ou change la photo d'un élève déjà inscrit (fiche, « Photos de la classe », application mobile).
     * Réponse JSON pour l'API et les envois AJAX, retour à la page sinon.
     */
    public function updatePhoto(Request $request, $id)
    {
        $this->authorizePermission('eleves_modification');
        $eleve = Eleve::where('id_ecole', session('idEcole'))->findOrFail($id);
        $request->validate(\App\Support\PhotoEleve::regles());

        $image = \App\Support\PhotoEleve::enregistrer($eleve, $request->file('photo'));

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'message' => __('eleves.photo_enregistree'),
                'image' => $image,
                'image_url' => \App\Support\PhotoEleve::url($image),
            ]);
        }

        return back()->with('success', __('eleves.photo_enregistree'));
    }

    /** « Photos de la classe » : les élèves d'une classe, ceux sans photo d'abord, photo prise ou choisie un par un. */
    /**
     * Date d'inscription de toute une classe (ou des élèves cochés) : utile après un import fait avec la date du jour.
     * La fiche de l'élève et son inscription de l'année sont mises à jour ; les paiements ne changent pas.
     */
    public function dateInscriptionClasse(Request $request)
    {
        $this->authorizePermission('eleves_modification');
        $data = $request->validate([
            'id_classe' => 'required|integer',
            'id_annee' => 'required|integer|exists:anneescolaire,id_anneeScolaire',
            'date_inscription' => 'required|date_format:Y-m-d|after:2000-01-01|before_or_equal:'.now()->addYear()->toDateString(),
            'eleves' => 'nullable|string|max:20000',
        ]);
        Classe::where('idEcole', session('idEcole'))->findOrFail($data['id_classe']);
        $choisis = array_values(array_filter(array_map('intval', explode(',', (string) ($data['eleves'] ?? '')))));

        $ids = Eleve::where('id_ecole', session('idEcole'))->where('etat_dossier', 0)
            ->where('id_classe', $data['id_classe'])->where('id_annee', $data['id_annee'])
            ->when($choisis !== [], fn ($q) => $q->whereIn('id_eleve', $choisis))
            ->pluck('id_eleve');
        if ($ids->isEmpty()) {
            return redirect()->route('eleves.index', ['id_classe' => $data['id_classe'], 'id_annee' => $data['id_annee']])->with('error', 'Aucun élève à modifier.');
        }
        DB::transaction(function () use ($ids, $data) {
            Eleve::whereIn('id_eleve', $ids)->update(['date_inscription' => $data['date_inscription']]);
            DB::table('ligne_inscription')->whereIn('id_eleve', $ids)->where('id_annee', $data['id_annee'])
                ->update(['date_inscription' => $data['date_inscription']]);
        });

        return redirect()->route('eleves.index', ['id_classe' => $data['id_classe'], 'id_annee' => $data['id_annee']])->with('success', 'Date d\'inscription enregistrée pour '.$ids->count().' élève(s) : '
            .\Carbon\Carbon::parse($data['date_inscription'])->format('d/m/Y').'.');
    }

    public function photos(Request $request)
    {
        $this->authorizePermission('eleves_modification');
        $idEcole = session('idEcole');
        $classes = \App\Support\ClassesAnnee::pourListe(Classe::where('idEcole', $idEcole)->orderBy('nom_classe')
            ->get(['id_classe', 'nom_classe', 'idEcole', 'mode_evaluation', 'promotion', 'id_cycle']), $request->query('classe'));
        $classe = $request->filled('classe') ? $classes->firstWhere('id_classe', $request->integer('classe')) : null;

        $eleves = $classe ? $this->elevesPourPhotos($idEcole, (int) $classe->id_classe) : collect();

        return view('eleves.photos', compact('classes', 'classe', 'eleves'));
    }

    /** Élèves actifs d'une classe, sans photo d'abord, puis par nom. */
    protected function elevesPourPhotos($idEcole, int $idClasse)
    {
        return Eleve::where('id_ecole', $idEcole)->where('id_classe', $idClasse)->where('etat_dossier', 0)
            ->orderBy('nom_eleve')->orderBy('prenom_eleve')
            ->get(['id_eleve', 'prenom_eleve', 'nom_eleve', 'matricule', 'image'])
            ->each(function ($eleve) {
                $eleve->sans_photo = \App\Support\PhotoEleve::manquante($eleve->image);
                $eleve->image_url = \App\Support\PhotoEleve::url($eleve->image);
            })
            ->sortByDesc('sans_photo')->values();
    }

    /**
     * Une langue LV2 n'a de sens que pour les ordres d'enseignement ou elle
     * est proposee (Secondaire Generale / Secondaire Technique et
     * Professionnel) — meme mapping slug -> libellé que
     * ClasseController::ordreMatiereMap(). Protected : partagee avec
     * Api\V1\EleveController (heritage) et dupliquee dans
     * InscriptionController (classe independante, pas d'heritage).
     */
    protected function ensureMatiereLv2CompatibleWithClasse(int $idMatiereLv2, Classe $classe): void
    {
        $map = [
            'jardin' => 'Jardin',
            'fondamentale1' => 'Fondamentale I',
            'fondamentale2' => 'Fondamentale II',
            'secondairegenerale' => 'Secondaire Generale',
            'secondairetechniqueetprofessionnel' => 'Secondaire Technique et Professionnel',
            'secondaire' => 'Secondaire Generale',
            'technique' => 'Secondaire Technique et Professionnel',
        ];
        $ordreLabel = $map[$classe->ordreEnseignement] ?? $classe->ordreEnseignement;

        $compatible = DB::table('matiere_ordre')
            ->where('id_matiere', $idMatiereLv2)
            ->where('ordre_enseignement', $ordreLabel)
            ->exists();

        if (!$compatible) {
            throw ValidationException::withMessages([
                'id_matiere_lv2' => "Cette langue LV2 n'est pas proposée pour cette classe.",
            ]);
        }
    }

    public function destroy($id)
    {
        $this->authorizePermission('eleves_supprimer');
        $eleve = Eleve::where('id_ecole', session('idEcole'))->findOrFail($id);
        $eleve->etat_dossier = 2;
        $eleve->save();

        return back()->with('success', 'Élève retiré de la liste active avec succès.');
    }

    public function transfer(Request $request, $id)
    {
        $this->authorizePermission('eleves_modification');
        $eleve = Eleve::where('id_ecole', session('idEcole'))->where('etat_dossier', 0)->findOrFail($id);
        $data = $request->validate([
            'motif' => 'required|string|max:255',
            'destination' => 'required|string|max:255',
            'travail' => 'nullable|string|max:255',
            'conduite' => 'required|string|max:255',
        ]);

        if (!SchemaExiste::table('transfert')) {
            return back()->with('error', 'La table des transferts n’est pas disponible.');
        }

        $transferId = DB::transaction(function () use ($eleve, $data) {
            $transferId = DB::table('transfert')->insertGetId([
                'id_eleve' => $eleve->id_eleve,
                'id_ecole' => session('idEcole'),
                'motif' => $data['motif'],
                'destination' => $data['destination'],
                'travail' => $data['travail'] ?? null,
                'conduite' => $data['conduite'],
                ...$this->transferOptionalColumns(['date_transfert' => now()]),
            ]);

            $eleve->etat_dossier = 1;
            $eleve->save();

            return $transferId;
        });

        return redirect()->route('eleves.transfer.fiche', $transferId);
    }

    public function reintegrate(Request $request, $id)
    {
        $this->authorizePermission('eleves_modification');
        $eleve = Eleve::where('id_ecole', session('idEcole'))->where('etat_dossier', 1)->findOrFail($id);
        $data = $request->validate([
            'id_classe' => 'required|integer|exists:classe,id_classe',
            'id_annee' => 'required|integer|exists:anneescolaire,id_anneeScolaire',
            'motif_retour' => 'nullable|string|max:255',
        ]);

        Classe::where('idEcole', session('idEcole'))->findOrFail($data['id_classe']);

        DB::transaction(function () use ($eleve, $data) {
            $eleve->update([
                'etat_dossier' => 0,
                'id_classe' => $data['id_classe'],
                'id_annee' => $data['id_annee'],
            ]);

            if (SchemaExiste::table('transfert')) {
                $latestTransfer = DB::table('transfert')
                    ->where('id_eleve', $eleve->id_eleve)
                    ->where('id_ecole', session('idEcole'))
                    ->when(SchemaExiste::colonne('transfert', 'date_retour'), fn ($query) => $query->whereNull('date_retour'))
                    ->orderByDesc('id_transfert')
                    ->first();

                if ($latestTransfer) {
                    $returnColumns = $this->transferOptionalColumns([
                        'date_retour' => now(),
                        'motif_retour' => $data['motif_retour'] ?: 'Réintégration',
                        'retour_effectue_par' => Auth::id(),
                    ]);

                    if (!empty($returnColumns)) {
                        DB::table('transfert')
                            ->where('id_transfert', $latestTransfer->id_transfert)
                            ->update($returnColumns);
                    }
                }
            }
        });

        return redirect()
            ->route('eleves.dossiers', ['status' => 'actifs', 'id_classe' => $data['id_classe'], 'id_annee' => $data['id_annee']])
            ->with('success', 'Élève réintégré dans la liste active.');
    }

    public function transferCertificate($id)
    {
        $user = Auth::user();
        abort_unless($this->canOpenStudentDossiers($user) || $user?->userHasPermission('eleves_modification'), 403, 'Permission insuffisante.');
        if (!SchemaExiste::table('transfert')) {
            abort(404);
        }

        $transfer = DB::table('transfert')
            ->where('id_transfert', $id)
            ->where('id_ecole', session('idEcole'))
            ->first();

        if (!$transfer) {
            abort(404);
        }

        $eleve = Eleve::with(['classe', 'ecole', 'parents'])
            ->where('id_ecole', session('idEcole'))
            ->findOrFail($transfer->id_eleve);
        $annee = AnneeScolaire::where('id_anneeScolaire', $eleve->id_annee)->first();
        $ecole = Ecole::withoutGlobalScopes()->find(session('idEcole'));

        $pdf = Pdf::loadView('pdf.eleve_transfert', compact('transfer', 'eleve', 'annee', 'ecole'))
            ->setPaper('a4', 'portrait');

        return $pdf->stream('Fiche_transfert_' . ($eleve->matricule ?: $eleve->id_eleve) . '.pdf');
    }

    public function cartes(Request $request)
    {
        abort_unless($this->canOpenStudentDossiers(Auth::user()), 403, 'Permission insuffisante.');
        $idEcole = session('idEcole');
        $classes = \App\Support\ClassesAnnee::pourListe(Classe::where('idEcole', $idEcole)->orderBy('nom_classe')->get(), $request->input('id_classe'), $request->input('id_annee'));
        $annees = AnneeScolaire::orderByDesc('id_anneeScolaire')->get();
        $showList = $request->filled('id_classe') && $request->filled('id_annee');
        $eleves = collect();

        if ($showList) {
            $eleves = $this->filteredEleves($request)->get();
        }

        // Modèle et couleurs : ceux demandés, sinon le modèle conseillé pour l'école et ses couleurs.
        $ecoleCarte = Ecole::withoutGlobalScopes()->find($idEcole);
        $modeleDefaut = \App\Support\ModelesCarte::parDefaut($ecoleCarte);
        $modeleActuel = \App\Support\ModelesCarte::normaliser($request->input('template', $modeleDefaut), $ecoleCarte);
        [$couleur1, $couleur2] = \App\Support\ModelesCarte::couleurs($modeleActuel);
        $couleur1 = $request->input('primary_color', $couleur1);
        $couleur2 = $request->input('secondary_color', $couleur2);
        $pays = Ecole::withoutGlobalScopes()->with('pays')->find($idEcole)?->pays;
        // Supérieur : la tutelle de l'enseignement supérieur (règles de la licence) au lieu du ministère de l'éducation.
        $superieur = (bool) Ecole::withoutGlobalScopes()->find($idEcole)?->estSuperieur();
        $enteteGauche = $request->input('entete_gauche', $superieur
            ? mb_strtoupper(\App\Support\Universite\ReglesLmd::lire(Ecole::withoutGlobalScopes()->find($idEcole))['tutelle'])
            : $pays?->entete_document_gauche);
        $enteteDroite = $request->input('entete_droite', $pays?->entete_document_droite);
        $ecoleCourante = Ecole::withoutGlobalScopes()->find($idEcole);
        $cachetUrl = $this->cachetPath($ecoleCourante) ? asset($ecoleCourante->cachet) : null;
        $peutGererCachet = $this->peutGererCachet();
        $donnees = compact('classes', 'annees', 'eleves', 'showList', 'modeleDefaut', 'modeleActuel', 'couleur1', 'couleur2', 'enteteGauche', 'enteteDroite', 'cachetUrl', 'peutGererCachet');

        // Classe, année ou recherche changées : seule la liste est renvoyée (la page n'est pas rechargée).
        if ($request->header('X-Cartes-Liste')) {
            return view('eleves.partials.cartes-liste', $donnees);
        }

        return view('eleves.cartes', $donnees);
    }

    public function downloadCartesPdf(Request $request)
    {
        abort_unless($this->canOpenStudentDossiers(Auth::user()), 403, 'Permission insuffisante.');
        [$eleves, $classe, $annee, $ecole] = $this->listExportData($request);

        $pdf = $this->cartesPdf($eleves, $classe, $annee, $ecole, $this->cardPrintConfig($request));
        $fichier = ($classe->estLmd() ? 'Cartes_etudiant_' : 'Cartes_scolaires_') . str_replace(' ', '_', $classe->nom_classe) . '.pdf';

        // ?imprimer=1 : affiché dans la page pour être imprimé directement.
        return $request->boolean('imprimer') ? $pdf->stream($fichier) : $pdf->download($fichier);
    }

    /**
     * Aperçu d'un modèle de carte, affiché dans la page : les premiers élèves de
     * la classe choisie, ou un élève d'exemple si aucune classe n'est choisie.
     */
    public function apercuCartes(Request $request)
    {
        abort_unless($this->canOpenStudentDossiers(Auth::user()), 403, 'Permission insuffisante.');
        $config = $this->cardPrintConfig($request);
        $eleves = collect();
        if ($request->filled('id_classe') && $request->filled('id_annee')) {
            try {
                [$eleves, $classe, $annee, $ecole] = $this->listExportData($request);
            } catch (ValidationException) {
                $eleves = collect();
            }
        }

        if ($eleves->isEmpty()) {
            $ecole = Ecole::withoutGlobalScopes()->find(session('idEcole'));
            // Exemple adapté au type d'établissement : une classe de licence pour le supérieur.
            $classe = isset($classe) ? $classe : (new Classe())->forceFill($ecole?->estSuperieur()
                ? ['nom_classe' => 'L1', 'ordreEnseignement' => Classe::ORDRE_SUPERIEUR, 'mode_evaluation' => Classe::MODE_LMD, 'niveau_lmd' => 1]
                : ['nom_classe' => '7ème année A', 'ordreEnseignement' => 'fondamentale2']);
            $annee = isset($annee) ? $annee : (AnneeScolaire::enCours() ?? (new AnneeScolaire())->forceFill(['annee' => date('Y') . '-' . (date('Y') + 1)]));
            $eleves = collect([
                ['Aminata', 'Diallo', 'Féminin', $ecole?->estSuperieur() ? '2005-03-14' : '2013-03-14', 'Bamako'],
                ['Ibrahim', 'Koné', 'Masculin', $ecole?->estSuperieur() ? '2004-11-02' : '2012-11-02', 'Ségou'],
            ])->map(fn ($e, $i) => (new Eleve())->forceFill([
                'id_eleve' => -1 - $i, 'prenom_eleve' => $e[0], 'nom_eleve' => $e[1], 'genre_eleve' => $e[2],
                'date_naissance' => $e[3], 'lieu_naiss' => $e[4], 'matricule' => 'EX-000' . ($i + 1),
            ]));
        }

        // Une page suffit pour juger du modèle.
        return $this->cartesPdf($eleves->take(6), $classe, $annee, $ecole, $config)->stream('Apercu_carte_' . $config['template'] . '.pdf');
    }

    /**
     * Cachet électronique de l'école : enregistré une fois, apposé sur les
     * cartes. Seuls l'Admin de l'école et le SupAdmin peuvent le changer.
     */
    public function enregistrerCachet(Request $request)
    {
        abort_unless($this->peutGererCachet(), 403);
        $request->validate([
            'cachet' => 'required|image|mimes:png,jpg,jpeg,webp|max:2048',
        ], [], ['cachet' => __('cartes.cachet_label')]);

        $ecole = Ecole::withoutGlobalScopes()->findOrFail(session('idEcole'));
        $dossier = public_path('images_ecoles/cachets');
        if (!\Illuminate\Support\Facades\File::exists($dossier)) {
            \Illuminate\Support\Facades\File::makeDirectory($dossier, 0755, true);
        }

        $fichier = $request->file('cachet');
        $nom = \App\Support\FichierTeleverse::nom($fichier, 'cachet_' . $ecole->idEcole . '_', \App\Support\FichierTeleverse::IMAGES, 'cachet');
        $fichier->move($dossier, $nom);
        $this->supprimerFichierCachet($ecole);
        $ecole->forceFill(['cachet' => 'images_ecoles/cachets/' . $nom])->save();

        return back()->with('success', __('cartes.cachet_enregistre'));
    }

    public function supprimerCachet()
    {
        abort_unless($this->peutGererCachet(), 403);
        $ecole = Ecole::withoutGlobalScopes()->findOrFail(session('idEcole'));
        $this->supprimerFichierCachet($ecole);
        $ecole->forceFill(['cachet' => null])->save();

        return back()->with('success', __('cartes.cachet_supprime'));
    }

    private function peutGererCachet(): bool
    {
        return in_array(Auth::user()?->droit, ['Admin', 'SupAdmin'], true) && session('idEcole');
    }

    private function supprimerFichierCachet(Ecole $ecole): void
    {
        $chemin = $this->cachetPath($ecole);
        if ($chemin && str_starts_with($chemin, public_path('images_ecoles/cachets') . DIRECTORY_SEPARATOR)) {
            \Illuminate\Support\Facades\File::delete($chemin);
        }
    }

    private function cachetPath(?Ecole $ecole): ?string
    {
        if (!$ecole || empty($ecole->cachet)) {
            return null;
        }

        $path = public_path(ltrim($ecole->cachet, '/'));

        return file_exists($path) ? $path : null;
    }

    private function cartesPdf($eleves, Classe $classe, AnneeScolaire $annee, ?Ecole $ecole, array $config)
    {
        $schoolName = $this->schoolCardName($ecole, $classe);
        $schoolLogoPath = $this->schoolLogoPath($ecole);
        // Cachet apposé seulement si l'école en a un et que la case n'est pas décochée.
        $cachetPath = $config['show_cachet'] ? $this->cachetPath($ecole) : null;
        $adminPhone = $this->schoolAdminPhone($ecole);
        $qrCodes = $this->studentQrCodes($eleves, $config, $classe, $annee, $schoolName, $adminPhone);

        return Pdf::loadView('pdf.cartes_scolaires', compact('eleves', 'classe', 'annee', 'ecole', 'config', 'qrCodes', 'schoolName', 'schoolLogoPath', 'adminPhone', 'cachetPath'))
            ->setPaper('a4', 'portrait');
    }

    public function downloadListPdf(Request $request)
    {
        $this->authorizePermission('eleves_exporter');
        [$eleves, $classe, $annee, $ecole] = $this->listExportData($request);
        $pdf = Pdf::loadView('pdf.eleves_liste', compact('eleves', 'classe', 'annee', 'ecole'));
        $pdf->setPaper('a4', 'portrait');

        return $pdf->download('Liste_eleves_' . str_replace(' ', '_', $classe->nom_classe) . '.pdf');
    }

    public function downloadListExcel(Request $request)
    {
        $this->authorizePermission('eleves_exporter');
        [$eleves, $classe, $annee, $ecole] = $this->listExportData($request);

        // Même format que le modèle d'inscription en groupe : le fichier exporté se réimporte tel quel.
        $modele = app(\App\Services\Inscriptions\ModeleInscriptionGroupe::class);
        $spreadsheet = $modele->remplir($modele->creer($ecole), $eleves);
        $spreadsheet->getProperties()->setTitle('Élèves - '.$classe->nom_classe.' - '.$annee->annee);

        return response()->streamDownload(function () use ($spreadsheet) {
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet))->save('php://output');
        }, 'Liste_eleves_' . str_replace(' ', '_', $classe->nom_classe) . '.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private function listExportData(Request $request): array
    {
        $idEcole = session('idEcole');
        $data = $request->validate([
            'id_classe' => 'required|exists:classe,id_classe',
            'id_annee' => 'required|exists:anneescolaire,id_anneeScolaire',
            'search' => 'nullable|string|max:255',
            'selected_eleves' => 'nullable|string',
        ]);

        $classe = Classe::where('idEcole', $idEcole)->findOrFail($data['id_classe']);
        $annee = AnneeScolaire::findOrFail($data['id_annee']);
        $selectedIds = collect(explode(',', $data['selected_eleves'] ?? ''))
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values();

        $query = Eleve::with(['classe', 'parents'])
            ->where('id_ecole', $idEcole)
            ->where('etat_dossier', 0)
            ->where('id_classe', $data['id_classe'])
            ->where('id_annee', $data['id_annee']);

        if ($selectedIds->isNotEmpty()) {
            $query->whereIn('id_eleve', $selectedIds);
        } elseif (!empty($data['search'])) {
            $search = $data['search'];
            $query->where(function ($q) use ($search) {
                $q->where('nom_eleve', 'LIKE', "%{$search}%")
                    ->orWhere('prenom_eleve', 'LIKE', "%{$search}%")
                    ->orWhere('matricule', 'LIKE', "%{$search}%");
            });
        }

        $eleves = $query->orderBy('nom_eleve')->orderBy('prenom_eleve')
            ->get();

        if ($eleves->isEmpty()) {
            throw ValidationException::withMessages([
                'eleves' => 'Aucun élève disponible pour générer cette exportation.',
            ]);
        }

        $ecole = Ecole::withoutGlobalScopes()->find($idEcole);

        return [$eleves, $classe, $annee, $ecole];
    }

    protected function filteredEleves(Request $request)
    {
        $query = Eleve::with(['classe', 'parents'])
            ->where('id_ecole', session('idEcole'))
            ->where('etat_dossier', 0)
            ->where('id_classe', $request->id_classe)
            ->where('id_annee', $request->id_annee);

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('nom_eleve', 'LIKE', "%{$search}%")
                    ->orWhere('prenom_eleve', 'LIKE', "%{$search}%")
                    ->orWhere('matricule', 'LIKE', "%{$search}%");
            });
        }

        return $query->orderBy('nom_eleve')->orderBy('prenom_eleve');
    }

    private function cardPrintConfig(Request $request): array
    {
        $data = $request->validate([
            'template' => ['nullable', 'string', \Illuminate\Validation\Rule::in(\App\Support\ModelesCarte::codes())],
            'primary_color' => 'nullable|string|regex:/^#[0-9A-Fa-f]{6}$/',
            'secondary_color' => 'nullable|string|regex:/^#[0-9A-Fa-f]{6}$/',
            'card_title' => 'nullable|string|max:80',
            'entete_gauche' => 'nullable|string|max:200',
            'entete_droite' => 'nullable|string|max:200',
            'signature_label' => 'nullable|string|max:80',
            'signature_image' => 'nullable|string|max:500000|regex:/^data:image\/png;base64,/',
            'show_mali_flag' => 'nullable|boolean',
            'mali_flag_style' => 'nullable|string|in:corner,watermark',
            'show_school_logo' => 'nullable|boolean',
            'show_qr' => 'nullable|boolean',
            'show_cachet' => 'nullable|boolean',
        ]);

        $ecoleCarte = Ecole::withoutGlobalScopes()->find(session('idEcole'));
        $template = \App\Support\ModelesCarte::normaliser($data['template'] ?? \App\Support\ModelesCarte::parDefaut($ecoleCarte), $ecoleCarte);
        [$couleur1, $couleur2] = \App\Support\ModelesCarte::couleurs($template);

        return [
            'template' => $template,
            'primary_color' => $data['primary_color'] ?? $couleur1,
            'secondary_color' => $data['secondary_color'] ?? $couleur2,
            'card_title' => $data['card_title'] ?? 'CARTE D’IDENTITÉ SCOLAIRE',
            // En-tête officiel : textes de la carte s'ils sont saisis, sinon ceux du pays (Configuration → Pays).
            'entete_gauche' => $data['entete_gauche'] ?? null,
            'entete_droite' => $data['entete_droite'] ?? null,
            'signature_label' => $data['signature_label'] ?? 'Directeur',
            'signature_image' => $data['signature_image'] ?? null,
            'show_mali_flag' => (bool) ($data['show_mali_flag'] ?? true),
            'mali_flag_style' => $data['mali_flag_style'] ?? 'corner',
            'show_school_logo' => (bool) ($data['show_school_logo'] ?? true),
            'show_qr' => (bool) ($data['show_qr'] ?? true),
            'show_cachet' => (bool) ($data['show_cachet'] ?? true),
        ];
    }

    private function studentQrCodes($eleves, array $config, Classe $classe, AnneeScolaire $annee, string $schoolName, ?string $adminPhone): array
    {
        if (!$config['show_qr']) {
            return [];
        }

        $builder = new Builder(writer: new PngWriter());
        $codes = [];

        foreach ($eleves as $eleve) {
            $payload = implode("\n", array_filter([
                'CARTE SCOLAIRE',
                'Ecole: ' . $schoolName,
                $adminPhone ? 'Tel: ' . $adminPhone : null,
                'Annee: ' . $annee->annee,
                'Classe: ' . $classe->nom_classe,
                'Eleve: ' . trim($eleve->prenom_eleve . ' ' . $eleve->nom_eleve),
                'Matricule: ' . ($eleve->matricule ?: 'Non renseigne'),
                'Sexe: ' . ($eleve->genre_eleve ?: 'Non renseigne'),
                'Naissance: ' . \App\Support\DateNaissance::afficher($eleve->date_naissance, 'Non renseignee'),
                $eleve->lieu_naiss ? 'Lieu: ' . $eleve->lieu_naiss : null,
            ]));
            $codes[$eleve->id_eleve] = $builder->build(
                data: $payload,
                size: 96,
                margin: 2
            )->getDataUri();
        }

        return $codes;
    }

    private function schoolCardName(?Ecole $ecole, Classe $classe): string
    {
        if (!$ecole) {
            return 'Établissement scolaire';
        }

        $ordre = strtolower((string) $classe->ordreEnseignement);
        if (!empty($ecole->nomComplexe)) {
            if (str_contains($ordre, 'fondamentale') && !empty($ecole->nomFondamental)) {
                return $ecole->nomComplexe . ' - ' . \App\Support\NomEtablissement::prefixer('École fondamentale : ', $ecole->nomFondamental);
            }
            if (str_contains($ordre, 'secondaire') && !empty($ecole->nomLycee)) {
                return $ecole->nomComplexe . ' - ' . \App\Support\NomEtablissement::prefixer('Lycée : ', $ecole->nomLycee);
            }
            if (str_contains($ordre, 'technique') && !empty($ecole->nomProfessionnel)) {
                return $ecole->nomComplexe . ' - ' . \App\Support\NomEtablissement::prefixer('École professionnelle : ', $ecole->nomProfessionnel);
            }
            return $ecole->nomComplexe;
        }

        return $ecole->nomEcole ?: 'Établissement scolaire';
    }

    private function schoolLogoPath(?Ecole $ecole): ?string
    {
        if (!$ecole || empty($ecole->logoEcole)) {
            return null;
        }

        $path = public_path(ltrim($ecole->logoEcole, '/'));

        return file_exists($path) ? $path : null;
    }

    protected function studentPaymentSummary(Eleve $eleve, $paiements): array
    {
        $plan = $eleve->plansPaiement->sortByDesc('id')->first();
        $legacyPlanifications = $this->studentLegacyPlanifications($eleve);
        $legacyMontant = $legacyPlanifications->sum(fn ($item) => (float) $item->montant_planification);
        $montantFinal = (float) ($plan?->montant_final ?? 0);
        if ($montantFinal <= 0 && $legacyMontant > 0) {
            $montantFinal = $legacyMontant;
        }
        $montantTotal = (float) ($plan?->montant_total ?? 0);
        if ($montantTotal <= 0 && $legacyMontant > 0) {
            $montantTotal = $legacyMontant;
        }
        $reduction = (float) ($plan?->reduction ?? 0);
        $montantPaye = $paiements
            ->filter(fn ($paiement) => ($paiement->statut ?? '') !== 'annule')
            ->sum(fn ($paiement) => (float) ($paiement->montant_paye ?? $paiement->montant ?? 0));
        $reste = max(0, $montantFinal - $montantPaye);
        $progress = $montantFinal > 0 ? min(100, round(($montantPaye / $montantFinal) * 100)) : 0;

        return [
            'plan' => $plan,
            'legacy_planifications' => $legacyPlanifications,
            'montant_total' => $montantTotal,
            'reduction' => $reduction,
            'montant_final' => $montantFinal,
            'montant_paye' => $montantPaye,
            'reste' => $reste,
            'progress' => $progress,
            'statut' => $reste <= 0 && $montantFinal > 0 ? 'Soldé' : ($montantPaye > 0 ? 'En cours' : 'Non démarré'),
        ];
    }

    protected function studentEcheancesResume(Eleve $eleve, $paiements): array
    {
        $plan = $eleve->plansPaiement->sortByDesc('id')->first();
        if (!$plan) {
            return $this->studentLegacyPlanifications($eleve)
                ->map(function ($planification) use ($paiements) {
                    $paid = $paiements
                        ->where('id_planification', $planification->id_planification)
                        ->filter(fn ($paiement) => ($paiement->statut ?? '') !== 'annule')
                        ->sum(fn ($paiement) => (float) ($paiement->montant_paye ?? $paiement->montant ?? 0));
                    $remaining = max(0, (float) $planification->montant_planification - $paid);
                    $dateLimite = $planification->date_fin ? \Illuminate\Support\Carbon::parse($planification->date_fin) : null;

                    return [
                        'libelle' => $planification->motif,
                        'montant_prevu' => (float) $planification->montant_planification,
                        'paye' => $paid,
                        'reste' => $remaining,
                        'date_limite' => $dateLimite,
                        'statut' => $remaining <= 0 ? 'paye' : ($dateLimite && $dateLimite->isPast() ? 'retard' : 'attente'),
                    ];
                })
                ->values()
                ->all();
        }

        return $plan->echeances
            ->sortBy('date_limite')
            ->map(function ($echeance) use ($paiements) {
                $paid = $paiements
                    ->where('echeance_id', $echeance->id)
                    ->filter(fn ($paiement) => ($paiement->statut ?? '') !== 'annule')
                    ->sum(fn ($paiement) => (float) ($paiement->montant_paye ?? $paiement->montant ?? 0));
                $remaining = max(0, (float) $echeance->montant_prevu - $paid);

                return [
                    'libelle' => $echeance->libelle,
                    'montant_prevu' => (float) $echeance->montant_prevu,
                    'paye' => $paid,
                    'reste' => $remaining,
                    'date_limite' => $echeance->date_limite,
                    'statut' => $remaining <= 0 ? 'paye' : ($echeance->date_limite && $echeance->date_limite->isPast() ? 'retard' : ($echeance->statut ?: 'attente')),
                ];
            })
            ->values()
            ->all();
    }

    protected function studentRecentEvaluations(Eleve $eleve)
    {
        if (!SchemaExiste::table('ligne_evaluation')) {
            return collect();
        }

        $query = DB::table('ligne_evaluation as le')
            ->where('le.id_eleve', $eleve->id_eleve)
            ->leftJoin('matiere as m', 'le.id_matiere', '=', 'm.id_matiere')
            ->leftJoin('note as n', 'le.id_note', '=', 'n.id_note')
            ->leftJoin('trimestre as t', 'le.id_trimestre', '=', 't.id_trimestre')
            ->select([
                'le.note',
                'le.mois',
                'm.nom_matiere',
                'n.typeNote',
                'n.codeNote',
                't.nom_trimestre',
            ]);

        if (SchemaExiste::colonne('ligne_evaluation', 'id_annee_scolaire')) {
            $query->where('le.id_annee_scolaire', $eleve->id_annee);
        }

        return $query->orderByDesc('le.id_ligneEvaluation')
            ->limit(8)
            ->get();
    }

    /** Moyennes de l'élève sur l'année en cours : chaque période composée et la moyenne annuelle. */
    protected function studentMoyennes(Eleve $eleve)
    {
        $classe = $eleve->id_classe ? Classe::withoutGlobalScopes()->find($eleve->id_classe) : null;
        if (!$classe || !$eleve->id_annee) {
            return collect();
        }

        $calcul = \App\Support\ModelesBulletin::calcul(\App\Support\ModelesBulletin::pourClasse($classe));
        $annuel = \App\Services\Bulletins\MoyennesAnnuelles::pour($classe, (int) $eleve->id_annee, $calcul)->pourEleve((int) $eleve->id_eleve);
        if (!$annuel) {
            return collect();
        }

        $sur = ($calcul === 'standard' && Ordres::surDix($classe->ordreEnseignement)) ? 10 : 20;

        // Période la plus récente d'abord, puis la moyenne annuelle.
        return collect($annuel['periodes'])
            ->map(fn ($p, $libelle) => (object) ['nom_trimestre' => $libelle, 'mois' => null, 'moyenne' => $p['moyenne'], 'rang' => $p['rang'], 'valide' => 1, 'sur' => $sur])
            ->reverse()
            ->values()
            ->push((object) ['nom_trimestre' => 'Moyenne annuelle', 'mois' => null, 'moyenne' => $annuel['moyenne'], 'rang' => $annuel['rang'].' / '.$annuel['total'], 'valide' => 1, 'sur' => $sur]);
    }

    protected function studentTransfers(Eleve $eleve)
    {
        if (!SchemaExiste::table('transfert')) {
            return collect();
        }

        return DB::table('transfert')
            ->where('id_eleve', $eleve->id_eleve)
            ->where('id_ecole', session('idEcole'))
            ->orderByDesc('id_transfert')
            ->get();
    }

    protected function transferOptionalColumns(array $values): array
    {
        if (!SchemaExiste::table('transfert')) {
            return [];
        }

        return collect($values)
            ->filter(fn ($value, $column) => SchemaExiste::colonne('transfert', $column))
            ->all();
    }

    protected function studentDossierAlerts(Eleve $eleve, array $paymentSummary, array $echeancesResume): array
    {
        $alerts = [];

        if ($eleve->parents->isEmpty()) {
            $alerts[] = ['type' => 'warning', 'text' => 'Aucun parent n’est rattaché à ce dossier.'];
        }

        if (empty($eleve->matricule)) {
            $alerts[] = ['type' => 'warning', 'text' => 'Le matricule n’est pas renseigné.'];
        }

        if (!$paymentSummary['plan'] && $paymentSummary['legacy_planifications']->isEmpty()) {
            $alerts[] = ['type' => 'info', 'text' => 'Aucun plan de paiement n’est encore attaché à cet élève.'];
        }

        $lateCount = collect($echeancesResume)->where('statut', 'retard')->count();
        if ($lateCount > 0) {
            $alerts[] = ['type' => 'danger', 'text' => $lateCount . ' échéance(s) de paiement sont en retard.'];
        }

        if ((int) $eleve->etat_dossier === 1) {
            $alerts[] = ['type' => 'info', 'text' => 'Ce dossier est marqué comme transféré.'];
        } elseif ((int) $eleve->etat_dossier === 2) {
            $alerts[] = ['type' => 'secondary', 'text' => 'Ce dossier est retiré de la liste active.'];
        } elseif ((int) $eleve->etat_dossier === 3) {
            $niveauxExamens = ExamenNational::niveauxDisponibles($eleve->ecole, $eleve->ecole?->typeEcole);
            $alerts[] = $niveauxExamens
                ? ['type' => 'success', 'text' => 'Élève diplômé (' . implode('/', $niveauxExamens) . ').']
                : ['type' => 'success', 'text' => 'Élève diplômé.'];
        }

        return $alerts;
    }

    private function studentLegacyPlanifications(Eleve $eleve)
    {
        if (!SchemaExiste::table('ligne_inscription') || !SchemaExiste::table('planification')) {
            return collect();
        }

        return DB::table('ligne_inscription as li')
            ->join('planification as p', 'li.id_planification', '=', 'p.id_planification')
            ->where('li.id_eleve', $eleve->id_eleve)
            ->where('li.id_annee', $eleve->id_annee)
            ->select([
                'p.id_planification',
                'p.motif',
                'p.date_debut',
                'p.date_fin',
                // Cas social « Autre » : frais fixé par l'école à la place de la formule.
                DB::raw('COALESCE(li.montant_cas_social, p.montant_planification) as montant_planification'),
            ])
            ->get();
    }

    /** Bon de garantie des fournitures scolaires d'un élève du secondaire (A5 ou ticket thermique). */
    public function bonFournitures(Request $request, $id)
    {
        abort_unless($this->canOpenStudentDossiers(Auth::user()), 403, 'Permission insuffisante.');
        $eleve = Eleve::with('classe')->where('id_ecole', session('idEcole'))->findOrFail($id);
        if (!\App\Support\Lv2::classeConcernee($eleve->classe)) {
            return back()->with('error', 'Le bon de fournitures concerne les élèves du secondaire.');
        }
        $format = (string) $request->query('format', 'a5');

        return app(\App\Services\Eleves\BonFournitures::class)
            ->pdf(collect([$eleve]), Ecole::withoutGlobalScopes()->find(session('idEcole')), AnneeScolaire::find($eleve->id_annee), $format)
            ->stream('Bon_fournitures_'.preg_replace('/[^A-Za-z0-9]+/', '_', \Illuminate\Support\Str::ascii($eleve->prenom_eleve.'_'.$eleve->nom_eleve)).'.pdf');
    }

    /** Certificat de fréquentation scolaire d'un élève du secondaire général (une page A4). */
    public function certificatFrequentation(Request $request, $id)
    {
        abort_unless($this->canOpenStudentDossiers(Auth::user()), 403, 'Permission insuffisante.');
        $eleve = Eleve::with('classe')->where('id_ecole', session('idEcole'))->findOrFail($id);
        if (!self::certificatFrequentationPossible($eleve->classe)) {
            return back()->with('error', 'L\'élève n\'a pas de classe : rattachez-le d\'abord à une classe.');
        }
        $ecole = Ecole::withoutGlobalScopes()->with(['academieRef', 'capRef', 'pays'])->find(session('idEcole'));
        $parents = DB::table('ligneparents_eleves as l')->join('parents as p', 'p.id_parent', '=', 'l.id_parent')
            ->where('l.id_eleve', $eleve->id_eleve)->get(['l.lien_parent', 'p.nom_prenom_parent']);
        $parent = fn (string $lien) => trim((string) $parents->first(fn ($p) => \Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii(trim((string) $p->lien_parent))) === $lien)?->nom_prenom_parent);
        $e = ResultatsTrimestrielsController::entete($ecole, $eleve->classe);
        // Signataire choisi à l'impression (retenu pour l'école), sinon celui retenu, sinon le titre du cycle.
        if ($request->has('signataire_titre')) {
            $choix = $request->validate([
                'signataire_titre' => 'nullable|string|max:100',
                'signataire_nom' => 'nullable|string|max:150',
            ]);
            $signataires = json_decode((string) $ecole->certificat_signataires, true) ?: [];
            $titre = trim((string) ($choix['signataire_titre'] ?? ''));
            $nom = trim((string) ($choix['signataire_nom'] ?? ''));
            if ($titre === '' && $nom === '') {
                unset($signataires[self::ordreCertificat($eleve->classe)]);
            } else {
                $signataires[self::ordreCertificat($eleve->classe)] = ['titre' => $titre ?: null, 'nom' => $nom ?: null];
            }
            $ecole->forceFill(['certificat_signataires' => $signataires ? json_encode($signataires, JSON_UNESCAPED_UNICODE) : null])->save();
        }
        [$signataireTitre, $signataireNom] = self::signataireCertificat($ecole, $eleve->classe);
        $ville = trim((string) preg_split('/[-,–]/u', (string) ($ecole->adresse ?? ''))[0]);

        return Pdf::loadView('pdf.certificat-frequentation', [
            'eleve' => $eleve,
            'ecole' => $ecole,
            'e' => $e,
            'annee' => AnneeScolaire::find($eleve->id_annee)?->annee,
            'pere' => $parent('pere'),
            'mere' => $parent('mere'),
            'femme' => \App\Support\PropositionPassageDonnees::fille($eleve->genre_eleve),
            'ville' => $ville,
            'signataireTitre' => $signataireTitre,
            'signataireNom' => $signataireNom,
            'modulaire' => $eleve->classe->estModulaire(),
            'filiere' => $eleve->classe->estModulaire() ? $eleve->classe->filiere?->nom_filiere : null,
        ])->setPaper('a4')->stream('Certificat_frequentation_'.preg_replace('/[^A-Za-z0-9]+/', '_', \Illuminate\Support\Str::ascii($eleve->prenom_eleve.'_'.$eleve->nom_eleve)).'.pdf');
    }

    /** Signataire du certificat, retenu par ordre d'enseignement (les cohortes modulaires à part). */
    public static function ordreCertificat(Classe $classe): string
    {
        return $classe->estModulaire() ? 'modulaire' : ((string) $classe->ordreEnseignement ?: 'autre');
    }

    /** Titre du signataire quand l'école n'a rien choisi : le Proviseur au secondaire, le Directeur ailleurs. */
    public static function titreCertificatParDefaut(?Ecole $ecole, Classe $classe): string
    {
        return $classe->estModulaire() ? 'Le Directeur' : \App\Support\PresentationBulletin::signataire($ecole ?? (object) [], $classe->ordreEnseignement);
    }

    /** [titre, nom] du signataire du certificat pour cette classe : choisi par l'école pour l'ordre, sinon le titre par défaut. */
    public static function signataireCertificat(?Ecole $ecole, Classe $classe): array
    {
        $choix = (json_decode((string) ($ecole?->certificat_signataires ?? ''), true) ?: [])[self::ordreCertificat($classe)] ?? [];

        return [
            trim((string) ($choix['titre'] ?? '')) ?: self::titreCertificatParDefaut($ecole, $classe),
            trim((string) ($choix['nom'] ?? '')) ?: null,
        ];
    }

    /** Attributs du bouton qui ouvre la fenêtre du signataire : adresse, choix retenu pour l'ordre, titre par défaut. */
    public static function attributsCertificat(Eleve $eleve): string
    {
        // École lue une fois par requête (liste d'élèves) : un cache « static »
        // survivrait aux requêtes suivantes d'un même processus.
        $idEcole = (int) (session('idEcole') ?: Auth::user()?->idEcole);
        $cle = 'certificat_ecole_'.$idEcole;
        $ecole = request()->attributes->get($cle);
        if (!request()->attributes->has($cle)) {
            $ecole = Ecole::withoutGlobalScopes()->find($idEcole);
            request()->attributes->set($cle, $ecole);
        }
        $choix = (json_decode((string) ($ecole?->certificat_signataires ?? ''), true) ?: [])[self::ordreCertificat($eleve->classe)] ?? [];

        return collect([
            'data-bs-toggle' => 'modal',
            'data-bs-target' => '#modalCertificatFrequentation',
            'data-url' => route('eleves.certificat-frequentation', $eleve->id_eleve),
            'data-titre' => (string) ($choix['titre'] ?? ''),
            'data-nom' => (string) ($choix['nom'] ?? ''),
            'data-defaut' => self::titreCertificatParDefaut($ecole, $eleve->classe),
        ])->map(fn ($v, $k) => $k.'="'.e($v).'"')->implode(' ');
    }

    /** Certificat de fréquentation : pour tout élève rattaché à une classe, quel que soit l'ordre d'enseignement. */
    public static function certificatFrequentationPossible(?Classe $classe): bool
    {
        return $classe !== null;
    }

    /** Bons de fournitures de toute une classe du secondaire (ou des élèves cochés), depuis la page des cartes scolaires. */
    public function bonsFournituresClasse(Request $request)
    {
        abort_unless($this->canOpenStudentDossiers(Auth::user()), 403, 'Permission insuffisante.');
        [$eleves, $classe, $annee, $ecole] = $this->listExportData($request);
        if (!\App\Support\Lv2::classeConcernee($classe)) {
            return back()->with('error', 'Le bon de fournitures concerne les classes du secondaire.');
        }
        $eleves->each(fn ($e) => $e->setRelation('classe', $classe));

        return app(\App\Services\Eleves\BonFournitures::class)
            ->pdf($eleves, $ecole, $annee, (string) $request->input('format', 'a5'))
            ->stream('Bons_fournitures_'.preg_replace('/[^A-Za-z0-9]+/', '_', \Illuminate\Support\Str::ascii($classe->nom_classe)).'.pdf');
    }

    protected function canOpenStudentDossiers($user): bool
    {
        return $user
            && ($user->droit === 'SupAdmin'
                || $user->userHasAnyPermission(['eleves_dossier', 'dossiers_eleves_apercu']));
    }

    protected function authorizePermission(string $permission): void
    {
        $user = Auth::user();
        if (!$user || ($user->droit !== 'SupAdmin' && !$user->userHasPermission($permission))) {
            abort(403, 'Permission insuffisante.');
        }
    }

    private function schoolAdminPhone(?Ecole $ecole): ?string
    {
        if (!$ecole) {
            return null;
        }

        $adminPhone = User::withoutGlobalScopes()
            ->where('idEcole', $ecole->idEcole)
            ->where('droit', 'Admin')
            ->whereNotNull('telephone')
            ->value('telephone');

        return $adminPhone ?: ($ecole->telephone ?: null);
    }

}
