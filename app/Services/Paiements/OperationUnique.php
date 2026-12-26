<?php

namespace App\Services\Paiements;

use App\Support\SchemaExiste;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Un même envoi de paiement n'est enregistré qu'une fois.
 *
 * Le formulaire (ou l'application mobile, au moment où l'action est mise en
 * file hors ligne) porte une clé unique « cle_operation ». Si la même clé
 * revient — double clic, page rechargée, réponse perdue puis renvoi
 * automatique — le résultat du premier envoi est rendu, sans rien
 * enregistrer une deuxième fois.
 *
 * Sans clé (anciennes versions de l'application), le traitement se fait
 * comme avant.
 */
class OperationUnique
{
    public const FORMAT = '/^[A-Za-z0-9_-]{8,64}$/';

    /**
     * @param  callable():array  $traitement  rend un tableau sérialisable en JSON
     * @return array{resultat: array, deja_traite: bool}
     */
    public function executer(int $idEcole, ?string $cle, callable $traitement): array
    {
        $cle = trim((string) $cle);
        if ($cle === '' || !SchemaExiste::table('paiement_operations')) {
            return ['resultat' => $traitement(), 'deja_traite' => false];
        }

        if (!preg_match(self::FORMAT, $cle)) {
            throw ValidationException::withMessages(['cle_operation' => 'Envoi invalide : rechargez la page puis recommencez.']);
        }

        try {
            $id = DB::table('paiement_operations')->insertGetId([
                'id_ecole' => $idEcole,
                'cle' => $cle,
                'id_utilisateur' => Auth::id(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (QueryException $exception) {
            if (!$this->estDoublon($exception)) {
                throw $exception;
            }

            return ['resultat' => $this->resultatPrecedent($idEcole, $cle), 'deja_traite' => true];
        }

        try {
            $resultat = $traitement();
        } catch (\Throwable $exception) {
            // Rien n'a été enregistré : la même clé pourra être renvoyée.
            DB::table('paiement_operations')->where('id', $id)->delete();
            throw $exception;
        }

        DB::table('paiement_operations')->where('id', $id)->update([
            'resultat' => json_encode($resultat),
            'updated_at' => now(),
        ]);

        return ['resultat' => $resultat, 'deja_traite' => false];
    }

    private function resultatPrecedent(int $idEcole, string $cle): array
    {
        $resultat = DB::table('paiement_operations')->where('id_ecole', $idEcole)->where('cle', $cle)->value('resultat');
        if ($resultat === null) {
            throw ValidationException::withMessages([
                'cle_operation' => 'Ce paiement est déjà en cours d’enregistrement. Patientez quelques secondes puis ouvrez l’historique.',
            ]);
        }

        return (array) json_decode($resultat, true);
    }

    private function estDoublon(QueryException $exception): bool
    {
        return in_array((string) $exception->getCode(), ['23000', '23505'], true)
            || (int) ($exception->errorInfo[1] ?? 0) === 1062;
    }
}
