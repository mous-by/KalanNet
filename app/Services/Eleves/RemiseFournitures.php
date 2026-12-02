<?php

namespace App\Services\Eleves;

use App\Models\Caisse;
use App\Models\Eleve;
use App\Models\Encaissement;
use App\Support\Lv2;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Remise des fournitures du secondaire. La première année, l'élève paie la garantie (2 000 F), encaissée dans la caisse
 * ouverte de l'école ; elle vaut pour tout le cycle. Ensuite, une remise par année scolaire, jamais deux.
 */
class RemiseFournitures
{
    /** Montant par défaut ; chaque école règle le sien (ecole.montant_garantie_fournitures). */
    public const MONTANT_GARANTIE = 2000;

    public static function montantGarantie(?int $idEcole): float
    {
        $montant = $idEcole && \App\Support\SchemaExiste::colonne('ecole', 'montant_garantie_fournitures')
            ? DB::table('ecole')->where('idEcole', $idEcole)->value('montant_garantie_fournitures') : null;

        return $montant !== null && (float) $montant > 0 ? (float) $montant : (float) self::MONTANT_GARANTIE;
    }

    public static function garantie(int $idEleve): ?object
    {
        return DB::table('garanties_fournitures')->where('id_eleve', $idEleve)->first();
    }

    /** Garanties payées par élève : [id_eleve => ligne]. */
    public static function garanties(iterable $idsEleves): array
    {
        return DB::table('garanties_fournitures')->whereIn('id_eleve', collect($idsEleves)->all())->get()->keyBy('id_eleve')->all();
    }

    public static function peutEncaisser(): bool
    {
        $user = Auth::user();

        return $user && ($user->droit === 'SupAdmin' || $user->userHasPermission('encaissement_creation'));
    }

    /**
     * Enregistre la remise de l'année d'inscription de l'élève, en encaissant d'abord la garantie si elle n'est pas
     * encore payée. Renvoie ['garantie' => montant encaissé ou 0].
     */
    public function remettre(Eleve $eleve): array
    {
        $nom = trim($eleve->prenom_eleve.' '.$eleve->nom_eleve);
        if (!Lv2::classeConcernee($eleve->classe)) {
            throw ValidationException::withMessages(['eleve' => "{$nom} n'est pas au secondaire : le bon de fournitures ne s'applique pas."]);
        }

        $montant = self::montantGarantie((int) $eleve->id_ecole);

        return DB::transaction(function () use ($eleve, $nom, $montant) {
            $deja = DB::table('remises_fournitures')->where('id_eleve', $eleve->id_eleve)->where('id_annee', $eleve->id_annee)->lockForUpdate()->first();
            if ($deja) {
                throw ValidationException::withMessages(['eleve' => "Fournitures déjà remises à {$nom} cette année, le "
                    .\Illuminate\Support\Carbon::parse($deja->remis_le)->format('d/m/Y à H:i').'. Rien n\'a été enregistré.']);
            }

            $encaisse = 0;
            if (!self::garantie($eleve->id_eleve)) {
                if (!self::peutEncaisser()) {
                    throw ValidationException::withMessages(['eleve' => "La garantie de {$nom} (".number_format($montant, 0, ',', ' ')
                        .' F) n\'est pas encore payée : seul un utilisateur autorisé à encaisser peut l\'enregistrer.']);
                }
                $caisse = Caisse::where('id_ecole', $eleve->id_ecole)->where('status', 1)->lockForUpdate()->first();
                if (!$caisse) {
                    throw ValidationException::withMessages(['eleve' => 'Aucune caisse ouverte pour encaisser la garantie : ouvrez une caisse dans Finances.']);
                }
                $encaissement = Encaissement::create([
                    'type_operation' => 'Garantie fournitures',
                    'date_encaissement' => now()->toDateString(),
                    'motif_encaissement' => 'Garantie fournitures scolaires : '.$nom.($eleve->matricule ? ' ('.$eleve->matricule.')' : ''),
                    'montant_encaissement' => $montant,
                    'id_annee_scolaire' => $eleve->id_annee,
                    'id_caisse' => $caisse->id_caisse,
                    'idUtilisateur' => Auth::id(),
                    'statut' => 'valide',
                ]);
                $caisse->increment('montant_net', $montant);
                DB::table('garanties_fournitures')->insert([
                    'id_eleve' => $eleve->id_eleve, 'id_ecole' => $eleve->id_ecole, 'id_annee' => $eleve->id_annee, 'montant' => $montant,
                    'id_encaissement' => $encaissement->id_encaissement, 'paye_par' => Auth::id(), 'paye_le' => now(), 'created_at' => now(), 'updated_at' => now(),
                ]);
                $encaisse = $montant;
            }

            DB::table('remises_fournitures')->insert([
                'id_eleve' => $eleve->id_eleve, 'id_ecole' => $eleve->id_ecole, 'id_annee' => $eleve->id_annee, 'id_classe' => $eleve->id_classe,
                'remis_par' => Auth::id(), 'remis_le' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);

            return ['garantie' => $encaisse];
        });
    }
}
