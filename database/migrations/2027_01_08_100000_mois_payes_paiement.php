<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Mois payés, choisis par le caissier et imprimés sur le reçu (« 2026-10,2026-11 »). */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('paiement', 'mois_payes')) {
            Schema::table('paiement', function (Blueprint $table) {
                $table->string('mois_payes', 255)->nullable()->after('motif');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('paiement', 'mois_payes')) {
            Schema::table('paiement', function (Blueprint $table) {
                $table->dropColumn('mois_payes');
            });
        }
    }
};
