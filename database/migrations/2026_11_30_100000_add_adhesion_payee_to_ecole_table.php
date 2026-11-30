<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Frais d'adhésion : une école en essai (jamais payé) les règle avec son premier abonnement. Les écoles déjà en place
 * au moment de la mise à jour sont considérées comme ayant payé ; le SupAdmin peut corriger école par école.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('ecole', 'adhesion_payee')) {
            Schema::table('ecole', fn (Blueprint $table) => $table->boolean('adhesion_payee')->default(false));
            DB::table('ecole')->update(['adhesion_payee' => true]);
        }
        if (!Schema::hasColumn('abonnement_paiements', 'frais_adhesion')) {
            Schema::table('abonnement_paiements', fn (Blueprint $table) => $table->decimal('frais_adhesion', 12, 2)->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ecole', 'adhesion_payee')) {
            Schema::table('ecole', fn (Blueprint $table) => $table->dropColumn('adhesion_payee'));
        }
        if (Schema::hasColumn('abonnement_paiements', 'frais_adhesion')) {
            Schema::table('abonnement_paiements', fn (Blueprint $table) => $table->dropColumn('frais_adhesion'));
        }
    }
};
