<?php

namespace App\Http\Controllers;

use App\Support\CampagnePaiement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Réglage par le SupAdmin du message de premier paiement (abonnement + frais d'adhésion). */
class CampagnePaiementController extends Controller
{
    public function enregistrer(Request $request)
    {
        abort_unless(Auth::user()?->droit === 'SupAdmin', 403);
        $data = $request->validate([
            'actif' => 'nullable|boolean',
            'niveau' => ['required', Rule::in(array_keys(CampagnePaiement::NIVEAUX))],
            'cible' => ['required', Rule::in(array_keys(CampagnePaiement::CIBLES))],
            'date_limite' => 'required|date',
            'duree_jours' => 'required|integer|min:1|max:365',
            'apparitions' => 'required|integer|min:1|max:20',
            'periode' => ['required', Rule::in(array_keys(CampagnePaiement::PERIODES))],
            'message' => 'nullable|string|max:1000',
        ], ['apparitions.*' => 'Le nombre d\'apparitions doit être de 1 à 20.', 'duree_jours.*' => 'La durée d\'affichage doit être de 1 à 365 jours.']);

        $avant = CampagnePaiement::reglage();
        $actif = $request->boolean('actif');
        // Activation (ou durée changée) : le délai repart d'aujourd'hui ; il s'arrête seul à la fin.
        $relance = $actif && (!$avant->actif || (int) $avant->duree_jours !== (int) $data['duree_jours'] || !CampagnePaiement::enCours($avant));
        $valeurs = [
            'actif' => $actif,
            'niveau' => $data['niveau'],
            'cible' => $data['cible'],
            'date_limite' => $data['date_limite'],
            'duree_jours' => (int) $data['duree_jours'],
            'apparitions' => (int) $data['apparitions'],
            'periode' => $data['periode'],
            'message' => trim((string) ($data['message'] ?? '')) ?: null,
            'updated_at' => now(),
        ] + ($relance ? ['active_at' => now(), 'fin_at' => now()->addDays((int) $data['duree_jours'])->endOfDay(), 'active_par' => Auth::id()] : []);

        $avant->id
            ? DB::table('campagne_paiement')->where('id', $avant->id)->update($valeurs)
            : DB::table('campagne_paiement')->insert($valeurs + ['created_at' => now()]);

        // Nouveau départ du message : les apparitions se comptent de nouveau à partir de zéro.
        if ($relance) {
            DB::table('campagne_paiement_vues')->delete();
        }

        $apres = CampagnePaiement::reglage();
        $message = $actif
            ? 'Message de premier paiement activé : affiché jusqu\'au '.\Illuminate\Support\Carbon::parse($apres->fin_at)->format('d/m/Y')
                .', '.$apres->apparitions.' fois '.CampagnePaiement::PERIODES[$apres->periode].' par utilisateur — '.CampagnePaiement::ecolesConcernees($apres).' école(s) visée(s) ('.mb_strtolower(CampagnePaiement::CIBLES[$apres->cible]).'), sauf celles dont l\'abonnement court au-delà de la date limite.'
            : 'Message de premier paiement désactivé.';

        return back()->with('success', $message);
    }
}
