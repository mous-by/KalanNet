<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Formation modulaire : prénom du père et nom de la mère de l'apprenant, demandés par la maquette des attestations. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('eleves_etp') && !Schema::hasColumn('eleves_etp', 'pere_prenom')) {
            Schema::table('eleves_etp', function (Blueprint $table) {
                $table->string('pere_prenom', 120)->nullable()->after('exclusion_annee');
                $table->string('mere_nom_prenom', 190)->nullable()->after('pere_prenom');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('eleves_etp', 'pere_prenom')) {
            Schema::table('eleves_etp', fn (Blueprint $table) => $table->dropColumn(['pere_prenom', 'mere_nom_prenom']));
        }
    }
};
