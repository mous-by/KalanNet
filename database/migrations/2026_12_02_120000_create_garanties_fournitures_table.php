<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Garantie des fournitures (secondaire) : payée une seule fois par l'élève (2 000 F), la première année, encaissée
 * dans la caisse de l'école. Sans elle, pas de première remise de fournitures.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('garanties_fournitures')) {
            return;
        }
        Schema::create('garanties_fournitures', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('id_eleve')->unique();
            $table->unsignedInteger('id_ecole');
            $table->unsignedInteger('id_annee');
            $table->decimal('montant', 12, 2);
            $table->unsignedInteger('id_encaissement')->nullable();
            $table->unsignedInteger('paye_par')->nullable();
            $table->timestamp('paye_le')->useCurrent();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('garanties_fournitures');
    }
};
