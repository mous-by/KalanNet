<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Message de paiement : nombre d'apparitions réglable (par jour, par semaine ou en tout), compté par utilisateur et par école. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('campagne_paiement') && !Schema::hasColumn('campagne_paiement', 'apparitions')) {
            Schema::table('campagne_paiement', function (Blueprint $table) {
                $table->unsignedTinyInteger('apparitions')->default(2);
                $table->string('periode', 10)->default('jour');
            });
        }
        if (!Schema::hasTable('campagne_paiement_vues')) {
            Schema::create('campagne_paiement_vues', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('id_utilisateur');
                $table->unsignedInteger('id_ecole');
                $table->dateTime('vu_at');
                $table->index(['id_utilisateur', 'id_ecole', 'vu_at'], 'campagne_vues_index');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('campagne_paiement_vues');
        if (Schema::hasColumn('campagne_paiement', 'apparitions')) {
            Schema::table('campagne_paiement', fn (Blueprint $table) => $table->dropColumn(['apparitions', 'periode']));
        }
    }
};
