<?php

namespace Tests\Integration;

use App\Models\Classe;
use App\Models\Ecole;
use App\Models\Enseignant;
use App\Models\LmdEcue;
use App\Models\LmdParcours;
use App\Models\LmdSeance;
use App\Models\LmdUe;
use App\Support\ModelesCarte;
use App\Support\ProfilEcole;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Once;

/**
 * Cloisonnement : un établissement ne voit ni ne modifie rien d'un autre, et chaque type d'école
 * ne voit que ce qui le concerne (le classique reste inchangé).
 */
class UniversiteIsolationTest extends IntegrationTestCase
{
    /** @var int[] */
    private array $ecoles = [];

    protected function setUp(): void
    {
        parent::setUp();
        $ids = DB::table('utilisateurs')->where('droit', 'Admin')->where('statut', 1)->orderBy('idEcole')->limit(300)->pluck('idEcole')->unique();
        foreach ($ids as $id) {
            if (!\App\Support\SubscriptionGate::isBlocked((int) $id)) {
                $this->ecoles[] = (int) $id;
            }
            if (count($this->ecoles) === 2) {
                break;
            }
        }
        if (count($this->ecoles) < 2) {
            $this->markTestSkipped('Il faut deux écoles avec Admin et abonnement en cours.');
        }
    }

    private function entrerDans(int $ecole, bool $superieur = true): void
    {
        DB::table('ecole')->where('idEcole', $ecole)->update(['enseignement_superieur' => $superieur]);
        Once::flush();
        $this->actingAs($this->adminComplet($ecole))->withSession(['idEcole' => $ecole]);
        auth()->user()->unsetRelation('ecole');
    }

    public function test_un_etablissement_ne_touche_pas_aux_donnees_licence_d_un_autre(): void
    {
        [$a, $b] = $this->ecoles;
        $this->entrerDans($a);
        $p = LmdParcours::create(['id_ecole' => $a, 'code' => 'ZTI', 'nom' => 'ZTEST Isolation']);
        $ue = LmdUe::create(['id_ecole' => $a, 'id_parcours' => $p->id_parcours, 'semestre' => 1, 'code' => 'A', 'intitule' => 'UE A', 'nature' => 'fondamentale']);
        $ecue = LmdEcue::create(['id_ecole' => $a, 'id_ue' => $ue->id_ue, 'intitule' => 'ZTEST Secret', 'credits' => 4, 'cm' => 10, 'td' => 10, 'tp' => 0]);
        $classe = Classe::create(['idEcole' => $a, 'nom_classe' => 'L1 ZTI', 'ordreEnseignement' => Classe::ORDRE_SUPERIEUR,
            'mode_evaluation' => Classe::MODE_LMD, 'id_lmd_parcours' => $p->id_parcours, 'niveau_lmd' => 1]);
        $prof = Enseignant::create(['nom_prenom_enseignant' => 'ZTEST Isole', 'genre_enseignant' => 'M', 'type_contrat_enseignant' => 'VCT',
            'grade_universitaire' => 'assistant', 'id_ecole' => $a, 'is_deleted' => 0, 'salaire_enseignant' => 0,
            'telephone_enseignant' => '70000001', 'matricule' => 'ZTI-1']);
        $annee = (int) \App\Support\AnneeAffichee::id($a);
        $seance = LmdSeance::create(['id_ecole' => $a, 'id_annee' => $annee, 'id_enseignant' => $prof->id_enseignant, 'id_classe' => $classe->id_classe,
            'id_ecue' => $ecue->id_ecue, 'type' => 'CM', 'date_seance' => now()->toDateString(), 'heures' => 2, 'valide' => false]);

        // L'école B (du supérieur elle aussi) essaie d'atteindre les objets de A par leur identifiant.
        $this->entrerDans($b);
        $c = $classe->id_classe;
        foreach ([
            route('universite.classe', $c), route('universite.resultats', $c), route('universite.deliberation', $c),
            route('universite.pv', $c), route('universite.releves', $c), route('universite.saisie', [$c, $ecue->id_ecue]),
            route('configuration.universite.maquette', $p->id_parcours), route('configuration.universite.maquette.excel', $p->id_parcours),
            route('enseignants.show', $prof->id_enseignant),
        ] as $url) {
            $this->assertSame(404, $this->get($url)->status(), $url);
        }
        $this->post(route('universite.notes', [$c, $ecue->id_ecue]), ['notes' => []])->assertNotFound();
        $this->post(route('universite.deliberation.arreter', $c))->assertNotFound();
        $this->delete(route('universite.seances.supprimer', $seance->id_seance))->assertNotFound();
        $this->delete(route('configuration.universite.parcours.destroy', $p->id_parcours))->assertNotFound();
        $this->put(route('configuration.universite.ue.update', $ue->id_ue), ['intitule' => 'Piraté', 'semestre' => 1, 'code' => 'A', 'nature' => 'fondamentale'])->assertNotFound();
        $this->delete(route('configuration.universite.ecue.destroy', $ecue->id_ecue))->assertNotFound();

        $this->post(route('universite.seances.enregistrer', ['annee' => $annee]), ['id_enseignant' => $prof->id_enseignant,
            'element' => $c.':'.$ecue->id_ecue, 'type' => 'CM', 'date_seance' => now()->toDateString(), 'heures' => 2]);
        $this->post(route('universite.seances.valider'), ['ids' => [$seance->id_seance], 'action' => 'valider']);
        $this->post(route('universite.enseignants.grades'), ['grades' => [$prof->id_enseignant => 'professeur']]);

        // Rien n'a bougé chez A, et B ne voit rien de A.
        $this->assertSame(1, LmdSeance::withoutGlobalScopes()->where('id_enseignant', $prof->id_enseignant)->count());
        $this->assertFalse((bool) LmdSeance::withoutGlobalScopes()->find($seance->id_seance)->valide);
        $this->assertSame('assistant', Enseignant::withoutGlobalScopes()->find($prof->id_enseignant)->grade_universitaire);
        $this->assertSame('UE A', LmdUe::withoutGlobalScopes()->find($ue->id_ue)->intitule);
        $this->assertNotNull(LmdEcue::withoutGlobalScopes()->find($ecue->id_ecue));
        $this->get(route('universite.seances', ['annee' => $annee]))->assertOk()->assertDontSee('ZTEST Secret')->assertDontSee('ZTEST Isole');
        $this->get(route('universite.index'))->assertOk()->assertDontSee('L1 ZTI');
    }

