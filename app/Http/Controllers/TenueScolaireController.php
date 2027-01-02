<?php

namespace App\Http\Controllers;

use App\Models\Classe;
use App\Models\Ecole;
use App\Models\Eleve;
use App\Services\TenueScolaire\TenueScolaire;
use App\Support\AnneeAffichee;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Tenue scolaire (établissements privés) : prix par classe, encaissements dans la caisse Tenue, reçus, versements vers la
 * grande caisse confirmés par celle-ci.
 */
class TenueScolaireController extends Controller
{
    public function __construct(private TenueScolaire $tenues)
    {
    }

    // ───────────── Prix par classe et encaissements ─────────────

    /**
     * Page unique : le prix de la tenue de chaque classe, puis, pour la classe choisie, la liste des élèves avec ce
     * qu'ils ont payé et ce qui reste ; on coche, on encaisse, les reçus s'impriment.
     */
    public function ventes(Request $request)
    {
        $ecole = $this->ecole('tenues_apercu');
        $idEcole = (int) $ecole->idEcole;
        $idAnnee = (int) ($request->query('id_annee') ?: AnneeAffichee::id($idEcole));
        $idClasse = (int) $request->query('id_classe');
        $tarifs = $this->tenues->tarifs($idEcole);
        $classes = \App\Support\ClassesAnnee::filtrer(Classe::query()->where('idEcole', $idEcole)->orderBy('nom_classe')->get(['id_classe', 'nom_classe', 'ordreEnseignement']),
            \App\Models\AnneeScolaire::find($idAnnee))->values();

        // Ventes de l'année : payé et reste par vente.
        $ventes = DB::table('tenues_ventes as v')
            ->leftJoinSub(DB::table('tenues_paiements')->where('statut', 'paye')->groupBy('id_vente')->selectRaw('id_vente, SUM(montant) as paye'), 'p', 'p.id_vente', '=', 'v.id')
            ->where('v.id_ecole', $idEcole)->where('v.id_annee', $idAnnee)->where('v.statut', 'active')
            ->get(['v.id', 'v.id_eleve', 'v.id_classe', 'v.montant_total', DB::raw('COALESCE(p.paye, 0) as paye')]);

        // Résumé par classe : élèves, tenues prises, payé, reste.
        $effectifs = DB::table('eleve')->where('id_ecole', $idEcole)->where('id_annee', $idAnnee)->where('etat_dossier', 0)
            ->groupBy('id_classe')->selectRaw('id_classe, COUNT(*) as n')->pluck('n', 'id_classe');
        $resume = $classes->map(fn ($c) => (object) [
            'classe' => $c,
            'prix' => $tarifs[(int) $c->id_classe] ?? null,
            'eleves' => (int) ($effectifs[$c->id_classe] ?? 0),
            'prises' => $ventes->where('id_classe', $c->id_classe)->count(),
            'paye' => (float) $ventes->where('id_classe', $c->id_classe)->sum('paye'),
            'reste' => (float) $ventes->where('id_classe', $c->id_classe)->sum(fn ($v) => max(0, $v->montant_total - $v->paye)),
        ]);

        $eleves = collect();
        if ($idClasse) {
            $parEleve = $ventes->keyBy('id_eleve');
            $eleves = Eleve::query()->where('id_ecole', $idEcole)->where('id_classe', $idClasse)->where('id_annee', $idAnnee)
                ->where('etat_dossier', 0)->orderBy('nom_eleve')->orderBy('prenom_eleve')->get(['id_eleve', 'nom_eleve', 'prenom_eleve', 'matricule'])
                ->map(function ($e) use ($parEleve, $tarifs, $idClasse) {
                    $v = $parEleve->get($e->id_eleve);
                    $e->vente = $v?->id;
                    $e->prix = $v ? (float) $v->montant_total : ($tarifs[$idClasse] ?? null);
                    $e->paye = $v ? (float) $v->paye : 0.0;
                    $e->reste = $e->prix !== null ? max(0, round($e->prix - $e->paye, 2)) : null;

                    return $e;
                });
        }

        return view('tenues.ventes', [
            'resume' => $resume,
            'totaux' => ['paye' => $resume->sum('paye'), 'reste' => $resume->sum('reste'), 'prises' => $resume->sum('prises')],
            'classes' => $classes,
            'tarifs' => $tarifs,
            'annees' => \App\Models\AnneeScolaire::orderByDesc('id_anneeScolaire')->get(),
            'idAnnee' => $idAnnee,
            'idClasse' => $idClasse,
            'classe' => $idClasse ? $classes->firstWhere('id_classe', $idClasse) : null,
            'eleves' => $eleves,
            'soldeCaisse' => $this->tenues->soldes($idEcole)['solde'],
            'peutVendre' => $this->peut('tenues_vendre'),
            'peutPrix' => $this->peut('tenues_articles'),
        ]);
    }

