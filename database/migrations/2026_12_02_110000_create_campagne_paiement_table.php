<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Message de premier paiement (abonnement + frais d'adhésion) : activé par le SupAdmin, affiché aux écoles qui n'ont
 * pas encore payé leur adhésion, jusqu'à la fin du délai choisi. Une seule ligne.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('campagne_paiement')) {
            return;
        }
        Schema::create('campagne_paiement', function (Blueprint $table) {
            $table->id();
            $table->boolean('actif')->default(false);
            $table->string('niveau', 20)->default('avertissement');
            $table->date('date_limite')->nullable();
            $table->unsignedSmallInteger('duree_jours')->default(30);
            $table->timestamp('active_at')->nullable();
            $table->timestamp('fin_at')->nullable();
            $table->text('message')->nullable();
            $table->unsignedInteger('active_par')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('campagne_paiement');
    }
};
