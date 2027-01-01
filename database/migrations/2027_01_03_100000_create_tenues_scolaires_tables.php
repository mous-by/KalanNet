<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tenue scolaire (établissements privés) : articles par taille avec stock, ventes aux élèves payées en une ou
 * plusieurs fois, caisse Tenue propre (recettes seulement), versements vers la grande caisse confirmés par celle-ci.
 * Rien n'est ajouté à la table « caisse » : elle reste la grande caisse, une par école.
 */
return new class extends Migration
{
    public const PERMISSIONS = [
        'tenues_apercu', 'tenues_articles', 'tenues_vendre', 'tenues_annuler', 'tenues_caisse', 'tenues_versements_confirmer',
    ];

    public function up(): void
    {
        if (!Schema::hasTable('tenues_articles')) {
            Schema::create('tenues_articles', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('id_ecole')->index();
                $table->string('libelle', 120);
                $table->string('taille', 30)->nullable();
                $table->decimal('prix', 12, 2);
                $table->integer('stock')->default(0);
                $table->boolean('actif')->default(true);
                $table->timestamps();
                $table->unique(['id_ecole', 'libelle', 'taille']);
            });
        }
        if (!Schema::hasTable('tenues_mouvements_stock')) {
            Schema::create('tenues_mouvements_stock', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('id_ecole')->index();
                $table->unsignedBigInteger('id_article')->index();
                $table->integer('quantite'); // + entrée, − sortie
                $table->string('type', 20); // entree, ajustement, vente, annulation
                $table->unsignedBigInteger('id_vente')->nullable()->index();
                $table->string('motif', 255)->nullable();
                $table->unsignedInteger('id_utilisateur')->nullable();
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('tenues_caisses')) {
            Schema::create('tenues_caisses', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('id_ecole')->unique();
                $table->string('libelle', 120);
                $table->unsignedInteger('cree_par')->nullable();
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('tenues_ventes')) {
            Schema::create('tenues_ventes', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('id_ecole')->index();
                $table->unsignedInteger('id_annee')->nullable()->index();
                $table->unsignedInteger('id_eleve')->index();
                $table->unsignedInteger('id_classe')->nullable();
                $table->decimal('montant_total', 12, 2);
                $table->string('statut', 20)->default('active'); // active, annulee
                $table->string('motif_annulation', 255)->nullable();
                $table->unsignedInteger('id_utilisateur')->nullable();
                $table->date('date_vente');
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('tenues_ventes_lignes')) {
            Schema::create('tenues_ventes_lignes', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('id_vente')->index();
                $table->unsignedBigInteger('id_article');
                $table->string('libelle', 160);
                $table->integer('quantite');
                $table->decimal('prix_unitaire', 12, 2);
                $table->decimal('montant', 12, 2);
            });
        }
        if (!Schema::hasTable('tenues_paiements')) {
            Schema::create('tenues_paiements', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('id_ecole')->index();
                $table->unsignedBigInteger('id_vente')->index();
                $table->decimal('montant', 12, 2);
                $table->date('date_paiement');
                $table->string('statut', 20)->default('paye'); // paye, annule
                $table->string('motif_annulation', 255)->nullable();
                $table->unsignedInteger('id_utilisateur')->nullable();
                $table->timestamps();
            });
        }
        if (!Schema::hasTable('tenues_versements')) {
            Schema::create('tenues_versements', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('id_ecole')->index();
                $table->decimal('montant', 12, 2);
                $table->string('motif', 255)->nullable();
                $table->string('statut', 20)->default('en_attente')->index(); // en_attente, confirme, refuse, annule
                $table->unsignedInteger('verse_par')->nullable();
                $table->unsignedInteger('traite_par')->nullable();
                $table->timestamp('traite_le')->nullable();
                $table->string('motif_refus', 255)->nullable();
                $table->unsignedInteger('id_encaissement')->nullable();
                $table->timestamps();
            });
        }
        if (Schema::hasTable('permissions')) {
            foreach (self::PERMISSIONS as $nom) {
                DB::table('permissions')->updateOrInsert(['name' => $nom], ['name' => $nom]);
            }
        }
        // Les Admins déjà en place des écoles privées reçoivent le module ; ils le donnent ensuite à qui le gère.
        if (Schema::hasTable('user_permission')) {
            $ids = DB::table('permissions')->whereIn('name', self::PERMISSIONS)->pluck('id');
            DB::table('utilisateurs as u')->join('ecole as e', 'e.idEcole', '=', 'u.idEcole')
                ->where('u.droit', 'Admin')->whereRaw("LOWER(TRIM(e.statut)) = 'prive'")->pluck('u.idUtilisateur')
                ->each(function ($user) use ($ids) {
                    foreach ($ids as $id) {
                        DB::table('user_permission')->updateOrInsert(['user_id' => $user, 'permission_id' => $id]);
                    }
                });
        }
    }

    public function down(): void
    {
        foreach (['tenues_versements', 'tenues_paiements', 'tenues_ventes_lignes', 'tenues_ventes', 'tenues_caisses', 'tenues_mouvements_stock', 'tenues_articles'] as $t) {
            Schema::dropIfExists($t);
        }
        if (Schema::hasTable('permissions')) {
            $ids = DB::table('permissions')->whereIn('name', self::PERMISSIONS)->pluck('id');
            DB::table('user_permission')->whereIn('permission_id', $ids)->delete();
            DB::table('permissions')->whereIn('id', $ids)->delete();
        }
    }
};
