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
 * Tenue scolaire (établissements privés) : articles et stock, ventes aux élèves, caisse Tenue et versements
 * vers la grande caisse.
 */
class TenueScolaireController extends Controller
{
    public function __construct(private TenueScolaire $tenues)
    {
    }

    // ───────────── Articles et stock ─────────────

    public function articles()
    {
        $ecole = $this->ecole('tenues_apercu');
        $mouvements = DB::table('tenues_mouvements_stock as m')->join('tenues_articles as a', 'a.id', '=', 'm.id_article')
            ->leftJoin('utilisateurs as u', 'u.idUtilisateur', '=', 'm.id_utilisateur')
            ->where('m.id_ecole', $ecole->idEcole)->whereIn('m.type', ['entree', 'ajustement'])
            ->orderByDesc('m.id')->limit(50)->get(['m.*', 'a.libelle', 'a.taille', 'u.nomPrenom as par']);

        return view('tenues.articles', [
            'articles' => $this->tenues->articles((int) $ecole->idEcole),
            'mouvements' => $mouvements,
            'peutGerer' => $this->peut('tenues_articles'),
        ]);
    }

    public function enregistrerArticle(Request $request, ?int $id = null)
    {
        $ecole = $this->ecole('tenues_articles');
        $data = $request->validate([
            'libelle' => 'required|string|max:120',
            'taille' => 'nullable|string|max:30',
            'prix' => 'required|numeric|min:0|max:100000000',
            'actif' => 'nullable|boolean',
        ]);
        $data['actif'] = $request->boolean('actif', $id === null);
        $this->tenues->enregistrerArticle((int) $ecole->idEcole, $data, $id);

        return back()->with('success', $id ? 'Article modifié.' : 'Article ajouté : faites une entrée en stock pour pouvoir le vendre.');
    }

    public function stock(Request $request)
    {
        $ecole = $this->ecole('tenues_articles');
        $data = $request->validate([
            'id_article' => 'required|integer',
            'type' => 'required|in:entree,ajustement',
            'quantite' => 'required|integer|between:-100000,100000|not_in:0',
            'motif' => 'nullable|required_if:type,ajustement|string|max:255',
        ], ['motif.required_if' => 'Donnez le motif de la correction (inventaire, article abîmé…).']);
        $this->tenues->mouvementStock((int) $ecole->idEcole, (int) $data['id_article'], (int) $data['quantite'], $data['type'], $data['motif'] ?? null, Auth::user());

        return back()->with('success', 'Stock mis à jour.');
    }

    // ───────────── Ventes ─────────────

    public function ventes(Request $request)
    {
        $ecole = $this->ecole('tenues_apercu');
        $idEcole = (int) $ecole->idEcole;
        $idAnnee = (int) ($request->query('id_annee') ?: AnneeAffichee::id($idEcole));
        $idClasse = (int) $request->query('id_classe');
        $filtre = in_array($request->query('etat'), ['reste', 'solde', 'annulee'], true) ? $request->query('etat') : null;

        $ventes = DB::table('tenues_ventes as v')->join('eleve as e', 'e.id_eleve', '=', 'v.id_eleve')
            ->leftJoin('classe as c', 'c.id_classe', '=', 'v.id_classe')
            ->leftJoinSub(DB::table('tenues_paiements')->where('statut', 'paye')->groupBy('id_vente')->selectRaw('id_vente, SUM(montant) as paye'), 'p', 'p.id_vente', '=', 'v.id')
            ->where('v.id_ecole', $idEcole)->when($idAnnee, fn ($q) => $q->where('v.id_annee', $idAnnee))
            ->when($idClasse, fn ($q) => $q->where('v.id_classe', $idClasse))
            ->whereIn('v.id_eleve', $this->elevesVisibles())
            ->orderByDesc('v.id')->limit(1000)
            ->get(['v.*', 'e.nom_eleve', 'e.prenom_eleve', 'e.matricule', 'c.nom_classe', DB::raw('COALESCE(p.paye, 0) as paye')])
            ->map(function ($v) {
                $v->reste = $v->statut === 'active' ? round($v->montant_total - $v->paye, 2) : 0;

                return $v;
            });
        $actives = $ventes->where('statut', 'active');
        $totaux = ['vendu' => $actives->sum('montant_total'), 'paye' => $actives->sum('paye'), 'reste' => $actives->sum('reste')];
        $ventes = match ($filtre) {
            'reste' => $ventes->where('statut', 'active')->where('reste', '>', 0),
            'solde' => $ventes->where('statut', 'active')->where('reste', '<=', 0),
            'annulee' => $ventes->where('statut', 'annulee'),
            default => $ventes,
        };

        $eleves = collect();
        if ($idClasse && $this->peut('tenues_vendre')) {
            $eleves = Eleve::query()->where('id_ecole', $idEcole)->where('id_classe', $idClasse)->where('id_annee', $idAnnee)
                ->where('etat_dossier', 0)->orderBy('nom_eleve')->orderBy('prenom_eleve')->get(['id_eleve', 'nom_eleve', 'prenom_eleve', 'matricule']);
        }

        return view('tenues.ventes', [
            'ventes' => $ventes->values(),
            'totaux' => $totaux,
            'classes' => Classe::query()->where('idEcole', $idEcole)->orderBy('nom_classe')->get(['id_classe', 'nom_classe']),
            'annees' => \App\Models\AnneeScolaire::orderByDesc('id_anneeScolaire')->get(),
            'idAnnee' => $idAnnee,
            'idClasse' => $idClasse,
            'filtre' => $filtre,
            'eleves' => $eleves,
            'dejaAchete' => $eleves->isEmpty() ? collect() : DB::table('tenues_ventes')->where('id_ecole', $idEcole)->where('id_annee', $idAnnee)
                ->where('statut', 'active')->whereIn('id_eleve', $eleves->pluck('id_eleve'))->pluck('id_eleve')->flip(),
            'articles' => $this->tenues->articles($idEcole, true),
            'caisse' => $this->tenues->caisse($idEcole),
            'peutVendre' => $this->peut('tenues_vendre'),
        ]);
    }

