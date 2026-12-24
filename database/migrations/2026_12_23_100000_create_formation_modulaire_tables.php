<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Formation modulaire (enseignement technique et professionnel, approche par compétences), lot 1 : paramétrage.
 *
 * - ecole.formation_modulaire : réglé par le SupAdmin ; sans lui l'école ne voit rien de ce qui suit.
 * - cycles_formation : BT, CAP… avec la durée normale et la durée maximale (rattrapage compris).
 * - filieres : un code court (AA, TFC…) et le cycle, en plus du nom.
 * - modules_formation : le référentiel d'une filière (numéro, intitulé, rubrique, année prévue, seuil…).
 * - classe : une classe modulaire est une cohorte cycle + filière + promotion (année d'entrée) + groupe.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ecole') && !Schema::hasColumn('ecole', 'formation_modulaire')) {
            Schema::table('ecole', function (Blueprint $table) {
                $table->boolean('formation_modulaire')->default(false);
            });
        }

        if (!Schema::hasTable('cycles_formation')) {
            Schema::create('cycles_formation', function (Blueprint $table) {
                $table->increments('id_cycle');
                $table->unsignedInteger('id_ecole')->index();
                $table->string('code', 12);
                $table->string('nom', 120);
                $table->unsignedTinyInteger('duree_annees')->default(2);
                $table->unsignedTinyInteger('duree_max_annees')->default(4);
                $table->boolean('actif')->default(true);
                $table->timestamps();
                $table->unique(['id_ecole', 'code']);
            });
        }

        if (Schema::hasTable('filieres')) {
            Schema::table('filieres', function (Blueprint $table) {
                if (!Schema::hasColumn('filieres', 'code')) {
                    $table->string('code', 12)->nullable()->after('nom_filiere');
                }
                if (!Schema::hasColumn('filieres', 'id_cycle')) {
                    $table->unsignedInteger('id_cycle')->nullable()->after('code');
                }
            });
        }

        if (!Schema::hasTable('modules_formation')) {
            Schema::create('modules_formation', function (Blueprint $table) {
                $table->increments('id_module');
                $table->unsignedInteger('id_ecole')->index();
                $table->unsignedInteger('id_filiere')->index();
                $table->unsignedSmallInteger('numero');
                $table->string('intitule', 255);
                // particuliere (coefficient 3) | generale | transversale (coefficient 1,5)
                $table->string('rubrique', 15)->default('particuliere');
                // EPS, français, anglais, maths, physique-chimie… : sur le relevé de notes, pas sur le relevé de compétences.
                $table->boolean('enseignement_general')->default(false);
                $table->unsignedTinyInteger('annee_formation')->nullable();
                $table->unsignedSmallInteger('volume_horaire')->nullable();
                $table->decimal('seuil', 5, 2)->default(60);
                $table->boolean('est_stage')->default(false);
                $table->boolean('actif')->default(true);
                $table->timestamps();
                $table->unique(['id_filiere', 'numero']);
            });
        }

        if (Schema::hasTable('classe')) {
            Schema::table('classe', function (Blueprint $table) {
                if (!Schema::hasColumn('classe', 'mode_evaluation')) {
                    $table->string('mode_evaluation', 12)->default('classique');
                }
                if (!Schema::hasColumn('classe', 'id_cycle')) {
                    $table->unsignedInteger('id_cycle')->nullable();
                }
                if (!Schema::hasColumn('classe', 'promotion')) {
                    $table->unsignedSmallInteger('promotion')->nullable();
                }
                if (!Schema::hasColumn('classe', 'groupe')) {
                    $table->string('groupe', 10)->nullable();
                }
            });
        }

        if (Schema::hasTable('permissions')) {
            foreach (['modulaire_apercu', 'modulaire_parametrage'] as $name) {
                DB::table('permissions')->updateOrInsert(['name' => $name], ['name' => $name]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('permissions')) {
            DB::table('permissions')->whereIn('name', ['modulaire_apercu', 'modulaire_parametrage'])->delete();
        }
        foreach (['mode_evaluation', 'id_cycle', 'promotion', 'groupe'] as $colonne) {
            if (Schema::hasColumn('classe', $colonne)) {
                Schema::table('classe', fn (Blueprint $table) => $table->dropColumn($colonne));
            }
        }
        Schema::dropIfExists('modules_formation');
        foreach (['code', 'id_cycle'] as $colonne) {
            if (Schema::hasColumn('filieres', $colonne)) {
                Schema::table('filieres', fn (Blueprint $table) => $table->dropColumn($colonne));
            }
        }
        Schema::dropIfExists('cycles_formation');
        if (Schema::hasColumn('ecole', 'formation_modulaire')) {
            Schema::table('ecole', fn (Blueprint $table) => $table->dropColumn('formation_modulaire'));
        }
    }
};
