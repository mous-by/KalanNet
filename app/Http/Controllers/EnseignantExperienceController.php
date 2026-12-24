<?php

namespace App\Http\Controllers;

use App\Models\Enseignant;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Fiche enseignant : expérience professionnelle et fiche d'actualisation (à imprimer, faire compléter et signer
 * chaque année ; la date de la dernière actualisation est notée). Mêmes droits que la modification de l'enseignant.
 */
class EnseignantExperienceController extends EnseignantController
{
    public function ajouter(Request $request, int $id)
    {
        $enseignant = $this->enseignantModifiable($id);
        $data = $request->validate([
            'employeur' => 'required|string|max:190',
            'poste' => 'required|string|max:190',
            'annee_debut' => 'nullable|integer|between:1950,'.date('Y'),
            'annee_fin' => 'nullable|integer|between:1950,'.date('Y').'|gte:annee_debut',
        ], ['annee_fin.gte' => 'L\'année de fin ne peut pas précéder l\'année de début.']);
        DB::table('enseignant_experiences')->insert($data + [
            'id_enseignant' => $enseignant->id_enseignant, 'id_ecole' => $enseignant->id_ecole, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return back()->with('success', 'Expérience professionnelle ajoutée.');
    }

    public function retirer(int $id, int $experience)
    {
        $enseignant = $this->enseignantModifiable($id);
        DB::table('enseignant_experiences')->where('id_experience', $experience)->where('id_enseignant', $enseignant->id_enseignant)->delete() ?: abort(404);

        return back()->with('success', 'Expérience retirée.');
    }

    /** Fiche d'actualisation pré-remplie, à faire vérifier et signer par l'enseignant. */
    public function fiche(int $id)
    {
        $enseignant = Enseignant::with('ecole')->findOrFail($id);
        $this->authorizeEnseignant($enseignant);

        return Pdf::loadView('pdf.enseignants.fiche_actualisation', [
            'enseignant' => $enseignant,
            'experiences' => self::experiences($enseignant->id_enseignant),
            'affectations' => DB::table('ligneclasse as l')->join('classe as c', 'c.id_classe', '=', 'l.id_classe')->leftJoin('matiere as m', 'm.id_matiere', '=', 'l.id_matiere')
                ->where('l.id_enseignants', $enseignant->id_enseignant)->get(['c.nom_classe', 'm.nom_matiere'])
                ->merge(DB::table('affectations_modules as a')->join('classe as c', 'c.id_classe', '=', 'a.id_classe')->join('modules_formation as m', 'm.id_module', '=', 'a.id_module')
                    ->where('a.id_enseignant', $enseignant->id_enseignant)->get(['c.nom_classe', DB::raw("CONCAT('Module ', m.numero, ' – ', m.intitule) as nom_matiere")])),
        ])->stream('fiche-actualisation-'.Str::slug($enseignant->nom_prenom_enseignant).'.pdf');
    }

    /** La fiche signée a été reçue : date de la dernière actualisation. */
    public function actualiser(int $id)
    {
        $enseignant = $this->enseignantModifiable($id);
        DB::table('enseignants')->where('id_enseignant', $enseignant->id_enseignant)->update(['actualise_le' => now()->toDateString()]);

        return back()->with('success', 'Fiche actualisée le '.now()->format('d/m/Y').'.');
    }

    public static function experiences(int $idEnseignant)
    {
        return DB::table('enseignant_experiences')->where('id_enseignant', $idEnseignant)
            ->orderByDesc('annee_debut')->get();
    }

    private function enseignantModifiable(int $id): Enseignant
    {
        $this->authorizeTeacherManagement('update');
        $enseignant = Enseignant::findOrFail($id);
        $this->authorizeEnseignant($enseignant);

        return $enseignant;
    }
}
