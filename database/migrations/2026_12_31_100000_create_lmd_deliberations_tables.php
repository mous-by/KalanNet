<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Enseignement supérieur (LMD), lot 3 : délibération d'une classe pour une année (jury, arrêt), points de jury
 * par semestre (avec motif) et résultats arrêtés par UE : une UE acquise reste acquise (capitalisée) les années
 * suivantes, une UE non acquise d'un niveau déjà passé est une dette à repasser.
 */
return new class extends Migration
{
    private const PERMISSIONS = ['universite_deliberation'];

    public function up(): void
    {
        if (!Schema::hasTable('lmd_deliberations')) {
            Schema::create('lmd_deliberations', function (Blueprint $table) {
                $table->increments('id_deliberation');
                $table->unsignedInteger('id_ecole')->index();
                $table->unsignedInteger('id_classe');
                $table->unsignedInteger('id_annee');
                $table->date('date_deliberation')->nullable();
                $table->string('president', 150)->nullable();
                $table->text('membres')->nullable();
                $table->text('observations')->nullable();
                $table->timestamp('arretee_at')->nullable();
                $table->unsignedInteger('arretee_par')->nullable();
                $table->timestamps();
                $table->unique(['id_classe', 'id_annee']);
            });
        }

        if (!Schema::hasTable('lmd_points_jury')) {
            Schema::create('lmd_points_jury', function (Blueprint $table) {
                $table->increments('id_point');
                $table->unsignedInteger('id_ecole')->index();
                $table->unsignedInteger('id_classe');
                $table->unsignedInteger('id_annee');
                $table->unsignedInteger('id_eleve');
                $table->unsignedTinyInteger('semestre');
                $table->decimal('points', 4, 2);
                $table->string('motif', 255);
                $table->unsignedInteger('saisi_par')->nullable();
                $table->timestamps();
                $table->unique(['id_eleve', 'id_classe', 'id_annee', 'semestre'], 'lmd_points_jury_unique');
            });
        }

        if (!Schema::hasTable('lmd_resultats_ue')) {
            Schema::create('lmd_resultats_ue', function (Blueprint $table) {
                $table->increments('id_resultat');
                $table->unsignedInteger('id_ecole')->index();
                $table->unsignedInteger('id_classe');
                $table->unsignedInteger('id_annee');
                $table->unsignedInteger('id_eleve');
                $table->unsignedInteger('id_ue');
                $table->decimal('moyenne', 5, 2)->nullable();
                $table->string('statut', 2);
                $table->unsignedTinyInteger('credits')->default(0);
                $table->timestamps();
                $table->unique(['id_eleve', 'id_ue', 'id_annee']);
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
        Schema::dropIfExists('lmd_resultats_ue');
        Schema::dropIfExists('lmd_points_jury');
        Schema::dropIfExists('lmd_deliberations');
    }
};
