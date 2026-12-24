<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Historique des paiements d'un élève : sans cet index, chaque recherche lisait toute la table paiement. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('paiement') && Schema::hasColumn('paiement', 'id_eleve') && !Schema::hasIndex('paiement', 'paiement_id_eleve_index')) {
            Schema::table('paiement', fn (Blueprint $table) => $table->index('id_eleve'));
        }
    }

    public function down(): void
    {
        if (Schema::hasIndex('paiement', 'paiement_id_eleve_index')) {
            Schema::table('paiement', fn (Blueprint $table) => $table->dropIndex('paiement_id_eleve_index'));
        }
    }
};
