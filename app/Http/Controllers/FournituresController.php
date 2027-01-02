<?php

namespace App\Http\Controllers;

use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\Ecole;
use App\Models\Eleve;
use App\Services\Eleves\RemiseFournitures;
use App\Support\Lv2;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Remise des fournitures scolaires du secondaire (bon de garantie) : le QR code du bon ouvre la page de vérification
 * de l'élève ; la remise s'y enregistre d'un clic, ou pour plusieurs élèves d'un coup depuis la liste de la classe
 * (remise globale). La première année, la garantie (2 000 F) est encaissée dans la caisse. Une seule remise par élève
 * et par année ; chaque remise a son reçu (ticket thermique ou A5).
 */
class FournituresController extends Controller
{
    /** Montant de la garantie : permission « Modifier le montant de la garantie des fournitures » (Admin par défaut, délégable). */
    private static function peutRegler(): bool
    {
        $user = Auth::user();

        return $user && ($user->droit === 'SupAdmin' || $user->userHasPermission('fournitures_montant'));
    }

    private function autoriser(): void
    {
        $user = Auth::user();
        abort_unless($user && ($user->droit === 'SupAdmin' || $user->userHasAnyPermission(['eleves_dossier', 'dossiers_eleves_apercu'])), 403, 'Permission insuffisante.');
    }

    private function eleveDeLEcole(int $id): Eleve
    {
        $eleve = Eleve::withoutGlobalScopes()->with('classe')->findOrFail($id);
        abort_unless(Auth::user()->droit === 'SupAdmin' || (int) $eleve->id_ecole === (int) session('idEcole'), 403, 'Cet élève n\'est pas de votre établissement.');

        return $eleve;
    }

    /** Remises déjà faites pour des élèves : [id_eleve => [id_annee => {remis_le, par}]]. */
    public static function remises(iterable $idsEleves): array
    {
        return DB::table('remises_fournitures as r')->leftJoin('utilisateurs as u', 'u.idUtilisateur', '=', 'r.remis_par')
            ->whereIn('r.id_eleve', collect($idsEleves)->all())
            ->get(['r.id_eleve', 'r.id_annee', 'r.remis_le', 'u.nomPrenom as par'])
            ->groupBy('id_eleve')
            ->map(fn ($lignes) => $lignes->keyBy('id_annee')->all())
            ->all();
    }

    /** Page ouverte par le QR code du bon : l'élève, sa garantie, son cycle et ce qui a déjà été remis. */
    public function verifier(int $eleve)
    {
        $this->autoriser();
        $eleve = $this->eleveDeLEcole($eleve);
        $annee = AnneeScolaire::find($eleve->id_annee);
        $remises = self::remises([$eleve->id_eleve])[$eleve->id_eleve] ?? [];
        $annees = AnneeScolaire::whereIn('id_anneeScolaire', array_keys($remises))->pluck('annee', 'id_anneeScolaire');

        return view('fournitures.verifier', [
            'eleve' => $eleve,
            'annee' => $annee,
            'secondaire' => Lv2::classeConcernee($eleve->classe),
            'dejaRemis' => $remises[$eleve->id_annee] ?? null,
            'garantie' => RemiseFournitures::garantie($eleve->id_eleve),
            'montantGarantie' => RemiseFournitures::montantGarantie((int) $eleve->id_ecole),
            'peutEncaisser' => RemiseFournitures::peutEncaisser(),
            'historique' => collect($remises)->map(fn ($r, $idAnnee) => ['annee' => $annees[$idAnnee] ?? '', 'remis_le' => $r->remis_le, 'par' => $r->par])->sortBy('annee')->values(),
        ]);
    }

