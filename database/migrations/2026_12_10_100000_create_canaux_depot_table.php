<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Canaux de dépôt de la plateforme pour le réabonnement manuel (Orange Money, Wave, MobiCash), réglés par le SupAdmin :
 * un numéro de téléphone ou un code marchand, un code QR facultatif, et actif ou non (l'école ne voit que les actifs).
 * Les écoles d'un revendeur qui a renseigné ses numéros voient ceux du revendeur.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('canaux_depot')) {
            return;
        }
        Schema::create('canaux_depot', function (Blueprint $table) {
            $table->id();
            $table->string('canal', 30)->unique();
            $table->string('type', 20)->default('numero'); // numero | marchand
            $table->string('valeur', 40)->nullable();
            $table->string('qr')->nullable();
            $table->boolean('actif')->default(true);
            $table->unsignedInteger('modifie_par')->nullable();
            $table->timestamps();
        });

        // Les numéros utilisés jusqu'ici, tous actifs.
        foreach (['orange_money' => '74745669', 'wave' => '74745669', 'mobicash' => '67205736'] as $canal => $numero) {
            DB::table('canaux_depot')->insert(['canal' => $canal, 'type' => 'numero', 'valeur' => $numero, 'actif' => true,
                'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('canaux_depot');
    }
};
