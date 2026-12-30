<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Heures supplémentaires (formation modulaire) : enseignant en poste dans l'administration qui donne cours
 * (volume normal nul : toutes ses heures sont supplémentaires), et taux de l'heure supplémentaire payée
 * par un IFP privé à ses CDI et CDD.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('enseignants_etp') && !Schema::hasColumn('enseignants_etp', 'administratif')) {
            Schema::table('enseignants_etp', function (Blueprint $table) {
                $table->boolean('administratif')->default(false)->after('volume_horaire_normal');
            });
        }
        if (!Schema::hasColumn('enseignants', 'taux_heure_sup')) {
            Schema::table('enseignants', function (Blueprint $table) {
                $table->unsignedInteger('taux_heure_sup')->nullable()->after('prix_heure');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('enseignants', 'taux_heure_sup')) {
            Schema::table('enseignants', fn (Blueprint $table) => $table->dropColumn('taux_heure_sup'));
        }
        if (Schema::hasTable('enseignants_etp') && Schema::hasColumn('enseignants_etp', 'administratif')) {
            Schema::table('enseignants_etp', fn (Blueprint $table) => $table->dropColumn('administratif'));
        }
    }
};
