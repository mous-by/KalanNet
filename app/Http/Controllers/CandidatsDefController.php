<?php

namespace App\Http\Controllers;

use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\Ecole;
use App\Support\CandidatsDefDonnees as Donnees;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Liste des candidats au DEF, au modèle des CAP : l'école complète par classe d'examen ce que KalanNet propose,
 * l'enregistre pour l'année, puis l'imprime (PDF paysage) ou la télécharge en Excel.
 */
class CandidatsDefController extends Controller
{
    public static function autorise($user): bool
    {
        return $user && ($user->droit === 'SupAdmin' || $user->userHasPermission('candidats_def_gerer'));
    }

    private function ecole(): Ecole
    {
        abort_unless(self::autorise(Auth::user()), 403);
        $ecole = Ecole::withoutGlobalScopes()->findOrFail(session('idEcole') ?: Auth::user()->idEcole);
        abort_unless(Donnees::ecoleConcernee((int) $ecole->idEcole), 403, "La liste des candidats concerne les écoles qui ont une classe d'examen du fondamental.");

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
        // Une seule classe d'examen : choisie d'office, seulement quand aucune n'est demandée.
        $classe = $request->filled('classe')
            ? $classes->firstWhere('id_classe', $request->integer('classe'))
            : ($classes->count() === 1 ? $classes->first() : null);
        $fiche = $classe ? DB::table('candidats_def')->where('id_ecole', $ecole->idEcole)->where('id_annee', $annee->id_anneeScolaire)
            ->where('id_classe', $classe->id_classe)->first() : null;

        return [$classe, $annee, $fiche];
    }

    private function lignes(Classe $classe, AnneeScolaire $annee, ?object $fiche, bool $recalculer = false): array
    {
        return Donnees::lignes($classe, (int) $annee->id_anneeScolaire, $fiche ? (array) json_decode($fiche->lignes, true) : [], $recalculer);
    }

