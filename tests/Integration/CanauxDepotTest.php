<?php

namespace Tests\Integration;

use App\Services\Abonnements\AbonnementPaymentService;
use App\Support\CanauxDepot;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Canaux de dépôt de la plateforme (fenêtre « Modifier les canaux » de la page Abonnements, SupAdmin) :
 * numéro ou code marchand, code QR facultatif, actif ou non ; l'école ne voit que les canaux actifs.
 */
class CanauxDepotTest extends IntegrationTestCase
{
    /** Images écrites dans public/ pendant le test : la transaction ne les annule pas. */
    private array $fichiers = [];

    protected function tearDown(): void
    {
        foreach (CanauxDepot::tous() as $canal) {
            if ($canal['qr']) {
                $this->fichiers[] = public_path($canal['qr']);
            }
        }
        foreach (array_unique($this->fichiers) as $fichier) {
            if (is_file($fichier)) {
                @unlink($fichier);
            }
        }
        parent::tearDown();
    }

    private function png(string $nom): UploadedFile
    {
        // PNG 1×1 valide (sans dépendre de GD).
        $chemin = tempnam(sys_get_temp_dir(), 'qr').'.png';
        file_put_contents($chemin, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));

        return new UploadedFile($chemin, $nom, 'image/png', null, true);
    }

    /** Formulaire complet : les trois canaux actifs en numéro, sauf ce que $canaux remplace. */
    private function envoyer(array $canaux = [], array $autres = [], string $droit = 'SupAdmin')
    {
        $donnees = ['canaux' => array_replace_recursive([
            'orange_money' => ['type' => 'numero', 'valeur' => '74745669', 'actif' => '1'],
            'wave' => ['type' => 'numero', 'valeur' => '74745669', 'actif' => '1'],
            'mobicash' => ['type' => 'numero', 'valeur' => '67205736', 'actif' => '1'],
        ], $canaux)] + $autres;

        return $this->actingAs($this->compte($droit))->from('/abonnements')
            ->post(route('abonnements.numeros_depot.update'), $donnees);
    }

    private function service(): AbonnementPaymentService
    {
        return app(AbonnementPaymentService::class);
    }

    public function test_par_defaut_les_trois_canaux_sont_actifs(): void
    {
        DB::table('canaux_depot')->delete();

        $this->assertSame(['orange_money', 'wave', 'mobicash'], array_keys(CanauxDepot::actifs()));
        $this->assertSame([
            'Orange Money' => 'Orange Money - 74745669',
            'Wave' => 'Wave - 74745669',
            'MobiCash' => 'MobiCash - 67205736',
        ], $this->service()->manualModesFor(null));
    }

    public function test_code_marchand_et_canal_inactif(): void
    {
        $this->envoyer([
            'orange_money' => ['type' => 'marchand', 'valeur' => ' 445566 '],
            'wave' => ['actif' => '0'],
            'mobicash' => ['valeur' => '70 11 22 33'],
        ])->assertRedirect('/abonnements')->assertSessionHasNoErrors();

        $canaux = $this->service()->canauxDepot(null);
        $this->assertSame(['orange_money', 'mobicash'], array_keys($canaux), 'Wave est inactif : l’école ne le voit pas.');
        $this->assertSame(['marchand', '445566'], [$canaux['orange_money']['type'], $canaux['orange_money']['valeur']]);
        $this->assertSame('70112233', $canaux['mobicash']['valeur']);
        $this->assertSame([
            'Orange Money' => 'Orange Money - code marchand 445566',
            'MobiCash' => 'MobiCash - 70112233',
        ], $this->service()->manualModesFor(null));
        // Wave reste réglé, seulement masqué.
        $this->assertFalse(CanauxDepot::tous()['wave']['actif']);
    }

    public function test_qr_enregistre_remplace_puis_retire(): void
    {
        $this->envoyer([], ['qr' => ['wave' => $this->png('a.png')]])->assertSessionHasNoErrors();
        $premier = CanauxDepot::tous()['wave']['qr'];
        $this->fichiers[] = public_path($premier);
        $this->assertStringStartsWith(CanauxDepot::DOSSIER.'/', $premier);
        $this->assertFileExists(public_path($premier));
        $this->assertSame($premier, $this->service()->canauxDepot(null)['wave']['qr']);

        $this->envoyer([], ['qr' => ['wave' => $this->png('b.png')]]);
        $second = CanauxDepot::tous()['wave']['qr'];
        $this->fichiers[] = public_path($second);
        $this->assertNotSame($premier, $second);
        $this->assertFileDoesNotExist(public_path($premier));

        $this->envoyer([], ['retirer_qr' => ['wave']])->assertSessionHasNoErrors();
        $this->assertNull(CanauxDepot::tous()['wave']['qr']);
        $this->assertFileDoesNotExist(public_path($second));
    }

    public function test_saisie_refusee(): void
    {
        $this->envoyer([
            'orange_money' => ['type' => 'marchand', 'valeur' => ''],
            'mobicash' => ['valeur' => 'abc'],
        ], ['retirer_qr' => ['inconnu']])
            ->assertSessionHasErrors(['canaux.orange_money.valeur', 'canaux.mobicash.valeur', 'retirer_qr.0']);

        $this->envoyer(['orange_money' => ['actif' => '0'], 'wave' => ['actif' => '0'], 'mobicash' => ['actif' => '0']])
            ->assertSessionHasErrors(['canaux']);
        $this->assertCount(3, CanauxDepot::actifs());
    }

    public function test_seul_un_canal_actif_peut_etre_choisi_au_paiement(): void
    {
        $this->envoyer(['wave' => ['actif' => '0']]);
        $ecole = (int) DB::table('utilisateurs')->where('droit', 'Admin')->where('statut', 1)->whereNotNull('idEcole')->value('idEcole');
        $offre = DB::table('abonnement_offres')->where('actif', 1)->where('duree_jours', '>', 0)->value('id');
        if (!$ecole || !$offre) {
            $this->markTestSkipped('Il faut une école avec un Admin et une formule active.');
        }
        DB::table('ecole')->where('idEcole', $ecole)->update(['id_revendeur' => null]);

        $this->actingAs($this->compte('Admin', $ecole))->withSession(['idEcole' => $ecole])->from('/abonnements')
            ->post(route('abonnements.paiements.manual'), ['offre_id' => $offre, 'mode_paiement' => 'Wave', 'receipt' => $this->png('preuve.png')])
            ->assertSessionHasErrors(['mode_paiement']);
    }

    public function test_admin_ecole_ne_peut_pas_modifier(): void
    {
        // Refusé (403), ou renvoyé ailleurs par les filtres d'accès avant même l'action (abonnement, mot de passe…).
        $reponse = $this->envoyer(['wave' => ['actif' => '0']], [], 'Admin');
        $this->assertContains($reponse->status(), [302, 403]);
        $reponse->assertSessionMissing('success');
        $this->assertTrue(CanauxDepot::tous()['wave']['actif']);
    }

    public function test_page_supadmin_et_etapes_de_l_ecole(): void
    {
        $this->envoyer(['orange_money' => ['type' => 'marchand', 'valeur' => '445566'], 'wave' => ['actif' => '0']]);

        $this->actingAs($this->compte('SupAdmin'))->get('/abonnements')->assertOk()
            ->assertSee('id="numerosDepotModal"', false)
            ->assertSee('Modifier les canaux', false)
            ->assertSee('Inactif', false);

        $ecole = (int) DB::table('utilisateurs')->where('droit', 'Admin')->where('statut', 1)->whereNotNull('idEcole')->value('idEcole');
        DB::table('ecole')->where('idEcole', $ecole)->update(['id_revendeur' => null]);
        DB::table('abonnements')->where('ecole_id', $ecole)->delete();
        DB::table('abonnements')->insert(['ecole_id' => $ecole, 'offre_id' => DB::table('abonnement_offres')->where('actif', 1)->value('id'),
            'statut' => 'actif', 'debut_at' => now()->subYear(), 'fin_at' => now()->addMonth(), 'created_at' => now(), 'updated_at' => now()]);

        $page = $this->actingAs($this->compte('Admin', $ecole))->withSession(['idEcole' => $ecole])->get('/abonnements')->assertOk()
            ->assertSee('Orange Money · code marchand', false)
            ->assertSee('Paiement marchand', false)
            ->assertSee('Orange Money - code marchand 445566', false)
            ->getContent();
        $this->assertStringNotContainsString('Wave - 74745669', $page, 'Wave est inactif : absent du formulaire.');
    }
}
