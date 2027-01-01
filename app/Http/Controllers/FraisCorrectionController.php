<?php

namespace App\Http\Controllers;

use App\Models\AffectationModule;
use App\Models\AnneeScolaire;
use App\Models\Caisse;
use App\Models\Classe;
use App\Models\Decaissement;
use App\Models\Ecole;
use App\Models\Enseignant;
use App\Models\LigneSalaire;
use App\Models\ModuleFormation;
use App\Models\Salaire;
use App\Support\Modulaire\Acces;
use App\Support\Modulaire\FraisCorrection;
use App\Support\Modulaire\ReglesModulaires;
use App\Support\Modulaire\Rubriques;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Formation modulaire, lot 4 : formateurs des modules d'une cohorte, état et paiement des frais de correction
 * (à part du salaire, décaissés de la caisse comme un salaire), réglage du tarif par l'école.
 */
class FraisCorrectionController extends Controller
{
    public const MOIS = [1 => 'Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin', 'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre'];

    /* ---------------- Formateurs d'une cohorte ---------------- */

    public function formateurs(int $id)
    {
        $this->autoriser(Acces::peutVoirNotes());
        $classe = $this->cohorte($id);

        return view('modulaire.formateurs', [
            'classe' => $classe,
            'modules' => ModuleFormation::where('id_filiere', $classe->id_filiere)->where('actif', true)->orderBy('numero')->get(),
            'affectations' => AffectationModule::where('id_classe', $classe->id_classe)->pluck('id_enseignant', 'id_module'),
            'enseignants' => $this->enseignants(),
            'peutModifier' => Acces::peutParametrer(),
        ]);
    }

    public function enregistrerFormateurs(Request $request, int $id)
    {
        $this->autoriser(Acces::peutParametrer());
        $classe = $this->cohorte($id);
        $data = $request->validate([
            'formateurs' => 'nullable|array',
            'formateurs.*' => ['nullable', 'integer', Rule::exists('enseignants', 'id_enseignant')->where('id_ecole', $classe->idEcole)],
        ]);
        $modules = ModuleFormation::where('id_filiere', $classe->id_filiere)->pluck('id_module')->all();

        DB::transaction(function () use ($data, $classe, $modules) {
            foreach ($data['formateurs'] ?? [] as $idModule => $idEnseignant) {
                if (!in_array((int) $idModule, $modules, true)) {
                    continue;
                }
                if ($idEnseignant) {
                    AffectationModule::updateOrCreate(
                        ['id_classe' => $classe->id_classe, 'id_module' => (int) $idModule],
                        ['id_ecole' => $classe->idEcole, 'id_enseignant' => (int) $idEnseignant],
                    );
                } else {
                    AffectationModule::where('id_classe', $classe->id_classe)->where('id_module', (int) $idModule)->delete();
                }
            }
        });

        return redirect()->route('modulaire.formateurs', $classe->id_classe)->with('success', 'Formateurs enregistrés.');
    }

    /* ---------------- Frais de correction ---------------- */

    public function index(Request $request)
    {
        $ecole = $this->autoriser($this->peutVoirFrais());
        $periode = $this->periode($request, (int) $ecole->idEcole);
        $idEnseignant = $this->enseignantLimite();
        $etat = FraisCorrection::etatPeriode($ecole->idEcole, $periode['debut'], $periode['fin'], $idEnseignant);
        // Choix d'un enseignant parmi ceux qui ont corrigé sur la période (inutile pour l'enseignant, qui ne voit que lui).
        $choix = $idEnseignant ? collect() : $etat['enseignants']->map(fn ($e) => $e['enseignant'])->values();
        $choisi = $idEnseignant ? null : ($request->integer('enseignant') ?: null);
        if ($choisi) {
            $etat['enseignants'] = $etat['enseignants']->filter(fn ($e) => (int) $e['enseignant']->id_enseignant === $choisi)->values();
            $etat['total'] = (int) $etat['enseignants']->sum('du');
            $etat['paye'] = (int) $etat['enseignants']->sum('paye');
        }

        return view('modulaire.frais', [
            'etat' => $etat,
            'choixEnseignants' => $choix,
            'enseignantChoisi' => $choisi,
            'reglage' => FraisCorrection::reglage($ecole),
            'periode' => $periode,
            'annee' => $periode['annee'],
            'mois' => $periode['mois'],
            'libellesMois' => self::MOIS,
            'anneesScolaires' => AnneeScolaire::query()->where(fn ($q) => $q->where('id_ecole', $ecole->idEcole)->orWhereNull('id_ecole'))
                ->whereNotNull('date_debut')->whereNotNull('date_fin')->orderByDesc('date_debut')->get(['id_anneeScolaire', 'annee', 'date_debut', 'date_fin']),
            'peutPayer' => Acces::peutGererFrais(),
            'modes' => FraisCorrection::MODES,
        ]);
    }

