<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Liste des évaluations : sans index, le filtre « en cours » (date) et le filtre école + année lisaient toute la
 * table des lignes (une ligne par élève et par évaluation, des millions sur une grosse base).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('evaluation') && !Schema::hasIndex('evaluation', 'evaluation_date_evaluation_index')) {
            Schema::table('evaluation', fn (Blueprint $table) => $table->index('date_evaluation'));
        }
        if (Schema::hasTable('ligne_evaluation') && !Schema::hasIndex('ligne_evaluation', 'ligne_evaluation_classe_annee_periode_index')) {
            Schema::table('ligne_evaluation', fn (Blueprint $table) => $table->index(
                ['id_classe', 'id_annee_scolaire', 'id_trimestre', 'mois'], 'ligne_evaluation_classe_annee_periode_index'
            ));
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('evaluation', 'evaluation_date_evaluation_index')) {
            Schema::table('evaluation', fn (Blueprint $table) => $table->dropIndex('evaluation_date_evaluation_index'));
        }
        if (Schema::hasIndex('ligne_evaluation', 'ligne_evaluation_classe_annee_periode_index')) {
            Schema::table('ligne_evaluation', fn (Blueprint $table) => $table->dropIndex('ligne_evaluation_classe_annee_periode_index'));
        }
    }
};
