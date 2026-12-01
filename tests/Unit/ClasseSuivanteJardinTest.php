<?php

namespace Tests\Unit;

use App\Support\ClasseSuivante;
use App\Support\Ordres;
use PHPUnit\Framework\TestCase;

/** Jardin à trois sections : Petite -> Moyenne -> Grande section -> 1ère année. */
class ClasseSuivanteJardinTest extends TestCase
{
    public function test_sections_dans_l_ordre(): void
    {
        $this->assertSame('Moyenne section', ClasseSuivante::nom('Petite section'));
        $this->assertSame('Grande section A', ClasseSuivante::nom('Moyenne section A'));
        $this->assertSame('1ère année B', ClasseSuivante::nom('Grande section B'));
        $this->assertSame(Ordres::JARDIN, ClasseSuivante::ordre(Ordres::JARDIN, 'Moyenne section'));
        $this->assertSame('fondamentale1', ClasseSuivante::ordre(Ordres::JARDIN, 'Grande section'));
    }

    public function test_section_proposee_a_la_creation(): void
    {
        $this->assertSame('Petite section', ClasseSuivante::nomJardinPropose([]));
        $this->assertSame('Moyenne section', ClasseSuivante::nomJardinPropose(['Petite section']));
        $this->assertSame('Grande section', ClasseSuivante::nomJardinPropose(['Petite section', 'Moyenne section']));
        $this->assertSame('Petite section B', ClasseSuivante::nomJardinPropose(['Petite section', 'Moyenne section', 'Grande section']));
    }
}
