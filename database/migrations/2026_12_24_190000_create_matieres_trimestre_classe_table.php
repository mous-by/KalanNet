<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fondamental I, 6e année : en plus des compositions mensuelles, des trimestres où toutes les matières ne sont pas
 * composées. L'école coche, classe par classe, les matières composées au trimestre.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('matieres_trimestre_classe', function (Blueprint $table) {
            $table->id();
            $table->integer('id_classe');
            $table->integer('id_matiere');
            $table->timestamps();
            $table->unique(['id_classe', 'id_matiere']);
            $table->foreign('id_classe')->references('id_classe')->on('classe')->cascadeOnDelete();
            $table->foreign('id_matiere')->references('id_matiere')->on('matiere')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('matieres_trimestre_classe');
    }
};
