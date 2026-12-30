<?php

namespace App\Http\Controllers;

use App\Models\ParentModel;
use App\Support\Universite\DocumentsLmd;
use App\Support\Universite\EspaceParent;
use App\Support\Universite\ResultatsLmd;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/** Relevé de notes de licence d'un enfant, pour son parent (web et application), après la délibération arrêtée. */
class ParentLicenceController extends Controller
{
    public function releve(int $eleve, string $type)
    {
        $user = Auth::user();
        abort_unless(strtolower((string) $user->droit) === 'parent' && $user->id_parent, 403);
        $parent = ParentModel::withoutGlobalScopes()->find($user->id_parent) ?? abort(403);
        $enfant = $parent->eleves()->withoutGlobalScopes()->where('eleve.id_eleve', $eleve)->where('etat_dossier', 0)->first() ?? abort(404);
        $x = EspaceParent::enfantsLicence(collect([$enfant]))->first() ?? abort(404);
        $classe = $x['classe'];
        $annee = EspaceParent::anneeDe($enfant, $classe);
        $resultats = new ResultatsLmd($classe, (int) $annee?->id_anneeScolaire);
        abort_unless($resultats->estArretee(), 404, 'Résultats pas encore publiés.');
        $etudiants = $resultats->etudiants->where('id_eleve', $enfant->id_eleve)->values();
        abort_if($etudiants->isEmpty(), 404);
        $semestre = preg_match('/^S(\d)$/', $type, $m) && in_array((int) $m[1], $resultats->semestres, true) ? (int) $m[1] : null;
        abort_if($type !== 'annee' && $semestre === null, 404);

        return Pdf::loadView('pdf.universite.releves', DocumentsLmd::donnees($classe, $annee, $resultats) + [
            'etudiants' => $etudiants,
            'calcul' => [$enfant->id_eleve => $resultats->etudiant((int) $enfant->id_eleve)],
            'semestre' => $semestre,
        ])->setPaper('a4')->stream(Str::slug($enfant->prenom_eleve.' '.$enfant->nom_eleve).'-releve-'.($semestre ? 's'.$semestre : 'annuel').'.pdf');
    }
}
