<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Enseignement supérieur (système LMD, licence), lot 1 : offre de formation.
 *
 * - ecole.enseignement_superieur : réglé par le SupAdmin ; sans lui l'école ne voit rien de ce qui suit.
 * - ecole.lmd_regles : règles de calcul de l'école (poids devoir / examen, rattrapage, compensation, passage).
 * - lmd_parcours : domaine, mention, parcours de licence (code court).
 * - lmd_ue : unités d'enseignement d'un parcours, par semestre (S1 à S6).
 * - lmd_ecue : éléments constitutifs d'une UE (crédits, coefficient, volumes CM / TD / TP / travail personnel).
 * - classe : une classe LMD est un parcours + un niveau (L1, L2, L3) + un groupe éventuel.
 */
return new class extends Migration
{
    private const PERMISSIONS = ['universite_apercu', 'universite_parametrage'];

    public function up(): void
    {
        if (Schema::hasTable('ecole')) {
            Schema::table('ecole', function (Blueprint $table) {
                if (!Schema::hasColumn('ecole', 'enseignement_superieur')) {
                    $table->boolean('enseignement_superieur')->default(false);
                }
                if (!Schema::hasColumn('ecole', 'lmd_regles')) {
                    $table->json('lmd_regles')->nullable();
                }
            });
        }

        if (!Schema::hasTable('lmd_parcours')) {
            Schema::create('lmd_parcours', function (Blueprint $table) {
                $table->increments('id_parcours');
                $table->unsignedInteger('id_ecole')->index();
                $table->string('code', 12);
                $table->string('nom', 150);
                $table->string('domaine', 120)->nullable();
                $table->string('mention', 120)->nullable();
                $table->string('diplome', 20)->default('licence');
                $table->boolean('actif')->default(true);
                $table->timestamps();
                $table->unique(['id_ecole', 'code']);
            });
        }

        if (!Schema::hasTable('lmd_ue')) {
            Schema::create('lmd_ue', function (Blueprint $table) {
                $table->increments('id_ue');
                $table->unsignedInteger('id_ecole')->index();
                $table->unsignedInteger('id_parcours')->index();
                $table->unsignedTinyInteger('semestre');
                $table->string('code', 20);
                $table->string('intitule', 255);
                // fondamentale | methodologique | transversale | decouverte
                $table->string('nature', 15)->default('fondamentale');
                // À valider pour elle-même (projet tutoré, stage) : jamais compensée.
                $table->boolean('non_compensable')->default(false);
                $table->unsignedSmallInteger('ordre')->default(0);
                $table->timestamps();
                $table->unique(['id_parcours', 'code']);
            });
        }

        if (!Schema::hasTable('lmd_ecue')) {
            Schema::create('lmd_ecue', function (Blueprint $table) {
                $table->increments('id_ecue');
                $table->unsignedInteger('id_ecole')->index();
                $table->unsignedInteger('id_ue')->index();
                $table->string('code', 20)->nullable();
                $table->string('intitule', 255);
                $table->unsignedTinyInteger('credits');
                $table->decimal('coefficient', 5, 2)->nullable();
                $table->unsignedSmallInteger('cm')->default(0);
                $table->unsignedSmallInteger('td')->default(0);
                $table->unsignedSmallInteger('tp')->default(0);
                $table->unsignedSmallInteger('tpe')->default(0);
                $table->unsignedSmallInteger('ordre')->default(0);
                $table->timestamps();
            });
        }

        if (Schema::hasTable('classe')) {
            Schema::table('classe', function (Blueprint $table) {
                if (!Schema::hasColumn('classe', 'id_lmd_parcours')) {
                    $table->unsignedInteger('id_lmd_parcours')->nullable();
                }
                if (!Schema::hasColumn('classe', 'niveau_lmd')) {
                    $table->unsignedTinyInteger('niveau_lmd')->nullable();
                }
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
        foreach (['id_lmd_parcours', 'niveau_lmd'] as $colonne) {
            if (Schema::hasColumn('classe', $colonne)) {
                Schema::table('classe', fn (Blueprint $table) => $table->dropColumn($colonne));
            }
        }
        Schema::dropIfExists('lmd_ecue');
        Schema::dropIfExists('lmd_ue');
        Schema::dropIfExists('lmd_parcours');
        foreach (['enseignement_superieur', 'lmd_regles'] as $colonne) {
            if (Schema::hasColumn('ecole', $colonne)) {
                Schema::table('ecole', fn (Blueprint $table) => $table->dropColumn($colonne));
            }
        }
    }
};
