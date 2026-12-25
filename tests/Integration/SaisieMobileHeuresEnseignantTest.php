<?php

namespace Tests\Integration;

use App\Models\AffectationModule;
use App\Models\AnneeScolaire;
use App\Models\User;
use App\Support\GrilleEmploiDuTemps;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Saisies de l'application mobile : heures tapées « 08h00 », émargement d'un enseignant sans sa fiche
 * dans le formulaire, messages de l'API en français.
 */
class SaisieMobileHeuresEnseignantTest extends IntegrationTestCase
{
    use PreparationModulaire { setUp as setUpModulaire; }

    private int $annee;

    protected function setUp(): void
    {
        $this->setUpModulaire();
        $this->annee = (int) (AnneeScolaire::enCours($this->ecole)?->id_anneeScolaire ?? DB::table('anneescolaire')->value('id_anneeScolaire'));
    }

    public function test_heures_saisies_librement_ramenees_au_format_hh_mm(): void
    {
        $r = Request::create('/', 'POST', ['heure_debut' => '8h', 'heure_fin' => '10h30']);
        GrilleEmploiDuTemps::normaliserHeuresRequete($r);
        $this->assertSame(['08:00', '10:30'], [$r->input('heure_debut'), $r->input('heure_fin')]);

        $r = Request::create('/', 'POST', ['heure_debut' => '08:00:00', 'heure_fin' => 'midi']);
        GrilleEmploiDuTemps::normaliserHeuresRequete($r);
        $this->assertSame(['08:00', 'midi'], [$r->input('heure_debut'), $r->input('heure_fin')]);
    }

    public function test_api_en_francais_et_heures_08h00_acceptees_jusqu_a_la_validation_suivante(): void
    {
        $token = $this->adminComplet($this->ecole)->createToken('test')->plainTextToken;
        $this->app['auth']->forgetGuards();
        app()->setLocale('en');

        // Heures « 08h00 » / « 10h00 » : plus d'erreur sur les heures ; une heure de fin avant le début, en français.
        $base = [
            'libeller' => 'Trimestre', 'date_evaluation' => now()->toDateString(), 'id_classe' => $this->classe->id_classe,
            'id_matiere' => (int) DB::table('matiere')->value('id_matiere'), 'id_annee_scolaire' => $this->annee,
            'id_note' => (int) DB::table('note')->value('id_note'),
        ];
        $r = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/evaluations', $base + ['heure_debut' => '08h00', 'heure_fin' => '10h00']);
        $this->assertArrayNotHasKey('heure_fin', $r->json('errors') ?? []);

        $r = $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/evaluations', $base + ['heure_debut' => '10h00', 'heure_fin' => '08h00'])->assertStatus(422);
        $this->assertSame("L'heure de fin doit être après l'heure de début.", $r->json('errors.heure_fin.0'));
    }

    public function test_enseignant_emarge_sans_envoyer_sa_fiche(): void
    {
        $idEnseignant = (int) DB::table('enseignants')->insertGetId([
            'nom_prenom_enseignant' => 'ZTEST Mobile', 'telephone_enseignant' => '70000001', 'matricule' => 'ZTESTMOB',
            'id_ecole' => $this->ecole, 'is_deleted' => 0,
        ]);
        AffectationModule::create(['id_classe' => $this->classe->id_classe, 'id_module' => $this->m1->id_module, 'id_enseignant' => $idEnseignant, 'id_ecole' => $this->ecole]);

        $compte = User::withoutGlobalScopes()->where('idEcole', $this->ecole)->where('droit', 'enseignant')->where('statut', 1)->firstOrFail();
        DB::table('utilisateurs')->where('idUtilisateur', $compte->idUtilisateur)->update(['id_enseignant' => $idEnseignant]);
        $permission = DB::table('permissions')->where('name', 'emargement_faire')->value('id');
        DB::table('user_permission')->insertOrIgnore(['user_id' => $compte->idUtilisateur, 'permission_id' => $permission]);

        $token = $compte->fresh()->createToken('test')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', "Bearer {$token}")->postJson('/api/v1/emargements', [
            'id_enseignant' => null, 'id_classe' => $this->classe->id_classe, 'id_matiere' => 'M'.$this->m1->id_module,
            'new_lecon_titre' => 'Séance mobile', 'nombre_heure' => 2, 'id_anneeScolaire' => $this->annee,
            'date_emargement' => now()->toDateString(),
        ])->assertCreated();

        $this->assertSame($idEnseignant, (int) DB::table('emargement')->where('id_classe', $this->classe->id_classe)->value('id_enseignant'));
    }
}
