<?php

namespace Tests\Integration;

use App\Support\GrilleEmploiDuTemps;
use Illuminate\Support\Facades\DB;

/**
 * Horaires des lignes et récréations de l'emploi du temps : enregistrés en base,
 * donc conservés après déconnexion, sur un autre appareil et sur le mobile.
 */
class EmploiDuTempsGrilleTest extends IntegrationTestCase
{
    private int $classe;

    private int $annee = 2;

    private array $matieres;

    protected function setUp(): void
    {
        parent::setUp();
        $this->classe = (int) DB::table('classe')->where('idEcole', 1)->whereExists(fn ($q) => $q->from('ligneclasse')->whereColumn('ligneclasse.id_classe', 'classe.id_classe'))->value('id_classe');
        $this->matieres = DB::table('ligneclasse')->where('id_classe', $this->classe)->limit(3)->pluck('id_matiere')->all();
        DB::table('emploi_du_temps')->where('id_classe', $this->classe)->where('id_annee_scolaire', $this->annee)->delete();
        DB::table('emploi_du_temps_grilles')->where('id_classe', $this->classe)->delete();
    }

    public function test_horaires_modifies_conserves_apres_deconnexion(): void
    {
        $admin = $this->adminComplet(1);
        [$m1, $m2, $m3] = $this->matieres;
        $session = ['idEcole' => 1, 'timetable_id_classe' => $this->classe, 'timetable_id_annee' => $this->annee];

        $this->actingAs($admin)->withSession($session)->post('/pedagogie/timetable/save-grid', [
            'slots' => [
                'Lundi' => [
                    '08:00' => ['id_matiere' => $m1, 'heure_debut' => '07:30', 'heure_fin' => '08:30'],
                    '09:00' => ['id_matiere' => $m2, 'heure_debut' => '08:30', 'heure_fin' => '09:30'],
                    '10:00' => ['id_matiere' => $m3, 'heure_debut' => '09:45', 'heure_fin' => '10:45'],
                ],
            ],
            'recesses' => ['09:00' => 15],
        ])->assertSessionHas('success');

        $grille = DB::table('emploi_du_temps_grilles')->where('id_classe', $this->classe)->where('id_annee_scolaire', $this->annee)->first();
        $this->assertNotNull($grille, 'grille enregistrée en base');
        $this->assertSame(['debut' => '07:30', 'fin' => '08:30'], json_decode($grille->horaires, true)['08:00']);
        $this->assertSame(15, json_decode($grille->recreations, true)['09:00']);

        // Nouvelle session (déconnexion, autre appareil) : mêmes horaires, cours de 07:30 visible.
        $this->flushSession();
        $html = $this->actingAs($admin)->withSession(['idEcole' => 1, 'timetable_id_classe' => $this->classe, 'timetable_id_annee' => $this->annee])
            ->get('/pedagogie/timetable')->assertOk()->getContent();
        $this->assertStringContainsString('07:30 - 08:30', $html);
        $this->assertStringContainsString('09:45 - 10:45', $html);
        $nomM1 = DB::table('matiere')->where('id_matiere', $m1)->value('nom_matiere');
        $this->assertStringContainsString(e($nomM1), $html, 'le cours de 07:30 apparaît dans la grille');

        // Application mobile : la grille est fournie par l'API.
        $this->withToken($admin->createToken('test')->plainTextToken)
            ->getJson("/api/v1/timetable?id_classe={$this->classe}&id_annee={$this->annee}")
            ->assertOk()
            ->assertJsonPath('grille.horaires.08:00.debut', '07:30')
            ->assertJsonPath('grille.recreations.09:00', 15);
    }

