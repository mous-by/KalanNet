<?php

namespace Tests\Unit;

use App\Support\Rang;
use Tests\TestCase;

/** Rang sur les bulletins : 1er (garçon), 1ère (fille), 2ème, 3ème…, « ex » pour un ex aequo. */
class RangTest extends TestCase
{
    public function test_rang_selon_le_sexe_et_ex_aequo(): void
    {
        app()->setLocale('fr');

        $this->assertSame('1er', Rang::texte(1, 'Masculin'));
        $this->assertSame('1ère', Rang::texte(1, 'Féminin'));
        $this->assertSame('1ère', Rang::texte(1, 'F'));
        $this->assertSame('1er', Rang::texte(1, null));
        $this->assertSame('2ème', Rang::texte(2, 'Féminin'));
        $this->assertSame('11ème', Rang::texte(11, 'Masculin'));
        $this->assertSame('1ère ex', Rang::texte(1, 'Féminin', true));
        $this->assertSame('3ème ex', Rang::texte(3, 'Masculin', true));
        $this->assertSame('-', Rang::texte(null));
        $this->assertSame('-', Rang::texte(0));
    }

    public function test_autre_langue_garde_le_nombre_seul(): void
    {
        app()->setLocale('en');
        $this->assertSame('1', Rang::texte(1, 'Féminin'));
        app()->setLocale('fr');
    }
}
