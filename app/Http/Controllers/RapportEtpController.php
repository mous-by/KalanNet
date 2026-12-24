<?php

namespace App\Http\Controllers;

use App\Models\AnneeScolaire;
use App\Models\Ecole;
use App\Support\Modulaire\Acces;
use App\Support\Modulaire\RapportEtp;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** Tableaux du rapport de rentrée ou de fin d'année d'un établissement à formation modulaire (Excel). */
class RapportEtpController extends Controller
{
    public function telecharger(Request $request, string $type)
    {
        $ecole = Acces::ecoleCourante();
        abort_unless($ecole, 404);
        abort_unless(Acces::peutVoir(), 403, 'Permission insuffisante.');
        $annee = AnneeScolaire::find($request->integer('annee')) ?? \App\Support\AnneeAffichee::annee((int) $ecole->idEcole) ?? abort(404);
        $ecole = Ecole::withoutGlobalScopes()->with('academieRef')->find($ecole->idEcole);
        $rapport = new RapportEtp($ecole, $annee, $type);
        $classeur = $type === 'succinct' ? $rapport->succinct() : $rapport->classeur();
        $fichier = Str::slug(RapportEtp::TYPES[$type].' '.$annee->annee).'.xlsx';

        return response()->streamDownload(fn () => (new Xlsx($classeur))->save('php://output'), $fichier,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