    /** Remise d'un élève (garantie encaissée d'abord si besoin) ; refusée si elle a déjà eu lieu cette année. */
    public function remettre(Request $request, int $eleve)
    {
        $this->autoriser();
        $eleve = $this->eleveDeLEcole($eleve);
        $nom = trim($eleve->prenom_eleve.' '.$eleve->nom_eleve);
        try {
            $r = app(RemiseFournitures::class)->remettre($eleve);
        } catch (ValidationException $e) {
            $message = collect($e->errors())->flatten()->first();

            return $request->expectsJson() ? response()->json(['message' => $message], 409) : back()->with('error', $message);
        }
        $message = "Remise des fournitures enregistrée pour {$nom}."
            .($r['garantie'] ? ' Garantie de '.number_format($r['garantie'], 0, ',', ' ').' F encaissée dans la caisse.' : '');

        return $request->expectsJson()
            ? response()->json(['message' => $message, 'garantie' => $r['garantie']])
            : back()->with('success', $message)->with('recus_fournitures', [$eleve->id_eleve]);
    }

    /** Remise globale : tous les élèves cochés de la classe, d'un coup ; ceux déjà servis sont ignorés. */
    public function remiseGlobale(Request $request)
    {
        $this->autoriser();
        $data = $request->validate(['eleves' => 'required|array|min:1', 'eleves.*' => 'integer'], ['eleves.required' => 'Cochez au moins un élève.']);
        $faits = []; $garanties = 0; $refus = [];
        foreach (array_unique(array_map('intval', $data['eleves'])) as $id) {
            $eleve = Eleve::withoutGlobalScopes()->with('classe')->find($id);
            if (!$eleve || (Auth::user()->droit !== 'SupAdmin' && (int) $eleve->id_ecole !== (int) session('idEcole'))) {
                continue;
            }
            try {
                $r = app(RemiseFournitures::class)->remettre($eleve);
                $faits[] = $eleve->id_eleve;
                $garanties += $r['garantie'];
            } catch (ValidationException $e) {
                $refus[] = collect($e->errors())->flatten()->first();
            }
        }
        $message = count($faits).' remise(s) enregistrée(s).'
            .($garanties ? ' Garanties encaissées : '.number_format($garanties, 0, ',', ' ').' F.' : '')
            .($refus ? ' '.count($refus).' élève(s) non servi(s) : '.implode(' ', array_slice($refus, 0, 3)).(count($refus) > 3 ? ' …' : '') : '');

        return back()->with($faits ? 'success' : 'error', $message)->with('recus_fournitures', $faits);
    }

    /** Annule une remise enregistrée par erreur (année d'inscription de l'élève). La garantie payée reste acquise. */
    public function annuler(Request $request, int $eleve)
    {
        $this->autoriser();
        $eleve = $this->eleveDeLEcole($eleve);
        DB::table('remises_fournitures')->where('id_eleve', $eleve->id_eleve)->where('id_annee', $eleve->id_annee)->delete();
        $message = 'Remise annulée pour '.trim($eleve->prenom_eleve.' '.$eleve->nom_eleve).'. La garantie déjà payée reste enregistrée.';

        return $request->expectsJson() ? response()->json(['message' => $message]) : back()->with('success', $message);
    }

