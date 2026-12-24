<?php

namespace App\Http\Controllers;

use App\Models\AnneeScolaire;
use App\Support\AnneeAffichee;
use Illuminate\Http\Request;

/** Choix de l'année scolaire affichée dans la barre du haut. */
class AnneeAfficheeController extends Controller
{
    public function update(Request $request)
    {
        $data = $request->validate(['annee' => 'required|integer']);
        // Le scope de l'école limite le choix aux années communes et à celles de l'école.
        $annee = AnneeScolaire::query()->findOrFail((int) $data['annee']);
        $enCours = AnneeScolaire::enCours(session('idEcole') ? (int) session('idEcole') : null);
        AnneeAffichee::definir((int) $annee->id_anneeScolaire === (int) $enCours?->id_anneeScolaire ? null : (int) $annee->id_anneeScolaire);

        return $request->expectsJson()
            ? response()->json(['annee' => $annee->annee, 'en_cours' => (int) $annee->id_anneeScolaire === (int) $enCours?->id_anneeScolaire])
            : back();
    }
}
