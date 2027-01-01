<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Index sur l'enseignant des matières de classe : enseignants d'un gestionnaire de complexe, filtrés par leurs classes. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ligneclasse') && !Schema::hasIndex('ligneclasse', ['id_enseignants'])) {
            Schema::table('ligneclasse', fn (Blueprint $table) => $table->index('id_enseignants'));
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('ligneclasse') && Schema::hasIndex('ligneclasse', ['id_enseignants'])) {
            Schema::table('ligneclasse', fn (Blueprint $table) => $table->dropIndex(['id_enseignants']));
        }
    }
};