    public function pdf(Request $request)
    {
        $ecole = $this->autoriser($this->peutVoirFrais());
        $periode = $this->periode($request, (int) $ecole->idEcole);
        $idEnseignant = $this->enseignantLimite() ?? ($request->integer('enseignant') ?: null);

        return Pdf::loadView('pdf.modulaire.frais', [
            'etat' => FraisCorrection::etatPeriode($ecole->idEcole, $periode['debut'], $periode['fin'], $idEnseignant),
            'ecole' => $ecole,
            'periode' => $periode['libelle'],
            'seul' => $idEnseignant !== null,
            'logo' => \App\Support\LogoEcole::dataUri($ecole),
        ])->setPaper('a4')->stream('frais-correction-'.($periode['type'] === 'mois'
            ? sprintf('%04d-%02d', $periode['annee'], $periode['mois'])
            : $periode['debut'].'-au-'.$periode['fin']).($idEnseignant ? '-'.$idEnseignant : '').'.pdf');
    }

    public function payer(Request $request)
    {
        $ecole = $this->autoriser(Acces::peutGererFrais());
        $data = $request->validate([
            'id_enseignant' => ['required', 'integer', Rule::exists('enseignants', 'id_enseignant')->where('id_ecole', $ecole->idEcole)],
            'montant' => 'required|integer|min:1',
            'date_paiement' => 'required|date',
        ]);
        // Période affichée (mois, année scolaire ou du … au …) : le paiement solde ses mois, du plus ancien au plus récent.
        $periode = $this->periode($request, (int) $ecole->idEcole);
        $etat = FraisCorrection::etatPeriode($ecole->idEcole, $periode['debut'], $periode['fin'], (int) $data['id_enseignant']);
        $ligne = $etat['enseignants']->first();
        if (!$ligne || $data['montant'] > $ligne['reste']) {
            throw ValidationException::withMessages(['montant' => 'Le montant dépasse le reste à payer ('.number_format($ligne['reste'] ?? 0, 0, ',', ' ').' F CFA).']);
        }

        DB::transaction(function () use ($data, $ligne, $ecole, $periode) {
            $caisse = Caisse::where('id_ecole', $ecole->idEcole)->where('status', 1)->lockForUpdate()->first();
            if (!$caisse) {
                throw ValidationException::withMessages(['montant' => 'Aucune caisse active pour enregistrer le décaissement.']);
            }
            if ((float) $caisse->montant_net < $data['montant']) {
                throw ValidationException::withMessages(['montant' => 'Solde insuffisant dans la caisse.']);
            }

            $restant = (int) $data['montant'];
            $moisPayes = [];
            foreach ($ligne['mois'] as $m) {
                if ($restant <= 0) {
                    break;
                }
                $part = min($restant, (int) $m['reste']);
                if ($part <= 0) {
                    continue;
                }
                $reference = FraisCorrection::reference((int) $data['id_enseignant'], $m['annee'], $m['mois']);
                $salaire = Salaire::where('reference', $reference)->lockForUpdate()->first()
                    ?? Salaire::create([
                        'type_paiement' => 'correction', 'reference' => $reference, 'montant_a_payer' => $m['du'],
                        'id_enseignant' => $data['id_enseignant'], 'id_inscription' => null, 'created_at' => now(),
                        'mois' => sprintf('%02d', $m['mois']), 'annee' => (string) $m['annee'],
                    ]);
                $salaire->update(['montant_a_payer' => $m['du']]);
                LigneSalaire::create(['id_salaire' => $salaire->id_salaire, 'montant_verse' => $part, 'date_paiement' => $data['date_paiement']]);
                $restant -= $part;
                $moisPayes[] = self::MOIS[$m['mois']].' '.$m['annee'];
            }

            $annee = AnneeScolaire::enCours($ecole->idEcole);
            Decaissement::create([
                'montant_decaissement' => (int) $data['montant'],
                'date_decaissement' => $data['date_paiement'],
                'motif_decaissement' => mb_substr('Frais de correction '.implode(', ', $moisPayes).' : '.$ligne['enseignant']->nom_prenom_enseignant, 0, 250),
                'id_annee_scolaire' => $annee?->id_anneeScolaire,
                'id_caisse' => $caisse->id_caisse,
                'idUtilisateur' => Auth::id(),
                'valide' => 1,
            ]);
            $caisse->decrement('montant_net', (int) $data['montant']);
        });

        return redirect()->route('modulaire.frais', $periode['params'])
            ->with('success', 'Paiement de '.number_format($data['montant'], 0, ',', ' ').' F CFA enregistré pour '.$ligne['enseignant']->nom_prenom_enseignant.'.');
    }

