<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sécurité des paiements de frais scolaires :
 * - paiement_operations : un même envoi (double clic, page rechargée, file hors
 *   ligne de l'application rejouée) n'enregistre le versement qu'une fois ;
 * - paiement_journal : toute modification ou annulation garde l'ancienne valeur,
 *   l'auteur et l'heure.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('paiement_operations')) {
            Schema::create('paiement_operations', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('id_ecole');
                $table->string('cle', 64);
                $table->unsignedInteger('id_utilisateur')->nullable();
                $table->json('resultat')->nullable();
                $table->timestamps();
                $table->unique(['id_ecole', 'cle']);
            });
        }

        if (!Schema::hasTable('paiement_journal')) {
            Schema::create('paiement_journal', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('id_paiement');
                $table->unsignedInteger('id_ecole');
                $table->string('action', 20);
                $table->json('avant')->nullable();
                $table->json('apres')->nullable();
                $table->string('motif', 255)->nullable();
                $table->unsignedInteger('id_utilisateur')->nullable();
                $table->string('ip', 45)->nullable();
                $table->timestamp('created_at')->nullable();
                $table->index(['id_ecole', 'id_paiement']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('paiement_journal');
        Schema::dropIfExists('paiement_operations');
    }
};
