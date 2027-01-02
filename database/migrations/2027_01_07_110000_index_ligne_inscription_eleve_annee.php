<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Recherche des inscriptions par élève et année (tableau de bord : reste à
 * recouvrer, élèves à jour ; fiches élèves) sans parcourir toute la table.
 */
return new class extends Migration
{
    private const INDEX = 'ligne_inscription_eleve_annee';

    public function up(): void
    {
        if (!Schema::hasTable('ligne_inscription') || Schema::hasIndex('ligne_inscription', self::INDEX)) {
            return;
        }
        Schema::table('ligne_inscription', fn (Blueprint $table) => $table->index(['id_eleve', 'id_annee'], self::INDEX));
    }

    public function down(): void
    {
        if (Schema::hasTable('ligne_inscription') && Schema::hasIndex('ligne_inscription', self::INDEX)) {
            Schema::table('ligne_inscription', fn (Blueprint $table) => $table->dropIndex(self::INDEX));
        }
    }
};