    /** Cas réel : la ligne 11:15 - 12:15 vidée ne doit plus disparaître, et un bouton la rajoute. */
    public function test_ligne_videe_gardee_et_heure_ajoutee(): void
    {
        $admin = $this->adminComplet(1);
        [$m1, $m2] = $this->matieres;
        $session = ['idEcole' => 1, 'timetable_id_classe' => $this->classe, 'timetable_id_annee' => $this->annee];
        GrilleEmploiDuTemps::enregistrer($this->classe, $this->annee, [
            '08:00' => ['debut' => '10:15', 'fin' => '11:15'],
            '09:00' => ['debut' => '11:15', 'fin' => '12:15'],
            '10:00' => ['debut' => '15:15', 'fin' => '16:15'],
        ], []);
        $html = $this->actingAs($admin)->withSession($session)->get('/pedagogie/timetable')->assertOk()->getContent();
        $this->assertStringContainsString('ajouterLigneApres(\'08:00\')', $html);
        $this->assertStringContainsString('name="lignes[09:00][garder]" class="ligne-garder" value="1"', $html);

        // Ligne 11:15 vidée (aucun cours) : elle est gardée.
        $this->actingAs($admin)->withSession($session)->post('/pedagogie/timetable/save-grid', [
            'slots' => ['Lundi' => [
                '08:00' => ['id_matiere' => $m1, 'heure_debut' => '10:15', 'heure_fin' => '11:15'],
                '10:00' => ['id_matiere' => $m2, 'heure_debut' => '15:15', 'heure_fin' => '16:15'],
            ]],
            'lignes' => ['09:00' => ['garder' => 1, 'debut' => '11:15', 'fin' => '12:15'], '11:00' => ['garder' => 0, 'debut' => '16:15', 'fin' => '17:15']],
        ])->assertSessionHas('success');
        $horaires = json_decode(DB::table('emploi_du_temps_grilles')->where('id_classe', $this->classe)->value('horaires'), true);
        $this->assertSame(['debut' => '11:15', 'fin' => '12:15'], $horaires['09:00']);
        $this->assertArrayNotHasKey('11:00', $horaires, 'ligne vide non gardée : pas enregistrée');

        // Ligne retirée (garder = 0) puis « + Heure » après 10:15 - 11:15 : 11:15 - 12:15 revient à sa place.
        $this->actingAs($admin)->withSession($session)->post('/pedagogie/timetable/save-grid', [
            'lignes' => ['08:00' => ['garder' => 1, 'debut' => '10:15', 'fin' => '11:15'], '10:00' => ['garder' => 1, 'debut' => '15:15', 'fin' => '16:15']],
            'inserer_apres' => '08:00',
        ])->assertSessionHas('edt_edition', ['debut' => '11:15', 'fin' => '12:15']);
        $horaires = json_decode(DB::table('emploi_du_temps_grilles')->where('id_classe', $this->classe)->value('horaires'), true);
        $this->assertContains(['debut' => '11:15', 'fin' => '12:15'], $horaires);
        $this->assertCount(3, $horaires);

        $html = $this->actingAs($admin)->withSession($session)->get('/pedagogie/timetable')->assertOk()->getContent();
        preg_match_all('#class="hour-range">([^<]+)<#', $html, $m);
        $this->assertSame(['10:15 - 11:15', '11:15 - 12:15', '15:15 - 16:15'], array_slice($m[1], 0, 3), '11:15 - 12:15 revient entre 10:15 et 15:15');
    }

    /** « + Heure » sur la ligne suivie d'une pause : avant la pause (la pause suit la nouvelle heure) ou après. */
    public function test_heure_ajoutee_avant_ou_apres_la_pause_puis_retour_en_edition(): void
    {
        $admin = $this->adminComplet(1);
        $session = ['idEcole' => 1, 'timetable_id_classe' => $this->classe, 'timetable_id_annee' => $this->annee];
        $lignes = ['08:00' => ['garder' => 1, 'debut' => '07:45', 'fin' => '08:45'], '09:00' => ['garder' => 1, 'debut' => '09:00', 'fin' => '10:00']];
        $grille = fn () => DB::table('emploi_du_temps_grilles')->where('id_classe', $this->classe)->first();

        $this->actingAs($admin)->withSession($session)->post('/pedagogie/timetable/save-grid', [
            'lignes' => $lignes, 'recesses' => ['08:00' => 15], 'inserer_apres' => '08:00', 'inserer_position' => 'avant_pause',
        ])->assertSessionHas('edt_edition', ['debut' => '08:45', 'fin' => '09:45']);
        $horaires = json_decode($grille()->horaires, true);
        $recreations = json_decode($grille()->recreations, true);
        $this->assertSame(['debut' => '08:45', 'fin' => '09:45'], $horaires['10:00']);
        $this->assertSame(['10:00' => 15], $recreations, 'la pause suit maintenant la nouvelle heure');

        DB::table('emploi_du_temps_grilles')->where('id_classe', $this->classe)->delete();
        $this->actingAs($admin)->withSession($session)->post('/pedagogie/timetable/save-grid', [
            'lignes' => $lignes, 'recesses' => ['08:00' => 15], 'inserer_apres' => '09:00',
        ])->assertSessionHas('edt_edition', ['debut' => '10:00', 'fin' => '11:00']);
        $this->assertSame(['08:00' => 15], json_decode($grille()->recreations, true), 'après : la pause ne bouge pas');

        // Retour : la page s'ouvre en mode Édition sur la nouvelle heure.
        $html = $this->actingAs($admin)->withSession($session + ['edt_edition' => ['debut' => '10:00', 'fin' => '11:00']])
            ->get('/pedagogie/timetable')->assertOk()->getContent();
        $this->assertStringContainsString("setGridMode('edition');\n            const nouvelle", $html);
    }

