<?php

namespace Tests\Integration;

use App\Services\Notifications\WhatsApp;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/** Création du compte d'un enseignant : identifiant et mot de passe temporaire envoyés par WhatsApp, sur demande. */
class CompteEnseignantWhatsAppTest extends IntegrationTestCase
{
    private const TELEPHONE = '70112233';

    /** Admin d'une école (abonnement prolongé dans la transaction) et un enseignant de l'école sans compte. */
    private function preparer(): array
    {
        $enseignant = DB::table('enseignants as e')
            ->join('utilisateurs as a', fn ($j) => $j->on('a.idEcole', '=', 'e.id_ecole')->where('a.droit', 'Admin')->where('a.statut', 1))
            ->whereNotExists(fn ($q) => $q->from('utilisateurs as u')->whereColumn('u.id_enseignant', 'e.id_enseignant'))
            ->select('e.id_enseignant', 'e.id_ecole')
            ->first();
        if (!$enseignant) {
            $this->markTestSkipped('Aucun enseignant sans compte dans une école qui a un Admin.');
        }
        DB::table('abonnements')->where('ecole_id', $enseignant->id_ecole)->update(['fin_at' => now()->addDay()]);
        DB::table('enseignants')->where('id_enseignant', $enseignant->id_enseignant)->update(['telephone_enseignant' => self::TELEPHONE]);
        $admin = $this->adminComplet((int) $enseignant->id_ecole);

        return [$admin, (int) $enseignant->id_enseignant, (int) $enseignant->id_ecole];
    }

    private function activerWhatsApp(): void
    {
        config(['services.whatsapp.driver' => 'ultramsg', 'services.whatsapp.ultramsg.instance' => 'essai', 'services.whatsapp.ultramsg.token' => 'jeton-essai']);
        Http::fake(['api.ultramsg.com/*' => Http::response(['sent' => 'true'])]);
    }

    private function creer($admin, int $idEnseignant, ?string $envoyer)
    {
        return $this->actingAs($admin)->withSession(['idEcole' => $admin->idEcole])
            ->post('/configuration/utilisateurs', array_filter(['type_utilisateur' => 0, 'id_enseignant' => $idEnseignant, 'envoyer_whatsapp' => $envoyer], fn ($v) => $v !== null));
    }

    public function test_identifiant_et_mot_de_passe_envoyes_par_whatsapp(): void
    {
        [$admin, $idEnseignant, $idEcole] = $this->preparer();
        $this->activerWhatsApp();

        $this->actingAs($admin)->withSession(['idEcole' => $admin->idEcole])->get('/configuration/utilisateurs/create')
            ->assertOk()->assertSee('name="envoyer_whatsapp"', false);

        $reponse = $this->creer($admin, $idEnseignant, '1');
        $reponse->assertSessionHas('mot_de_passe_whatsapp.envoye', true);
        $motDePasse = session('mot_de_passe_temporaire');
        $this->assertNotEmpty($motDePasse);

        $numero = WhatsApp::numeroInternational(self::TELEPHONE, $idEcole);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r) => $r['to'] === '+'.$numero
            && str_contains($r['body'], $motDePasse)
            && str_contains($r['body'], 'Identifiant : '.self::TELEPHONE));
        $this->assertDatabaseHas('utilisateurs', ['id_enseignant' => $idEnseignant, 'doit_changer_mdp' => 1]);
    }

    public function test_rien_n_est_envoye_sans_la_case_cochee(): void
    {
        [$admin, $idEnseignant] = $this->preparer();
        $this->activerWhatsApp();

        $this->creer($admin, $idEnseignant, '0')->assertSessionHas('mot_de_passe_temporaire')->assertSessionMissing('mot_de_passe_whatsapp');
        Http::assertNothingSent();
    }

    public function test_whatsapp_non_configure_le_mot_de_passe_reste_affiche(): void
    {
        [$admin, $idEnseignant] = $this->preparer();
        config(['services.whatsapp.driver' => null]);
        Http::fake();

        $this->actingAs($admin)->withSession(['idEcole' => $admin->idEcole])->get('/configuration/utilisateurs/create')
            ->assertOk()->assertDontSee('name="envoyer_whatsapp"', false);
        $this->creer($admin, $idEnseignant, '1')
            ->assertSessionHas('mot_de_passe_temporaire')
            ->assertSessionHas('mot_de_passe_whatsapp.envoye', false);
        Http::assertNothingSent();
    }

    public function test_numero_incomplet_pas_d_envoi(): void
    {
        [$admin, $idEnseignant] = $this->preparer();
        DB::table('enseignants')->where('id_enseignant', $idEnseignant)->update(['telephone_enseignant' => '123']);
        $this->activerWhatsApp();

        $this->creer($admin, $idEnseignant, '1')->assertSessionHas('mot_de_passe_whatsapp.envoye', false);
        Http::assertNothingSent();
    }
}