    /** Réglage de l'école : par copie, forfait par module, ou aucun ; vide = valeur par défaut du statut. */
    public function reglage(Request $request)
    {
        $ecole = $this->autoriser(Acces::peutParametrer());
        $data = $request->validate([
            'mode' => ['required', Rule::in(['defaut', ...array_keys(FraisCorrection::MODES)])],
            'montant' => 'nullable|required_if:mode,copie,indice,module|integer|min:0|max:1000000',
        ], ['montant.required_if' => 'Indiquez le montant.']);

        Ecole::withoutGlobalScopes()->whereKey($ecole->idEcole)->update([
            'modulaire_frais_mode' => $data['mode'] === 'defaut' ? null : $data['mode'],
            'modulaire_frais_montant' => in_array($data['mode'], [FraisCorrection::COPIE, FraisCorrection::INDICE, FraisCorrection::MODULE], true) ? (int) $data['montant'] : null,
        ]);

        return back()->with('success', 'Frais de correction réglés. Les sessions déjà arrêtées gardent leur tarif.');
    }

    /** Titre et nom du Directeur des études, imprimés sous sa signature sur le résultat de module ; vides = titre par défaut. */
    public function signataire(Request $request)
    {
        $ecole = $this->autoriser(Acces::peutParametrer());
        $data = $request->validate([
            'de_titre' => 'nullable|string|max:100',
            'de_nom' => 'nullable|string|max:150',
        ], [], ['de_titre' => 'titre', 'de_nom' => 'nom']);

        Ecole::withoutGlobalScopes()->whereKey($ecole->idEcole)->update([
            'modulaire_de_titre' => trim((string) ($data['de_titre'] ?? '')) ?: null,
            'modulaire_de_nom' => trim((string) ($data['de_nom'] ?? '')) ?: null,
        ]);

        return back()->with('success', 'Signature du Directeur des études enregistrée.');
    }

    /**
     * Règles de calcul de l'école (public ou privé) : note retenue, moyenne, coefficients des catégories.
     * « defaut » remet les règles par défaut.
     */
    public function regles(Request $request)
    {
        $ecole = $this->autoriser(Acces::peutParametrer());
        if ($request->input('action') === 'defaut') {
            Ecole::withoutGlobalScopes()->whereKey($ecole->idEcole)->update(['modulaire_note_retenue' => null, 'modulaire_moyenne' => null, 'modulaire_coefficients' => null]);
            ReglesModulaires::oublier((int) $ecole->idEcole);

            return back()->with('success', 'Règles de calcul remises par défaut.');
        }

        $regles = ['note_retenue' => ['required', Rule::in(array_keys(ReglesModulaires::NOTES_RETENUES))], 'moyenne' => ['required', Rule::in(array_keys(ReglesModulaires::MOYENNES))]];
        foreach (Rubriques::REGLABLES as $rubrique) {
            $regles['coefficients.'.$rubrique] = 'required|numeric|min:0.1|max:20';
        }
        $data = $request->validate($regles, ['coefficients.*.required' => 'Indiquez le coefficient de chaque catégorie.']);

        $coefficients = array_map('floatval', array_intersect_key($data['coefficients'], array_flip(Rubriques::REGLABLES)));
        Ecole::withoutGlobalScopes()->whereKey($ecole->idEcole)->update([
            'modulaire_note_retenue' => $data['note_retenue'],
            'modulaire_moyenne' => $data['moyenne'],
            'modulaire_coefficients' => json_encode($coefficients),
        ]);
        ReglesModulaires::oublier((int) $ecole->idEcole);

        return back()->with('success', 'Règles de calcul enregistrées : les relevés et listes sont recalculés avec elles. Les frais des sessions déjà arrêtées ne changent pas.');
    }

