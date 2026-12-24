<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Suivi interne des attestations : apprenant envoyé dans la maquette (éventuellement avec des modules encore à
 * valider), attestation reçue, puis remise. Une attestation reste gardée par l'établissement tant que l'apprenant
 * a un module à valider.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('attestations_modulaires')) {
            return;
        }
        Schema::create('attestations_modulaires', function (Blueprint $table) {
            $table->increments('id_attestation');
            $table->unsignedInteger('id_ecole')->index();
            $table->unsignedInteger('id_classe')->index();
            $table->unsignedInteger('id_eleve');
            $table->boolean('palier')->default(false);
            $table->date('envoye_le');
            $table->boolean('avec_dette')->default(false);
            $table->date('recue_le')->nullable();
            $table->date('remise_le')->nullable();
            $table->timestamps();
            $table->unique(['id_eleve', 'palier']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attestations_modulaires');
    }
};
