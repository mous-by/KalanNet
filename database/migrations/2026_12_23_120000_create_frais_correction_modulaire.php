<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Formation modulaire, lot 4 : formateurs des modules et frais de correction.
 *
 * - affectations_modules : le formateur d'un module dans une cohorte (correcteur par défaut de ses sessions).
 * - ecole.modulaire_frais_mode / modulaire_frais_montant : frais de correction par copie (475 F dans le public),
 *   forfait par module, ou aucun (privé : enseignants payés selon leur contrat). Vide : valeur par défaut du statut.
 * - sessions_modules : copies corrigées et frais figés à l'arrêt de la session (un changement de tarif ne touche pas le passé).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('affectations_modules')) {
            Schema::create('affectations_modules', function (Blueprint $table) {
                $table->increments('id_affectation');
                $table->integer('id_ecole')->index();
                $table->integer('id_classe');
                $table->unsignedInteger('id_module');
                $table->unsignedInteger('id_enseignant')->index();
                $table->timestamps();
                $table->unique(['id_classe', 'id_module']);
            });
        }

        Schema::table('ecole', function (Blueprint $table) {
            if (!Schema::hasColumn('ecole', 'modulaire_frais_mode')) {
                $table->string('modulaire_frais_mode', 8)->nullable();
            }
            if (!Schema::hasColumn('ecole', 'modulaire_frais_montant')) {
                $table->unsignedInteger('modulaire_frais_montant')->nullable();
            }
        });

        Schema::table('sessions_modules', function (Blueprint $table) {
            if (!Schema::hasColumn('sessions_modules', 'copies')) {
                $table->unsignedSmallInteger('copies')->nullable();
                $table->string('mode_correction', 8)->nullable();
                $table->unsignedInteger('tarif_correction')->nullable();
                $table->unsignedInteger('frais_correction')->nullable();
            }
        });

        if (Schema::hasTable('permissions')) {
            DB::table('permissions')->updateOrInsert(['name' => 'modulaire_frais_correction'], ['name' => 'modulaire_frais_correction']);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('permissions')) {
            DB::table('permissions')->where('name', 'modulaire_frais_correction')->delete();
        }
        Schema::table('sessions_modules', function (Blueprint $table) {
            if (Schema::hasColumn('sessions_modules', 'copies')) {
                $table->dropColumn(['copies', 'mode_correction', 'tarif_correction', 'frais_correction']);
            }
        });
        Schema::table('ecole', function (Blueprint $table) {
            foreach (['modulaire_frais_mode', 'modulaire_frais_montant'] as $colonne) {
                if (Schema::hasColumn('ecole', $colonne)) {
                    $table->dropColumn($colonne);
                }
            }
        });
        Schema::dropIfExists('affectations_modules');
    }
};
