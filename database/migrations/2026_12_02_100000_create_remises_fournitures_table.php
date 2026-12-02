<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Remise des fournitures scolaires (bon de garantie du secondaire) : une remise par élève et par année scolaire,
 * enregistrée en scannant le QR code du bon ou depuis la liste de la classe. Une deuxième remise la même année est refusée.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('remises_fournitures')) {
            return;
        }
        Schema::create('remises_fournitures', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('id_eleve');
            $table->unsignedInteger('id_ecole');
            $table->unsignedInteger('id_annee');
            $table->unsignedInteger('id_classe')->nullable();
            $table->unsignedInteger('remis_par')->nullable();
            $table->timestamp('remis_le')->useCurrent();
            $table->timestamps();
            $table->unique(['id_eleve', 'id_annee']);
            $table->index(['id_ecole', 'id_annee']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('remises_fournitures');
    }
};