    public function test_le_superieur_ne_voit_que_ce_qui_le_concerne(): void
    {
        [$a] = $this->ecoles;
        DB::table('ecole')->where('idEcole', $a)->update(['typeEcole' => Ecole::TYPE_SUPERIEUR, 'franco_arabe' => 1]);
        $this->entrerDans($a);
        $ecole = Ecole::withoutGlobalScopes()->find($a);

        foreach ([ProfilEcole::EMARGEMENTS, ProfilEcole::PRESENCES, ProfilEcole::EMPLOIS_DU_TEMPS, ProfilEcole::SUBVENTIONS, ProfilEcole::FOURNITURES] as $f) {
            $this->assertTrue(ProfilEcole::exclut($f), $f);
        }
        $this->get(route('enseignants.emargements'))->assertRedirect();
        $this->get(route('pedagogie.timetable'))->assertRedirect();

        // Cartes : ni franco-arabe, ni santé, ni primaire, même demandés.
        $this->assertSame('classique', ModelesCarte::parDefaut($ecole));
        $this->assertSame('classique', ModelesCarte::normaliser('franco_arabe', $ecole));
        $this->assertArrayNotHasKey('primaire', ModelesCarte::pourEcole($ecole));
        // Vignettes du supérieur : tutelle et carte d'étudiant, jamais le ministère de l'éducation.
        $cartes = $this->get(route('eleves.cartes'))->assertOk()->getContent();
        $this->assertStringContainsString('cartes/classique_superieur.png', $cartes);
        $this->assertStringNotContainsString('cartes/classique.png', $cartes);
        $this->assertStringContainsString('ENSEIGNEMENT SUPÉRIEUR', $cartes);

        // Menu et paie : séances de cours au lieu des émargements, source « Cours de licence » seule.
        $menu = $this->get(route('universite.enseignants'))->assertOk()->getContent();
        $this->assertStringContainsString(route('universite.seances'), $menu);
        $this->assertStringNotContainsString(route('enseignants.emargements'), $menu);
        $paie = $this->get(route('enseignants.salaires'))->assertOk()->getContent();
        $this->assertStringContainsString('Cours de licence', $paie);
        $this->assertStringNotContainsString('value="emargement"', $paie);
    }

