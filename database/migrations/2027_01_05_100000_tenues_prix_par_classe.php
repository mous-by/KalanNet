<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tenue scolaire simplifiée : un prix de tenue par classe, sans stock ni tailles. L'argent reste dans la caisse Tenue
 * puis est versé dans la grande caisse. Les anciennes ventes par article restent lisibles.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('tenues_tarifs')) {
            Schema::create('tenues_tarifs', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('id_ecole');
                $table->unsignedInteger('id_classe');
                $table->decimal('prix', 12, 2);
                $table->timestamps();
                $table->unique(['id_ecole', 'id_classe']);
            });
        }
        // Une vente au prix de la classe n'a pas d'article.
        DB::statement('ALTER TABLE tenues_ventes_lignes MODIFY id_article BIGINT UNSIGNED NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('tenues_tarifs');
    }
};
