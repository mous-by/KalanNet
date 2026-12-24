<?php

namespace App\Http\Controllers;

use App\Models\ParentModel;
use App\Support\Modulaire\CalculModulaire;
use App\Support\Modulaire\DocumentsModulaires;
use App\Support\Modulaire\EspaceParent;
use App\Support\Modulaire\Rubriques;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/** Relevé de notes ou de compétences d'un enfant en formation modulaire, pour son parent (web et application). */
class ParentModulaireController extends Controller
{
    public function releve(int $eleve, string $type)
    {
        $user = Auth::user();
        abort_unless(strtolower((string) $user->droit) === 'parent' && $user->id_parent, 403);
        $parent = ParentModel::withoutGlobalScopes()->find($user->id_parent) ?? abort(403);
        $enfant = $parent->eleves()->withoutGlobalScopes()->where('eleve.id_eleve', $eleve)->where('etat_dossier', 0)->first() ?? abort(404);
        $x = EspaceParent::enfantsModulaires(collect([$enfant]))->first() ?? abort(404);

        $doc = new DocumentsModulaires($x['classe'], true);
        $apprenant = $doc->apprenants->firstWhere('id_eleve', $enfant->id_eleve) ?? abort(404);
        $competences = $type === 'competences';
        abort_if($doc->modulesEvalues()->isEmpty(), 404, 'Aucun résultat publié pour le moment.');

        return Pdf::loadView('pdf.modulaire.releves', [
            'releves' => [$doc->releve($apprenant, $competences)], 'competences' => $competences,
            'e' => $doc->entete(), 'doc' => $doc, 'libelles' => CalculModulaire::LIBELLES, 'rubriques' => Rubriques::LIBELLES,
        ])->setPaper('a4')->stream(($competences ? 'releve-competences-' : 'releve-notes-').Str::slug($enfant->nom_eleve.' '.$enfant->prenom_eleve).'.pdf');
    }
}
