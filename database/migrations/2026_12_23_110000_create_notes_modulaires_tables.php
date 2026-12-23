<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Formation modulaire, lot 2 : notes par module et par session.
 *
 * - sessions_modules : une session d'évaluation d'un module dans une cohorte (1, 2, 3… sans limite),
 *   avec son correcteur (frais de correction) et son arrêt par le responsable pédagogique.
 * - notes_modules : la note d'un apprenant à une session (sur 100 ; absent = 0).
 * - notes_modules_historique : toute modification d'une note après l'arrêt de la session (qui, quand, avant, après, motif).
 */
return new class extends Migration
{
    private const PERMISSIONS = ['modulaire_notes_saisie', 'modulaire_notes_arreter', 'modulaire_notes_modifier_arretees'];

    public function up(): void
    {
        if (!Schema::hasTable('sessions_modules')) {
            Schema::create('sessions_modules', function (Blueprint $table) {
                $table->increments('id_session_module');
                $table->integer('id_ecole')->index();
                $table->integer('id_classe')->index();
                $table->unsignedInteger('id_module')->index();
                $table->unsignedSmallInteger('numero');
                $table->date('date_session')->nullable();
                $table->integer('id_annee')->nullable();
                $table->unsignedInteger('id_enseignant')->nullable()->index();
                $table->unsignedInteger('arretee_par')->nullable();
                $table->timestamp('arretee_le')->nullable();
                $table->timestamps();
                $table->unique(['id_classe', 'id_module', 'numero']);
            });
        }

        if (!Schema::hasTable('notes_modules')) {
            Schema::create('notes_modules', function (Blueprint $table) {
                $table->increments('id_note_module');
                $table->integer('id_ecole')->index();
                $table->unsignedInteger('id_session_module');
                $table->integer('id_eleve')->index();
                $table->decimal('note', 5, 2)->nullable();
                $table->boolean('absent')->default(false);
                $table->unsignedInteger('saisie_par')->nullable();
                $table->timestamps();
                $table->unique(['id_session_module', 'id_eleve']);
            });
        }

        if (!Schema::hasTable('notes_modules_historique')) {
            Schema::create('notes_modules_historique', function (Blueprint $table) {
                $table->increments('id');
                $table->integer('id_ecole')->index();
                $table->unsignedInteger('id_note_module')->index();
                $table->decimal('ancienne_note', 5, 2)->nullable();
                $table->boolean('ancien_absent')->default(false);
                $table->decimal('nouvelle_note', 5, 2)->nullable();
                $table->boolean('nouvel_absent')->default(false);
                $table->string('motif', 255);
                $table->unsignedInteger('id_utilisateur')->nullable();
                $table->timestamp('created_at')->nullable();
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
        Schema::dropIfExists('notes_modules_historique');
        Schema::dropIfExists('notes_modules');
        Schema::dropIfExists('sessions_modules');
    }
};
