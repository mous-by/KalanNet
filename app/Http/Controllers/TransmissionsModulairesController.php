<?php

namespace App\Http\Controllers;

use App\Models\Classe;
use App\Support\Modulaire\Acces;
use App\Support\Modulaire\DocumentsModulaires;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Formation modulaire, lot 8 : listes finales (sans dette, avec dette) transmises sous forme numérique à l'Académie.
 * L'école envoie un instantané signé de la liste ; l'Académie (compte DAE) le consulte et l'imprime. Le papier signé
 * reste le document officiel ; l'envoi numérique en est la copie.
 */
class TransmissionsModulairesController extends Controller
{
    public function transmettre(Request $request, int $id)
    {
        abort_unless(Acces::ecoleCourante(), 404);
        abort_unless(Acces::peutParametrer(), 403, 'Permission insuffisante.');
        $data = $request->validate(['sorte' => 'required|in:sans,avec', 'palier' => 'nullable|boolean']);
        $classe = Classe::where('mode_evaluation', Classe::MODE_MODULAIRE)->findOrFail($id);

        $doc = new DocumentsModulaires($classe, false, (bool) ($data['palier'] ?? false));
        if (($data['palier'] ?? false) && !$doc->palier) {
            abort(404);
        }
        $idAcademie = $doc->ecole?->id_academie;
        if (!$idAcademie) {
            return back()->with('error', 'Votre établissement n\'est rattaché à aucune académie : renseignez-la dans la configuration de l\'école.');
        }

        $d = $doc->dettes();
        $avec = $data['sorte'] === 'avec';
        $lignes = ($avec ? $d['avec'] : $d['sans'])->values()->map(fn ($l) => [
            'nom' => mb_strtoupper($l['apprenant']->nom_eleve).' '.$l['apprenant']->prenom_eleve,
            'matricule' => $l['apprenant']->matricule,
            'valides' => $l['valides'],
            'a_reprendre' => $l['a_reprendre'],
            'moyenne' => $l['moyenne_competences'],
            'mention' => $l['mention'],
            'notes' => $d['modules']->mapWithKeys(fn ($m) => [$m->numero => $l['notes'][$m->id_module]['retenue']])->all(),
        ])->all();
        $titre = ($avec ? 'Apprenants n\'ayant pas validé tous les modules' : 'Apprenants ayant validé tous les modules')
            .($doc->palier ? ' – '.$doc->cycle->palier_code : '');
        $entete = ['logo' => null] + $doc->entete();

        DB::table('transmissions_modulaires')->insert([
            'id_ecole' => $classe->idEcole,
            'id_academie' => $idAcademie,
            'id_classe' => $classe->id_classe,
            'sorte' => $data['sorte'],
            'palier' => $doc->palier,
            'titre' => $titre,
            'donnees' => json_encode(['entete' => $entete, 'lignes' => $lignes, 'evalues' => $d['evalues'], 'modules' => $d['modules']->pluck('numero')->all(), 'referentiel' => $d['referentiel'], 'effectif' => $doc->apprenants->count()], JSON_UNESCAPED_UNICODE),
            'transmis_par' => Auth::id(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return back()->with('success', 'Liste « '.$titre.' » transmise à l\'Académie ('.count($lignes).' apprenant(s)).');
    }

    /** Académie : listes reçues des établissements de son ressort. */
    public function territoire()
    {
        $idAcademie = $this->academie();
        $transmissions = DB::table('transmissions_modulaires as t')
            ->join('ecole as e', 'e.idEcole', '=', 't.id_ecole')
            ->where('t.id_academie', $idAcademie)->where('e.id_academie', $idAcademie)
            ->orderByDesc('t.created_at')
            ->get(['t.id_transmission', 't.titre', 't.sorte', 't.palier', 't.created_at', 't.donnees', 'e.nomEcole'])
            ->map(function ($t) {
                $d = json_decode($t->donnees, true);
                $t->classe = $d['entete']['classe'] ?? '';
                $t->effectif = count($d['lignes'] ?? []);
                unset($t->donnees);

                return $t;
            });

        return view('territoire.listes-modulaires', compact('transmissions'));
    }

    public function pdf(int $id)
    {
        $idAcademie = $this->academie();
        $t = DB::table('transmissions_modulaires as t')->join('ecole as e', 'e.idEcole', '=', 't.id_ecole')
            ->where('t.id_transmission', $id)->where('t.id_academie', $idAcademie)->where('e.id_academie', $idAcademie)
            ->first(['t.*']) ?? abort(404);
        $d = json_decode($t->donnees, true);

        // Listes transmises depuis l'ajout des notes : grille en paysage (A3 au-delà de 22 modules).
        $modules = count($d['modules'] ?? []);

        return Pdf::loadView('pdf.modulaire.transmission', ['t' => $t, 'd' => $d, 'e' => $d['entete']])
            ->setPaper($modules > 22 ? 'a3' : 'a4', $modules ? 'landscape' : 'portrait')
            ->stream(Str::slug(($d['entete']['classe'] ?? 'liste').'-'.$t->sorte.'-dette').'.pdf');
    }

    private function academie(): int
    {
        $user = Auth::user();
        abort_unless($user->droit === 'DAE' && $user->id_academie, 403);

        return (int) $user->id_academie;
    }
}
