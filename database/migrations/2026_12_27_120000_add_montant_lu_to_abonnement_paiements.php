<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Montant lu sur la photo du reçu (lecture faite chez l'école) et contestation de cette lecture par l'école.
 * Vide : montant non lu (photo illisible ou ancienne version de l'application) ; le SupAdmin vérifie la photo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('abonnement_paiements', function (Blueprint $table) {
            if (!Schema::hasColumn('abonnement_paiements', 'montant_lu')) {
                $table->decimal('montant_lu', 12, 2)->nullable();
            }
            if (!Schema::hasColumn('abonnement_paiements', 'montant_conteste')) {
                $table->boolean('montant_conteste')->default(false);
            }
        });
    }

    public function down(): void
    {
        Schema::table('abonnement_paiements', function (Blueprint $table) {
            foreach (['montant_lu', 'montant_conteste'] as $colonne) {
                if (Schema::hasColumn('abonnement_paiements', $colonne)) {
                    $table->dropColumn($colonne);
                }
            }
        });
    }
};
