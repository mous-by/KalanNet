<?php

namespace Tests\Integration;

use App\Http\Controllers\BilletEntreeController;
use App\Http\Middleware\EnsureActiveSubscription;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Secondaire général : certificat de fréquentation et billet d'entrée des élèves en retard. */
class FrequentationBilletTest extends IntegrationTestCase
{
    private int $ecole;

    private User $admin;

    private int $eleve;

    private int $eleveFondamental;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([EnsureActiveSubscription::class]);
        $this->ecole = (int) User::withoutGlobalScopes()->where('droit', 'Admin')->where('statut', 1)->whereNotNull('idEcole')->value('idEcole');
        if (!$this->ecole) {
            $this->markTestSkipped('Aucun Admin dans la base locale.');
        }
        $this->admin = $this->adminComplet($this->ecole);
        $annee = (int) \App\Support\AnneeAffichee::id($this->ecole);
        $ids = [];
        foreach (['ZT 11e SES' => 'secondairegenerale', 'ZT 5e A' => 'fondamentale1'] as $nom => $ordre) {
            $classe = (int) DB::table('classe')->insertGetId(['nom_classe' => $nom, 'ordreEnseignement' => $ordre, 'idEcole' => $this->ecole]);
            $ids[] = (int) DB::table('eleve')->insertGetId(['prenom_eleve' => 'Fanta', 'nom_eleve' => 'ZTFREQ', 'genre_eleve' => 'Féminin', 'date_naissance' => '2009-05-12',
                'lieu_naiss' => 'Ségou', 'id_classe' => $classe, 'id_annee' => $annee, 'id_ecole' => $this->ecole, 'date_inscription' => '2026-10-01', 'image' => '',
                'cas_social' => 'Normal', 'etat_dossier' => 0, 'matricule' => 'ZTF'.$ordre]);
        }
        [$this->eleve, $this->eleveFondamental] = $ids;
        $this->actingAs($this->admin)->withSession(['idEcole' => $this->ecole]);
    }

    public function test_signataire_du_certificat_par_defaut_puis_retenu_par_ordre(): void
    {
        DB::table('ecole')->where('idEcole', $this->ecole)->update(['certificat_signataires' => null]);
        $classe = fn (int $eleve) => \App\Models\Classe::find(DB::table('eleve')->where('id_eleve', $eleve)->value('id_classe'));
        $ecole = fn () => \App\Models\Ecole::withoutGlobalScopes()->find($this->ecole);
        $signataire = fn (int $eleve) => \App\Http\Controllers\EleveController::signataireCertificat($ecole(), $classe($eleve));
        // Par défaut : le titre du cycle, sans nom.
        $lycee = \App\Support\PresentationBulletin::signataire($ecole(), 'secondairegenerale');
        $fondamental = \App\Support\PresentationBulletin::signataire($ecole(), 'fondamentale1');
        $this->assertSame([$lycee, null], $signataire($this->eleve));
        $this->assertSame([$fondamental, null], $signataire($this->eleveFondamental));
        // Choisi à l'impression : retenu pour l'ordre de l'élève seulement.
        $this->get(route('eleves.certificat-frequentation', ['id' => $this->eleve, 'signataire_titre' => 'Le Censeur', 'signataire_nom' => 'Awa Diarra']))->assertOk();
        $this->assertSame(['Le Censeur', 'Awa Diarra'], $signataire($this->eleve));
        $this->assertSame([$fondamental, null], $signataire($this->eleveFondamental));
        $this->get(route('eleves.show', $this->eleve))->assertOk()->assertSee('modalCertificatFrequentation')->assertSee('data-titre="Le Censeur"', false);
        // Vidé : retour au titre du cycle.
        $this->get(route('eleves.certificat-frequentation', ['id' => $this->eleve, 'signataire_titre' => '', 'signataire_nom' => '']))->assertOk();
        $this->assertSame([$lycee, null], $signataire($this->eleve));
        $this->assertNull($ecole()->certificat_signataires);
    }

    public function test_certificat_de_frequentation(): void
    {
        $this->get(route('eleves.show', $this->eleve))->assertOk()->assertSee('Certificat de fréquentation');
        $pdf = $this->get(route('eleves.certificat-frequentation', $this->eleve))->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        // Tous les ordres d'enseignement : le fondamental aussi.
        $this->get(route('eleves.show', $this->eleveFondamental))->assertOk()->assertSee(route('eleves.certificat-frequentation', $this->eleveFondamental), false);
        $this->assertStringStartsWith('%PDF', $this->get(route('eleves.certificat-frequentation', $this->eleveFondamental))->assertOk()->getContent());
    }

    public function test_billet_d_entree_enregistre_le_retard(): void
    {
        $this->get(route('billets-entree.index'))->assertOk()->assertSee('Fanta ZTFREQ — ZT 11e SES')->assertDontSee('ZT 5e A');
        $this->post(route('billets-entree.store'), ['id_eleve' => $this->eleve, 'heure' => '08:17', 'motif' => 'Transport'])
            ->assertRedirect(route('billets-entree.index'))->assertSessionHas('billet_a_imprimer');
        $billet = DB::table('controle_eleve')->where('id_eleve', $this->eleve)->orderByDesc('id_controle_eleve')->first();
        $this->assertSame("Billet d'entrée — retard : Transport", $billet->libelle);
        $this->assertSame('08:17:00', (string) $billet->heure_debut);
        $this->assertSame(BilletEntreeController::trimestreDuMois((int) now()->format('n')), (int) $billet->id_trimestre);
        $this->assertSame('retard', strtolower(trim((string) DB::table('controle')->where('id_controle', $billet->id_controle)->value('type_controle'))));

        $this->get(route('billets-entree.index'))->assertSee('Billets d\'aujourd\'hui (1)', false);
        foreach (['', 'thermique'] as $format) {
            $pdf = $this->get(route('billets-entree.billet', [$billet->id_controle_eleve, 'format' => $format]))->assertOk();
            $this->assertStringStartsWith('%PDF', $pdf->getContent());
        }
        // Un élève du fondamental n'a pas de billet ici ; un billet d'une autre école n'est pas servi.
        $this->post(route('billets-entree.store'), ['id_eleve' => $this->eleveFondamental, 'heure' => '08:00'])->assertNotFound();
        $this->get(route('billets-entree.billet', 999999999))->assertNotFound();

        // Billet fait par erreur : supprimé, le retard disparaît des contrôles ; un contrôle qui n'est pas un billet n'est pas touché.
        $this->delete(route('billets-entree.destroy', $billet->id_controle_eleve))->assertRedirect(route('billets-entree.index'))->assertSessionHas('success');
        $this->assertFalse(DB::table('controle_eleve')->where('id_controle_eleve', $billet->id_controle_eleve)->exists());
        $autre = (int) DB::table('controle_eleve')->insertGetId(['id_eleve' => $this->eleve, 'id_classe' => $billet->id_classe, 'id_matiere' => 0,
            'id_annee_scolaire' => $billet->id_annee_scolaire, 'id_trimestre' => $billet->id_trimestre, 'id_ecole' => $this->ecole,
            'date' => now()->toDateString(), 'libelle' => 'Absence', 'heure_debut' => '08:00', 'heure_fin' => '09:00', 'id_controle' => $billet->id_controle]);
        $this->delete(route('billets-entree.destroy', $autre))->assertNotFound();
    }

    public function test_reserve(): void
    {
        $this->assertSame([1, 2, 3, 3], [BilletEntreeController::trimestreDuMois(11), BilletEntreeController::trimestreDuMois(2),
            BilletEntreeController::trimestreDuMois(5), BilletEntreeController::trimestreDuMois(7)]);
        $g = User::withoutGlobalScopes()->create(['nomPrenom' => 'Sans droit ZT', 'email' => 'sansdroit.zt'.rand(1000, 9999).'@charge.kalannet.test',
            'pwd' => bcrypt('x'), 'droit' => 'Gestionnaire', 'idEcole' => $this->ecole, 'statut' => 1, 'doit_changer_mdp' => 0]);
        $this->actingAs($g)->get(route('billets-entree.index'))->assertForbidden();
        $this->delete(route('billets-entree.destroy', 1))->assertForbidden();
        $this->get(route('eleves.certificat-frequentation', $this->eleve))->assertForbidden();
        $this->get(route('dashboard'))->assertDontSee(route('billets-entree.index'));
    }

    /** Application mobile : mêmes règles que le web (élèves du secondaire général, billet A6 ou ticket, suppression). */
    public function test_billet_d_entree_depuis_le_mobile(): void
    {
        $this->withoutMiddleware([\App\Http\Middleware\Api\EnsureActiveSubscriptionApi::class]);
        $this->app['auth']->forgetGuards();
        $this->withToken($this->admin->createToken('test')->plainTextToken);

        $profil = $this->getJson('/api/v1/auth/me')->json();
        $this->assertTrue($profil['user']['ecole']['billet_entree'], 'école avec du secondaire général : le menu apparaît');

        $donnees = $this->getJson('/api/v1/billets-entree')->assertOk()->json();
        $ids = array_column($donnees['eleves'], 'id_eleve');
        $this->assertContains($this->eleve, $ids);
        $this->assertNotContains($this->eleveFondamental, $ids, 'seulement le secondaire général');

        $id = $this->postJson('/api/v1/billets-entree', ['id_eleve' => $this->eleve, 'heure' => '08:21', 'motif' => 'Pluie'])->assertOk()->json('id');
        $billet = collect($this->getJson('/api/v1/billets-entree')->json('billets'))->firstWhere('id', $id);
        $this->assertSame(['08:21', 'Pluie'], [$billet['heure'], $billet['motif']]);
        foreach (['', '?format=thermique'] as $format) {
            $this->assertStringStartsWith('%PDF', $this->get("/api/v1/billets-entree/{$id}{$format}")->assertOk()->getContent());
        }
        $this->postJson('/api/v1/billets-entree', ['id_eleve' => $this->eleveFondamental, 'heure' => '08:00'])->assertNotFound();

        $this->deleteJson("/api/v1/billets-entree/{$id}")->assertOk();
        $this->assertFalse(DB::table('controle_eleve')->where('id_controle_eleve', $id)->exists());
    }
}
