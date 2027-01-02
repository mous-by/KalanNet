<?php

namespace App\Http\Controllers;

use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\Ecole;
use App\Models\Trimestre;
use App\Services\Rapports\MoyenneTrimestrielle;
use App\Services\Rapports\ResultatsCompositions;
use App\Support\Ordres;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

/**
 * Documents du trimestre au modèle des CAP, pour une ou plusieurs classes en un seul PDF :
 * - « Moyenne trimestrielle » (Fondamental II et 6e année) : mois 1, mois 2, test, moyenne générale et rang ;
 * - « Résultats des compositions » : résultats garçons / filles / total, tableau statistique par matière,
 *   tableau d'analyse des notes de composition.
 */
class ResultatsTrimestrielsController extends Controller
{
    private const PERMISSIONS = ['bulletins_apercu', 'bulletins_generation', 'bulletins_génération', 'bulletins_pdf', 'bulletins_impression', 'bulletins_publication', 'generer_bulletins', 'générer_bulletins'];

    public static function autorise($user): bool
    {
        return $user && ($user->droit === 'SupAdmin' || $user->userHasAnyPermission(self::PERMISSIONS));
    }

    private function ecole(): Ecole
    {
        abort_unless(self::autorise(Auth::user()), 403);

        return Ecole::withoutGlobalScopes()->with(['academieRef', 'capRef'])->findOrFail(session('idEcole') ?: Auth::user()->idEcole);
    }

    /**
     * Classes de chaque document, au modèle du CAP : moyenne trimestrielle pour le Fondamental II et la 6e année (qui a
     * des compositions mensuelles et des trimestres) ; résultats des compositions pour le fondamental (pages 6e et 9e
     * année du modèle).
     */
    private function classes(Ecole $ecole, string $document)
    {
        return Classe::where('idEcole', $ecole->idEcole)->orderBy('nom_classe')->get()
            ->reject(fn (Classe $c) => $c->estModulaire())
            ->filter(fn (Classe $c) => $document === 'moyenne'
                ? $c->ordreEnseignement === 'fondamentale2' || \App\Support\TrimestreFondamental1::concerne($c)
                : in_array($c->ordreEnseignement, ['fondamentale1', 'fondamentale2'], true))
            ->values();
    }

    public function index(Request $request)
    {
        $ecole = $this->ecole();

        return view('pedagogie.resultats-trimestriels', [
            'annees' => AnneeScolaire::orderByDesc('date_debut')->get(),
            'annee' => (int) ($request->query('annee') ?: \App\Support\AnneeAffichee::id((int) $ecole->idEcole)),
            'trimestres' => Trimestre::orderBy('id_trimestre')->get(),
            'classesMoyenne' => $this->classes($ecole, 'moyenne'),
            'classesCompositions' => $this->classes($ecole, 'compositions'),
            'moisParTrimestre' => MoyenneTrimestrielle::MOIS_PAR_TRIMESTRE,
            'prive' => \App\Support\ProfilEcole::estPrive($ecole),
        ]);
    }

