<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Formation modulaire, lot 6 : une cohorte n'a pas de matières mais des modules. L'émargement, le cahier de
 * présence et l'emploi du temps peuvent donc porter sur un module (id_module) au lieu d'une matière ; la matière,
 * la leçon du programme officiel et le trimestre deviennent facultatifs (une cohorte n'a pas de trimestre).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('emargement')) {
            DB::statement('ALTER TABLE emargement MODIFY id_matiere INT(11) NULL, MODIFY id_lecon INT(11) NULL, MODIFY id_trimestre INT(11) NULL');
            if (!Schema::hasColumn('emargement', 'id_module')) {
                Schema::table('emargement', fn (Blueprint $t) => $t->unsignedInteger('id_module')->nullable()->after('id_matiere')->index());
            }
        }
        if (Schema::hasTable('presences')) {
            DB::statement('ALTER TABLE presences MODIFY id_trimestre INT(11) NULL');
            if (!Schema::hasColumn('presences', 'id_module')) {
                Schema::table('presences', fn (Blueprint $t) => $t->unsignedInteger('id_module')->nullable()->after('id_classe')->index());
            }
        }
        if (Schema::hasTable('emploi_du_temps')) {
            DB::statement('ALTER TABLE emploi_du_temps MODIFY id_matiere INT(11) NULL');
            if (!Schema::hasColumn('emploi_du_temps', 'id_module')) {
                Schema::table('emploi_du_temps', fn (Blueprint $t) => $t->unsignedInteger('id_module')->nullable()->after('id_matiere')->index());
            }
        }
    }

    public function down(): void
    {
        foreach (['emargement', 'presences', 'emploi_du_temps'] as $table) {
            if (Schema::hasColumn($table, 'id_module')) {
                Schema::table($table, fn (Blueprint $t) => $t->dropColumn('id_module'));
            }
        }
        // Les colonnes rendues facultatives le restent : les remettre obligatoires échouerait s'il existe des lignes de module.
    }
};
