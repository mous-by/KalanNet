<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Liste des candidats au BAC : une fiche par classe de Terminale et par année. L'en-tête (série, sigle et statut de
 * l'établissement, contacts, mois de la session) et, dans `lignes`, ce que l'école a complété par élève ; l'identité
 * vient toujours de la fiche de l'élève. Permission donnée aux Admin et Gestionnaires déjà en place.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('candidats_bac')) {
            Schema::create('candidats_bac', function (Blueprint $table) {
                $table->id();
                $table->integer('id_ecole');
                $table->integer('id_annee');
                $table->integer('id_classe');
                $table->string('serie', 10)->nullable();
                $table->string('sigle', 40)->nullable();
                $table->string('statut_etab', 2)->nullable();
                $table->string('telephone', 40)->nullable();
                $table->string('email', 150)->nullable();
                $table->string('mois_session', 20)->nullable();
                $table->json('lignes');
                $table->timestamps();
                $table->unique(['id_ecole', 'id_annee', 'id_classe']);
            });
        }

        if (Schema::hasTable('permissions') && Schema::hasTable('user_permission')) {
            DB::table('permissions')->updateOrInsert(['name' => 'candidats_bac_gerer'], ['name' => 'candidats_bac_gerer']);
            $id = DB::table('permissions')->where('name', 'candidats_bac_gerer')->value('id');
            DB::table('utilisateurs')->whereIn('droit', ['Admin', 'Gestionnaire'])->pluck('idUtilisateur')->each(
                fn ($user) => DB::table('user_permission')->updateOrInsert(['user_id' => $user, 'permission_id' => $id])
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('candidats_bac');
        $id = DB::table('permissions')->where('name', 'candidats_bac_gerer')->value('id');
        if ($id) {
            DB::table('user_permission')->where('permission_id', $id)->delete();
            DB::table('permissions')->where('id', $id)->delete();
        }
    }
};