    /** Récréation du mercredi seulement : seuls les cours du mercredi qui suivent sont décalés ; la ligne garde son heure. */
    public function test_recreation_d_un_seul_jour(): void
    {
        $admin = $this->adminComplet(1);
        [$m1, $m2] = $this->matieres;
        $session = ['idEcole' => 1, 'timetable_id_classe' => $this->classe, 'timetable_id_annee' => $this->annee];
        $this->actingAs($admin)->withSession($session)->post('/pedagogie/timetable/save-grid', [
            'slots' => [
                'Mercredi' => ['08:00' => ['id_matiere' => $m1, 'heure_debut' => '08:45', 'heure_fin' => '09:45'], '09:00' => ['id_matiere' => $m2, 'heure_debut' => '10:00', 'heure_fin' => '11:00']],
                'Jeudi' => ['09:00' => ['id_matiere' => $m1, 'heure_debut' => '09:45', 'heure_fin' => '10:45']],
            ],
            'lignes' => ['08:00' => ['garder' => 1, 'debut' => '08:45', 'fin' => '09:45'], '09:00' => ['garder' => 1, 'debut' => '09:45', 'fin' => '10:45']],
            'recesses' => ['08:00' => 15],
            'recesses_jours' => ['08:00' => 'Mercredi'],
        ])->assertSessionHas('success');

        $grille = DB::table('emploi_du_temps_grilles')->where('id_classe', $this->classe)->first();
        $this->assertSame(['debut' => '09:45', 'fin' => '10:45'], json_decode($grille->horaires, true)['09:00'], 'la ligne garde l\'heure des autres jours');
        $this->assertSame(['08:00' => ['Mercredi']], json_decode($grille->recreations_jours, true));

        $html = $this->actingAs($admin)->withSession($session)->get('/pedagogie/timetable')->assertOk()->getContent();
        $this->assertStringContainsString('Mercredi seulement', $html);
        $this->assertStringContainsString('10:00 – 11:00', $html, 'le cours décalé du mercredi affiche ses heures');
        $this->assertStringContainsString('name="recesses_jours[08:00]" id="recess_jours_08_00" value="Mercredi"', $html);

        // Pause d'1 h ou plus : jamais limitée à un jour.
        $this->actingAs($admin)->withSession($session)->post('/pedagogie/timetable/save-grid', [
            'lignes' => ['08:00' => ['garder' => 1, 'debut' => '08:45', 'fin' => '09:45'], '09:00' => ['garder' => 1, 'debut' => '09:45', 'fin' => '10:45']],
            'recesses' => ['08:00' => 60], 'recesses_jours' => ['08:00' => 'Mercredi'],
        ]);
        $this->assertNull(DB::table('emploi_du_temps_grilles')->where('id_classe', $this->classe)->value('recreations_jours'));
    }

