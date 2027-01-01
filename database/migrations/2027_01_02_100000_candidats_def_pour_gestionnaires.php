<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Liste des candidats au DEF : la permission n'avait été donnée qu'aux Admin déjà en place ; les Gestionnaires
 * créés depuis l'ont par défaut. Les Gestionnaires déjà en place la reçoivent aussi.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('permissions') || !Schema::hasTable('user_permission')) {
            return;
        }
        $id = DB::table('permissions')->where('name', 'candidats_def_gerer')->value('id');
        if (!$id) {
            return;
        }
        DB::table('utilisateurs')->where('droit', 'Gestionnaire')->pluck('idUtilisateur')->each(
            fn ($user) => DB::table('user_permission')->updateOrInsert(['user_id' => $user, 'permission_id' => $id])
        );
    }

    public function down(): void
    {
        // Rien à retirer : impossible de distinguer les permissions données ici de celles données par l'école.
    }
};
