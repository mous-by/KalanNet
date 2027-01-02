<?php

namespace App\Http\Controllers;

use App\Models\AppelEpreuve;
use App\Models\Classe;
use App\Models\Controle;
use App\Models\Ecole;
use App\Models\Eleve;
use App\Services\ConductNoteService;
use App\Support\AnneeAffichee;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Billet d'entrée en classe pour un élève du secondaire général arrivé en retard : le surveillant cherche l'élève,
 * l'heure d'arrivée est déjà remplie, le billet s'imprime. Le retard est enregistré comme lors d'un appel de
 * présence (statut « Retard » de l'école, note de conduite recalculée, parents avertis si le statut le prévoit).
 */
class BilletEntreeController extends Controller
{
    public const PERMISSIONS = ['controle_creation', 'controle_création'];

    public const LIBELLE = "Billet d'entrée — retard";

    public static function autorise($user): bool
    {
        return $user && ($user->droit === 'SupAdmin' || $user->userHasAnyPermission(self::PERMISSIONS));
    }

    /** L'école a des classes du secondaire général. */
    public static function ecoleConcernee(?int $idEcole): bool
    {
        return $idEcole && Classe::where('idEcole', $idEcole)->where('ordreEnseignement', 'secondairegenerale')->exists();
    }

    private function ecole(): Ecole
    {
        abort_unless(self::autorise(Auth::user()), 403);
        $ecole = Ecole::withoutGlobalScopes()->find((int) (session('idEcole') ?: Auth::user()->idEcole));
        abort_unless($ecole && self::ecoleConcernee((int) $ecole->idEcole), 404);

        return $ecole;
    }

    public function index()
    {
        $ecole = $this->ecole();
        $idEcole = (int) $ecole->idEcole;

        return view('billets-entree.index', [
            'eleves' => $this->elevesConcernes($idEcole),
            'billets' => $this->billetsDuJour($idEcole),
            'maintenant' => now()->format('H:i'),
        ]);
    }

    public function store(Request $request)
    {
        $billet = $this->enregistrerRetard($request);

        return redirect()->route('billets-entree.index')->with('success', 'Retard enregistré. Le billet s\'ouvre pour impression.')
            ->with('billet_a_imprimer', $billet->id_controle_eleve);
    }

    /** Application mobile : élèves du secondaire général de l'année affichée et billets du jour. */
    public function apiIndex()
    {
        $ecole = $this->ecole();
        $idEcole = (int) $ecole->idEcole;

        return response()->json([
            'eleves' => $this->elevesConcernes($idEcole)->map(fn ($e) => [
                'id_eleve' => (int) $e->id_eleve,
                'nom' => trim($e->prenom_eleve.' '.$e->nom_eleve),
                'matricule' => $e->matricule,
                'classe' => $e->nom_classe,
            ])->values(),
            'billets' => $this->billetsDuJour($idEcole)->map(fn ($b) => [
                'id' => (int) $b->id_controle_eleve,
                'heure' => substr((string) $b->heure_debut, 0, 5),
                'eleve' => trim($b->prenom_eleve.' '.$b->nom_eleve),
                'classe' => $b->nom_classe,
                'motif' => $this->motifDuLibelle((string) $b->libelle),
            ])->values(),
            'maintenant' => now()->format('H:i'),
        ]);
    }

    public function apiStore(Request $request)
    {
        $billet = $this->enregistrerRetard($request);

        return response()->json(['message' => 'Retard enregistré.', 'id' => (int) $billet->id_controle_eleve]);
    }

    public function apiDestroy(int $id)
    {
        $this->supprimerBillet($id);

        return response()->json(['message' => 'Billet supprimé : le retard est retiré des contrôles de l\'élève.']);
    }

    private function elevesConcernes(int $idEcole)
    {
        $idAnnee = (int) AnneeAffichee::id($idEcole);

        return DB::table('eleve as e')->join('classe as c', 'c.id_classe', '=', 'e.id_classe')
            ->where('e.id_ecole', $idEcole)->where('e.id_annee', $idAnnee)->where('e.etat_dossier', 0)->where('c.ordreEnseignement', 'secondairegenerale')
            ->orderBy('c.nom_classe')->orderBy('e.nom_eleve')->orderBy('e.prenom_eleve')
            ->get(['e.id_eleve', 'e.prenom_eleve', 'e.nom_eleve', 'e.matricule', 'c.nom_classe']);
    }

    private function motifDuLibelle(string $libelle): string
    {
        return trim((string) preg_replace('/^'.preg_quote(self::LIBELLE, '/').'\s*:?\s*/u', '', $libelle));
    }

    /** Enregistre le retard comme un appel de présence : statut « Retard », conduite recalculée, parents avertis. */
    private function enregistrerRetard(Request $request): AppelEpreuve
    {
        $ecole = $this->ecole();
        $idEcole = (int) $ecole->idEcole;
        $data = $request->validate([
            'id_eleve' => 'required|integer',
            'heure' => 'required|date_format:H:i',
            'motif' => 'nullable|string|max:150',
        ], ['id_eleve.required' => 'Choisissez l\'élève.']);
        $eleve = Eleve::with('classe')->where('id_ecole', $idEcole)->where('etat_dossier', 0)->findOrFail((int) $data['id_eleve']);
        abort_unless($eleve->classe?->ordreEnseignement === 'secondairegenerale', 404);

        $statut = $this->statutRetard($idEcole);
        $trimestre = self::trimestreDuMois((int) now()->format('n'));
        $motif = trim((string) ($data['motif'] ?? ''));
        $billet = DB::transaction(function () use ($eleve, $idEcole, $statut, $trimestre, $data, $motif) {
            $billet = AppelEpreuve::create([
                'id_eleve' => $eleve->id_eleve,
                'id_classe' => $eleve->id_classe,
                'id_matiere' => 0,
                'id_annee_scolaire' => $eleve->id_annee,
                'id_trimestre' => $trimestre,
                'id_ecole' => $idEcole,
                'date' => now()->toDateString(),
                'libelle' => mb_substr(self::LIBELLE.($motif !== '' ? ' : '.$motif : ''), 0, 255),
                'heure_debut' => $data['heure'],
                'heure_fin' => $data['heure'],
                'notifier_parent' => $statut->alertControle === 'oui',
                'id_controle' => $statut->id_controle,
            ]);
            app(ConductNoteService::class)->syncClass((int) $eleve->id_classe, (int) $eleve->id_annee, $trimestre, $idEcole);

            return $billet;
        });
        if ($statut->alertControle === 'oui') {
            app(AppelEpreuveController::class)->notifierParents((int) $eleve->id_eleve, (int) $statut->id_controle,
                ['libelle' => self::LIBELLE, 'date' => now()->toDateString()], $idEcole);
        }

        return $billet;
    }

    public function billet(Request $request, int $id)
    {
        $ecole = $this->ecole();
        $billet = DB::table('controle_eleve as ce')->join('eleve as e', 'e.id_eleve', '=', 'ce.id_eleve')->leftJoin('classe as c', 'c.id_classe', '=', 'ce.id_classe')
            ->where('ce.id_ecole', $ecole->idEcole)->where('ce.id_controle_eleve', $id)->where('ce.libelle', 'like', self::LIBELLE.'%')
            ->first(['ce.*', 'e.prenom_eleve', 'e.nom_eleve', 'e.matricule', 'c.nom_classe']) ?? abort(404);
        $thermique = $request->query('format') === 'thermique';
        $pdf = Pdf::loadView('pdf.billet-entree', ['billet' => $billet, 'ecole' => $ecole, 'thermique' => $thermique,
            'motif' => $this->motifDuLibelle((string) $billet->libelle)]);
        // A6 paysage, ou ticket de 80 mm pour une imprimante thermique.
        $pdf->setPaper($thermique ? [0, 0, 226.77, 340] : 'a6', $thermique ? 'portrait' : 'landscape');

        return $pdf->stream('billet-entree-'.$id.'.pdf');
    }

    /** Billet fait par erreur : le retard est retiré des contrôles de l'élève et sa note de conduite recalculée. */
    public function destroy(int $id)
    {
        $this->supprimerBillet($id);

        return redirect()->route('billets-entree.index')->with('success', 'Billet supprimé : le retard est retiré des contrôles de l\'élève.');
    }

    private function supprimerBillet(int $id): void
    {
        $ecole = $this->ecole();
        $billet = AppelEpreuve::withoutGlobalScopes()->where('id_ecole', $ecole->idEcole)->where('libelle', 'like', self::LIBELLE.'%')
            ->findOrFail($id);
        DB::transaction(function () use ($billet, $ecole) {
            $billet->delete();
            app(ConductNoteService::class)->syncClass((int) $billet->id_classe, (int) $billet->id_annee_scolaire, (int) $billet->id_trimestre, (int) $ecole->idEcole);
        });
    }

    /** Statut « Retard » de l'école ; créé (sans pénalité) s'il n'existe pas. */
    private function statutRetard(int $idEcole): Controle
    {
        $statut = Controle::withoutGlobalScopes()->where('id_ecole', $idEcole)->whereRaw("LOWER(TRIM(type_controle)) = 'retard'")->first();

        return $statut ?? Controle::withoutGlobalScopes()->create(['type_controle' => 'Retard', 'alertControle' => 'non', 'penalite_conduite' => 0, 'id_ecole' => $idEcole]);
    }

    /** Trimestre d'après le mois : septembre-décembre 1er, janvier-mars 2e, avril-août 3e. */
    public static function trimestreDuMois(int $mois): int
    {
        return $mois >= 9 ? 1 : ($mois <= 3 ? 2 : 3);
    }

    private function billetsDuJour(int $idEcole)
    {
        return DB::table('controle_eleve as ce')->join('eleve as e', 'e.id_eleve', '=', 'ce.id_eleve')->leftJoin('classe as c', 'c.id_classe', '=', 'ce.id_classe')
            ->where('ce.id_ecole', $idEcole)->where('ce.date', now()->toDateString())->where('ce.libelle', 'like', self::LIBELLE.'%')
            ->orderByDesc('ce.id_controle_eleve')->get(['ce.id_controle_eleve', 'ce.heure_debut', 'ce.libelle', 'e.prenom_eleve', 'e.nom_eleve', 'c.nom_classe']);
    }
}
