<?php

namespace Tests\Integration;

use App\Models\AnneeScolaire;
use App\Models\LigneClasse;
use App\Support\ProgrammeLecons;
use Illuminate\Support\Facades\DB;

/**
 * Un programme qui contient déjà une leçon (ex. créée à la main au premier émargement) doit laisser
 * saisir une autre leçon : l'option « + Autre leçon » envoie id_lecon = « nouvelle » avec le titre tapé.
 */
class EmargementAutreLeconTest extends IntegrationTestCase
{
    public function test_une_autre_lecon_peut_etre_saisie_quand_le_programme_en_contient_deja(): void
    {
        $ligne = DB::table('ligneclasse as l')->join('classe as c', 'c.id_classe', '=', 'l.id_classe')
            ->whereNotNull('l.id_enseignants')->whereNotNull('c.id_classe_officielle')
            ->first(['l.id_classe', 'l.id_matiere', 'l.id_enseignants', 'c.idEcole']);
        $annee = $ligne ? AnneeScolaire::enCours((int) $ligne->idEcole) : null;
        $trimestre = DB::table('trimestre')->value('id_trimestre');
        $officielle = DB::table('classes_officielles')->value('id_classe_officielle');
        if (!$annee || !$ligne || !$trimestre || !$officielle) {
            $this->markTestSkipped('Il faut une classe avec une matière attribuée dans une école rattachée à une classe officielle.');
        }
        DB::table('classe')->where('id_classe', $ligne->id_classe)->whereNull('id_classe_officielle')->update(['id_classe_officielle' => $officielle]);

        $base = [
            'id_enseignant' => $ligne->id_enseignants, 'id_classe' => $ligne->id_classe, 'id_matiere' => $ligne->id_matiere,
            'nombre_heure' => '1', 'id_trimestre' => $trimestre, 'id_anneeScolaire' => $annee->id_anneeScolaire,
            'date_emargement' => now()->toDateString(),
        ];
        $this->abonnementActif((int) $ligne->idEcole);
        $admin = $this->adminComplet((int) $ligne->idEcole);

        // Premier émargement : la leçon est saisie à la main et rejoint le programme.
        $this->actingAs($admin)->withSession(['idEcole' => (int) $ligne->idEcole])
            ->post('/enseignants/emargements', $base + ['new_lecon_titre' => 'Encadrement (test autre leçon)'])
            ->assertSessionHasNoErrors();

        // Le programme a maintenant une leçon : la suivante passe par l'option « + Autre leçon ».
        $this->actingAs($admin)->withSession(['idEcole' => (int) $ligne->idEcole])
            ->post('/enseignants/emargements', $base + ['id_lecon' => 'nouvelle', 'new_lecon_titre' => 'Fractions (test autre leçon)'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('enseignants.emargements'));

        $titres = DB::table('emargement as e')->join('programme_lecons as pl', 'pl.id_lecon', '=', 'e.id_lecon')
            ->where('e.id_enseignant', $ligne->id_enseignants)->where('pl.titre', 'like', '%(test autre leçon)')
            ->pluck('pl.titre')->all();
        $this->assertEqualsCanonicalizing(['Encadrement (test autre leçon)', 'Fractions (test autre leçon)'], $titres);

        // « nouvelle » sans titre : message clair, pas d'erreur de format.
        $this->actingAs($admin)->withSession(['idEcole' => (int) $ligne->idEcole])
            ->post('/enseignants/emargements', $base + ['id_lecon' => 'nouvelle'])
            ->assertSessionHasErrors('id_lecon');
    }

    /**
     * Le programme officiel est enregistré sur un doublon de la matière (même nom, autre id) :
     * ses leçons doivent quand même être proposées et acceptées pour la classe de l'école.
     */
    public function test_le_programme_officiel_d_une_matiere_en_double_est_propose(): void
    {
        $ligne = DB::table('ligneclasse as l')->join('classe as c', 'c.id_classe', '=', 'l.id_classe')
            ->join('matiere as m', 'm.id_matiere', '=', 'l.id_matiere')
            ->whereNotNull('l.id_enseignants')->whereNotNull('c.id_classe_officielle')
            ->first(['l.id_classe', 'l.id_matiere', 'l.id_enseignants', 'c.idEcole', 'm.nom_matiere']);
        $annee = $ligne ? AnneeScolaire::enCours((int) $ligne->idEcole) : null;
        $trimestre = DB::table('trimestre')->value('id_trimestre');
        $officielle = DB::table('classes_officielles')->value('id_classe_officielle');
        if (!$annee || !$ligne || !$trimestre || !$officielle) {
            $this->markTestSkipped('Il faut une classe avec une matière attribuée dans une école rattachée à une classe officielle.');
        }
        DB::table('classe')->where('id_classe', $ligne->id_classe)->whereNull('id_classe_officielle')->update(['id_classe_officielle' => $officielle]);
        $idClasseOfficielle = DB::table('classe')->where('id_classe', $ligne->id_classe)->value('id_classe_officielle');

        // Doublon : même nom, casse et espaces différents.
        $doublon = DB::table('matiere')->insertGetId(['nom_matiere' => mb_strtoupper(trim($ligne->nom_matiere)) . ' ']);
        $programme = DB::table('programmes_officiels')->insertGetId(['date_creation' => now(), 'officiel' => 1]);
        $programmeClasse = DB::table('programme_classes')->insertGetId([
            'id_programme' => $programme, 'id_classe' => $idClasseOfficielle, 'id_matiere' => $doublon, 'pour_toutes_ecoles' => 1,
        ]);
        $lecons = [];
        foreach (['Ensembles (test doublon)', 'Fractions (test doublon)', 'Équations (test doublon)'] as $i => $titre) {
            $lecons[] = DB::table('programme_lecons')->insertGetId(['id_programme_classe' => $programmeClasse, 'numero' => $i + 1, 'titre' => $titre]);
        }

        $this->abonnementActif((int) $ligne->idEcole);
        $admin = $this->adminComplet((int) $ligne->idEcole);
        $this->actingAs($admin)->withSession(['idEcole' => (int) $ligne->idEcole])
            ->get('/enseignants/emargements')
            ->assertOk()
            ->assertSee('Ensembles (test doublon)', false)
            ->assertSee('Fractions (test doublon)', false);

        $this->actingAs($admin)->withSession(['idEcole' => (int) $ligne->idEcole])
            ->post('/enseignants/emargements', [
                'id_enseignant' => $ligne->id_enseignants, 'id_classe' => $ligne->id_classe, 'id_matiere' => $ligne->id_matiere,
                'id_lecon' => $lecons[1], 'nombre_heure' => '1', 'id_trimestre' => $trimestre,
                'id_anneeScolaire' => $annee->id_anneeScolaire, 'date_emargement' => now()->toDateString(),
            ])
            ->assertSessionHasNoErrors();

        // Une leçon tapée à la main rejoint un programme existant au lieu d'en créer un nouveau.
        $programmesAvant = DB::table('programme_classes')->count();
        $this->actingAs($admin)->withSession(['idEcole' => (int) $ligne->idEcole])
            ->post('/enseignants/emargements', [
                'id_enseignant' => $ligne->id_enseignants, 'id_classe' => $ligne->id_classe, 'id_matiere' => $ligne->id_matiere,
                'id_lecon' => 'nouvelle', 'new_lecon_titre' => 'Encadrement (test doublon)', 'nombre_heure' => '1',
                'id_trimestre' => $trimestre, 'id_anneeScolaire' => $annee->id_anneeScolaire, 'date_emargement' => now()->toDateString(),
            ])
            ->assertSessionHasNoErrors();
        $this->assertSame($programmesAvant, DB::table('programme_classes')->count());
        $this->assertTrue(DB::table('programme_lecons')->where('titre', 'Encadrement (test doublon)')->exists());

        // Avancement du programme (fiche enseignant, tableau de bord) : les leçons du doublon comptent aussi.
        $attribution = LigneClasse::with(['classe', 'matiere'])
            ->where('id_classe', $ligne->id_classe)->where('id_matiere', $ligne->id_matiere)->where('id_enseignants', $ligne->id_enseignants)
            ->get();
        $ids = ProgrammeLecons::parClasseMatiere($attribution)->get($ligne->id_classe . '_' . $ligne->id_matiere, collect())->pluck('id_lecon')->all();
        foreach ($lecons as $idLecon) {
            $this->assertContains($idLecon, array_map('intval', $ids));
        }

        $this->actingAs($admin)->withSession(['idEcole' => (int) $ligne->idEcole])
            ->get('/enseignants/' . $ligne->id_enseignants)
            ->assertOk()
            ->assertSee('Fractions (test doublon)', false);
        $this->actingAs($admin)->withSession(['idEcole' => (int) $ligne->idEcole])
            ->get('/dashboard')
            ->assertOk();
    }

    /** Abonnement actif pour l'école de test (annulé avec la transaction du test). */
    private function abonnementActif(int $idEcole): void
    {
        DB::table('abonnements')->where('ecole_id', $idEcole)->delete();
        DB::table('abonnements')->insert(['ecole_id' => $idEcole, 'offre_id' => DB::table('abonnement_offres')->value('id'), 'statut' => 'actif', 'fin_at' => null, 'created_at' => now(), 'updated_at' => now()]);
    }
}