    public function index(Request $request)
    {
        $ecole = $this->ecole();
        [$classe, $annee, $fiche] = $this->contexte($request, $ecole);

        return view('candidats-def.index', [
            'ecole' => $ecole, 'classes' => Donnees::classes((int) $ecole->idEcole), 'classe' => $classe, 'annee' => $annee, 'annees' => $this->annees(),
            'fiche' => $fiche,
            'lignes' => $classe ? $this->lignes($classe, $annee, $fiche, $request->boolean('recalculer')) : [],
            'entete' => $classe ? Donnees::entete($classe, $annee, $fiche?->statut_ecole) : null,
            'directeur' => old('directeur', $fiche?->directeur ?? Auth::user()->nomPrenom),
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
        $annee4 = 'nullable|integer|between:1980,'.(date('Y') + 1);
        $data = $request->validate([
            'directeur' => 'nullable|string|max:150',
            'statut_ecole' => ['nullable', Rule::in(Donnees::STATUTS_ECOLE)],
            'date_limite' => 'nullable|date',
            'lignes' => 'array',
            'lignes.*.prenom' => $texte,
            'lignes.*.nom' => $texte,
            'lignes.*.sexe' => ['nullable', Rule::in(['M', 'F'])],
            'lignes.*.jour' => ['nullable', 'regex:/^(0?[1-9]|[12]\d|3[01])$/'],
            'lignes.*.mois' => ['nullable', 'regex:/^(0?[1-9]|1[0-2])$/'],
            'lignes.*.annee' => 'nullable|integer|between:1950,'.date('Y'),
            'lignes.*.lieu' => $texte,
            'lignes.*.nationalite' => $texte,
            'lignes.*.prenom_pere' => $texte,
            'lignes.*.nom_pere' => $texte,
            'lignes.*.prenom_mere' => $texte,
            'lignes.*.nom_mere' => $texte,
            'lignes.*.option' => ['nullable', Rule::in(Donnees::OPTIONS)],
            'lignes.*.annee_recrutement' => $annee4,
            'lignes.*.annee_7e' => $annee4,
            'lignes.*.ajournement' => ['nullable', Rule::in(['Oui', 'Non'])],
            'lignes.*.ref_ajournement' => $texte,
            'lignes.*.sco_2c' => 'nullable|integer|between:1,9',
            'lignes.*.sc_9e' => 'nullable|integer|between:1,9',
            'lignes.*.statut_eleve' => ['nullable', Rule::in(Donnees::STATUTS_ELEVE)],
        ]);

        // Seuls les élèves de la classe comptent : un identifiant étranger à la classe est ignoré.
        $propositions = $this->lignes($classe, $annee, null);
        $eleves = array_keys($propositions);
        $lignes = [];
        foreach ($eleves as $id) {
            $saisie = $data['lignes'][$id] ?? null;
            if (is_array($saisie)) {
                $lignes[$id] = array_map(fn ($v) => is_string($v) ? (trim($v) === '' ? null : trim($v)) : $v, array_intersect_key($saisie, array_flip(Donnees::CHAMPS)));
                // Jour et mois sur deux chiffres (« 05 »), comme ceux tirés de la fiche de l'élève.
                foreach (['jour', 'mois'] as $champ) {
                    if (isset($lignes[$id][$champ]) && $lignes[$id][$champ] !== null) {
                        $lignes[$id][$champ] = str_pad((string) (int) $lignes[$id][$champ], 2, '0', STR_PAD_LEFT);
                    }
                }
                // Identité inchangée : pas enregistrée, elle suit la fiche de l'élève si elle est corrigée plus tard.
                foreach (['prenom', 'nom', 'sexe', 'jour', 'mois', 'annee', 'lieu'] as $champ) {
                    if (array_key_exists($champ, $lignes[$id]) && (string) $lignes[$id][$champ] === (string) ($propositions[$id]['propose'][$champ] ?? '')) {
                        unset($lignes[$id][$champ]);
                    }
                }
            }
        }

        DB::table('candidats_def')->updateOrInsert(
            ['id_ecole' => $ecole->idEcole, 'id_annee' => $annee->id_anneeScolaire, 'id_classe' => $classe->id_classe],
            [
                'directeur' => $data['directeur'] ?? null,
                'statut_ecole' => $data['statut_ecole'] ?? null,
                'date_limite' => $data['date_limite'] ?? null,
                'lignes' => json_encode($lignes, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
                'created_at' => $fiche?->created_at ?? now(),
            ]
        );

        return redirect()->route('candidats-def.index', ['classe' => $classe->id_classe, 'annee' => $annee->id_anneeScolaire])
            ->with('success', 'Liste des candidats enregistrée.');
    }

    /** PDF (à voir ou télécharger) ou Excel de la liste telle qu'enregistrée, sinon telle que KalanNet la propose. */
    public function fichier(Request $request)
    {
        $ecole = $this->ecole();
        [$classe, $annee, $fiche] = $this->contexte($request, $ecole);
        abort_unless($classe, 404);

        $entete = Donnees::entete($classe, $annee, $fiche?->statut_ecole);
        $lignes = array_values($this->lignes($classe, $annee, $fiche));
        $nom = 'candidats-'.Str::slug($entete['examen']).'-'.Str::slug($classe->nom_classe).'-'.$entete['session'];
        $directeur = $fiche?->directeur ?? Auth::user()->nomPrenom;
        $dateLimite = $fiche?->date_limite ? \Illuminate\Support\Carbon::parse($fiche->date_limite) : null;

        if ($request->input('format') === 'excel') {
            return \App\Services\Rapports\ExportExcel::candidatsDef($entete, $lignes, $directeur, $dateLimite)->telecharger($nom);
        }

        $pdf = Pdf::loadView('pdf.candidats_def', [
            'e' => $entete, 'pages' => array_chunk($lignes, 15), 'directeur' => $directeur, 'dateLimite' => $dateLimite,
        ])->setPaper('a4', 'landscape');

        return $request->boolean('voir') ? $pdf->stream($nom.'.pdf') : $pdf->download($nom.'.pdf');
    }
}
