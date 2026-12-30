<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Enseignement supérieur (LMD), lot 4 : grade universitaire des enseignants, grille de rémunération de l'établissement
 * (équivalences CM/TD/TP, heures dues et tarifs par grade) et séances de cours effectuées (CM, TD, TP) par élément
 * constitutif, validées avant d'être payées.
 */
return new class extends Migration
{
    private const PERMISSIONS = ['universite_seances_saisie', 'universite_seances_validation'];

    public function up(): void
    {
        if (!Schema::hasColumn('enseignants', 'grade_universitaire')) {
            Schema::table('enseignants', function (Blueprint $table) {
                $table->string('grade_universitaire', 30)->nullable();
            });
        }
        if (!Schema::hasColumn('ecole', 'lmd_remuneration')) {
            Schema::table('ecole', function (Blueprint $table) {
                $table->json('lmd_remuneration')->nullable();
            });
        }
        if (!Schema::hasTable('lmd_seances')) {
            Schema::create('lmd_seances', function (Blueprint $table) {
                $table->increments('id_seance');
                $table->unsignedInteger('id_ecole')->index();
                $table->unsignedInteger('id_annee');
                $table->unsignedInteger('id_enseignant');
                $table->unsignedInteger('id_classe');
                $table->unsignedInteger('id_ecue');
                $table->string('type', 2);
                $table->date('date_seance');
                $table->decimal('heures', 4, 2);
                $table->string('observation', 255)->nullable();
                $table->boolean('valide')->default(false);
                $table->unsignedInteger('valide_par')->nullable();
                $table->unsignedInteger('saisi_par')->nullable();
                $table->timestamps();
                $table->index(['id_enseignant', 'date_seance']);
                $table->index(['id_classe', 'id_annee']);
            });
        }

        if (Schema::hasTable('permissions')) {
            foreach (self::PERMISSIONS as $name) {
                DB::table('permissions')->updateOrInsert(['name' => $name], ['name' => $name]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('permissions')) {
            DB::table('permissions')->whereIn('name', self::PERMISSIONS)->delete();
        }
        Schema::dropIfExists('lmd_seances');
        if (Schema::hasColumn('ecole', 'lmd_remuneration')) {
            Schema::table('ecole', fn (Blueprint $table) => $table->dropColumn('lmd_remuneration'));
        }
        if (Schema::hasColumn('enseignants', 'grade_universitaire')) {
            Schema::table('enseignants', fn (Blueprint $table) => $table->dropColumn('grade_universitaire'));
        }
    }
};