    public function tarifs(Request $request)
    {
        $ecole = $this->ecole('tenues_articles');
        $data = $request->validate(['prix' => 'required|array', 'prix.*' => ['nullable', 'regex:/^[\d\s\x{a0}\x{202f}]*([.,]\d+)?$/u']],
            ['prix.*.regex' => 'Un prix n\'est pas un nombre.']);
        $prix = array_map(fn ($v) => str_replace(',', '.', (string) $v), $data['prix']);
        $n = $this->tenues->enregistrerTarifs((int) $ecole->idEcole, $prix);

        return back()->with('success', $n.' prix enregistré(s). Les tenues déjà prises gardent leur prix.');
    }

    /** Encaisser pour les élèves cochés d'une classe (0 = tenue donnée, payée plus tard). */
    public function encaisser(Request $request)
    {
        $ecole = $this->ecole('tenues_vendre');
        $idEcole = (int) $ecole->idEcole;
        $data = $request->validate([
            'eleves' => 'required|array|max:500',
            'eleves.*.choisi' => 'nullable|boolean',
            'eleves.*.montant' => 'nullable|numeric|min:0',
        ], ['eleves.required' => 'Cochez au moins un élève.']);

        $lignes = [];
        foreach ($data['eleves'] as $idEleve => $choix) {
            if (empty($choix['choisi'])) {
                continue;
            }
            $eleve = Eleve::query()->where('id_ecole', $idEcole)->find((int) $idEleve) ?? abort(404);
            $lignes[] = ['eleve' => $eleve, 'montant' => (float) ($choix['montant'] ?? 0)];
        }
        $resultats = $this->tenues->encaisserPlusieurs($idEcole, $lignes, Auth::user());
        $paiements = array_values(array_filter(array_column($resultats, 'paiement')));

        return back()->with('success', count($resultats).' élève(s) enregistré(s)'.($paiements ? ', '.count($paiements).' paiement(s) reçu(s) dans la caisse Tenue.' : '.'))
            ->with('recus_a_imprimer', $paiements);
    }

    /** Plusieurs reçus dans un seul PDF (encaissement de plusieurs élèves). */
    public function recus(Request $request)
    {
        $ecole = $this->ecole('tenues_apercu');
        $ids = collect(explode(',', (string) $request->query('ids')))->map(fn ($i) => (int) $i)->filter()->unique()->take(300);
        $recus = [];
        foreach (DB::table('tenues_paiements')->where('id_ecole', $ecole->idEcole)->whereIn('id', $ids)->orderBy('id')->get() as $paiement) {
            $recus[] = $this->donneesRecu($paiement, $this->venteDeLEcole($ecole, (int) $paiement->id_vente));
        }
        abort_if($recus === [], 404);

        if ($request->query('format') === 'thermique') {
            return Pdf::loadView('pdf.tenues.recus_thermique', ['ecole' => $ecole, 'recus' => $recus])->setPaper(self::PAPIER_THERMIQUE)->stream('recus-tenue-ticket.pdf');
        }

        return Pdf::loadView('pdf.tenues.recus', ['ecole' => $ecole, 'recus' => $recus])->setPaper('a5')->stream('recus-tenue.pdf');
    }

    private function donneesRecu(object $paiement, object $vente): array
    {
        $payeAvant = (float) DB::table('tenues_paiements')->where('id_vente', $vente->id)->where('statut', 'paye')->where('id', '<', $paiement->id)->sum('montant');
        $payeApres = $payeAvant + ($paiement->statut === 'paye' ? (float) $paiement->montant : 0);

        return [
            'paiement' => $paiement,
            'vente' => $vente,
            'lignes' => DB::table('tenues_ventes_lignes')->where('id_vente', $vente->id)->get(),
            'payeApres' => $payeApres,
            'reste' => max(0, round($vente->montant_total - $payeApres, 2)),
            'caissier' => DB::table('utilisateurs')->where('idUtilisateur', $paiement->id_utilisateur)->value('nomPrenom'),
        ];
    }

