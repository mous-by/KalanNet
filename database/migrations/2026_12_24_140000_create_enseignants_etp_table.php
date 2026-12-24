<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Formation modulaire : carrière de l'enseignant (grade, corps, catégorie, échelon, décisions, volume horaire
 * normal...). Table à part, remplie seulement dans un établissement qui a la formation modulaire : la fiche
 * enseignant classique ne change pas.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('enseignants_etp')) {
            return;
        }
        Schema::create('enseignants_etp', function (Blueprint $table) {
            $table->unsignedInteger('id_enseignant')->primary();
            $table->unsignedInteger('id_ecole')->index();
            $table->string('statut_agent', 40)->nullable();
            $table->string('grade', 40)->nullable();
            $table->string('corps', 120)->nullable();
            $table->string('categorie', 4)->nullable();
            $table->unsignedTinyInteger('classe')->nullable();
            $table->unsignedTinyInteger('echelon')->nullable();
            $table->string('niveau_etude', 20)->nullable();
            $table->string('filiere', 120)->nullable();
            $table->unsignedSmallInteger('annee_recrutement')->nullable();
            $table->date('date_prise_service')->nullable();
            $table->string('decision_recrutement', 120)->nullable();
            $table->string('decision_grade', 120)->nullable();
            $table->string('decision_avancement', 120)->nullable();
            $table->string('pays_naissance', 80)->nullable();
            $table->decimal('volume_horaire_normal', 4, 1)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('enseignants_etp');
    }
};
