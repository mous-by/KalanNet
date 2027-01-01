<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Comptes enseignants : l'enseignant demande son compte par le lien de son école (il choisit son mot de passe),
 * l'Admin, ou qui a la permission dédiée, valide. Lien propre à chaque école, qu'on peut changer, ouvert
 * seulement le temps voulu par l'école.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('demandes_comptes_enseignants')) {
            Schema::create('demandes_comptes_enseignants', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('id_ecole')->index();
                $table->unsignedInteger('id_enseignant')->nullable()->index();
                $table->string('nom', 150);
                $table->string('telephone', 30)->index();
                $table->string('email', 150)->nullable();
                $table->string('pwd');
                $table->string('statut', 20)->default('en_attente')->index(); // en_attente, validee, refusee
                $table->string('motif', 255)->nullable();
                $table->unsignedInteger('id_utilisateur')->nullable();
                $table->unsignedInteger('traitee_par')->nullable();
                $table->timestamp('traitee_le')->nullable();
                $table->string('reference', 12)->nullable(); // code montré à l'enseignant, à vérifier avec lui avant de valider
                $table->string('ip', 45)->nullable();
                $table->timestamps();
            });
        }
        if (Schema::hasTable('ecole') && !Schema::hasColumn('ecole', 'code_inscription_enseignants')) {
            Schema::table('ecole', fn (Blueprint $table) => $table->string('code_inscription_enseignants', 32)->nullable()->unique());
        }
        // Le lien n'est ouvert que le temps voulu par l'école (fermé par défaut).
        if (Schema::hasTable('ecole') && !Schema::hasColumn('ecole', 'inscription_enseignants_jusqu_au')) {
            Schema::table('ecole', fn (Blueprint $table) => $table->timestamp('inscription_enseignants_jusqu_au')->nullable());
        }
        if (Schema::hasTable('permissions')) {
            DB::table('permissions')->updateOrInsert(['name' => 'comptes_enseignants_valider'], ['name' => 'comptes_enseignants_valider']);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('demandes_comptes_enseignants');
        if (Schema::hasColumn('ecole', 'inscription_enseignants_jusqu_au')) {
            Schema::table('ecole', fn (Blueprint $table) => $table->dropColumn('inscription_enseignants_jusqu_au'));
        }
        if (Schema::hasColumn('ecole', 'code_inscription_enseignants')) {
            Schema::table('ecole', function (Blueprint $table) {
                $table->dropUnique(['code_inscription_enseignants']);
                $table->dropColumn('code_inscription_enseignants');
            });
        }
        if (Schema::hasTable('permissions')) {
            $id = DB::table('permissions')->where('name', 'comptes_enseignants_valider')->value('id');
            if ($id) {
                DB::table('user_permission')->where('permission_id', $id)->delete();
                DB::table('permissions')->where('id', $id)->delete();
            }
        }
    }
};