    public function vente(int $id)
    {
        $ecole = $this->ecole('tenues_apercu');
        $vente = $this->venteDeLEcole($ecole, $id);

        return view('tenues.vente', [
            'vente' => $vente,
            'lignes' => DB::table('tenues_ventes_lignes')->where('id_vente', $id)->get(),
            'paiements' => DB::table('tenues_paiements as p')->leftJoin('utilisateurs as u', 'u.idUtilisateur', '=', 'p.id_utilisateur')
                ->where('p.id_vente', $id)->orderBy('p.id')->get(['p.*', 'u.nomPrenom as par']),
            'paye' => $paye = $this->tenues->paye($id),
            'reste' => $vente->statut === 'active' ? round($vente->montant_total - $paye, 2) : 0,
            'peutVendre' => $this->peut('tenues_vendre'),
            'peutAnnuler' => $this->peut('tenues_annuler'),
        ]);
    }

    public function payer(Request $request, int $id)
    {
        $ecole = $this->ecole('tenues_vendre');
        $this->venteDeLEcole($ecole, $id);
        $data = $request->validate(['montant' => 'required|numeric|min:1']);
        $idPaiement = $this->tenues->payer((int) $ecole->idEcole, $id, (float) $data['montant'], Auth::user());

        return back()->with('success', 'Paiement enregistré. Le reçu s\'ouvre pour impression.')->with('recu_a_imprimer', $idPaiement);
    }

    public function annulerPaiement(Request $request, int $id)
    {
        $ecole = $this->ecole('tenues_annuler');
        $data = $request->validate(['motif' => 'required|string|max:255'], ['motif.required' => 'Donnez le motif de l\'annulation.']);
        $this->paiementDeLEcole($ecole, $id);
        $this->tenues->annulerPaiement((int) $ecole->idEcole, $id, $data['motif'], Auth::user());

        return back()->with('success', 'Paiement annulé.');
    }

    public function annulerVente(Request $request, int $id)
    {
        $ecole = $this->ecole('tenues_annuler');
        $this->venteDeLEcole($ecole, $id);
        $data = $request->validate(['motif' => 'required|string|max:255'], ['motif.required' => 'Donnez le motif de l\'annulation.']);
        $this->tenues->annulerVente((int) $ecole->idEcole, $id, $data['motif'], Auth::user());

        return back()->with('success', 'Tenue annulée pour cet élève.');
    }

    /** Rouleau de 80 mm (même format que le ticket des frais scolaires). */
    private const PAPIER_THERMIQUE = [0, 0, 226.77, 650];

    public function recu(Request $request, int $id)
    {
        $ecole = $this->ecole('tenues_apercu');
        $paiement = $this->paiementDeLEcole($ecole, $id);
        $vente = $this->venteDeLEcole($ecole, (int) $paiement->id_vente);
        if ($request->query('format') === 'thermique') {
            return Pdf::loadView('pdf.tenues.recus_thermique', ['ecole' => $ecole, 'recus' => [$this->donneesRecu($paiement, $vente)]])
                ->setPaper(self::PAPIER_THERMIQUE)->stream('recu-tenue-ticket-'.self::numeroRecu($paiement).'.pdf');
        }
        $pdf = Pdf::loadView('pdf.tenues.recu', ['ecole' => $ecole] + $this->donneesRecu($paiement, $vente))->setPaper('a5');

        return $pdf->stream('recu-tenue-'.self::numeroRecu($paiement).'.pdf');
    }

    public static function numeroRecu(object $paiement): string
    {
        return 'RT-'.\Illuminate\Support\Carbon::parse($paiement->date_paiement)->format('Y').'-'.str_pad((string) $paiement->id, 5, '0', STR_PAD_LEFT);
    }

    // ───────────── Caisse Tenue et versements ─────────────

