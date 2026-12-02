<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Les paiements KalanNet commencent : une école qui n'a jamais eu de paiement d'abonnement validé n'a pas payé son
 * adhésion (la case avait été cochée d'office pour toutes les écoles existantes). Celles qui ont payé gardent
 * « adhésion payée » ; le SupAdmin peut toujours cocher la case pour une école qui a payé hors de KalanNet.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('ecole', 'adhesion_payee') || !Schema::hasTable('abonnement_paiements')) {
            return;
        }
        DB::table('ecole')->where('adhesion_payee', true)
            ->whereNotIn('idEcole', DB::table('abonnement_paiements')->where('statut', 'paye')->select('ecole_id'))
            ->update(['adhesion_payee' => false]);
    }

    public function down(): void
    {
        // Pas de retour automatique : on ne sait plus quelles écoles avaient été cochées à la main.
    }
};
