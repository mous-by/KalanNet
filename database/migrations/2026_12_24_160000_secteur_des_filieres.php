<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Secteur de la filière (tertiaire ou industrie) : colonnes des tableaux d'effectifs du rapport ETP. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('filieres') && !Schema::hasColumn('filieres', 'secteur')) {
            Schema::table('filieres', fn (Blueprint $table) => $table->string('secteur', 12)->nullable()->after('id_cycle'));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('filieres', 'secteur')) {
            Schema::table('filieres', fn (Blueprint $table) => $table->dropColumn('secteur'));
        }
    }
};