    public function caisse()
    {
        $ecole = $this->ecole('tenues_apercu');
        $idEcole = (int) $ecole->idEcole;
        $user = Auth::user();
        $versements = DB::table('tenues_versements as v')
            ->leftJoin('utilisateurs as a', 'a.idUtilisateur', '=', 'v.verse_par')
            ->leftJoin('utilisateurs as t', 't.idUtilisateur', '=', 'v.traite_par')
            ->where('v.id_ecole', $idEcole)->orderByRaw("CASE WHEN v.statut = 'en_attente' THEN 0 ELSE 1 END")->orderByDesc('v.id')->limit(200)
            ->get(['v.*', 'a.nomPrenom as auteur', 't.nomPrenom as traitant'])
            ->map(function ($v) use ($user) {
                $v->peut_confirmer = $v->statut === 'en_attente' && TenueScolaire::peutConfirmer($user, $v);
                $v->peut_annuler = $v->statut === 'en_attente' && (int) $v->verse_par === (int) $user->idUtilisateur;

                return $v;
            });
        $recettes = DB::table('tenues_paiements as p')->join('tenues_ventes as v', 'v.id', '=', 'p.id_vente')
            ->join('eleve as e', 'e.id_eleve', '=', 'v.id_eleve')
            ->where('p.id_ecole', $idEcole)->orderByDesc('p.id')->limit(100)
            ->get(['p.*', 'e.nom_eleve', 'e.prenom_eleve']);

        return view('tenues.caisse', [
            'caisse' => $this->tenues->caisse($idEcole),
            'soldes' => $this->tenues->soldes($idEcole),
            'versements' => $versements,
            'recettes' => $recettes,
            'peutCaisse' => $this->peut('tenues_caisse'),
        ]);
    }

    public function verser(Request $request)
    {
        $ecole = $this->ecole('tenues_caisse');
        $data = $request->validate(['montant' => 'required|numeric|min:1', 'motif' => 'nullable|string|max:255']);
        $this->tenues->verser((int) $ecole->idEcole, (float) $data['montant'], $data['motif'] ?? null, Auth::user());

        return back()->with('success', 'Versement enregistré : il entrera dans la grande caisse dès que celle-ci aura confirmé l\'avoir reçu.');
    }

    public function traiterVersement(Request $request, int $id)
    {
        $ecole = $this->ecole('tenues_apercu');
        $data = $request->validate(['action' => 'required|in:confirmer,refuser,annuler', 'motif' => 'nullable|string|max:255']);
        $idEcole = (int) $ecole->idEcole;
        match ($data['action']) {
            'confirmer' => $this->tenues->confirmer($idEcole, $id, Auth::user()),
            'refuser' => $this->tenues->refuser($idEcole, $id, Auth::user(), $data['motif'] ?? null),
            'annuler' => $this->tenues->refuser($idEcole, $id, Auth::user(), $data['motif'] ?? null, true),
        };

        return back()->with('success', match ($data['action']) {
            'confirmer' => 'Versement confirmé : le montant est entré dans la grande caisse.',
            'refuser' => 'Versement refusé : le montant reste dans la caisse Tenue.',
            default => 'Versement annulé.',
        });
    }

    // ───────────── Outils ─────────────

    private function ecole(string $permission): Ecole
    {
        $user = Auth::user();
        $idEcole = (int) (session('idEcole') ?: $user->idEcole);
        $ecole = $idEcole ? Ecole::withoutGlobalScopes()->find($idEcole) : null;
        abort_unless($ecole && TenueScolaire::concerne($ecole), 404);
        abort_unless($this->peut($permission), 403);

        return $ecole;
    }

    /** Voir le module : « tenues_apercu », ou n'importe quelle autre permission du module. */
    private function peut(string $permission): bool
    {
        $user = Auth::user();

        return $user->userHasPermission($permission)
            || ($permission === 'tenues_apercu' && $user->userHasAnyPermission(['tenues_articles', 'tenues_vendre', 'tenues_annuler', 'tenues_caisse', 'tenues_versements_confirmer']));
    }

    /** Élèves que l'utilisateur voit (un gestionnaire de complexe : ceux de ses ordres d'enseignement). */
    private function elevesVisibles()
    {
        return Eleve::query()->select('id_eleve');
    }

    private function venteDeLEcole(Ecole $ecole, int $id): object
    {
        $vente = DB::table('tenues_ventes as v')->join('eleve as e', 'e.id_eleve', '=', 'v.id_eleve')->leftJoin('classe as c', 'c.id_classe', '=', 'v.id_classe')
            ->leftJoin('anneescolaire as a', 'a.id_anneeScolaire', '=', 'v.id_annee')
            ->where('v.id_ecole', $ecole->idEcole)->where('v.id', $id)->whereIn('v.id_eleve', $this->elevesVisibles())
            ->first(['v.*', 'e.nom_eleve', 'e.prenom_eleve', 'e.matricule', 'c.nom_classe', 'a.annee']);

        return $vente ?? abort(404);
    }

    private function paiementDeLEcole(Ecole $ecole, int $id): object
    {
        return DB::table('tenues_paiements')->where('id_ecole', $ecole->idEcole)->where('id', $id)->first() ?? abort(404);
    }
}
