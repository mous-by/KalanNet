<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Formation modulaire, lot 8 : expérience professionnelle des enseignants, anciens apprenants (insertion)
 * et listes finales transmises à l'Académie.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('enseignant_experiences')) {
            Schema::create('enseignant_experiences', function (Blueprint $table) {
                $table->increments('id_experience');
                $table->unsignedInteger('id_enseignant')->index();
                $table->unsignedInteger('id_ecole')->index();
                $table->string('employeur', 190);
                $table->string('poste', 190);
                $table->unsignedSmallInteger('annee_debut')->nullable();
                $table->unsignedSmallInteger('annee_fin')->nullable();
                $table->timestamps();
            });
        }
        if (Schema::hasTable('enseignants') && !Schema::hasColumn('enseignants', 'actualise_le')) {
            Schema::table('enseignants', fn (Blueprint $table) => $table->date('actualise_le')->nullable());
        }
        if (!Schema::hasTable('anciens_apprenants')) {
            Schema::create('anciens_apprenants', function (Blueprint $table) {
                $table->increments('id_ancien');
                $table->unsignedInteger('id_ecole')->index();
                $table->unsignedInteger('id_eleve');
                $table->unsignedInteger('id_classe')->index();
                $table->unsignedSmallInteger('promotion')->nullable();
                $table->date('date_attestation')->nullable();
                $table->string('employeur', 190)->nullable();
                $table->string('poste', 190)->nullable();
                $table->date('date_embauche')->nullable();
                $table->string('telephone', 30)->nullable();
                $table->timestamps();
                $table->unique(['id_ecole', 'id_eleve']);
            });
        }
        if (!Schema::hasTable('transmissions_modulaires')) {
            Schema::create('transmissions_modulaires', function (Blueprint $table) {
                $table->increments('id_transmission');
                $table->unsignedInteger('id_ecole')->index();
                $table->unsignedInteger('id_academie')->nullable()->index();
                $table->unsignedInteger('id_classe');
                $table->string('sorte', 8); // sans | avec
                $table->boolean('palier')->default(false);
                $table->string('titre', 255);
                $table->json('donnees');
                $table->unsignedInteger('transmis_par')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('transmissions_modulaires');
        Schema::dropIfExists('anciens_apprenants');
        Schema::dropIfExists('enseignant_experiences');
        if (Schema::hasColumn('enseignants', 'actualise_le')) {
            Schema::table('enseignants', fn (Blueprint $table) => $table->dropColumn('actualise_le'));
        }
    }
};
