<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Certificat de fréquentation : titre et nom du signataire, retenus par école à chaque impression.
 * Vides : le titre suit le cycle (« Le Proviseur » au secondaire, « Le Directeur » ailleurs), sans nom.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ecole', function (Blueprint $table) {
            if (!Schema::hasColumn('ecole', 'certificat_signataire_titre')) {
                $table->string('certificat_signataire_titre', 100)->nullable();
            }
            if (!Schema::hasColumn('ecole', 'certificat_signataire_nom')) {
                $table->string('certificat_signataire_nom', 150)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('ecole', function (Blueprint $table) {
            foreach (['certificat_signataire_titre', 'certificat_signataire_nom'] as $colonne) {
                if (Schema::hasColumn('ecole', $colonne)) {
                    $table->dropColumn($colonne);
                }
            }
        });
    }
};