    /* ---------------- Outils ---------------- */

    protected function autoriser(bool $permis): Ecole
    {
        $ecole = Acces::ecoleCourante();
        abort_unless($ecole, 404);
        abort_unless($permis, 403, 'Permission insuffisante.');

        return $ecole;
    }

    /** Un enseignant voit ses propres frais ; la direction voit tout avec la permission. */
    protected function peutVoirFrais(): bool
    {
        return Acces::peutGererFrais() || (Auth::user()->id_enseignant && Acces::peutVoirNotes());
    }

    protected function enseignantLimite(): ?int
    {
        $user = Auth::user();

        return !Acces::peutGererFrais() && $user->id_enseignant ? (int) $user->id_enseignant : null;
    }

    /**
     * Période de l'état : un mois (par défaut, le mois en cours), une année scolaire, ou du … au ….
     * Lue dans la requête (GET de l'état, ou champs cachés du paiement).
     *
     * @return array{type: string, debut: string, fin: string, libelle: string, params: array, annee: int, mois: int, id_annee: ?int, du: ?string, au: ?string}
     */
    protected function periode(Request $request, int $idEcole): array
    {
        $annee = max(2000, min(2100, (int) $request->input('annee', now()->year)));
        $mois = max(1, min(12, (int) $request->input('mois', now()->month)));
        $base = ['annee' => $annee, 'mois' => $mois, 'id_annee' => null, 'du' => null, 'au' => null];
        $type = $request->input('periode');

        if ($type === 'annee') {
            $scolaire = AnneeScolaire::query()->where(fn ($q) => $q->where('id_ecole', $idEcole)->orWhereNull('id_ecole'))
                ->whereNotNull('date_debut')->whereNotNull('date_fin')
                ->when($request->integer('id_annee'), fn ($q, $id) => $q->whereKey($id), fn ($q) => $q->where('date_debut', '<=', now())->orderByDesc('date_debut'))
                ->first() ?? AnneeScolaire::enCours($idEcole);
            if ($scolaire?->date_debut && $scolaire?->date_fin) {
                $debut = \Illuminate\Support\Carbon::parse($scolaire->date_debut)->toDateString();
                $fin = \Illuminate\Support\Carbon::parse($scolaire->date_fin)->toDateString();

                return ['type' => 'annee', 'debut' => $debut, 'fin' => $fin, 'libelle' => 'Année scolaire '.$scolaire->annee,
                    'params' => ['periode' => 'annee', 'id_annee' => $scolaire->id_anneeScolaire], 'id_annee' => (int) $scolaire->id_anneeScolaire] + $base;
            }
        }

        if ($type === 'libre') {
            $du = $this->dateValide($request->input('du'));
            $au = $this->dateValide($request->input('au'));
            if ($du && $au) {
                [$du, $au] = $du <= $au ? [$du, $au] : [$au, $du];
                $f = fn ($d) => \Illuminate\Support\Carbon::parse($d)->format('d/m/Y');

                return ['type' => 'libre', 'debut' => $du, 'fin' => $au, 'libelle' => 'Du '.$f($du).' au '.$f($au),
                    'params' => ['periode' => 'libre', 'du' => $du, 'au' => $au], 'du' => $du, 'au' => $au] + $base;
            }
        }

        $debut = sprintf('%04d-%02d-01', $annee, $mois);

        return ['type' => 'mois', 'debut' => $debut, 'fin' => date('Y-m-t', strtotime($debut)), 'libelle' => self::MOIS[$mois].' '.$annee,
            'params' => ['annee' => $annee, 'mois' => $mois]] + $base;
    }

    private function dateValide(mixed $valeur): ?string
    {
        $valeur = is_string($valeur) ? trim($valeur) : '';
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $valeur) || !checkdate((int) substr($valeur, 5, 2), (int) substr($valeur, 8, 2), (int) substr($valeur, 0, 4))) {
            return null;
        }

        return $valeur;
    }

    protected function cohorte(int $id): Classe
    {
        return Classe::where('mode_evaluation', Classe::MODE_MODULAIRE)->findOrFail($id);
    }

    protected function enseignants()
    {
        return Enseignant::query()->where('is_deleted', 0)->orderBy('nom_prenom_enseignant')->get(['id_enseignant', 'nom_prenom_enseignant']);
    }
}
