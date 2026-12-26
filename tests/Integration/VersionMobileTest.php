<?php

namespace Tests\Integration;

/** L'application mobile lit, sans être connectée, les versions qui déclenchent la mise à jour. */
class VersionMobileTest extends IntegrationTestCase
{
    public function test_versions_lisibles_sans_connexion(): void
    {
        config(['mobile.version_min' => '1.0.3', 'mobile.version_derniere' => '1.0.5']);

        $this->getJson('/api/v1/version-mobile')
            ->assertOk()
            ->assertJsonPath('version_min', '1.0.3')
            ->assertJsonPath('version_derniere', '1.0.5')
            ->assertJsonPath('android.market', 'market://details?id=com.kalannet.mobile')
            ->assertHeader('Cache-Control', 'no-store, private');
    }
}
