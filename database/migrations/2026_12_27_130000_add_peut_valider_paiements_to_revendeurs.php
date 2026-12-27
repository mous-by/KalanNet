<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Paiements des écoles d'un revendeur :
 * - sans autorisation du SupAdmin (par défaut) : les écoles paient sur les numéros de la plateforme, le SupAdmin
 *   valide, puis verse au revendeur sa commission (pourcentage réglé par le SupAdmin, sur l'abonnement seulement) ;
 * - avec autorisation : le revendeur encaisse sur ses numéros, valide, et reverse la part de la plateforme.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('revendeurs', function (Blueprint $table) {
            if (!Schema::hasColumn('revendeurs', 'peut_valider_paiements')) {
                $table->boolean('peut_valider_paiements')->default(false);
            }
            if (!Schema::hasColumn('revendeurs', 'commission_pourcent')) {
                $table->decimal('commission_pourcent', 5, 2)->default(0);
            }
        });

        Schema::table('abonnement_paiements', function (Blueprint $table) {
            if (!Schema::hasColumn('abonnement_paiements', 'encaisse_revendeur')) {
                // Vrai : l'école a payé sur les numéros de son revendeur (il reverse la part de la plateforme).
                $table->boolean('encaisse_revendeur')->default(false);
            }
            if (!Schema::hasColumn('abonnement_paiements', 'commission_revendeur')) {
                $table->decimal('commission_revendeur', 12, 2)->nullable();
                $table->string('commission_statut', 20)->nullable(); // a_verser, versee
                $table->timestamp('commission_versee_at')->nullable();
                $table->unsignedInteger('commission_versee_par')->nullable();
            }
        });

        // Demandes déjà envoyées : elles ont été payées sur les numéros du revendeur quand il en avait.
        DB::table('abonnement_paiements')
            ->where('statut', 'en_attente')
            ->where('mode_paiement', 'MANUEL')
            ->whereIn('ecole_id', DB::table('ecole')->whereIn('id_revendeur', DB::table('revendeurs')
                ->where(fn ($q) => $q->where('numero_orange_wave', '!=', '')->orWhere('numero_mobicash', '!=', ''))
                ->pluck('id'))->pluck('idEcole'))
            ->update(['encaisse_revendeur' => true]);
    }

    public function down(): void
    {
        Schema::table('abonnement_paiements', function (Blueprint $table) {
            foreach (['encaisse_revendeur', 'commission_revendeur', 'commission_statut', 'commission_versee_at', 'commission_versee_par'] as $colonne) {
                if (Schema::hasColumn('abonnement_paiements', $colonne)) {
                    $table->dropColumn($colonne);
                }
            }
        });
        Schema::table('revendeurs', function (Blueprint $table) {
            foreach (['peut_valider_paiements', 'commission_pourcent'] as $colonne) {
                if (Schema::hasColumn('revendeurs', $colonne)) {
                    $table->dropColumn($colonne);
                }
            }
        });
    }
};
