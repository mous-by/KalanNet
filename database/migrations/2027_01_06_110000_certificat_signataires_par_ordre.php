<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Certificat de fréquentation pour tous les ordres : un signataire (titre, nom) par ordre d'enseignement, en JSON
 * { "secondairegenerale": {"titre": "...", "nom": "..."}, "modulaire": {...} }, à la place d'un seul pour l'école.
 * Un signataire déjà retenu est repris pour le secondaire général (seul ordre concerné jusqu'ici).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('ecole', 'certificat_signataires')) {
            Schema::table('ecole', fn (Blueprint $table) => $table->text('certificat_signataires')->nullable());
        }
        if (Schema::hasColumn('ecole', 'certificat_signataire_titre')) {
            DB::table('ecole')->where(fn ($q) => $q->whereNotNull('certificat_signataire_titre')->orWhereNotNull('certificat_signataire_nom'))
                ->get(['idEcole', 'certificat_signataire_titre', 'certificat_signataire_nom'])
                ->each(fn ($e) => DB::table('ecole')->where('idEcole', $e->idEcole)->update(['certificat_signataires' => json_encode(
                    ['secondairegenerale' => ['titre' => $e->certificat_signataire_titre, 'nom' => $e->certificat_signataire_nom]],
                    JSON_UNESCAPED_UNICODE
                )]));
            Schema::table('ecole', fn (Blueprint $table) => $table->dropColumn(['certificat_signataire_titre', 'certificat_signataire_nom']));
        }
    }

    public function down(): void
    {
        Schema::table('ecole', function (Blueprint $table) {
            if (Schema::hasColumn('ecole', 'certificat_signataires')) {
                $table->dropColumn('certificat_signataires');
            }
            if (!Schema::hasColumn('ecole', 'certificat_signataire_titre')) {
                $table->string('certificat_signataire_titre', 100)->nullable();
                $table->string('certificat_signataire_nom', 150)->nullable();
            }
        });
    }
};
