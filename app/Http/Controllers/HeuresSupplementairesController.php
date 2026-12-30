<?php

namespace App\Http\Controllers;

use App\Models\AnneeScolaire;
use App\Models\Ecole;
use App\Support\Modulaire\CarriereEnseignant;
use App\Support\Modulaire\HeuresSupplementaires;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Heures supplémentaires des enseignants (établissement à formation modulaire ou lycée public) : liste de la période, au format
 * transmis à l'administration, et emplois du temps individuels des enseignants concernés.
 */
class HeuresSupplementairesController extends Controller
{
    public function index(Request $request)
    {
        [$ecole, $annee, $filtres] = $this->contexte($request);

        return view('enseignants.heures_supplementaires', [
            'ecole' => $ecole, 'annee' => $annee, 'filtres' => $filtres,
            'annees' => AnneeScolaire::orderByDesc('date_debut')->get(),
            'lignes' => HeuresSupplementaires::liste($ecole->idEcole, $annee->id_anneeScolaire, $filtres['tous']),
        ]);
    }

    public function pdf(Request $request)
    {
        [$ecole, $annee, $filtres] = $this->contexte($request);
        $lignes = HeuresSupplementaires::liste($ecole->idEcole, $annee->id_anneeScolaire, $filtres['tous']);

        return Pdf::loadView('pdf.enseignants.heures_supplementaires', [
            'ecole' => $ecole, 'annee' => $annee, 'filtres' => $filtres, 'lignes' => $lignes,
            'periode' => TimetableController::libellePeriode($filtres['du'], $filtres['au']),
            'avecEdt' => $request->boolean('edt'),
        ])->setPaper('a4', 'landscape')->stream('heures-supplementaires.pdf');
    }

    private function contexte(Request $request): array
    {
        $user = Auth::user();
        // Direction seulement : un formateur ou un parent ne voit pas les volumes horaires et statuts de tous.
        abort_unless($user && in_array($user->droit, ['SupAdmin', 'Admin', 'Gestionnaire'], true)
            && ($user->droit === 'SupAdmin' || $user->userHasPermission('enseignants_apercu')), 403, 'Permission insuffisante.');
        $ecole = CarriereEnseignant::ecoleCourante($user);
        abort_unless($ecole, 404);
        $request->validate([
            'annee' => 'nullable|integer', 'du' => 'nullable|date', 'au' => 'nullable|date',
            'libelle' => 'nullable|string|max:80', 'signataire' => 'nullable|string|max:80',
        ]);
        // Lycée public (pas de formation modulaire) : proviseur et censeur signent.
        $lycee = !\App\Support\Modulaire\Acces::ecoleCourante($user);
        $annee = AnneeScolaire::find($request->integer('annee')) ?? \App\Support\AnneeAffichee::annee((int) $ecole->idEcole) ?? abort(404);

        return [Ecole::withoutGlobalScopes()->with(['academieRef', 'pays'])->find($ecole->idEcole), $annee, [
            'du' => $request->query('du'), 'au' => $request->query('au'), 'tous' => $request->boolean('tous'),
            'libelle' => trim((string) $request->query('libelle', '')),
            'signataire' => trim((string) $request->query('signataire', '')) ?: ($lycee ? 'Le Proviseur' : 'Le Directeur'),
            'signataire_edt' => $lycee ? 'Le Censeur' : 'Le Directeur des Études',
        ]];
    }
}
