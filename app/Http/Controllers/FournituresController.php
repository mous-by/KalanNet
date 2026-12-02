<?php

namespace App\Http\Controllers;

use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\Eleve;
use App\Support\Lv2;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Remise des fournitures scolaires du secondaire (bon de garantie) : le QR code du bon ouvre la page de vérification
 * de l'élève (déjà servi cette année ou non) ; la remise s'y enregistre d'un clic, ou depuis la liste de la classe.
 * Une seule remise par élève et par année scolaire : une deuxième est refusée.
 */
class FournituresController extends Controller
{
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

    /** Page ouverte par le QR code du bon : l'élève, son cycle et ce qui a déjà été remis. */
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
            'historique' => collect($remises)->map(fn ($r, $idAnnee) => ['annee' => $annees[$idAnnee] ?? '', 'remis_le' => $r->remis_le, 'par' => $r->par])->sortBy('annee')->values(),
        ]);
    }

    /** Enregistre la remise de l'année d'inscription de l'élève ; refusée si elle a déjà eu lieu. */
    public function remettre(Request $request, int $eleve)
    {
        $this->autoriser();
        $eleve = $this->eleveDeLEcole($eleve);
        if (!Lv2::classeConcernee($eleve->classe)) {
            return back()->with('error', 'Le bon de fournitures concerne les élèves du secondaire.');
        }
        $deja = DB::table('remises_fournitures')->where('id_eleve', $eleve->id_eleve)->where('id_annee', $eleve->id_annee)->first();
        $nom = trim($eleve->prenom_eleve.' '.$eleve->nom_eleve);
        if ($deja) {
            $message = "Fournitures déjà remises à {$nom} cette année, le ".\Illuminate\Support\Carbon::parse($deja->remis_le)->format('d/m/Y à H:i').'. Rien n\'a été enregistré.';

            return $request->expectsJson() ? response()->json(['message' => $message], 409) : back()->with('error', $message);
        }
        DB::table('remises_fournitures')->insert([
            'id_eleve' => $eleve->id_eleve, 'id_ecole' => $eleve->id_ecole, 'id_annee' => $eleve->id_annee, 'id_classe' => $eleve->id_classe,
            'remis_par' => Auth::id(), 'remis_le' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $message = "Remise des fournitures enregistrée pour {$nom}.";

        return $request->expectsJson() ? response()->json(['message' => $message, 'remis_le' => now()->format('d/m/Y H:i')]) : back()->with('success', $message);
    }

    /** Annule une remise enregistrée par erreur (année d'inscription de l'élève). */
    public function annuler(Request $request, int $eleve)
    {
        $this->autoriser();
        $eleve = $this->eleveDeLEcole($eleve);
        DB::table('remises_fournitures')->where('id_eleve', $eleve->id_eleve)->where('id_annee', $eleve->id_annee)->delete();
        $message = 'Remise annulée pour '.trim($eleve->prenom_eleve.' '.$eleve->nom_eleve).'.';

        return $request->expectsJson() ? response()->json(['message' => $message]) : back()->with('success', $message);
    }

    /** Liste d'une classe du secondaire : qui a reçu ses fournitures cette année, remise d'un clic. */
    public function classe(Request $request)
    {
        $this->autoriser();
        $idEcole = session('idEcole');
        $classes = Classe::where('idEcole', $idEcole)->orderBy('nom_classe')->get()->filter(fn ($c) => Lv2::classeConcernee($c))->values();
        $annees = AnneeScolaire::orderByDesc('id_anneeScolaire')->get();
        $idAnnee = (int) ($request->query('id_annee') ?: AnneeScolaire::enCours($idEcole ? (int) $idEcole : null)?->id_anneeScolaire);
        $classe = $classes->firstWhere('id_classe', (int) $request->query('id_classe'));
        $eleves = $classe
            ? Eleve::where('id_ecole', $idEcole)->where('id_classe', $classe->id_classe)->where('id_annee', $idAnnee)->where('etat_dossier', 0)
                ->orderBy('nom_eleve')->orderBy('prenom_eleve')->get()
            : collect();
        $remises = self::remises($eleves->pluck('id_eleve'));

        return view('fournitures.classe', compact('classes', 'annees', 'idAnnee', 'classe', 'eleves', 'remises'));
    }
}
