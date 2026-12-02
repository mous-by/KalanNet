<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Durées du cahier de présence au 1/10 000 d'heure : 10 min = 0,1667 h, et non
 * 0,17 h (six séances de 10 min étaient payées 1,02 h à un vacataire).
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['presences', 'lecons_presence'] as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'nombre_heure')) {
                DB::statement("ALTER TABLE `{$table}` MODIFY `nombre_heure` DECIMAL(8,4) NOT NULL");
                // Valeurs déjà arrondies : 0,17 h était la durée « 10 minutes ».
                DB::table($table)->where('nombre_heure', 0.17)->update(['nombre_heure' => 0.1667]);
            }
        }
    }

    public function down(): void
    {
        foreach (['presences' => '5,2', 'lecons_presence' => '4,2'] as $table => $precision) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'nombre_heure')) {
                DB::statement("ALTER TABLE `{$table}` MODIFY `nombre_heure` DECIMAL({$precision}) NOT NULL");
            }
        }
    }
};
