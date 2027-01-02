<?php

namespace App\Http\Controllers;

use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\Ecole;
use App\Services\Rapports\ExcelCandidatsBac;
use App\Support\CandidatsBacDonnees as Donnees;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Liste des candidats au BAC, au format de la maquette de saisie du Centre national des examens : l'école complète,
 * par classe de Terminale, ce que KalanNet propose, l'enregistre pour l'année, puis télécharge l'Excel de la
 * maquette (à remettre à l'académie) ou imprime la liste provisoire (PDF paysage).
 */
class CandidatsBacController extends Controller
{
    public static function autorise($user): bool
    {
        return $user && ($user->droit === 'SupAdmin' || $user->userHasPermission('candidats_bac_gerer'));
    }

    private function ecole(): Ecole
    {
        abort_unless(self::autorise(Auth::user()), 403);
        $ecole = Ecole::withoutGlobalScopes()->findOrFail(session('idEcole') ?: Auth::user()->idEcole);
        abort_unless(Donnees::ecoleConcernee((int) $ecole->idEcole), 403, 'La liste des candidats au BAC concerne les lycées qui ont une classe de Terminale.');

        return $ecole;
    }

    private function annees()
    {
        return AnneeScolaire::whereDate('date_debut', '<=', now()->toDateString())->orderByDesc('date_debut')->get();
    }

    /** @return array{0: ?Classe, 1: AnneeScolaire, 2: ?object} classe choisie, année, fiche enregistrée */
    private function contexte(Request $request, Ecole $ecole): array
    {
        $annee = $this->annees()->firstWhere('id_anneeScolaire', $request->integer('annee')) ?? \App\Support\AnneeAffichee::annee((int) $ecole->idEcole);
        abort_unless($annee, 404, "Aucune année scolaire n'est disponible.");
        $classes = Donnees::classes((int) $ecole->idEcole);
        $classe = $request->filled('classe')
            ? $classes->firstWhere('id_classe', $request->integer('classe'))
            : ($classes->count() === 1 ? $classes->first() : null);
        $fiche = $classe ? DB::table('candidats_bac')->where('id_ecole', $ecole->idEcole)->where('id_annee', $annee->id_anneeScolaire)
            ->where('id_classe', $classe->id_classe)->first() : null;

        return [$classe, $annee, $fiche];
    }

    private function lignes(Classe $classe, AnneeScolaire $annee, string $serie, ?object $fiche, bool $recalculer = false): array
    {
        return Donnees::lignes($classe, (int) $annee->id_anneeScolaire, $serie, $fiche ? (array) json_decode($fiche->lignes, true) : [], $recalculer);
    }

    public function index(Request $request)
    {
        $ecole = $this->ecole();
        [$classe, $annee, $fiche] = $this->contexte($request, $ecole);
        $entete = $classe ? Donnees::entete($classe, $annee, $fiche) : null;

        return view('candidats-bac.index', [
            'ecole' => $ecole, 'classes' => Donnees::classes((int) $ecole->idEcole), 'classe' => $classe, 'annee' => $annee, 'annees' => $this->annees(),
            'fiche' => $fiche, 'entete' => $entete,
            'lignes' => $classe ? $this->lignes($classe, $annee, (string) $entete['serie'], $fiche, $request->boolean('recalculer')) : [],
        ]);
    }

    public function store(Request $request)
    {
        $ecole = $this->ecole();
        [$classe, $annee, $fiche] = $this->contexte($request, $ecole);
        abort_unless($classe, 404);
        // Toute la liste arrive dans un seul champ : une grande classe ne dépasse pas la limite de champs de PHP.
        if ($request->filled('lignes_json')) {
            $request->merge(['lignes' => json_decode((string) $request->input('lignes_json'), true) ?: []]);
        }

        $texte = 'nullable|string|max:100';
        $data = $request->validate([
            'serie' => ['required', Rule::in(Donnees::SERIES)],
            'sigle' => 'nullable|string|max:40',
            'statut_etab' => ['required', Rule::in(array_keys(Donnees::STATUTS_ETAB))],
            'telephone' => 'nullable|string|max:40',
            'email' => 'nullable|email|max:150',
            'mois_session' => ['required', Rule::in(Donnees::MOIS)],
            'lignes' => 'array',
            'lignes.*.prenom' => $texte,
            'lignes.*.nom' => $texte,
            'lignes.*.sexe' => ['nullable', Rule::in(['M', 'F'])],
            // Jour 1 à 31, ou « VERS » (date connue à l'année près), comme dans la maquette ; de même pour le mois.
            'lignes.*.jour' => ['nullable', 'regex:/^(VERS|0?[1-9]|[12]\d|3[01])$/'],
            'lignes.*.mois' => ['nullable', Rule::in(array_merge(Donnees::MOIS, ['VERS']))],
            'lignes.*.annee' => 'nullable|integer|between:1950,'.date('Y'),
            'lignes.*.lieu' => $texte,
            'lignes.*.matricule' => 'nullable|string|max:50',
            'lignes.*.nationalite' => $texte,
            'lignes.*.prenom_pere' => $texte,
            'lignes.*.nom_pere' => $texte,
            'lignes.*.prenom_mere' => $texte,
            'lignes.*.nom_mere' => $texte,
            'lignes.*.annee_def' => 'nullable|integer|between:1980,'.(date('Y') + 1),
            'lignes.*.ajournement' => ['nullable', Rule::in(['Oui', 'Non'])],
            'lignes.*.ref_ajournement' => $texte,
            'lignes.*.lv1' => ['nullable', Rule::in(Donnees::LV1)],
            // La LV2 (ou option Arts) doit correspondre à la série choisie.
            'lignes.*.lv2' => ['nullable', Rule::in(Donnees::LV2_PAR_SERIE[$request->input('serie')] ?? ['NC'])],
            'lignes.*.statut_eleve' => ['nullable', Rule::in(array_keys(Donnees::STATUTS_ELEVE))],
            'lignes.*.option' => ['nullable', Rule::in(Donnees::OPTIONS)],
        ], [
            'lignes.*.lv2.in' => 'Une LV2 (ou option Arts) ne correspond pas à la série choisie.',
            'serie.required' => 'Choisissez la série de la classe.',
            'lignes.*.jour.regex' => 'Un jour de naissance doit être un nombre de 1 à 31, ou VERS.',
            'lignes.*.annee.between' => 'Une année de naissance n\'est pas valable.',
        ]);

        // Seuls les élèves de la classe comptent : un identifiant étranger à la classe est ignoré.
        $propositions = $this->lignes($classe, $annee, $data['serie'], null);
        $eleves = array_keys($propositions);
        $lignes = [];
        foreach ($eleves as $id) {
            $saisie = $data['lignes'][$id] ?? null;
            if (is_array($saisie)) {
                $lignes[$id] = array_map(fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v, array_intersect_key($saisie, array_flip(Donnees::CHAMPS)));
                if (isset($lignes[$id]['jour']) && is_numeric($lignes[$id]['jour'])) {
                    $lignes[$id]['jour'] = (string) (int) $lignes[$id]['jour'];
                }
                // Identité inchangée : pas enregistrée, elle suit la fiche de l'élève si elle est corrigée plus tard.
                foreach (['prenom', 'nom', 'sexe', 'jour', 'mois', 'annee', 'lieu'] as $champ) {
                    if (array_key_exists($champ, $lignes[$id]) && (string) $lignes[$id][$champ] === (string) ($propositions[$id]['propose'][$champ] ?? '')) {
                        unset($lignes[$id][$champ]);
                    }
                }
            }
        }

        DB::table('candidats_bac')->updateOrInsert(
            ['id_ecole' => $ecole->idEcole, 'id_annee' => $annee->id_anneeScolaire, 'id_classe' => $classe->id_classe],
            [
                'serie' => $data['serie'],
                'sigle' => ($s = trim((string) ($data['sigle'] ?? ''))) !== '' ? Str::upper($s) : null,
                'statut_etab' => $data['statut_etab'],
                'telephone' => $data['telephone'] ?? null,
                'email' => $data['email'] ?? null,
                'mois_session' => $data['mois_session'],
                'lignes' => json_encode($lignes, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
                'created_at' => $fiche?->created_at ?? now(),
            ]
        );

        return redirect()->route('candidats-bac.index', ['classe' => $classe->id_classe, 'annee' => $annee->id_anneeScolaire])
            ->with('success', 'Liste des candidats au BAC enregistrée.');
    }

    /** Excel de la maquette, ou liste provisoire en PDF, telle qu'enregistrée (sinon telle que KalanNet la propose). */
    public function fichier(Request $request)
    {
        $ecole = $this->ecole();
        [$classe, $annee, $fiche] = $this->contexte($request, $ecole);
        abort_unless($classe, 404);

        $entete = Donnees::entete($classe, $annee, $fiche);
        $lignes = array_values($this->lignes($classe, $annee, (string) $entete['serie'], $fiche));
        $nom = 'candidats-bac-'.Str::slug($classe->nom_classe).'-'.$entete['session'];

        if ($request->input('format') === 'excel') {
            return ExcelCandidatsBac::telecharger($entete, $lignes, $nom);
        }

        $pdf = Pdf::loadView('pdf.candidats_bac', ['e' => $entete, 'pages' => array_chunk($lignes, 12)])->setPaper('a4', 'landscape');

        return $request->boolean('voir') ? $pdf->stream($nom.'.pdf') : $pdf->download($nom.'.pdf');
    }
}
