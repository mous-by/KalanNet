<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Règles de calcul de la formation modulaire réglables par école (public ou privé) ; vide = règles par défaut :
 * meilleure des deux colonnes de notes, moyenne simple, coefficients
 * 3 / 1,5 / 1,5 réservés aux frais de correction.
 *
 * Troisième catégorie de module : « disciplinaire » (enseignement général : maths, français, EPS…),
 * jusqu'ici repérée par la case « enseignement général ».
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ecole', function (Blueprint $table) {
            if (!Schema::hasColumn('ecole', 'modulaire_note_retenue')) {
                $table->string('modulaire_note_retenue', 12)->nullable();
            }
            if (!Schema::hasColumn('ecole', 'modulaire_moyenne')) {
                $table->string('modulaire_moyenne', 12)->nullable();
            }
            if (!Schema::hasColumn('ecole', 'modulaire_coefficients')) {
                $table->json('modulaire_coefficients')->nullable();
            }
        });

        DB::table('modules_formation')->where('enseignement_general', true)->update(['rubrique' => 'disciplinaire']);
        DB::table('modules_formation')->where('rubrique', 'disciplinaire')->update(['enseignement_general' => true]);
    }

    public function down(): void
    {
        DB::table('modules_formation')->where('rubrique', 'disciplinaire')->update(['rubrique' => 'generale']);
        Schema::table('ecole', function (Blueprint $table) {
            foreach (['modulaire_note_retenue', 'modulaire_moyenne', 'modulaire_coefficients'] as $colonne) {
                if (Schema::hasColumn('ecole', $colonne)) {
                    $table->dropColumn($colonne);
                }
            }
        });
    }
};
