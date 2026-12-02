<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Montant de la garantie des fournitures (secondaire), réglé par chaque école ; vide = 2 000 F. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('ecole', 'montant_garantie_fournitures')) {
            Schema::table('ecole', fn (Blueprint $table) => $table->decimal('montant_garantie_fournitures', 12, 2)->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ecole', 'montant_garantie_fournitures')) {
            Schema::table('ecole', fn (Blueprint $table) => $table->dropColumn('montant_garantie_fournitures'));
        }
    }
};
