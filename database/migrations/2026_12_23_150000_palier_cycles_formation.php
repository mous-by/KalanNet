<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Palier d'un cycle de formation modulaire : le BT passe par le CAP à la fin de la 2e année. Les documents du palier
 * (relevés, résultats, listes avec et sans dette) portent sur les modules des années 1 à palier_annee.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cycles_formation', function (Blueprint $table) {
            if (!Schema::hasColumn('cycles_formation', 'palier_code')) {
                $table->string('palier_code', 12)->nullable()->after('duree_max_annees');
            }
            if (!Schema::hasColumn('cycles_formation', 'palier_annee')) {
                $table->unsignedTinyInteger('palier_annee')->nullable()->after('palier_code');
            }
        });

        // BT déjà créés : palier CAP en fin de 2e année (règle du DE de l'IFP de Ségou).
        DB::table('cycles_formation')->where('code', 'BT')->whereNull('palier_code')->where('duree_annees', '>', 2)
            ->update(['palier_code' => 'CAP', 'palier_annee' => 2]);
    }

    public function down(): void
    {
        Schema::table('cycles_formation', function (Blueprint $table) {
            $table->dropColumn(['palier_code', 'palier_annee']);
        });
    }
};
