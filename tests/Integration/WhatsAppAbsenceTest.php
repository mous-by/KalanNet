<?php

namespace Tests\Integration;

use App\Http\Controllers\AppelEpreuveController;
use App\Services\Notifications\WhatsApp;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/**
 * Appel d'épreuve : WhatsApp aux parents (« informer » = Oui) d'un élève absent, par le fournisseur configuré ;
 * rien pour un retard, ni si l'école l'a désactivé, ni sans fournisseur.
 */
class WhatsAppAbsenceTest extends IntegrationTestCase
{
    private int $ecole;
    private int $eleve;

    protected function setUp(): void
    {
        parent::setUp();

        $eleve = DB::table('eleve')->whereNotNull('id_ecole')->first(['id_eleve', 'id_ecole']);
        if (!$eleve) {
            $this->markTestSkipped('Il faut au moins un élève.');
        }
        $this->eleve = (int) $eleve->id_eleve;
        $this->ecole = (int) $eleve->id_ecole;
        DB::table('ecole')->where('idEcole', $this->ecole)->update(['notification_whatsapp' => 1, 'notification_email' => 0]);
        DB::table('ligneparents_eleves')->where('id_eleve', $this->eleve)->delete();
        $parent = DB::table('parents')->insertGetId(['nom_prenom_parent' => 'Parent Test', 'email_parent' => null,
            'telephone_parent' => '70 11 22 33', 'genre' => 'Masculin', 'idEcole' => $this->ecole, 'pwd' => 'x']);
        DB::table('ligneparents_eleves')->insert(['id_eleve' => $this->eleve, 'id_parent' => $parent, 'informer' => 'Oui', 'lien_parent' => 'Père']);
    }

    private function statut(string $type): int
    {
        return (int) DB::table('controle')->insertGetId(['type_controle' => $type, 'alertControle' => 'oui', 'penalite_conduite' => 1, 'id_ecole' => $this->ecole]);
    }

    private function appel(int $statut): void
    {
        $controleur = new class extends AppelEpreuveController {
            public function notifier(int $eleve, int $statut, array $data, int $ecole): void
            {
                $this->notifyParents($eleve, $statut, $data, $ecole);
            }
        };
        $controleur->notifier($this->eleve, $statut, ['libelle' => 'Composition de maths', 'date' => '2026-12-11'], $this->ecole);
        app()->terminate();
    }

    public function test_numero_international(): void
    {
        $this->assertSame('22370112233', WhatsApp::numeroInternational('70 11 22 33', $this->ecole));
        $this->assertSame('22370112233', WhatsApp::numeroInternational('+223 70 11 22 33', $this->ecole));
        $this->assertNull(WhatsApp::numeroInternational('7011', $this->ecole));
    }

    public function test_absence_envoyee_par_ultramsg(): void
    {
        config(['services.whatsapp' => ['driver' => 'ultramsg', 'ultramsg' => ['instance' => 'instance1', 'token' => 'jeton']]]);
        Http::fake(['api.ultramsg.com/*' => Http::response(['sent' => 'true'])]);

        $this->appel($this->statut('Absence injustifiée'));

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://api.ultramsg.com/instance1/messages/chat'
            && $r['to'] === '+22370112233'
            && str_contains($r['body'], 'Absence injustifiée')
            && str_contains($r['body'], 'Composition de maths')
            && str_contains($r['body'], '11/12/2026'));
    }

    public function test_absence_envoyee_par_meta_avec_le_modele(): void
    {
        config(['services.whatsapp' => ['driver' => 'meta', 'meta' => ['token' => 't', 'phone_number_id' => '123', 'template' => 'absence_eleve', 'langue' => 'fr', 'version' => 'v21.0']]]);
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.1']]])]);

        $this->appel($this->statut('Absent'));

        Http::assertSent(fn (Request $r) => $r->url() === 'https://graph.facebook.com/v21.0/123/messages'
            && $r['to'] === '22370112233'
            && $r['template']['name'] === 'absence_eleve'
            && count($r['template']['components'][0]['parameters']) === 5
            && $r['template']['components'][0]['parameters'][1]['text'] === 'Absent');
    }

    public function test_rien_pour_un_retard_ni_si_l_ecole_refuse_ni_sans_fournisseur(): void
    {
        config(['services.whatsapp' => ['driver' => 'ultramsg', 'ultramsg' => ['instance' => 'i', 'token' => 't']]]);
        Http::fake();

        $this->appel($this->statut('Retard'));
        Http::assertNothingSent();

        DB::table('ecole')->where('idEcole', $this->ecole)->update(['notification_whatsapp' => 0]);
        $this->appel($this->statut('Absence'));
        Http::assertNothingSent();

        DB::table('ecole')->where('idEcole', $this->ecole)->update(['notification_whatsapp' => 1]);
        config(['services.whatsapp.driver' => null]);
        $this->appel($this->statut('Absence'));
        Http::assertNothingSent();
    }
}
