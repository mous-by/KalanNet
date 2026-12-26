<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Appareils qui reçoivent les notifications de KalanNet même application fermée :
 * - « expo » : application mobile (jeton ExponentPushToken[…]) ;
 * - « web » : site installé ou navigateur (abonnement Web Push : adresse + clés).
 * Un appareil n'appartient qu'à un compte à la fois (empreinte unique).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('push_abonnements')) {
            return;
        }

        Schema::create('push_abonnements', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id');
            $table->string('type', 10);
            $table->char('empreinte', 64)->unique();
            $table->text('jeton');
            $table->string('cle_p256dh', 120)->nullable();
            $table->string('cle_auth', 40)->nullable();
            $table->string('appareil', 120)->nullable();
            $table->timestamp('vu_le')->nullable();
            $table->timestamps();
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_abonnements');
    }
};
