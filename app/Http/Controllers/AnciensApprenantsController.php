<?php

namespace App\Http\Controllers;

use App\Models\Classe;
use App\Support\Modulaire\Acces;
use App\Support\Modulaire\DocumentsModulaires;
use App\Support\Modulaire\ExcelTableau;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Formation modulaire, lot 8 : anciens apprenants (diplômés par promotion) et suivi de leur insertion
 * (employeur, poste, date d'embauche, téléphone).
 */
class AnciensApprenantsController extends Controller
{
    public function index(Request $request)
    {
        $idEcole = $this->ecole();
        $promotions = DB::table('anciens_apprenants')->where('id_ecole', $idEcole)->whereNotNull('promotion')->distinct()->orderByDesc('promotion')->pluck('promotion');
        $promotion = $request->integer('promotion') ?: null;
        $anciens = DB::table('anciens_apprenants as a')->join('eleve as e', 'e.id_eleve', '=', 'a.id_eleve')
            ->leftJoin('classe as c', 'c.id_classe', '=', 'a.id_classe')
            ->where('a.id_ecole', $idEcole)->where('e.id_ecole', $idEcole)
            ->when($promotion, fn ($q) => $q->where('a.promotion', $promotion))
            ->orderByDesc('a.promotion')->orderBy('e.nom_eleve')->orderBy('e.prenom_eleve')
            ->get(['a.*', 'e.nom_eleve', 'e.prenom_eleve', 'e.matricule', 'c.nom_classe']);

        if ($request->query('format') === 'xlsx') {
            return ExcelTableau::telecharger('Anciens apprenants', [$promotion ? 'Promotion '.$promotion : 'Toutes les promotions', 'Édité le '.now()->format('d/m/Y')],
                ['Prénom', 'Nom', 'Matricule', 'Classe', 'Promotion', 'Attestation', 'Employeur', 'Poste', 'Embauche', 'Téléphone'],
                $anciens->map(fn ($a) => [$a->prenom_eleve, mb_strtoupper($a->nom_eleve), $a->matricule, $a->nom_classe, $a->promotion,
                    $a->date_attestation ? date('d/m/Y', strtotime($a->date_attestation)) : '', $a->employeur, $a->poste,
                    $a->date_embauche ? date('d/m/Y', strtotime($a->date_embauche)) : '', $a->telephone]),
                'anciens-apprenants.xlsx');
        }

        return view('modulaire.anciens', [
            'anciens' => $anciens,
            'promotions' => $promotions,
            'promotion' => $promotion,
            'insertion' => ['total' => $anciens->count(), 'embauches' => $anciens->whereNotNull('employeur')->count()],
            'peutModifier' => Acces::peutParametrer(),
        ]);
    }

    /** Inscrit parmi les anciens les apprenants de la cohorte qui ont validé tous les modules du référentiel. */
    public function inscrire(Request $request, int $id)
    {
        $idEcole = $this->ecole(true);
        $classe = Classe::where('mode_evaluation', Classe::MODE_MODULAIRE)->findOrFail($id);
        $d = (new DocumentsModulaires($classe))->dettes();
        if (!$d['complet']) {
            return back()->with('error', 'Tous les modules du référentiel ne sont pas encore évalués : il n\'y a pas encore de diplômés dans cette cohorte.');
        }
        $date = $request->validate(['date_attestation' => 'nullable|date'])['date_attestation'] ?? now()->toDateString();
        $ajoutes = 0;
        foreach ($d['sans'] as $l) {
            $ajoutes += DB::table('anciens_apprenants')->insertOrIgnore([
                'id_ecole' => $idEcole, 'id_eleve' => $l['apprenant']->id_eleve, 'id_classe' => $classe->id_classe,
                'promotion' => $classe->promotion, 'date_attestation' => $date, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return redirect()->route('modulaire.anciens', ['promotion' => $classe->promotion])
            ->with('success', "{$ajoutes} apprenant(s) ajouté(s) aux anciens apprenants.");
    }

    public function update(Request $request, int $id)
    {
        $idEcole = $this->ecole(true);
        $data = $request->validate([
            'employeur' => 'nullable|string|max:190',
            'poste' => 'nullable|string|max:190',
            'date_embauche' => 'nullable|date',
            'telephone' => 'nullable|string|max:30',
            'date_attestation' => 'nullable|date',
        ]);
        $n = DB::table('anciens_apprenants')->where('id_ancien', $id)->where('id_ecole', $idEcole)->update($data + ['updated_at' => now()]);
        abort_if(!$n && !DB::table('anciens_apprenants')->where('id_ancien', $id)->where('id_ecole', $idEcole)->exists(), 404);

        return back()->with('success', 'Fiche de l\'ancien apprenant mise à jour.');
    }

    public function destroy(int $id)
    {
        $idEcole = $this->ecole(true);
        DB::table('anciens_apprenants')->where('id_ancien', $id)->where('id_ecole', $idEcole)->delete() ?: abort(404);

        return back()->with('success', 'Retiré des anciens apprenants.');
    }

    private function ecole(bool $modifier = false): int
    {
        $ecole = Acces::ecoleCourante() ?? abort(404);
        abort_unless($modifier ? Acces::peutParametrer() : Acces::peutVoirNotes(), 403, 'Permission insuffisante.');

        return (int) $ecole->idEcole;
    }
}
