<?php

namespace Tests\Unit;

use App\Models\Permission;
use PHPUnit\Framework\TestCase;

class PermissionCatalogueTest extends TestCase
{
    public function test_chaque_permission_du_catalogue_est_unique_et_sous_son_nom_canonique(): void
    {
        $noms = Permission::catalogNames();

        $this->assertSame(count($noms), count(array_unique($noms)), 'Une permission figure deux fois au catalogue.');
        foreach ($noms as $nom) {
            $this->assertSame($nom, Permission::canonicalName($nom), "« $nom » n'est pas un nom canonique : la page ne retrouverait pas son libellé.");
        }
    }

    public function test_pas_deux_libelles_identiques_dans_un_module(): void
    {
        foreach (Permission::CATALOG as $module => $definition) {
            $libelles = array_values($definition['permissions']);
            $this->assertSame(count($libelles), count(array_unique($libelles)), "Libellé en double dans « $module ».");
        }
    }

    public function test_les_anciens_noms_designent_la_meme_permission(): void
    {
        $this->assertSame('eleves_dossier', Permission::canonicalName('dossiers_eleves_apercu'));
        $this->assertSame('permissions_apercu', Permission::canonicalName('permission_voir'));
        $this->assertSame('permissions_assigner', Permission::canonicalName('permission_assigner'));
    }

    public function test_les_permissions_sans_effet_ne_sont_pas_proposees(): void
    {
        $this->assertSame([], array_values(array_intersect(Permission::SANS_EFFET, Permission::catalogNames())));
    }

    public function test_les_validations_d_argent_ont_chacune_leur_permission(): void
    {
        $this->assertSame('finances_caisse', Permission::catalogEntry('decaissements_validation')['module']);
        $this->assertSame('finances_banques', Permission::catalogEntry('retraits_validation')['module']);
        $this->assertSame('tenue_scolaire', Permission::catalogEntry('tenues_versements_confirmer')['module']);
    }
}
