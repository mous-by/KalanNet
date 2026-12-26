<?php

namespace App\Services\Paiements;

use App\Support\SchemaExiste;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Garde la trace de chaque modification ou annulation d'un paiement : qui, quand, d'où, avant / après. */
class JournalPaiement
{
    public static function noter(int $idPaiement, int $idEcole, string $action, ?array $avant, ?array $apres, ?string $motif = null): void
    {
        if (!SchemaExiste::table('paiement_journal')) {
            return;
        }

        DB::table('paiement_journal')->insert([
            'id_paiement' => $idPaiement,
            'id_ecole' => $idEcole,
            'action' => $action,
            'avant' => $avant === null ? null : json_encode($avant),
            'apres' => $apres === null ? null : json_encode($apres),
            'motif' => $motif === null ? null : mb_substr($motif, 0, 255),
            'id_utilisateur' => Auth::id(),
            'ip' => request()?->ip(),
            'created_at' => now(),
        ]);
    }
}
