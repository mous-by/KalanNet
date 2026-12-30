<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Journal des téléchargements de la base de données en SQL (SupAdmin). */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('sauvegardes_base')) {
            Schema::create('sauvegardes_base', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('id_utilisateur');
                $table->string('contenu', 190);
                $table->string('ip', 45)->nullable();
                $table->timestamp('debut_at')->useCurrent();
                $table->timestamp('termine_at')->nullable();
                $table->unsignedBigInteger('octets')->nullable();
                $table->unsignedBigInteger('lignes')->nullable();
                $table->index('debut_at');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sauvegardes_base');
    }
};