    public function test_edition_colonne_horaire_et_boutons_au_theme(): void
    {
        $admin = $this->adminComplet(1);
        GrilleEmploiDuTemps::enregistrer($this->classe, $this->annee, ['08:00' => ['debut' => '07:30', 'fin' => '08:30']], []);
        $html = $this->actingAs($admin)->withSession(['idEcole' => 1, 'timetable_id_classe' => $this->classe, 'timetable_id_annee' => $this->annee])
            ->get('/pedagogie/timetable')->assertOk()->getContent();

        // Colonne Horaire : champs début / fin modifiables en mode édition, mis à jour en direct.
        $this->assertMatchesRegularExpression('#class="[^"]*ligne-debut[^"]*"[^>]*value="07:30"[^>]*oninput="changerHeureLigne\(this\)"#', $html);
        $this->assertMatchesRegularExpression('#class="[^"]*ligne-fin[^"]*"[^>]*value="08:30"#', $html);
        // Boutons Lecture / Édition : couleur du thème.
        $this->assertStringContainsString('mode-grille', $html);
        $this->assertStringContainsString('.mode-grille .btn-check:checked + .btn', $html);
        $this->assertStringNotContainsString('btn-outline-primary px-3 py-2 fw-semibold" for="mode_', $html);
    }

    /** Cas réel : emploi du temps saisi sur le mobile (heures libres), consulté sur le web. */
    public function test_cours_saisis_sur_le_mobile_tous_visibles_sur_le_web(): void
    {
        $admin = $this->adminComplet(1);
        [$m1, $m2, $m3] = $this->matieres;
        GrilleEmploiDuTemps::enregistrer($this->classe, $this->annee, ['08:00' => ['debut' => '08:00', 'fin' => '09:00'], '09:00' => ['debut' => '09:00', 'fin' => '10:00']], ['09:00' => 15]);
        $jeton = $admin->createToken('mobile')->plainTextToken;
        foreach ([['Lundi', $m1, '7h30', '8h30'], ['Mardi', $m1, '08:00', '08:30'], ['Mardi', $m2, '08:30', '09:00'], ['Mercredi', $m3, '13:30', '15:00'], ['Jeudi', $m2, '8:00', '9:00']] as [$jour, $m, $debut, $fin]) {
            $this->withToken($jeton)->postJson('/api/v1/timetable', ['id_classe' => $this->classe, 'id_matiere' => $m, 'id_annee_scolaire' => $this->annee, 'jour' => $jour, 'heure_debut' => $debut, 'heure_fin' => $fin])->assertSuccessful();
        }
        $this->withToken($jeton)->postJson('/api/v1/timetable', ['id_classe' => $this->classe, 'id_matiere' => $m1, 'id_annee_scolaire' => $this->annee, 'jour' => 'Vendredi', 'heure_debut' => 'abc', 'heure_fin' => '09:00'])->assertStatus(422);

        $cours = DB::table('emploi_du_temps')->where('id_classe', $this->classe)->where('id_annee_scolaire', $this->annee)->get();
        $this->assertSame(['07:30', '08:00', '08:30', '13:30', '08:00'], $cours->sortBy('id')->pluck('heure_debut')->map(fn ($h) => substr($h, 0, 5))->values()->all(), 'heures normalisées');

        $html = $this->actingAs($admin)->withSession(['idEcole' => 1, 'timetable_id_classe' => $this->classe, 'timetable_id_annee' => $this->annee])->get('/pedagogie/timetable')->assertOk()->getContent();
        preg_match_all('#name="slots\[(\w+)\]\[[\d:]+\]\[id\]" value="(\d+)"#', $html, $m, PREG_SET_ORDER);
        $this->assertEqualsCanonicalizing($cours->pluck('id')->map(fn ($id) => (string) $id)->all(), array_column($m, 2), 'chaque cours a sa case sur le web');
        $this->assertSame(2, count(array_filter($m, fn ($x) => $x[1] === 'Mardi')), 'les deux cours de mardi (même heure) visibles');
        $this->assertStringContainsString('13:30 - 15:00', $html);

        // Application mobile : les récréations sont transmises avec l'emploi du temps.
        $this->withToken($jeton)->getJson("/api/v1/timetable?id_classe={$this->classe}&id_annee={$this->annee}")->assertOk()
            ->assertJsonPath('grille.recreations', fn ($r) => array_values($r) === [15]);

        $disposition = GrilleEmploiDuTemps::disposer($this->classe, $this->annee, \App\Models\EmploiDuTemps::where('id_classe', $this->classe)->where('id_annee_scolaire', $this->annee)->get());
        $this->assertSame(0, $disposition['non_places']);
        $this->assertSame(15, collect($disposition['recreations'])->first(), 'la récréation suit sa ligne');
    }