    public function test_l_ecole_classique_garde_tout(): void
    {
        [$a] = $this->ecoles;
        DB::table('ecole')->where('idEcole', $a)->update(['enseignement_superieur' => false]);
        $ecole = Ecole::withoutGlobalScopes()->find($a);
        if ($ecole->estSuperieur()) {
            $this->markTestSkipped('École de test du supérieur.');
        }
        $this->entrerDans($a, false);

        foreach ([ProfilEcole::EMARGEMENTS, ProfilEcole::EMPLOIS_DU_TEMPS, ProfilEcole::SUBVENTIONS] as $f) {
            $this->assertFalse(ProfilEcole::exclut($f), $f);
        }
        $this->assertSame(ModelesCarte::MODELES, ModelesCarte::pourEcole($ecole));
        $this->assertSame('franco_arabe', ModelesCarte::normaliser('franco_arabe', $ecole));
        $this->assertSame('assets/images/cartes/classique.png', ModelesCarte::vignette('classique', $ecole));
        $this->get(route('universite.index'))->assertNotFound();
        $this->get(route('universite.seances'))->assertNotFound();
        $menu = $this->get(route('enseignants.index'))->assertOk()->getContent();
        $this->assertStringNotContainsString(route('universite.seances'), $menu);
        $this->get('/dashboard')->assertOk()->assertDontSee('Avancement de la licence')->assertDontSee('Admis en licence');
    }

    public function test_permissions_proposees_selon_le_type_d_ecole(): void
    {
        [$a] = $this->ecoles;
        $id = fn (string $nom) => (int) DB::table('permissions')->where('name', $nom)->value('id');
        $gestionnaire = DB::table('utilisateurs')->insertGetId(['nomPrenom' => 'ZTEST Gestionnaire', 'email' => 'ztest.gest.'.uniqid().'@example.test',
            'pwd' => bcrypt('x'), 'droit' => 'Gestionnaire', 'statut' => 1, 'idEcole' => $a, 'doit_changer_mdp' => 0]);
        $page = fn () => $this->get(route('configuration.utilisateurs.permissions.assigner', ['user_id' => $gestionnaire]))->assertOk()->getContent();
        $case = fn (string $nom) => 'name="permissions[]" value="'.$id($nom).'"';

        // Établissement du supérieur : ni bulletins, ni matières, ni émargements, ni modulaire ; la licence oui.
        DB::table('ecole')->where('idEcole', $a)->update(['typeEcole' => Ecole::TYPE_SUPERIEUR, 'formation_modulaire' => 0]);
        $this->entrerDans($a);
        $ecole = Ecole::withoutGlobalScopes()->find($a);
        foreach (['bulletins_publication', 'matieres_apercu', 'emargement_faire', 'presence_apercu', 'planning_apercu', 'modulaire_notes_saisie'] as $nom) {
            $this->assertTrue(ProfilEcole::permissionSansObjet($nom, $ecole), $nom);
        }
        foreach (['universite_resultats', 'eleves_apercu', 'paiements_faire', 'enseignants_apercu'] as $nom) {
            $this->assertFalse(ProfilEcole::permissionSansObjet($nom, $ecole), $nom);
        }
        $html = $page();
        $this->assertStringContainsString($case('universite_resultats'), $html);
        $this->assertStringNotContainsString($case('bulletins_publication'), $html);
        $this->assertStringNotContainsString($case('emargement_faire'), $html);
        // Même envoyée de force, une permission sans objet n'est pas accordée.
        $this->put(route('configuration.utilisateurs.permissions.update', $gestionnaire), ['permissions' => [$id('bulletins_publication'), $id('universite_resultats')]])
            ->assertRedirect();
        $accordees = DB::table('user_permission')->where('user_id', $gestionnaire)->pluck('permission_id')->map(fn ($v) => (int) $v)->all();
        $this->assertContains($id('universite_resultats'), $accordees);
        $this->assertNotContains($id('bulletins_publication'), $accordees);

        // École classique : toutes ses permissions, sans celles de la licence.
        DB::table('ecole')->where('idEcole', $a)->update(['typeEcole' => 'Complexe Scolaire']);
        $this->entrerDans($a, false);
        $html = $page();
        $this->assertStringContainsString($case('bulletins_publication'), $html);
        $this->assertStringContainsString($case('emargement_faire'), $html);
        $this->assertStringNotContainsString($case('universite_resultats'), $html);
    }
}
