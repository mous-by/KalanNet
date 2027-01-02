<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * « Saisir les notes de conduite » : elle suivait « Modifier une évaluation », que tout enseignant a.
 * Elle devient une permission à part, donnée à tous les Admin ; ils la délèguent ensuite à qui ils veulent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('permissions') || !Schema::hasTable('user_permission')) {
            return;
        }
        $id = DB::table('permissions')->where('name', 'conduite_saisie')->value('id')
            ?: DB::table('permissions')->insertGetId(['name' => 'conduite_saisie']);

        $deja = DB::table('user_permission')->where('permission_id', $id)->pluck('user_id')->all();
        DB::table('utilisateurs')->where('droit', 'Admin')->whereNotIn('idUtilisateur', $deja)
            ->pluck('idUtilisateur')->chunk(500)
            ->each(fn ($ids) => DB::table('user_permission')->insert(
                $ids->map(fn ($u) => ['user_id' => $u, 'permission_id' => $id])->values()->all()
            ));
    }

    public function down(): void
    {
        $id = DB::table('permissions')->where('name', 'conduite_saisie')->value('id');
        if ($id) {
            DB::table('user_permission')->where('permission_id', $id)->delete();
            DB::table('permissions')->where('id', $id)->delete();
        }
    }
};