    public function test_emplois_du_temps_existants_reconstitues_depuis_les_cours(): void
    {
        [$m1, $m2, $m3] = $this->matieres;
        foreach ([[$m1, '07:30:00', '08:30:00'], [$m2, '08:30:00', '09:30:00'], [$m3, '09:45:00', '10:45:00']] as [$m, $debut, $fin]) {
            DB::table('emploi_du_temps')->insert(['id_classe' => $this->classe, 'id_matiere' => $m, 'id_annee_scolaire' => $this->annee, 'jour' => 'Lundi', 'heure_debut' => $debut, 'heure_fin' => $fin]);
        }

        $grille = GrilleEmploiDuTemps::lire($this->classe, $this->annee, DB::table('emploi_du_temps')->where('id_classe', $this->classe)->where('id_annee_scolaire', $this->annee)->get());
        $this->assertSame(['debut' => '07:30', 'fin' => '08:30'], $grille['horaires']['08:00']);
        $this->assertSame(['debut' => '09:45', 'fin' => '10:45'], $grille['horaires']['10:00']);
        $this->assertSame(['09:00' => 15], $grille['recreations'], 'écart de 15 minutes = récréation');
    }

    public function test_valeurs_invalides_ignorees(): void
    {
        GrilleEmploiDuTemps::enregistrer($this->classe, $this->annee, ['08:00' => ['debut' => '07:30', 'fin' => '08:30'], '99:99' => ['debut' => 'x', 'fin' => 'y'], '09:00' => ['debut' => 'abc', 'fin' => '09:00']], ['09:00' => 15, '10:00' => -5, '11:00' => 999]);
        $grille = GrilleEmploiDuTemps::lire($this->classe, $this->annee);
        $this->assertSame(['08:00'], array_keys($grille['horaires']));
        $this->assertSame(['09:00' => 15], $grille['recreations']);
    }

    public function test_seules_les_matieres_de_la_classe_sont_proposees_et_acceptees(): void
    {
        $admin = $this->adminComplet(1);
        $session = ['idEcole' => 1, 'timetable_id_classe' => $this->classe, 'timetable_id_annee' => $this->annee];
        $deLaClasse = DB::table('ligneclasse')->where('id_classe', $this->classe)->pluck('id_matiere')->map(fn ($id) => (string) $id)->unique()->sort()->values()->all();
        $autre = (int) DB::table('matiere')->whereNotIn('id_matiere', $deLaClasse)->value('id_matiere');

        // Grille : uniquement les matières de la classe.
        $html = $this->actingAs($admin)->withSession($session)->get('/pedagogie/timetable')->assertOk()->getContent();
        preg_match('#<select name="slots\[Lundi\]\[08:00\]\[id_matiere\]".*?</select>#s', $html, $select);
        preg_match_all('#<option value="(\d+)"#', $select[0], $options);
        $this->assertEqualsCanonicalizing($deLaClasse, array_values(array_unique($options[1])));

        // Enregistrement : une autre matière est refusée (web et mobile), rien n'est créé.
        $this->actingAs($admin)->withSession($session)->post('/pedagogie/timetable/save-grid', [
            'slots' => ['Lundi' => ['08:00' => ['id_matiere' => $autre, 'heure_debut' => '08:00', 'heure_fin' => '09:00']]],
        ])->assertSessionHasErrors('id_matiere');
        $this->withToken($admin->createToken('test')->plainTextToken)->postJson('/api/v1/timetable/save-grid', [
            'id_classe' => $this->classe, 'id_annee' => $this->annee,
            'slots' => ['Lundi' => ['08:00' => ['id_matiere' => $autre, 'heure_debut' => '08:00', 'heure_fin' => '09:00']]],
        ])->assertStatus(422);
        $this->assertSame(0, DB::table('emploi_du_temps')->where('id_classe', $this->classe)->where('id_annee_scolaire', $this->annee)->count());

        // Classe sans matière : aucune matière proposée, et un message.
        DB::table('ligneclasse')->where('id_classe', $this->classe)->delete();
        $this->flushSession();
        $html = $this->actingAs($admin)->withSession($session)->get('/pedagogie/timetable')->assertOk()->getContent();
        preg_match('#<select name="slots\[Lundi\]\[08:00\]\[id_matiere\]".*?</select>#s', $html, $select);
        $this->assertDoesNotMatchRegularExpression('#<option value="\d+"#', $select[0]);
        $this->assertStringContainsString('Aucune matière n\'est attribuée à la classe', $html);
    }

