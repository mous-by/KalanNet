<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Notes de conduite saisies à la main (saisie des notes de conduite) : elles l'emportent sur la note calculée
 * d'après les contrôles (18 moins les pénalités) et ne sont plus recalculées par les appels d'épreuve.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('conduite', 'saisie_manuelle')) {
            Schema::table('conduite', fn (Blueprint $table) => $table->boolean('saisie_manuelle')->default(false));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('conduite', 'saisie_manuelle')) {
            Schema::table('conduite', fn (Blueprint $table) => $table->dropColumn('saisie_manuelle'));
        }
    }
};
