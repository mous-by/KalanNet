<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Formation modulaire : titre et nom du Directeur des études, réglés par l'école et imprimés sous la signature
 * du « Résultat de module ». Vides : seulement « Le Directeur des études », comme avant.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ecole', function (Blueprint $table) {
            if (!Schema::hasColumn('ecole', 'modulaire_de_titre')) {
                $table->string('modulaire_de_titre', 100)->nullable();
            }
            if (!Schema::hasColumn('ecole', 'modulaire_de_nom')) {
                $table->string('modulaire_de_nom', 150)->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('ecole', function (Blueprint $table) {
            foreach (['modulaire_de_titre', 'modulaire_de_nom'] as $colonne) {
                if (Schema::hasColumn('ecole', $colonne)) {
                    $table->dropColumn($colonne);
                }
            }
        });
    }
};
