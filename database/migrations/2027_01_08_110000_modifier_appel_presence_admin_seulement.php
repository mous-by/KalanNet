<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * « Modifier un appel de présence » devient active : elle avait été donnée par
 * défaut, sans effet, à tous ceux qui créent des appels. Seuls les Admin la
 * gardent ; ils la délèguent ensuite à qui ils veulent.
 */
return new class extends Migration
{
    public function up(): void
    {
        $ids = DB::table('permissions')->whereRaw('LOWER(name) = ?', ['controle_modification'])->pluck('id');
        if ($ids->isEmpty()) {
            return;
        }
        DB::table('user_permission')->whereIn('permission_id', $ids)
            ->whereNotIn('user_id', DB::table('utilisateurs')->whereIn('droit', ['Admin', 'SupAdmin'])->select('idUtilisateur'))
            ->delete();
    }

    public function down(): void
    {
        // Rien à restaurer : la permission n'avait aucun effet avant.
    }
};
