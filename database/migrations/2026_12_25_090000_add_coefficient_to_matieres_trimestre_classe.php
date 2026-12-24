<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Fondamental I, 6e année : coefficient de chaque matière composée au trimestre (1 par défaut). */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('matieres_trimestre_classe', 'coefficient')) {
            Schema::table('matieres_trimestre_classe', function (Blueprint $table) {
                $table->decimal('coefficient', 4, 2)->default(1)->after('id_matiere');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('matieres_trimestre_classe', 'coefficient')) {
            Schema::table('matieres_trimestre_classe', fn (Blueprint $table) => $table->dropColumn('coefficient'));
        }
    }
};
