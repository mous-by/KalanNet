<?php

namespace Tests\Integration;

use Illuminate\Support\Facades\Http;

/** Commande kalannet:assistant : elle dit pourquoi KalanBot ne répond pas, sans jamais afficher la clé. */
class DiagnosticAssistantTest extends IntegrationTestCase
{
    public function test_quota_epuise_explique_et_cle_jamais_affichee(): void
    {
        config(['services.assistant.provider' => 'gemini', 'services.assistant.gemini.key' => 'CLE-SECRETE-TEST', 'services.assistant.gemini.model' => 'gemini-2.5-flash']);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['error' => ['code' => 429, 'message' => 'You exceeded your current quota.']], 429)]);

        $this->artisan('kalannet:assistant')
            ->expectsOutputToContain('présente (16 caractères)')
            ->expectsOutputToContain('You exceeded your current quota.')
            ->expectsOutputToContain('Quota épuisé')
            ->doesntExpectOutputToContain('CLE-SECRETE-TEST')
            ->assertFailed();
    }

    public function test_reponse_recue(): void
    {
        config(['services.assistant.provider' => 'gemini', 'services.assistant.gemini.key' => 'x']);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => 'Bonjour.']]]]]])]);

        $this->artisan('kalannet:assistant')->expectsOutputToContain('Réponse reçue')->assertSuccessful();
    }

    public function test_sans_cle(): void
    {
        config(['services.assistant.provider' => 'gemini', 'services.assistant.gemini.key' => null]);
        $this->artisan('kalannet:assistant')->expectsOutputToContain('ABSENTE')->assertFailed();
    }
}
