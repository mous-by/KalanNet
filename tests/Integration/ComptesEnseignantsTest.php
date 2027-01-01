<?php

namespace Tests\Integration;

use App\Http\Middleware\EnsureActiveSubscription;
use App\Models\Ecole;
use App\Models\User;
use App\Services\Enseignants\ComptesEnseignants;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Comptes des enseignants : demande par le lien de l'école, validation, création en groupe, et sécurité du lien
 * (fermé par défaut, anti-robots, aucune fuite sur les comptes existants, doublons bloqués).
 */
class ComptesEnseignantsTest extends IntegrationTestCase
{
    private int $ecole;

    private User $admin;

    private string $code;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([EnsureActiveSubscription::class]);
        $this->ecole = (int) User::withoutGlobalScopes()->where('droit', 'Admin')->where('statut', 1)->whereNotNull('idEcole')->value('idEcole');
        if (!$this->ecole) {
            $this->markTestSkipped('Aucun Admin dans la base locale.');
        }
        $this->admin = $this->adminComplet($this->ecole);
        $this->admin->forceFill(['pwd' => Hash::make('AdminTest2027')])->save();
        $service = app(ComptesEnseignants::class);
        $ecole = Ecole::withoutGlobalScopes()->find($this->ecole);
        $this->code = $service->code($ecole);
        $service->ouvrir($ecole, 7);
    }

    private function numero(): string
    {
        do {
            $n = '7'.random_int(1000000, 9999999);
        } while (User::withoutGlobalScopes()->where('telephone', $n)->exists()
            || DB::table('enseignants')->where('telephone_enseignant', $n)->exists());

        return $n;
    }

    /** Jeton du formulaire comme s'il avait été ouvert il y a $secondes. */
    private function jeton(int $secondes = 30): string
    {
        return Crypt::encryptString($this->code.'|'.(now()->timestamp - $secondes));
    }

    private function envoyer(array $donnees, ?int $secondes = 30)
    {
        return $this->post('/inscription-enseignant/'.$this->code, $donnees + [
            'jeton' => $this->jeton($secondes), 'nom' => 'ZTEST Enseignant Demande', 'pwd' => 'Secret2027', 'pwd_confirmation' => 'Secret2027',
        ]);
    }

    private function fiche(string $telephone, string $nom = 'ZTEST Enseignant Demande'): int
    {
        return (int) DB::table('enseignants')->insertGetId(['nom_prenom_enseignant' => $nom, 'telephone_enseignant' => $telephone,
            'matricule' => 'ZT-CPT-'.$telephone, 'id_ecole' => $this->ecole, 'is_deleted' => 0]);
    }

    private function demande(string $telephone)
    {
        return DB::table('demandes_comptes_enseignants')->where('id_ecole', $this->ecole)->where('telephone', $telephone)->orderByDesc('id')->first();
    }

    public function test_lien_ferme_ou_inconnu(): void
    {
        $this->get('/inscription-enseignant/'.$this->code)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/inscription-enseignant/zzzzzzzzzz')->assertNotFound();

        app(ComptesEnseignants::class)->fermer(Ecole::withoutGlobalScopes()->find($this->ecole));
        $this->get('/inscription-enseignant/'.$this->code)->assertNotFound();
        $this->envoyer(['telephone' => $this->numero()])->assertNotFound();

        // Un nouveau lien remplace l'ancien.
        $ecole = Ecole::withoutGlobalScopes()->find($this->ecole);
        app(ComptesEnseignants::class)->ouvrir($ecole, 1);
        $ancien = $this->code;
        $this->actingAs($this->admin)->withSession(['idEcole' => $this->ecole])
            ->post('/enseignants/comptes/lien', ['action' => 'changer'])->assertRedirect();
        $this->assertNotSame($ancien, app(ComptesEnseignants::class)->code($ecole));
        auth()->logout();
        $this->get('/inscription-enseignant/'.$ancien)->assertNotFound();
    }

    public function test_affiche_a_imprimer(): void
    {
        $this->actingAs($this->admin)->withSession(['idEcole' => $this->ecole]);
        $this->get('/enseignants/comptes')->assertOk()->assertSee(route('comptes-enseignants.affiche'), false);
        $r = $this->get('/enseignants/comptes/affiche')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $r->getContent());
        $this->assertStringContainsString('no-store', (string) $r->headers->get('Cache-Control'));

        // Lien fermé : pas d'affiche.
        app(ComptesEnseignants::class)->fermer(Ecole::withoutGlobalScopes()->find($this->ecole));
        $this->get('/enseignants/comptes/affiche')->assertRedirect(route('comptes-enseignants.index'));
    }

    public function test_robots_et_envois_en_rafale(): void
    {
        $tel = $this->numero();
        $this->envoyer(['telephone' => $tel, 'site_web' => 'http://spam'])->assertSessionHasErrors('nom');
        $this->envoyer(['telephone' => $tel], 1)->assertSessionHasErrors('nom');
        $this->post('/inscription-enseignant/'.$this->code, ['jeton' => 'faux', 'nom' => 'ZTEST X', 'telephone' => $tel, 'pwd' => 'Secret2027', 'pwd_confirmation' => 'Secret2027'])
            ->assertSessionHasErrors('nom');
        $this->assertNull($this->demande($tel));
    }

    public function test_demande_validation_et_connexion(): void
    {
        $tel = $this->numero();
        $idFiche = $this->fiche($tel);
        $this->envoyer(['telephone' => $tel, 'email' => ''])->assertRedirect('/inscription-enseignant/'.$this->code.'/envoyee');
        $d = $this->demande($tel);
        $this->assertSame('en_attente', $d->statut);
        $this->assertSame($idFiche, (int) $d->id_enseignant);
        $this->assertMatchesRegularExpression('/^[A-Z2-9]{6}$/', $d->reference);
        $this->get('/inscription-enseignant/'.$this->code.'/envoyee')->assertOk()->assertSee($d->reference);

        // Connexion avant validation : message clair, pas de compte.
        $this->post('/login', ['identifier' => $tel, 'pwd' => 'Secret2027'])
            ->assertSessionHasErrors(['identifier' => 'Votre demande de compte est en attente de validation par votre établissement.']);
        $this->post('/login', ['identifier' => $tel, 'pwd' => 'Autre2027x'])->assertSessionHasErrors('identifier');
        $this->assertGuest();

        $this->actingAs($this->admin)->withSession(['idEcole' => $this->ecole]);
        $this->get('/enseignants/comptes')->assertOk()->assertSee($d->reference)->assertSee('ZTEST Enseignant Demande');
        $this->post('/enseignants/comptes/traiter', ['action' => 'valider', 'ids' => [$d->id]])->assertSessionHas('success');

        $user = User::withoutGlobalScopes()->where('id_enseignant', $idFiche)->first();
        $this->assertNotNull($user);
        $this->assertSame('enseignant', $user->droit);
        $this->assertSame($this->ecole, (int) $user->idEcole);
        $this->assertFalse((bool) $user->doit_changer_mdp);
        $this->assertTrue(Hash::check('Secret2027', $user->pwd));
        $this->assertSame('validee', $this->demande($tel)->statut);

        // Nouvelle demande avec ce numéro : même réponse, rien d'enregistré (la page ne dit pas qu'un compte existe).
        auth()->logout();
        $avant = DB::table('demandes_comptes_enseignants')->count();
        $this->envoyer(['telephone' => $tel])->assertRedirect('/inscription-enseignant/'.$this->code.'/envoyee');
        $this->assertSame($avant, DB::table('demandes_comptes_enseignants')->count());
    }

    public function test_doublon_et_numero_inconnu(): void
    {
        $tel = $this->numero();
        $this->fiche($tel);
        $this->envoyer(['telephone' => $tel]);
        $this->envoyer(['telephone' => $tel, 'nom' => 'ZTEST Intrus']);
        [$vraie, $intruse] = DB::table('demandes_comptes_enseignants')->where('telephone', $tel)->orderBy('id')->pluck('id')->all();

        $this->actingAs($this->admin)->withSession(['idEcole' => $this->ecole]);
        $this->get('/enseignants/comptes')->assertSee('doublon');
        $this->post('/enseignants/comptes/traiter', ['action' => 'valider', 'ids' => [$vraie]])->assertSessionHas('error');
        $this->assertFalse(User::withoutGlobalScopes()->where('telephone', $tel)->exists());

        $this->post('/enseignants/comptes/traiter', ['action' => 'refuser', 'ids' => [$intruse], 'motif' => 'pas un enseignant']);
        $this->post('/enseignants/comptes/traiter', ['action' => 'valider', 'ids' => [$vraie]])->assertSessionMissing('error');
        $this->assertTrue(User::withoutGlobalScopes()->where('telephone', $tel)->exists());

        // Numéro sur aucune fiche : ignorée, sauf si l'école choisit de créer la fiche.
        auth()->logout();
        $inconnu = $this->numero();
        $this->envoyer(['telephone' => $inconnu, 'nom' => 'ZTEST Nouveau Venu']);
        $d = $this->demande($inconnu);
        $this->assertNull($d->id_enseignant);
        $this->actingAs($this->admin)->withSession(['idEcole' => $this->ecole]);
        $this->post('/enseignants/comptes/traiter', ['action' => 'valider', 'ids' => [$d->id]])->assertSessionHas('error');
        $this->post('/enseignants/comptes/traiter', ['action' => 'valider', 'ids' => [$d->id], 'fiche' => [$d->id => 'nouvelle']])->assertSessionMissing('error');
        $user = User::withoutGlobalScopes()->where('telephone', $inconnu)->first();
        $this->assertSame('ZTEST Nouveau Venu', DB::table('enseignants')->where('id_enseignant', $user->id_enseignant)->value('nom_prenom_enseignant'));
    }

    public function test_acces_reserve(): void
    {
        $g = User::withoutGlobalScopes()->create([
            'nomPrenom' => 'Gestionnaire Comptes Test', 'email' => 'gestionnaire.comptes'.rand(1000, 9999).'@charge.kalannet.test', 'pwd' => bcrypt('x'),
            'droit' => 'Gestionnaire', 'idEcole' => $this->ecole, 'statut' => 1, 'doit_changer_mdp' => 0,
        ]);
        $this->actingAs($g)->withSession(['idEcole' => $this->ecole]);
        $this->get('/enseignants/comptes')->assertForbidden();
        $this->post('/enseignants/comptes/lien', ['action' => 'ouvrir'])->assertForbidden();
        $this->get('/enseignants/comptes/affiche')->assertForbidden();

        DB::table('user_permission')->insert(['user_id' => $g->idUtilisateur,
            'permission_id' => DB::table('permissions')->where('name', ComptesEnseignants::PERMISSION)->value('id')]);
        $this->actingAs($g->fresh())->get('/enseignants/comptes')->assertOk();

        $enseignant = User::withoutGlobalScopes()->where('droit', 'enseignant')->where('idEcole', $this->ecole)->first();
        if ($enseignant) {
            $this->actingAs($enseignant)->get('/enseignants/comptes')->assertForbidden();
        }
    }

    public function test_creation_en_groupe(): void
    {
        $avec = $this->fiche($this->numero(), 'ZTEST Groupe Un');
        $sans = (int) DB::table('enseignants')->insertGetId(['nom_prenom_enseignant' => 'ZTEST Groupe Sans Tel', 'telephone_enseignant' => '',
            'matricule' => 'ZT-CPT-SANS', 'id_ecole' => $this->ecole, 'is_deleted' => 0]);
        $this->actingAs($this->admin)->withSession(['idEcole' => $this->ecole]);

        $this->post('/enseignants/comptes/groupe', ['enseignants' => [$avec, $sans], 'pwd_confirmation_admin' => 'mauvais'])
            ->assertSessionHasErrors('pwd_confirmation_admin');
        $this->assertFalse(User::withoutGlobalScopes()->where('id_enseignant', $avec)->exists());

        $r = $this->post('/enseignants/comptes/groupe', ['enseignants' => [$avec, $sans], 'pwd_confirmation_admin' => 'AdminTest2027']);
        $r->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('no-store', $r->headers->get('Cache-Control'));

        $user = User::withoutGlobalScopes()->where('id_enseignant', $avec)->first();
        $this->assertNotNull($user);
        $this->assertSame('enseignant', $user->droit);
        $this->assertTrue((bool) $user->doit_changer_mdp, 'mot de passe à changer');
        $this->assertTrue(now()->addDays(6)->lt($user->mdp_temporaire_expire_at), 'valable 7 jours : '.$user->mdp_temporaire_expire_at);
        $this->assertFalse(User::withoutGlobalScopes()->where('id_enseignant', $sans)->exists());
    }
}
