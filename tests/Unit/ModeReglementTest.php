<?php

namespace Tests\Unit;

use App\Support\ModeReglement;
use PHPUnit\Framework\TestCase;

class ModeReglementTest extends TestCase
{
    public function test_les_ecritures_courantes_sont_reconnues(): void
    {
        $this->assertSame('especes', ModeReglement::normaliser('Espèces'));
        $this->assertSame('especes', ModeReglement::normaliser('especes'));
        $this->assertSame('mobile_money', ModeReglement::normaliser('Orange Money'));
        $this->assertSame('mobile_money', ModeReglement::normaliser('mobile_money'));
        $this->assertSame('mobile_money', ModeReglement::normaliser('Moov'));
        $this->assertSame('cheque', ModeReglement::normaliser('Chèque'));
        $this->assertSame('virement', ModeReglement::normaliser('Virement bancaire'));
        $this->assertNull(ModeReglement::normaliser('bitcoin'));
        $this->assertNull(ModeReglement::normaliser(''));
    }
}
