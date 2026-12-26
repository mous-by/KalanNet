<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Frais d'adhésion en tranches, accordés au cas par cas par le SupAdmin (2 ou 3 tranches au plus).
 * Le montant total est figé au moment de l'accord ; chaque paiement validé règle une tranche,
 * avec un abonnement ou seule (paiement sans formule : offre_id vide).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ecole', function (Blueprint $table) {
            if (!Schema::hasColumn('ecole', 'adhesion_tranches')) {
                $table->unsignedTinyInteger('adhesion_tranches')->nullable();
            }
            if (!Schema::hasColumn('ecole', 'adhesion_total')) {
                $table->decimal('adhesion_total', 12, 2)->nullable();
            }
            if (!Schema::hasColumn('ecole', 'adhesion_tranches_payees')) {
                $table->unsignedTinyInteger('adhesion_tranches_payees')->default(0);
            }
        });

        Schema::table('abonnement_paiements', function (Blueprint $table) {
            if (!Schema::hasColumn('abonnement_paiements', 'adhesion_tranche')) {
                // « 1/3 » : tranche d'adhésion comprise dans ce paiement (vide hors accord).
                $table->string('adhesion_tranche', 5)->nullable();
            }
            // Paiement d'une tranche d'adhésion seule : pas de formule d'abonnement.
            $table->unsignedBigInteger('offre_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('abonnement_paiements', function (Blueprint $table) {
            if (Schema::hasColumn('abonnement_paiements', 'adhesion_tranche')) {
                $table->dropColumn('adhesion_tranche');
            }
        });
        // offre_id reste nullable : des paiements de tranche seule peuvent exister.
        Schema::table('ecole', function (Blueprint $table) {
            foreach (['adhesion_tranches', 'adhesion_total', 'adhesion_tranches_payees'] as $colonne) {
                if (Schema::hasColumn('ecole', $colonne)) {
                    $table->dropColumn($colonne);
                }
            }
        });
    }
};
