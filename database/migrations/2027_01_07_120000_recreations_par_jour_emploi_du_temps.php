<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Récréation pour certains jours seulement (ex. 15 min après 9 h 45 le
 * mercredi) : {ligne: ["Mercredi"]}. Sans entrée, la récréation vaut pour
 * tous les jours, comme avant.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('emploi_du_temps_grilles') && !Schema::hasColumn('emploi_du_temps_grilles', 'recreations_jours')) {
            Schema::table('emploi_du_temps_grilles', fn (Blueprint $table) => $table->text('recreations_jours')->nullable()->after('recreations'));
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('emploi_du_temps_grilles') && Schema::hasColumn('emploi_du_temps_grilles', 'recreations_jours')) {
            Schema::table('emploi_du_temps_grilles', fn (Blueprint $table) => $table->dropColumn('recreations_jours'));
        }
    }
};