    /** Pause de 2 h à midi : « Pause », le soir reprend après (web, PDF) ; une récréation reste une récréation. */
    public function test_pause_de_midi_avant_le_soir(): void
    {
        $admin = $this->adminComplet(1);
        [$m1, $m2] = $this->matieres;
        GrilleEmploiDuTemps::enregistrer($this->classe, $this->annee,
            ['08:00' => ['debut' => '10:00', 'fin' => '11:00'], '09:00' => ['debut' => '11:00', 'fin' => '12:00'], '10:00' => ['debut' => '14:00', 'fin' => '15:00']],
            ['08:00' => 15, '09:00' => 120]);
        foreach ([['10:00', '11:00', $m1], ['11:00', '12:00', $m2], ['14:00', '15:00', $m1]] as [$debut, $fin, $m]) {
            DB::table('emploi_du_temps')->insert(['id_classe' => $this->classe, 'id_matiere' => $m, 'id_annee_scolaire' => $this->annee, 'jour' => 'Lundi', 'heure_debut' => $debut, 'heure_fin' => $fin]);
        }
        $session = ['idEcole' => 1, 'timetable_id_classe' => $this->classe, 'timetable_id_annee' => $this->annee];

        $html = $this->actingAs($admin)->withSession($session)->get('/pedagogie/timetable')->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'pause-soir" id="recess_row_'), 'une seule pause de midi');
        $this->assertMatchesRegularExpression('#id="recess_title_09_00"[^>]*>\s*PAUSE\s*<#', $html);
        $this->assertMatchesRegularExpression('#id="recess_title_08_00"[^>]*>\s*RÉCRÉATION\s*<#', $html);
        $this->assertStringContainsString('<option value="120" selected>2 h · soir</option>', $html);
        $this->assertTrue(GrilleEmploiDuTemps::estPauseSoir(120));
        $this->assertFalse(GrilleEmploiDuTemps::estPauseSoir(30));

        $pdf = $this->actingAs($admin)->withSession($session)->get('/pedagogie/timetable/download-pdf')->assertOk()->getContent();
        $texte = (new \Smalot\PdfParser\Parser())->parseContent($pdf)->getText();
        $this->assertStringContainsString('LE SOIR REPREND À 14:00', $texte);
        $this->assertStringContainsString('RÉCRÉATION · 15 MIN', $texte);
        $this->assertStringContainsString('EMPLOI DU TEMPS', $texte);
        $this->assertStringContainsString('ANNÉE SCOLAIRE', $texte);
    }

    /** Les 6 modèles de PDF, pour toutes les écoles (web et mobile) ; un modèle inconnu donne celui de la classe. */
    public function test_six_modeles_de_pdf(): void
    {
        $admin = $this->adminComplet(1);
        DB::table('emploi_du_temps')->insert(['id_classe' => $this->classe, 'id_matiere' => $this->matieres[0], 'id_annee_scolaire' => $this->annee, 'jour' => 'Lundi', 'heure_debut' => '08:00', 'heure_fin' => '09:00']);
        $session = ['idEcole' => 1, 'timetable_id_classe' => $this->classe, 'timetable_id_annee' => $this->annee];
        $html = $this->actingAs($admin)->withSession($session)->get('/pedagogie/timetable')->assertOk()->getContent();

        foreach (array_keys(\App\Support\ModelesEdt::MODELES) as $modele) {
            $this->assertStringContainsString('name="modele_edt" value="'.$modele.'"', $html, "modèle $modele proposé");
            $reponse = $this->actingAs($admin)->withSession($session)->get("/pedagogie/timetable/download-pdf?modele=$modele&affichage=1")->assertOk();
            $this->assertStringStartsWith('inline;', $reponse->headers->get('content-disposition'));
            $texte = (new \Smalot\PdfParser\Parser())->parseContent($reponse->getContent())->getText();
            $this->assertStringContainsString($modele === 'bilingue' ? 'TIMETABLE' : 'EMPLOI DU TEMPS', $texte);
        }
        $this->assertStringStartsWith('attachment;', $this->actingAs($admin)->withSession($session)->get('/pedagogie/timetable/download-pdf?modele=inconnu')->assertOk()->headers->get('content-disposition'));

        // Signataire choisi par l'école ; sinon celui de la classe.
        $avecSignataire = $this->actingAs($admin)->withSession($session)->get('/pedagogie/timetable/download-pdf?signataire='.urlencode('Le Censeur'))->assertOk()->getContent();
        $this->assertStringContainsString('Le Censeur', (new \Smalot\PdfParser\Parser())->parseContent($avecSignataire)->getText());
        $parDefaut = $this->actingAs($admin)->withSession($session)->get('/pedagogie/timetable/download-pdf')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/Le (Directeur|Proviseur)/', (new \Smalot\PdfParser\Parser())->parseContent($parDefaut)->getText());
        $this->assertStringContainsString('id="edtSignataire"', $html);

        $this->withToken($admin->createToken('mobile')->plainTextToken)
            ->get("/api/v1/timetable/download-pdf?id_classe={$this->classe}&id_annee={$this->annee}&modele=primaire")
            ->assertOk()->assertHeader('content-type', 'application/pdf');
    }

    /** Même matière et même enseignant sur des heures qui se suivent : une seule case ; une pause coupe la fusion. */
    public function test_cours_consecutifs_fusionnes(): void
    {
        $admin = $this->adminComplet(1);
        [$m1, $m2] = $this->matieres;
        GrilleEmploiDuTemps::enregistrer($this->classe, $this->annee,
            ['08:00' => ['debut' => '08:00', 'fin' => '09:00'], '09:00' => ['debut' => '09:00', 'fin' => '10:00'], '10:00' => ['debut' => '10:15', 'fin' => '11:15']],
            ['09:00' => 15]);
        foreach ([['08:00', '09:00', $m1], ['09:00', '10:00', $m1], ['10:15', '11:15', $m1], ['08:00', '09:00', $m2]] as $i => [$debut, $fin, $m]) {
            DB::table('emploi_du_temps')->insert(['id_classe' => $this->classe, 'id_matiere' => $m, 'id_annee_scolaire' => $this->annee, 'jour' => $i < 3 ? 'Lundi' : 'Mardi', 'heure_debut' => $debut, 'heure_fin' => $fin]);
        }
        $cours = \App\Models\EmploiDuTemps::with(['matiere', 'enseignant'])->where('id_classe', $this->classe)->where('id_annee_scolaire', $this->annee)->get();
        $d = GrilleEmploiDuTemps::disposer($this->classe, $this->annee, $cours);
        $html = view('pdf.timetable', ['selectedClasse' => \App\Models\Classe::find($this->classe), 'selectedAnnee' => \App\Models\AnneeScolaire::find($this->annee), 'ecole' => null,
            'timetable' => $cours->groupBy('jour'), 'recesses' => $d['recreations'], 'jours' => ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi'],
            'heures' => $d['horaires'], 'placement' => $d['placement'], 'modele' => 'classique'])->render();

        // Lundi 8 h – 10 h : une case sur 2 lignes ; 10 h 15 (après la récréation) : une case à part.
        $this->assertSame(1, substr_count($html, 'rowspan="2"'));
        $nom = e(DB::table('matiere')->where('id_matiere', $m1)->value('nom_matiere'));
        $this->assertSame(2, substr_count($html, '<div class="matiere">'.$nom.'</div>'), 'deux cases pour la matière du lundi');
    }
}
