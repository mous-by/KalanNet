<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Liste des candidats au DEF : une fiche par classe d'examen et par année. `lignes` garde ce que l'école a complété
 * (nationalité, parents, scolarité, ajournement, statut, option), par élève ; l'identité vient toujours de la fiche
 * de l'élève. Permission donnée aux Admin déjà en place.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('candidats_def')) {
            Schema::create('candidats_def', function (Blueprint $table) {
                $table->id();
                $table->integer('id_ecole');
                $table->integer('id_annee');
                $table->integer('id_classe');
                $table->string('directeur', 150)->nullable();
                $table->string('statut_ecole', 40)->nullable();
                $table->date('date_limite')->nullable();
                $table->json('lignes');
                $table->timestamps();
                $table->unique(['id_ecole', 'id_annee', 'id_classe']);
            });
        }

        if (Schema::hasTable('permissions')) {
            DB::table('permissions')->updateOrInsert(['name' => 'candidats_def_gerer'], ['name' => 'candidats_def_gerer']);
            $id = DB::table('permissions')->where('name', 'candidats_def_gerer')->value('id');
            DB::table('utilisateurs')->where('droit', 'Admin')->pluck('idUtilisateur')->each(
                fn ($user) => DB::table('user_permission')->updateOrInsert(['user_id' => $user, 'permission_id' => $id])
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('candidats_def');
        $id = DB::table('permissions')->where('name', 'candidats_def_gerer')->value('id');
        if ($id) {
            DB::table('user_permission')->where('permission_id', $id)->delete();
            DB::table('permissions')->where('id', $id)->delete();
        }
    }
};
