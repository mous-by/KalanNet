<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Tableau de bord modulaire : la dernière modification des notes d'une école se lit par l'index. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notes_modules', function (Blueprint $table) {
            $table->index(['id_ecole', 'updated_at'], 'notes_modules_ecole_maj_index');
        });
    }

    public function down(): void
    {
        Schema::table('notes_modules', function (Blueprint $table) {
            $table->dropIndex('notes_modules_ecole_maj_index');
        });
    }
};