    public function vendre(Request $request)
    {
        $ecole = $this->ecole('tenues_vendre');
        $data = $request->validate([
            'id_eleve' => 'required|integer',
            'quantites' => 'required|array',
            'quantites.*' => 'nullable|integer|min:0|max:1000',
            'montant' => 'nullable|numeric|min:0',
        ], ['id_eleve.required' => 'Choisissez l\'élève.']);
        $eleve = Eleve::query()->where('id_ecole', $ecole->idEcole)->findOrFail((int) $data['id_eleve']);
        $r = $this->tenues->vendre((int) $ecole->idEcole, $eleve, $data['quantites'], (float) ($data['montant'] ?? 0), Auth::user());

        return redirect()->route('tenues.vente', $r['vente'])->with('success', 'Vente enregistrée.'.($r['paiement'] ? ' Le reçu s\'ouvre pour impression.' : ''))
            ->with('recu_a_imprimer', $r['paiement']);
    }

    /** Vente groupée : le même kit (quantité par article) à plusieurs élèves d'une classe, chacun avec ses tailles. */
    public function vendreGroupe(Request $request)
    {
        $ecole = $this->ecole('tenues_vendre');
        $idEcole = (int) $ecole->idEcole;
        $data = $request->validate([
            'kit' => 'required|array',
            'kit.*' => 'nullable|integer|min:0|max:100',
            'eleves' => 'required|array|max:300',
            'eleves.*.choisi' => 'nullable|boolean',
            'eleves.*.taille' => 'nullable|array',
            'eleves.*.taille.*' => 'nullable|integer',
            'eleves.*.montant' => 'nullable|numeric|min:0',
            'tout_payer' => 'nullable|boolean',
        ], ['eleves.required' => 'Cochez au moins un élève.']);

        $articles = $this->tenues->articles($idEcole, true)->keyBy('id');
        $kit = [];
        foreach ($data['kit'] as $cle => $qte) {
            $libelle = base64_decode((string) $cle, true);
            if ($libelle !== false && (int) $qte > 0) {
                $kit[$libelle] = (int) $qte;
            }
        }
        if ($kit === []) {
            return back()->withInput()->withErrors(['kit' => 'Indiquez la quantité d\'au moins un article du kit.']);
        }

        $lignes = [];
        foreach ($data['eleves'] as $idEleve => $choix) {
            if (empty($choix['choisi'])) {
                continue;
            }
            $eleve = Eleve::query()->where('id_ecole', $idEcole)->find((int) $idEleve) ?? abort(404);
            $quantites = [];
            $total = 0.0;
            foreach ($kit as $libelle => $qte) {
                $idArticle = (int) ($choix['taille'][base64_encode($libelle)] ?? 0);
                $article = $articles->get($idArticle);
                if (!$article || $article->libelle !== $libelle) {
                    return back()->withInput()->withErrors(['eleves' => trim($eleve->nom_eleve.' '.$eleve->prenom_eleve)." : choisissez la taille pour « {$libelle} »."]);
                }
                $quantites[$idArticle] = ($quantites[$idArticle] ?? 0) + $qte;
                $total += $qte * (float) $article->prix;
            }
            $montant = $request->boolean('tout_payer') ? $total : (float) ($choix['montant'] ?? 0);
            $lignes[] = ['eleve' => $eleve, 'quantites' => $quantites, 'montant' => $montant];
        }

        $resultats = $this->tenues->vendreEnGroupe($idEcole, $lignes, Auth::user());
        $paiements = array_values(array_filter(array_column($resultats, 'paiement')));

        return back()->with('success', count($resultats).' vente(s) enregistrée(s).'.($paiements ? ' Les reçus s\'ouvrent pour impression.' : ''))
            ->with('recus_a_imprimer', $paiements);
    }

    /** Plusieurs reçus dans un seul PDF (vente groupée). */
    public function recus(Request $request)
    {
        $ecole = $this->ecole('tenues_apercu');
        $ids = collect(explode(',', (string) $request->query('ids')))->map(fn ($i) => (int) $i)->filter()->unique()->take(300);
        $recus = [];
        foreach (DB::table('tenues_paiements')->where('id_ecole', $ecole->idEcole)->whereIn('id', $ids)->orderBy('id')->get() as $paiement) {
            $recus[] = $this->donneesRecu($paiement, $this->venteDeLEcole($ecole, (int) $paiement->id_vente));
        }
        abort_if($recus === [], 404);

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

        return back()->with('success', 'Vente annulée : les articles sont revenus en stock.');
    }

    public function recu(int $id)
    {
        $ecole = $this->ecole('tenues_apercu');
        $paiement = $this->paiementDeLEcole($ecole, $id);
        $vente = $this->venteDeLEcole($ecole, (int) $paiement->id_vente);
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

    public function creerCaisse(Request $request)
    {
        $ecole = $this->ecole('tenues_caisse');
        $data = $request->validate(['libelle' => 'required|string|max:120']);
        $this->tenues->creerCaisse((int) $ecole->idEcole, $data['libelle'], Auth::user());

        return back()->with('success', 'Caisse Tenue créée.');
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