    /** Reçus de remise (un par élève) : ticket thermique ou A5. */
    public function recus(Request $request)
    {
        $this->autoriser();
        $ids = collect(explode(',', (string) $request->query('eleves')))->map(fn ($id) => (int) $id)->filter()->unique()->take(300)->values();
        $format = $request->query('format') === 'a5' ? 'a5' : 'thermique';
        $eleves = Eleve::withoutGlobalScopes()->with('classe')->whereIn('id_eleve', $ids)
            ->when(Auth::user()->droit !== 'SupAdmin', fn ($q) => $q->where('id_ecole', session('idEcole')))
            ->orderBy('nom_eleve')->orderBy('prenom_eleve')->get();
        $remises = self::remises($eleves->pluck('id_eleve'));
        $garanties = RemiseFournitures::garanties($eleves->pluck('id_eleve'));
        $recus = $eleves->filter(fn ($e) => isset($remises[$e->id_eleve][$e->id_annee]))->map(fn ($e) => [
            'eleve' => $e,
            'remise' => $remises[$e->id_eleve][$e->id_annee],
            'annee' => AnneeScolaire::find($e->id_annee)?->annee,
            // La garantie apparaît sur le reçu de l'année où elle a été payée.
            'garantie' => isset($garanties[$e->id_eleve]) && (int) $garanties[$e->id_eleve]->id_annee === (int) $e->id_annee ? $garanties[$e->id_eleve] : null,
        ])->values();
        abort_if($recus->isEmpty(), 404, 'Aucune remise enregistrée pour ces élèves cette année.');
        $ecole = Ecole::withoutGlobalScopes()->find(session('idEcole') ?: $eleves->first()->id_ecole);

        if ($format === 'a5') {
            // A5 : même présentation que le bon (en-tête officiel, logo, QR code de vérification, cachet).
            $fichier = fn (?string $chemin) => $chemin && file_exists(public_path(ltrim($chemin, '/'))) ? public_path(ltrim($chemin, '/')) : null;
            $logo = $fichier($ecole?->logoEcole);
            $cachet = $fichier($ecole?->cachet);
            $recus = $recus->map(fn ($r) => $r + ['qr' => 'data:image/png;base64,'.base64_encode((new \Endroid\QrCode\Builder\Builder())
                ->build(writer: new \Endroid\QrCode\Writer\PngWriter(), data: route('fournitures.verifier', $r['eleve']->id_eleve), size: 170, margin: 4)->getString())]);

            return Pdf::loadView('pdf.recu_fournitures_a5', compact('recus', 'ecole', 'logo', 'cachet'))->setPaper('a5', 'portrait')->stream('Recus_fournitures.pdf');
        }

        $pdf = Pdf::loadView('pdf.recu_fournitures', compact('recus', 'ecole', 'format'))->setPaper([0, 0, 226.77, 400], 'portrait');

        return $pdf->stream('Recus_fournitures.pdf');
    }

    /** Montant de la garantie de l'école active, réglé par son Admin (ou le SupAdmin). Vide = montant par défaut. */
    public function reglerMontant(Request $request)
    {
        abort_unless(self::peutRegler(), 403, 'Permission insuffisante.');
        $data = $request->validate(['montant_garantie' => 'nullable|numeric|min:0|max:1000000']);
        $idEcole = (int) session('idEcole');
        abort_unless($idEcole, 404);
        $montant = isset($data['montant_garantie']) && (float) $data['montant_garantie'] > 0 ? (float) $data['montant_garantie'] : null;
        DB::table('ecole')->where('idEcole', $idEcole)->update(['montant_garantie_fournitures' => $montant]);

        return back()->with('success', 'Montant de la garantie des fournitures : '.number_format(RemiseFournitures::montantGarantie($idEcole), 0, ',', ' ').' F. Il s\'applique aux prochaines garanties encaissées ; celles déjà payées ne changent pas.');
    }

    /** Liste d'une classe du secondaire : garantie, remise de l'année ; remise d'un clic ou globale. */
    public function classe(Request $request)
    {
        $this->autoriser();
        $idEcole = session('idEcole');
        $annees = AnneeScolaire::orderByDesc('id_anneeScolaire')->get();
        $idAnnee = (int) ($request->query('id_annee') ?: \App\Support\AnneeAffichee::id($idEcole ? (int) $idEcole : null));
        $classes = \App\Support\ClassesAnnee::pourListe(Classe::where('idEcole', $idEcole)->orderBy('nom_classe')->get()->filter(fn ($c) => Lv2::classeConcernee($c))->values(),
            $request->query('id_classe'), $idAnnee);
        $classe = $classes->firstWhere('id_classe', (int) $request->query('id_classe'));
        $eleves = $classe
            ? Eleve::where('id_ecole', $idEcole)->where('id_classe', $classe->id_classe)->where('id_annee', $idAnnee)->where('etat_dossier', 0)
                ->orderBy('nom_eleve')->orderBy('prenom_eleve')->get()
            : collect();
        $remises = self::remises($eleves->pluck('id_eleve'));
        $garanties = RemiseFournitures::garanties($eleves->pluck('id_eleve'));
        $montantGarantie = RemiseFournitures::montantGarantie($idEcole ? (int) $idEcole : null);
        $peutRegler = self::peutRegler();
        $peutEncaisser = RemiseFournitures::peutEncaisser();

        return view('fournitures.classe', compact('classes', 'annees', 'idAnnee', 'classe', 'eleves', 'remises', 'garanties', 'montantGarantie', 'peutEncaisser', 'peutRegler'));
    }
}
