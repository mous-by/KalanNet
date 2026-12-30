<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Enseignement supérieur : désignation de l'établissement (école supérieure, institut supérieur, faculté, université). */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('ecole', 'designation_superieur')) {
            Schema::table('ecole', function (Blueprint $table) {
                $table->string('designation_superieur', 30)->nullable()->after('enseignement_superieur');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ecole', 'designation_superieur')) {
            Schema::table('ecole', function (Blueprint $table) {
                $table->dropColumn('designation_superieur');
            });
        }
    }
};
