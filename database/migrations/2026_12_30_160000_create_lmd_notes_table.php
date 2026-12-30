<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Enseignement supérieur (LMD), lot 3 : notes des éléments constitutifs (devoir, examen, rattrapage), par étudiant,
 * classe et année. La note de l'élément, les moyennes et les crédits se calculent (App\Support\Universite\ResultatsLmd).
 */
return new class extends Migration
{
    private const PERMISSIONS = ['universite_notes_saisie', 'universite_resultats'];

    public function up(): void
    {
        if (!Schema::hasTable('lmd_notes')) {
            Schema::create('lmd_notes', function (Blueprint $table) {
                $table->increments('id_note');
                $table->unsignedInteger('id_ecole')->index();
                $table->unsignedInteger('id_classe');
                $table->unsignedInteger('id_annee');
                $table->unsignedInteger('id_eleve');
                $table->unsignedInteger('id_ecue');
                $table->decimal('devoir', 5, 2)->nullable();
                $table->decimal('examen', 5, 2)->nullable();
                $table->decimal('rattrapage', 5, 2)->nullable();
                $table->unsignedInteger('saisie_par')->nullable();
                $table->timestamps();
                $table->unique(['id_eleve', 'id_ecue', 'id_annee']);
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
        Schema::dropIfExists('lmd_notes');
    }
};
