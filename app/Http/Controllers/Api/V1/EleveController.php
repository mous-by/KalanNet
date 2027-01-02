<?php

namespace App\Http\Controllers\Api\V1;

use App\Support\SchemaExiste;
use App\Http\Controllers\EleveController as WebEleveController;
use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\Ecole;
use App\Models\Eleve;
use App\Models\Matiere;
use App\Models\Paiement;
use App\Models\ParentModel;
use App\Models\Planification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class EleveController extends WebEleveController
{
    public function inscriptionOptions(Request $request)
    {
        $idEcole = session('idEcole');
        $classes = Classe::where('idEcole', $idEcole)->orderBy('nom_classe')->get();
        $classeIds = $classes->pluck('id_classe');
        $planificationRequired = $this->schoolRequiresPlanification();

        return response()->json([
            'classes' => $classes,
            'annees' => AnneeScolaire::orderByDesc('id_anneeScolaire')->get(),
            'parents' => ParentModel::where('idEcole', $idEcole)->orderBy('nom_prenom_parent')->get(),
            'planifications' => Planification::whereIn('id_classe', $classeIds)->orderBy('motif')->get(),
            'planification_required' => $planificationRequired,
            'planification_label' => $planificationRequired ? 'Formule de paiement' : 'Coopérative',
            // Langues LV2 disponibles — le frontend les filtre localement
            // selon l'ordre d'enseignement de la classe choisie (meme
            // pattern que "planifications" ci-dessus). N'est utile que pour
            // les classes de Secondaire, mais on renvoie tout : peu de
            // lignes, et ca evite un aller-retour reseau supplementaire.
            'matieres_lv2' => Matiere::lv2()->orderBy('nom_matiere')->get(),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizePermission('inscriptions_inscrire');
        $data = $request->validate([
            'prenom_eleve' => 'required',
            'nom_eleve' => 'required',
            'id_classe' => 'required|integer|exists:classe,id_classe',
            'id_annee' => 'required|integer|exists:anneescolaire,id_anneeScolaire',
            'genre_eleve' => ['required', Rule::in(['Masculin', 'Féminin'])],
            'date_naissance' => ['nullable', 'string', 'max:30', \App\Support\DateNaissance::regle()],
            'lieu_naiss' => 'nullable',
            'adresse_eleve' => 'nullable',
            'cas_social' => 'nullable',
            'mode_paiement' => 'nullable',
            'date_inscription' => ['nullable', 'date_format:Y-m-d'],
            'matricule' => 'nullable|string|max:50',
            'image' => 'nullable|image|mimes:jpg,jpeg,png,webp,gif|max:5120',
            'parent_id' => 'nullable|exists:parents,id_parent',
            'lien_parent' => 'nullable|string|max:100',
            'informer' => 'nullable|string|in:Oui,Non',
            'id_planification' => [$this->schoolRequiresPlanification() ? 'required_unless:subventionne_etat,1' : 'nullable', 'integer', 'exists:planification,id_planification'],
            'id_matiere_lv2' => ['nullable', 'integer', Rule::exists('matiere', 'id_matiere')->where('est_lv2', true)],
            'subventionne_etat' => 'nullable|boolean',
        ], [
            'id_planification.required_unless' => __('inscriptions.formule_obligatoire'),
        ]);

        $classe = Classe::where('idEcole', session('idEcole'))->findOrFail($data['id_classe']);

        $subventionne = !empty($data['subventionne_etat']);
        if ($subventionne && !\App\Support\SubventionEtat::classeEligible($classe)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'subventionne_etat' => __('eleves.statut_subventionne_non_eligible'),
            ]);
        }

        // Les frais des élèves subventionnés sont gérés par les versements
        // globaux de l'État, sans formule ni montant dû par la famille.
        $planificationId = $subventionne ? null : ($data['id_planification'] ?? null);
        if ($planificationId) {
            Planification::where('id_classe', $data['id_classe'])
                ->where('id_annee', $data['id_annee'])
                ->findOrFail($planificationId);
        }

        if (!empty($data['id_matiere_lv2'])) {
            $this->ensureMatiereLv2CompatibleWithClasse((int) $data['id_matiere_lv2'], $classe);
        }

        $eleve = DB::transaction(function () use ($request, $data, $planificationId, $subventionne) {
            $eleve = new Eleve();
            $eleve->prenom_eleve = $data['prenom_eleve'];
            $eleve->nom_eleve = $data['nom_eleve'];
            $eleve->date_naissance = $this->validDateOrNull($data['date_naissance'] ?? null, 'date_naissance');
            $eleve->lieu_naiss = ($data['lieu_naiss'] ?? null) ?: 'Non renseigné';
            $eleve->adresse_eleve = $data['adresse_eleve'] ?? null;
            $eleve->id_classe = $data['id_classe'];
            $eleve->id_annee = $data['id_annee'];
            $eleve->genre_eleve = $data['genre_eleve'];
            $eleve->matricule = $this->normalizeMatricule($data['matricule'] ?? null) ?: $this->generateMatricule($data);
            $eleve->date_inscription = $data['date_inscription'] ?? now()->toDateString();
            $eleve->image = $this->storeImage($request);
            $eleve->cas_social = ($data['cas_social'] ?? null) ?: 'normal';
            $eleve->mode_paiement = $data['mode_paiement'] ?? null;
            $eleve->id_matiere_lv2 = $data['id_matiere_lv2'] ?? null;
            $eleve->id_ecole = session('idEcole');
            $eleve->statut_paiement = $subventionne ? 'subventionne' : 'normal';
            $eleve->save();

            if (!empty($data['parent_id'])) {
                $eleve->parents()->syncWithoutDetaching([
                    $data['parent_id'] => [
                        'lien_parent' => $data['lien_parent'] ?? 'Parent',
                        'informer' => $data['informer'] ?? 'Non',
                    ],
                ]);
            }

            DB::table('ligne_inscription')->insert([
                'id_eleve' => $eleve->id_eleve,
                'id_classe' => $data['id_classe'],
                'id_annee' => $data['id_annee'],
                'id_planification' => $planificationId,
                'date_inscription' => $eleve->date_inscription,
            ]);

            \App\Support\SubventionEtat::synchroniser($eleve);

            return $eleve;
        });

        return response()->json($eleve->fresh('classe'), 201);
    }

    private function schoolRequiresPlanification(): bool
    {
        $ecole = Ecole::withoutGlobalScopes()->find(session('idEcole'));
        $statut = Str::lower(Str::ascii((string) ($ecole->statut ?? '')));

        return $statut !== 'public';
    }

    // ensureMatiereLv2CompatibleWithClasse() est heritee de WebEleveController.

    private function validDateOrNull(?string $value, string $field): ?string
    {
        return \App\Support\DateNaissance::normaliser($value, $field);
    }

    private function generateMatricule(array $data): string
    {
        $year = now()->format('y');
        $nom = $this->asciiLetters($data['nom_eleve'] ?? '');
        $prenom = $this->asciiLetters($data['prenom_eleve'] ?? '');
        $seed = strtoupper(str_pad(substr($nom, 0, 2) . substr($prenom, 0, 2), 4, 'X'));

        return 'ELV-' . $year . '-' . $seed . random_int(100, 999);
    }

    private function normalizeMatricule(?string $matricule): ?string
    {
        $matricule = trim((string) $matricule);
        if ($matricule === '') {
            return null;
        }

        $matricule = Str::ascii($matricule);
        $matricule = preg_replace('/[^A-Za-z0-9_-]/', '', $matricule);

        return $matricule !== '' ? substr($matricule, 0, 50) : null;
    }

    private function asciiLetters(string $value): string
    {
        $value = Str::ascii($value);
        $value = preg_replace('/[^A-Za-z]/', '', $value);

        return strtoupper($value ?: 'XXXX');
    }

    /** Application mobile, « Photos de la classe » : classes, puis élèves de la classe choisie (sans photo d'abord). */
    public function photos(Request $request)
    {
        $this->authorizePermission('eleves_modification');
        $idEcole = session('idEcole');
        $classes = Classe::where('idEcole', $idEcole)->orderBy('nom_classe')->get(['id_classe', 'nom_classe']);
        $idClasse = $request->integer('id_classe');
        $eleves = $idClasse && $classes->contains('id_classe', $idClasse) ? $this->elevesPourPhotos($idEcole, $idClasse) : collect();

        return response()->json([
            'classes' => $classes,
            'eleves' => $eleves,
            'sans_photo' => $eleves->where('sans_photo', true)->count(),
        ]);
    }

    private function storeImage(Request $request): string
    {
        if (!$request->hasFile('image')) {
            return 'assets/images/avatars/avatar-1.png';
        }

        $directory = public_path('image_eleves');
        if (!File::exists($directory)) {
            File::makeDirectory($directory, 0755, true);
        }

        $file = $request->file('image');
        $name = \App\Support\FichierTeleverse::nom($file, 'eleve_', \App\Support\FichierTeleverse::IMAGES, 'image');
        $file->move($directory, $name);

        return 'image_eleves/' . $name;
    }

    public function index(Request $request)
    {
        $this->authorizePermission('eleves_apercu');
        $idEcole = session('idEcole');

        $query = Eleve::where('id_ecole', $idEcole)
            ->where('etat_dossier', 0)
            ->with('classe');

        if ($request->filled('id_classe')) {
            $query->where('id_classe', $request->integer('id_classe'));
        }

        if ($request->filled('id_annee')) {
            $query->where('id_annee', $request->integer('id_annee'));
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('nom_eleve', 'LIKE', "%{$search}%")
                    ->orWhere('prenom_eleve', 'LIKE', "%{$search}%")
                    ->orWhere('matricule', 'LIKE', "%{$search}%");
            });
        }

        $eleves = $query->orderBy('nom_eleve')->orderBy('prenom_eleve')->paginate(30)->withQueryString();

        return response()->json($eleves);
    }

    public function show($id)
    {
        $user = request()->user();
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

        return response()->json([
            'eleve' => $eleve,
            'image_url' => \App\Support\PhotoEleve::url($eleve->image),
            'annee' => $annee,
            'paiements_recents' => $paiements->take(8)->values(),
            'payment_summary' => $this->studentPaymentSummary($eleve, $paiements),
            'echeances_resume' => $this->studentEcheancesResume($eleve, $paiements),
            'evaluations_recentes' => $this->studentRecentEvaluations($eleve),
            'moyennes' => $this->studentMoyennes($eleve),
            'transferts' => $this->studentTransfers($eleve),
        ]);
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
            'adresse_eleve' => 'nullable|string|max:255',
            'cas_social' => 'nullable|string|max:255',
            'mode_paiement' => 'nullable|string|max:255',
            'statut_paiement' => 'nullable|string|in:normal,subventionne,boursier,gratuit',
            'id_classe' => 'required|integer|exists:classe,id_classe',
            'id_annee' => 'required|integer|exists:anneescolaire,id_anneeScolaire',
            'date_inscription' => 'nullable|date',
            'id_matiere_lv2' => ['nullable', 'integer', Rule::exists('matiere', 'id_matiere')->where('est_lv2', true)],
        ]);

        $classe = Classe::where('idEcole', session('idEcole'))->findOrFail($data['id_classe']);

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

        $eleve->update([
            'prenom_eleve' => $data['prenom_eleve'],
            'nom_eleve' => $data['nom_eleve'],
            'matricule' => ($data['matricule'] ?? null) ?: $eleve->matricule,
            'genre_eleve' => $data['genre_eleve'],
            'date_naissance' => \App\Support\DateNaissance::normaliser($data['date_naissance'] ?? null),
            'lieu_naiss' => ($data['lieu_naiss'] ?? null) ?: 'Non renseigné',
            'adresse_eleve' => $data['adresse_eleve'] ?? null,
            'cas_social' => ($data['cas_social'] ?? null) ?: 'normal',
            'mode_paiement' => $data['mode_paiement'] ?? null,
            'statut_paiement' => $statutPaiement,
            'id_classe' => $data['id_classe'],
            'id_annee' => $data['id_annee'],
            'date_inscription' => $data['date_inscription'] ?? $eleve->date_inscription,
            'id_matiere_lv2' => array_key_exists('id_matiere_lv2', $data) ? $data['id_matiere_lv2'] : $eleve->id_matiere_lv2,
        ]);

        \App\Support\SubventionEtat::synchroniser($eleve->fresh());
        // Le frais d'un cas social « Autre » se règle sur le web ; revenir à
        // un cas prédéfini (ou subventionné) le retire.
        if (!\App\Support\CasSocial::estAutre($eleve->cas_social) || $statutPaiement === 'subventionne') {
            \App\Support\CasSocial::enregistrer((int) $eleve->id_eleve, (int) $data['id_annee'], null, null);
        }

        return response()->json($eleve->fresh('classe'));
    }

    public function destroy($id)
    {
        $this->authorizePermission('eleves_supprimer');
        $eleve = Eleve::where('id_ecole', session('idEcole'))->findOrFail($id);
        $eleve->etat_dossier = 2;
        $eleve->save();

        return response()->json(['success' => true]);
    }

    public function cartes(Request $request)
    {
        $idEcole = session('idEcole');
        $eleves = collect();

        // Sans élève demandé, la réponse sert aussi de liste des classes et années
        // (filtre de la liste des élèves, réintégration) : seuls les élèves sont protégés.
        if ($request->filled('id_classe') && $request->filled('id_annee')) {
            abort_unless($this->canOpenStudentDossiers($request->user()), 403, 'Permission insuffisante.');
            $eleves = $this->filteredEleves($request)->get();
        }

        $ecole = \App\Models\Ecole::withoutGlobalScopes()->with('pays')->find($idEcole);

        return response()->json([
            'classes' => Classe::where('idEcole', $idEcole)->orderBy('nom_classe')->get(),
            'annees' => AnneeScolaire::orderByDesc('id_anneeScolaire')->get(),
            'eleves' => $eleves,
            // Modèles de carte (application mobile ≥ vc19) : nom, description, couleurs, vignette.
            'modeles' => collect(\App\Support\ModelesCarte::pourEcole($ecole))->map(fn ($m, $code) => [
                'code' => $code,
                'nom' => __('cartes.modele_'.$code),
                'description' => __('cartes.modele_'.$code.'_desc'),
                'couleurs' => $m['couleurs'],
                'vignette' => asset(\App\Support\ModelesCarte::vignette($code, $ecole)),
            ])->values(),
            'modele_defaut' => \App\Support\ModelesCarte::parDefaut($ecole),
            'entete_gauche' => $ecole?->pays?->entete_document_gauche,
            'entete_droite' => $ecole?->pays?->entete_document_droite,
        ]);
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
            return response()->json(['message' => 'La table des transferts n’est pas disponible.'], 422);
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

        return response()->json(['success' => true, 'id_transfert' => $transferId], 201);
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
                        'retour_effectue_par' => request()->user()->idUtilisateur,
                    ]);

                    if (!empty($returnColumns)) {
                        DB::table('transfert')->where('id_transfert', $latestTransfer->id_transfert)->update($returnColumns);
                    }
                }
            }
        });

        return response()->json($eleve->fresh('classe'));
    }
}
