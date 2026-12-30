<?php

namespace App\Http\Controllers;

use App\Models\Ecole;
use App\Models\LmdDeliberation;
use App\Models\LmdParcours;
use App\Models\LmdPointJury;
use App\Support\LogoEcole;
use App\Support\Universite\Acces;
use App\Support\Universite\ResultatsLmd;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Enseignement supérieur (LMD), lot 3 : délibération d'une classe (jury, points de jury par semestre avec motif,
 * arrêt des résultats), procès-verbal et relevés de notes (semestre ou année) en PDF.
 */
class UniversiteDeliberationController extends Controller
{
    public function show(Request $request, int $id)
    {
        $this->autoriser();
        [$classe, $annee, $resultats] = $this->contexte($request, $id);

        return view('universite.deliberation', [
            'classe' => $classe,
            'annee' => $annee,
            'annees' => \App\Support\AnneeAffichee::annees(),
            'resultats' => $resultats,
            'calcul' => $resultats->tous(),
            'deliberation' => $resultats->deliberation,
            'incomplets' => $resultats->incomplets(),
            'peutDeliberer' => Acces::peutDeliberer(),
        ]);
    }

    /** Jury (date, président, membres, observations) et points de jury, tant que la délibération n'est pas arrêtée. */
    public function enregistrer(Request $request, int $id)
    {
        $this->autoriserDeliberation();
        [$classe, $annee, $resultats] = $this->contexte($request, $id);
        abort_unless($annee, 422, 'Aucune année universitaire.');
        if ($resultats->estArretee()) {
            return back()->with('error', 'La délibération est arrêtée : rouvrez-la pour la modifier.');
        }
        $max = (float) $resultats->regles['points_jury_max'];
        $data = $request->validate([
            'date_deliberation' => 'nullable|date',
            'president' => 'nullable|string|max:150',
            'membres' => 'nullable|string|max:2000',
            'observations' => 'nullable|string|max:3000',
            'points' => 'nullable|array',
            'points.*.*.points' => 'nullable|numeric|min:0|max:'.$max,
            'points.*.*.motif' => 'nullable|string|max:255',
        ], [
            'points.*.*.points.max' => 'Les points de jury sont plafonnés à '.str_replace('.', ',', (string) $max).' par semestre.',
            'points.*.*.points.numeric' => 'Les points de jury sont un nombre (ex. 0,5).',
        ]);

        $inscrits = $resultats->etudiants->pluck('id_eleve')->flip();
        $erreurs = [];
        foreach ($data['points'] ?? [] as $idEleve => $parSemestre) {
            foreach ($parSemestre as $semestre => $p) {
                if (($p['points'] ?? null) !== null && (float) $p['points'] > 0 && trim((string) ($p['motif'] ?? '')) === '') {
                    $erreurs[] = $idEleve;
                }
            }
        }
        if ($erreurs) {
            return back()->withInput()->with('error', 'Indiquez le motif de chaque point de jury accordé.');
        }

        DB::transaction(function () use ($data, $classe, $annee, $resultats, $inscrits) {
            LmdDeliberation::withoutGlobalScopes()->updateOrCreate(
                ['id_classe' => $classe->id_classe, 'id_annee' => $annee->id_anneeScolaire],
                ['id_ecole' => $classe->idEcole] + array_intersect_key($data, array_flip(['date_deliberation', 'president', 'membres', 'observations'])),
            );
            foreach ($data['points'] ?? [] as $idEleve => $parSemestre) {
                if (!$inscrits->has((int) $idEleve)) {
                    continue;
                }
                foreach ($parSemestre as $semestre => $p) {
                    if (!in_array((int) $semestre, $resultats->semestres, true)) {
                        continue;
                    }
                    $cle = ['id_eleve' => (int) $idEleve, 'id_classe' => $classe->id_classe, 'id_annee' => $annee->id_anneeScolaire, 'semestre' => (int) $semestre];
                    $points = round((float) ($p['points'] ?? 0), 2);
                    if ($points <= 0) {
                        LmdPointJury::withoutGlobalScopes()->where($cle)->delete();

                        continue;
                    }
                    LmdPointJury::withoutGlobalScopes()->updateOrCreate($cle, ['id_ecole' => $classe->idEcole, 'points' => $points,
                        'motif' => trim((string) $p['motif']), 'saisi_par' => Auth::id()]);
                }
            }
        });

        return redirect()->route('universite.deliberation', ['id' => $classe->id_classe, 'annee' => $annee->id_anneeScolaire])
            ->with('success', 'Délibération enregistrée.');
    }

    public function arreter(Request $request, int $id)
    {
        $this->autoriserDeliberation();
        [$classe, $annee, $resultats] = $this->contexte($request, $id);
        abort_unless($annee, 422, 'Aucune année universitaire.');
        if ($resultats->etudiants->isEmpty()) {
            return back()->with('error', 'Aucun étudiant dans cette classe pour l\'année.');
        }
        if (($n = $resultats->incomplets()->count()) > 0) {
            return back()->with('error', "{$n} étudiant(s) ont des notes manquantes : complétez-les avant d'arrêter la délibération.");
        }
        $resultats->arreter((int) Auth::id());

        return redirect()->route('universite.deliberation', ['id' => $classe->id_classe, 'annee' => $annee->id_anneeScolaire])
            ->with('success', 'Délibération arrêtée : les résultats sont définitifs et les notes ne se modifient plus.');
    }

