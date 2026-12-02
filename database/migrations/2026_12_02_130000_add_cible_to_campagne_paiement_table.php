<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Message de paiement : à qui il s'adresse (toutes les écoles, ou celles qui n'ont pas payé leur adhésion). */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('campagne_paiement') && !Schema::hasColumn('campagne_paiement', 'cible')) {
            Schema::table('campagne_paiement', fn (Blueprint $table) => $table->string('cible', 20)->default('toutes'));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('campagne_paiement', 'cible')) {
            Schema::table('campagne_paiement', fn (Blueprint $table) => $table->dropColumn('cible'));
        }
    }
};
