<?php

use App\Models\Permission;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 1. Une seule ligne par permission : les anciens noms (permission_voir,
 *    dossiers_eleves_apercu, …) sont fusionnés dans le nom canonique ; leurs
 *    attributions (utilisateurs et rôles) passent sur la ligne gardée.
 * 2. « Valider un retrait bancaire » (retraits_validation) devient une
 *    permission à part ; ceux qui validaient déjà les retraits (avec
 *    « Modifier un retrait ») la reçoivent.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('permissions')) {
            return;
        }

        DB::transaction(function () {
            $this->fusionnerDoublons();
            $this->creerValidationRetraits();
        });
    }

    public function down(): void
    {
        // Fusion irréversible (les anciens noms restent reconnus comme alias).
    }

    private function fusionnerDoublons(): void
    {
        $groupes = DB::table('permissions')->orderBy('id')->get(['id', 'name'])
            ->groupBy(fn ($permission) => Permission::canonicalName($permission->name));

        foreach ($groupes as $canonique => $lignes) {
            $gardee = $lignes->firstWhere('name', $canonique) ?? $lignes->first();
            $autres = $lignes->where('id', '!=', $gardee->id)->pluck('id')->all();

            if ($gardee->name !== $canonique) {
                DB::table('permissions')->where('id', $gardee->id)->update(['name' => $canonique]);
            }
            if ($autres === []) {
                continue;
            }

            foreach (['user_permission' => 'user_id', 'role_permission' => 'role_id'] as $table => $colonne) {
                if (!Schema::hasTable($table)) {
                    continue;
                }
                $titulaires = DB::table($table)->whereIn('permission_id', $autres)->distinct()->pluck($colonne);
                foreach ($titulaires as $titulaire) {
                    $deja = DB::table($table)->where($colonne, $titulaire)->where('permission_id', $gardee->id)->exists();
                    if (!$deja) {
                        DB::table($table)->insert([$colonne => $titulaire, 'permission_id' => $gardee->id]);
                    }
                }
                DB::table($table)->whereIn('permission_id', $autres)->delete();
            }

            DB::table('permissions')->whereIn('id', $autres)->delete();
        }
    }

    private function creerValidationRetraits(): void
    {
        $id = DB::table('permissions')->where('name', 'retraits_validation')->value('id');
        if (!$id) {
            $id = DB::table('permissions')->insertGetId(['name' => 'retraits_validation']);
        }

        $source = DB::table('permissions')->where('name', 'retraits_modification')->value('id');
        if (!$source) {
            return;
        }

        foreach (['user_permission' => 'user_id', 'role_permission' => 'role_id'] as $table => $colonne) {
            if (!Schema::hasTable($table)) {
                continue;
            }
            $titulaires = DB::table($table)->where('permission_id', $source)->distinct()->pluck($colonne);
            $deja = DB::table($table)->where('permission_id', $id)->pluck($colonne)->flip();
            foreach ($titulaires as $titulaire) {
                if (!isset($deja[$titulaire])) {
                    DB::table($table)->insert([$colonne => $titulaire, 'permission_id' => $id]);
                }
            }
        }
    }
};
