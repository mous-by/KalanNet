<?php

namespace Tests\Integration;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/** Téléchargement de la base en SQL : SupAdmin seulement, mot de passe redemandé, journal, fichier complet et valide. */
class SauvegardeBaseTest extends IntegrationTestCase
{
    private const MDP = 'Essai-sauvegarde-2026';

    private function supAdmin()
    {
        $sup = $this->compte('SupAdmin');
        DB::table('utilisateurs')->where('idUtilisateur', $sup->idUtilisateur)->update(['pwd' => Hash::make(self::MDP)]);

        return $sup->fresh();
    }

    public function test_reserve_au_supadmin(): void
    {
        $admin = $this->compte('Admin');
        $session = ['idEcole' => $admin->idEcole];

        // Refusé (403) ou renvoyé ailleurs avant même le contrôleur : jamais la page ni le fichier.
        foreach ([['get', '/configuration/sauvegarde'], ['post', '/configuration/sauvegarde/confirmer'], ['get', '/configuration/sauvegarde/telecharger?mode=complet']] as [$methode, $uri]) {
            $reponse = $this->actingAs($admin)->withSession($session)->{$methode}($uri, $methode === 'post' ? ['pwd' => 'x'] : []);
            $this->assertContains($reponse->status(), [302, 403], $uri);
            $this->assertStringNotContainsString('gzip', (string) $reponse->headers->get('Content-Type'));
        }
        $this->assertNull(session('sauvegarde_base_confirmee_at'));
        $this->assertSame(0, DB::table('sauvegardes_base')->where('id_utilisateur', $admin->idUtilisateur)->count());
    }

    public function test_mot_de_passe_redemande_avant_tout_telechargement(): void
    {
        $sup = $this->supAdmin();

        $this->actingAs($sup)->get('/configuration/sauvegarde')->assertOk()->assertSee('Confirmez votre identité')->assertSee(route('configuration.sauvegarde'), false)->assertDontSee('Télécharger le socle');
        $this->actingAs($sup)->get('/configuration/sauvegarde/telecharger?mode=socle')->assertRedirect(route('configuration.sauvegarde'));
        $this->actingAs($sup)->from('/configuration/sauvegarde')->post('/configuration/sauvegarde/confirmer', ['pwd' => 'mauvais'])
            ->assertSessionHasErrors('pwd');
        $this->assertSame(0, DB::table('sauvegardes_base')->where('id_utilisateur', $sup->idUtilisateur)->where('debut_at', '>=', now()->subMinute())->count());

        $this->actingAs($sup)->post('/configuration/sauvegarde/confirmer', ['pwd' => self::MDP])->assertRedirect(route('configuration.sauvegarde'));
        $this->actingAs($sup)->get('/configuration/sauvegarde')->assertOk()->assertSee('Télécharger le socle')->assertSee('Journal des téléchargements');
    }

    public function test_morceau_valide_et_note_au_journal(): void
    {
        $sup = $this->supAdmin();
        $this->actingAs($sup)->post('/configuration/sauvegarde/confirmer', ['pwd' => self::MDP]);

        $reponse = $this->actingAs($sup)->get('/configuration/sauvegarde/telecharger?mode=morceau&table=ecole');
        $reponse->assertOk();
        $this->assertStringContainsString('.sql.gz', (string) $reponse->headers->get('Content-Disposition'));
        $sql = gzdecode($reponse->streamedContent());
        $this->assertNotFalse($sql, 'fichier gzip valide');
        $this->assertStringContainsString('INSERT INTO `ecole`', $sql);
        $this->assertStringEndsWith("-- Fin de la sauvegarde\n", $sql);
        $this->assertStringNotContainsString('DROP TABLE', $sql, 'un morceau ne contient que des données');

        $journal = DB::table('sauvegardes_base')->where('id_utilisateur', $sup->idUtilisateur)->orderByDesc('id')->first();
        $this->assertNotNull($journal->termine_at);
        $this->assertSame(DB::table('ecole')->count(), (int) $journal->lignes);
    }

    public function test_tables_inconnues_ou_exclues_refusees(): void
    {
        $sup = $this->supAdmin();
        $this->actingAs($sup)->post('/configuration/sauvegarde/confirmer', ['pwd' => self::MDP]);

        foreach (['sessions', 'cache', 'inexistante', 'ecole`; drop table x; --'] as $table) {
            $this->actingAs($sup)->get('/configuration/sauvegarde/telecharger?'.http_build_query(['mode' => 'morceau', 'table' => $table]))
                ->assertNotFound();
        }
        $this->actingAs($sup)->get('/configuration/sauvegarde/telecharger?mode=autre')->assertSessionHasErrors('mode');
    }
}