    public function rouvrir(Request $request, int $id)
    {
        $this->autoriserDeliberation();
        [$classe, $annee, $resultats] = $this->contexte($request, $id);
        abort_unless($annee, 422, 'Aucune année universitaire.');
        $resultats->rouvrir();

        return redirect()->route('universite.deliberation', ['id' => $classe->id_classe, 'annee' => $annee->id_anneeScolaire])
            ->with('success', 'Délibération rouverte : les notes et les points de jury sont de nouveau modifiables.');
    }

    /** Procès-verbal de délibération (paysage) : résultats de l'année, statistiques, jury. */
    public function pv(Request $request, int $id)
    {
        $this->autoriser();
        [$classe, $annee, $resultats] = $this->contexte($request, $id);
        $calcul = $resultats->tous();
        $decisions = collect($calcul)->countBy(fn ($r) => $r['annee']['decision']);

        return Pdf::loadView('pdf.universite.pv', $this->donnees($classe, $annee, $resultats) + [
            'calcul' => $calcul,
            'stats' => ['effectif' => count($calcul)] + array_map(fn ($cle) => (int) ($decisions[$cle] ?? 0), array_combine(array_keys(ResultatsLmd::DECISIONS), array_keys(ResultatsLmd::DECISIONS))),
        ])->setPaper('a4', 'landscape')->stream(Str::slug($classe->nom_classe.' '.$annee?->annee).'-proces-verbal.pdf');
    }

    /** Relevés de notes : ?type=S1, S2… (un semestre) ou annee ; ?eleve= pour un seul étudiant. */
    public function releves(Request $request, int $id)
    {
        $this->autoriser();
        [$classe, $annee, $resultats] = $this->contexte($request, $id);
        $type = (string) $request->query('type', 'annee');
        $semestre = preg_match('/^S?(\d)$/i', $type, $m) && in_array((int) $m[1], $resultats->semestres, true) ? (int) $m[1] : null;
        $etudiants = $resultats->etudiants;
        if ($request->filled('eleve')) {
            $etudiants = $etudiants->where('id_eleve', $request->integer('eleve'))->values();
            abort_if($etudiants->isEmpty(), 404);
        }
        abort_if($etudiants->isEmpty(), 404);

        $nom = $etudiants->count() === 1 ? Str::slug($etudiants[0]->prenom_eleve.' '.$etudiants[0]->nom_eleve) : Str::slug($classe->nom_classe);

        return Pdf::loadView('pdf.universite.releves', $this->donnees($classe, $annee, $resultats) + [
            'etudiants' => $etudiants,
            'calcul' => $resultats->tous(),
            'semestre' => $semestre,
        ])->setPaper('a4')->stream($nom.'-releve-'.($semestre ? 's'.$semestre : 'annuel').'.pdf');
    }

    /** En-tête et signataire des documents. */
    private function donnees($classe, $annee, ResultatsLmd $resultats): array
    {
        $ecole = Ecole::withoutGlobalScopes()->find($classe->idEcole);
        $parcours = LmdParcours::withoutGlobalScopes()->find($classe->id_lmd_parcours);

        return [
            'classe' => $classe,
            'annee' => $annee,
            'resultats' => $resultats,
            'parcours' => $parcours,
            'deliberation' => $resultats->deliberation,
            'e' => [
                'ecole' => trim((string) $ecole?->nomEcole),
                'tutelle' => $resultats->regles['tutelle'],
                'republique' => trim((string) ($ecole?->pays?->entete_document_droite ?? '')) ?: 'RÉPUBLIQUE DU MALI'."\n".'Un Peuple – Un But – Une Foi',
                'adresse' => $ecole?->adresse,
                'telephone' => $ecole?->telephone,
                'logo' => LogoEcole::dataUri($ecole),
                'ville' => trim((string) ($ecole?->adresse ?? '')),
                'date' => now()->format('d/m/Y'),
                'signataire_titre' => $resultats->regles['signataire_titre'],
                'signataire_nom' => $resultats->regles['signataire_nom'],
            ],
        ];
    }

    private function contexte(Request $request, int $id): array
    {
        $classe = \App\Models\Classe::query()->where('mode_evaluation', \App\Models\Classe::MODE_LMD)->findOrFail($id);
        $idEcole = (int) (session('idEcole') ?: Auth::user()?->idEcole);
        $annee = ($request->filled('annee') ? \App\Models\AnneeScolaire::find($request->integer('annee')) : null) ?? \App\Support\AnneeAffichee::annee($idEcole);

        return [$classe, $annee, new ResultatsLmd($classe, (int) $annee?->id_anneeScolaire)];
    }

    private function autoriser(): void
    {
        abort_unless(Acces::ecoleCourante(), 404);
        abort_unless(Acces::peutVoirNotes() || Acces::peutDeliberer(), 403, 'Permission insuffisante.');
    }

    private function autoriserDeliberation(): void
    {
        $this->autoriser();
        abort_unless(Acces::peutDeliberer(), 403, 'Permission insuffisante.');
    }
}
