<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Formation modulaire (ETP) : champs de la fiche élève prévus au cahier des charges — DEF (lieu, numéro de place),
 * réorientation ou transfert (établissement d'origine), CAP d'origine, exclusion (motif, année).
 * Table à part : la table eleve, très sollicitée, n'est pas modifiée.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('eleves_etp')) {
            return;
        }
        Schema::create('eleves_etp', function (Blueprint $table) {
            $table->unsignedInteger('id_eleve')->primary();
            $table->unsignedInteger('id_ecole')->index();
            $table->string('def_lieu', 120)->nullable();
            $table->string('def_numero_place', 30)->nullable();
            $table->boolean('reoriente')->default(false);
            $table->string('etablissement_origine', 190)->nullable();
            $table->string('cap_origine', 190)->nullable();
            $table->string('exclusion_motif', 255)->nullable();
            $table->unsignedSmallInteger('exclusion_annee')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('eleves_etp');
    }
};