    public function pdf(Request $request)
    {
        $ecole = $this->ecole();
        $data = $request->validate([
            'document' => ['required', Rule::in(['moyenne', 'compositions'])],
            'id_annee' => 'required|integer|exists:anneescolaire,id_anneeScolaire',
            // Moyenne trimestrielle : le trimestre ; compositions : une période, « T{trimestre} » ou « M{mois} ».
            'id_trimestre' => 'nullable|required_without:periode_compo|integer|exists:trimestre,id_trimestre',
            'periode_compo' => ['nullable', 'regex:/^(T\d{1,3}|M([1-9]|1[0-2]))$/'],
            'mois1' => 'nullable|integer|between:1,12',
            'mois2' => 'nullable|integer|between:1,12',
            // Résultats des compositions : d'un mois, sinon du trimestre.
            'mois_compo' => 'nullable|integer|between:1,12',
            'classes' => 'required|array|min:1',
            'classes.*' => 'integer',
        ], ['classes.required' => 'Cochez au moins une classe.', 'id_trimestre.required_without' => 'Choisissez le trimestre.']);
        if ($data['document'] === 'compositions' && !empty($data['periode_compo'])) {
            $valeur = (int) substr($data['periode_compo'], 1);
            if ($data['periode_compo'][0] === 'M') {
                $data['mois_compo'] = $valeur;
                $data['id_trimestre'] = \App\Http\Controllers\BilletEntreeController::trimestreDuMois($valeur);
            } else {
                $data['id_trimestre'] = $valeur;
                $data['mois_compo'] = null;
            }
            abort_unless(Trimestre::whereKey($data['id_trimestre'])->exists(), 422, 'Période inconnue.');
        }
        abort_if(empty($data['id_trimestre']), 422, 'Choisissez la période.');
        $classes = $this->classes($ecole, $data['document'])->whereIn('id_classe', array_map('intval', $data['classes']))->values();
        abort_if($classes->isEmpty(), 404);
        @set_time_limit(180);

        $trimestre = Trimestre::find($data['id_trimestre']);
        $commun = [
            'trimestre' => self::libelleTrimestre($trimestre?->nom_trimestre),
            'annee' => AnneeScolaire::find($data['id_annee'])?->annee,
        ];
        if ($data['document'] === 'moyenne') {
            [$defaut1, $defaut2] = MoyenneTrimestrielle::MOIS_PAR_TRIMESTRE[(int) $data['id_trimestre']] ?? [null, null];
            $mois1 = (int) ($data['mois1'] ?? $defaut1);
            $mois2 = (int) ($data['mois2'] ?? $defaut2);
            abort_unless($mois1 && $mois2, 422, 'Choisissez les deux mois du trimestre.');
            $pages = $classes->map(fn ($c) => MoyenneTrimestrielle::calculer($c, (int) $data['id_annee'], (int) $data['id_trimestre'], $mois1, $mois2)
                + ['entete' => self::entete($ecole, $c)])->all();
            $vue = Pdf::loadView('pdf.moyenne-trimestrielle', $commun + ['pages' => $pages, 'mois1' => self::mois($mois1), 'mois2' => self::mois($mois2)])->setPaper('a4');
            $nom = 'moyenne-trimestrielle';
        } else {
            $moisCompo = !empty($data['mois_compo']) ? (int) $data['mois_compo'] : null;
            if ($moisCompo) {
                $commun['trimestre'] = 'mois de '.self::mois($moisCompo);
                // Composition du mois : Fondamental I seulement ; au Fondamental II, elle est interne à l'école (trimestre seulement).
                $classes = $classes->filter(fn (Classe $c) => $c->ordreEnseignement === 'fondamentale1')->values();
                if ($classes->isEmpty()) {
                    return back()->withErrors(['classes' => 'La composition du mois concerne le Fondamental I : pour le Fondamental II, choisissez un trimestre.']);
                }
            }
            $pages = $classes->map(fn ($c) => ResultatsCompositions::calculer($c, (int) $data['id_annee'], (int) $data['id_trimestre'], $moisCompo)
                + ['entete' => self::entete($ecole, $c)])->all();
            $vue = Pdf::loadView('pdf.resultats-compositions', $commun + ['pages' => $pages, 'mensuel' => (bool) $moisCompo])->setPaper('a4', 'landscape');
            $nom = 'resultats-compositions';
        }
        $fichier = $nom.'-'.\Illuminate\Support\Str::slug($commun['trimestre']).($classes->count() === 1 ? '-'.\Illuminate\Support\Str::slug($classes->first()->nom_classe) : '').'.pdf';

        return $request->boolean('telecharger') ? $vue->download($fichier) : $vue->stream($fichier);
    }

    /** « 1 trimestre » → « 1er trimestre ». */
    public static function libelleTrimestre(?string $nom): string
    {
        $nom = trim((string) $nom);
        if (preg_match('/^(\d)\s*(?:er|e|ème|eme)?\s*trimestre$/iu', $nom, $m)) {
            return $m[1] === '1' ? '1er trimestre' : $m[1].'e trimestre';
        }

        return $nom;
    }

    private static function mois(int $mois): string
    {
        return [1 => 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'][$mois] ?? (string) $mois;
    }

    /** En-tête officiel : académie, CAP, nom de l'école selon le cycle de la classe (complexe scolaire). */
    public static function entete(Ecole $ecole, Classe $classe): array
    {
        $ordre = (string) $classe->ordreEnseignement;
        $estFondamental = Ordres::sousCap($ordre);
        $estTechnique = str_starts_with($ordre, 'secondairetechnique');
        $estLycee = !$estTechnique && str_starts_with($ordre, 'secondaire');
        $nomEcole = match (true) {
            $estFondamental && !empty($ecole->nomFondamental) => \App\Support\NomEtablissement::prefixer('École fondamentale ', $ecole->nomFondamental),
            $estLycee && !empty($ecole->nomLycee) => \App\Support\NomEtablissement::prefixer('Lycée ', $ecole->nomLycee),
            $estTechnique && !empty($ecole->nomProfessionnel) => \App\Support\NomEtablissement::prefixer('École professionnelle ', $ecole->nomProfessionnel),
            default => $ecole->nomComplexe ?: ($ecole->nomEcole ?? ''),
        };

        return [
            'academie' => \App\Support\NomAcademie::sansPrefixe($ecole->academieRef?->nom_academie ?? $ecole->academie ?? ''),
            'cap' => $estFondamental ? \App\Support\NomAcademie::capSansPrefixe($ecole->capRef?->nom_cap ?? $ecole->cap ?? '') : '',
            'ecole' => $nomEcole,
            'classe' => $classe->nom_classe,
        ];
    }
}
