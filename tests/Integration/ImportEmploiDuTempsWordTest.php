<?php

namespace Tests\Integration;

use App\Http\Middleware\EnsureActiveSubscription;
use App\Models\EmploiDuTemps;
use App\Models\User;
use App\Support\EmploiDuTemps\LectureWord;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Emplois du temps faits sous Word : lecture (blocs de deux heures notés par leurs bornes, cases fusionnées,
 * récréation), import avec choix des classes et des matières, enseignant repris de la classe ; copie vers une autre classe.
 */
class ImportEmploiDuTempsWordTest extends IntegrationTestCase
{
    private int $ecole;

    private User $admin;

    private array $classes = [];

    private array $matieres = [];

    private array $enseignants = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware([EnsureActiveSubscription::class]);
        $this->ecole = (int) User::withoutGlobalScopes()->where('droit', 'Admin')->where('statut', 1)->whereNotNull('idEcole')->value('idEcole');
        if (!$this->ecole) {
            $this->markTestSkipped('Aucun Admin dans la base locale.');
        }
        $this->admin = $this->adminComplet($this->ecole);
        foreach (['Mathématiques', 'Anglais', 'Hist-Geo'] as $nom) {
            $this->matieres[$nom] = (int) DB::table('matiere')->insertGetId(['nom_matiere' => 'ZT '.$nom, 'id_ecole' => $this->ecole]);
        }
        foreach (['A', 'B'] as $k) {
            $this->classes[$k] = (int) DB::table('classe')->insertGetId(['nom_classe' => "97e ZT{$k}", 'ordreEnseignement' => 'fondamentale2', 'idEcole' => $this->ecole]);
            $this->enseignants[$k] = (int) DB::table('enseignants')->insertGetId(['nom_prenom_enseignant' => "ZTEST Prof {$k}", 'telephone_enseignant' => '',
                'matricule' => "ZT-EDT-{$k}", 'id_ecole' => $this->ecole, 'is_deleted' => 0]);
            foreach ($this->matieres as $id) {
                DB::table('ligneclasse')->insert(['id_classe' => $this->classes[$k], 'id_matiere' => $id, 'id_enseignants' => $this->enseignants[$k], 'coefficient' => 1]);
            }
        }
        $this->actingAs($this->admin)->withSession(['idEcole' => $this->ecole]);
    }

    /** Petit .docx : titre, puis tableau Heures × jours, comme les emplois du temps des écoles. */
    private function docx(): string
    {
        $c = fn ($t, $extra = '') => '<w:tc><w:tcPr>'.$extra.'</w:tcPr><w:p><w:r><w:t>'.htmlspecialchars($t).'</w:t></w:r></w:p></w:tc>';
        $debut = '<w:vMerge w:val="restart"/>';
        $suite = '<w:vMerge/>';
        $ligne = fn (...$cases) => '<w:tr>'.implode('', $cases).'</w:tr>';
        $tableau = '<w:tbl>'
            .$ligne($c('HEURES'), $c('LUNDI'), $c('MARDI'), $c('MERCREDI'))
            .$ligne($c('7H 45'), $c('MATH', $debut), $c('ANGLAIS'), $c('H/G', $debut))
            .$ligne($c('9H 45'), $c('', $suite), $c('MATH'), $c('', $suite))
            .$ligne($c('9H 45-10H00'), $c('RECREATION', '<w:gridSpan w:val="3"/>'))
            .$ligne($c('10H00-11H00'), $c('ANGLAIS'), $c('INCONNUE'), $c(''))
            .'</w:tbl>';
        $xml = '<?xml version="1.0" encoding="UTF-8"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
            .'<w:p><w:r><w:t>EMPLOI DU TEMPS DE LA 97ème ANNEE</w:t></w:r></w:p>'.$tableau.'</w:body></w:document>';
        $chemin = tempnam(sys_get_temp_dir(), 'edt').'.docx';
        $zip = new \ZipArchive();
        $zip->open($chemin, \ZipArchive::CREATE);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
        $zip->addFromString('word/document.xml', $xml);
        $zip->close();

        return $chemin;
    }

    public function test_lecture_du_tableau(): void
    {
        $t = LectureWord::lire($this->docx(), 'EDT 97è.docx');
        $this->assertCount(1, $t);
        $this->assertSame([
            ['debut' => '07:45', 'fin' => '08:45', 'recre' => 0],
            ['debut' => '08:45', 'fin' => '09:45', 'recre' => 15],
            ['debut' => '10:00', 'fin' => '11:00', 'recre' => 0],
        ], $t[0]['creneaux']);
        $this->assertSame(['MATH', 'MATH'], [$t[0]['cases']['Lundi'][0], $t[0]['cases']['Lundi'][1]]);
        $this->assertSame('H/G', $t[0]['cases']['Mercredi'][1]);
        $this->assertSame('MATH', $t[0]['cases']['Mardi'][1]);
        $this->assertArrayNotHasKey(2, $t[0]['cases']['Mercredi']);
        $this->assertStringContainsString('97ème', $t[0]['titre']);
    }

    public function test_import_avec_verification(): void
    {
        $fichier = new UploadedFile($this->docx(), 'EDT 97è 2026.docx', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', null, true);
        $annee = (int) DB::table('anneescolaire')->value('id_anneeScolaire');
        $this->post('/pedagogie/timetable/import', ['fichiers' => [$fichier], 'id_annee' => $annee])->assertRedirect(route('pedagogie.timetable.import.apercu'));

        $apercu = $this->get('/pedagogie/timetable/import/apercu')->assertOk()->assertSee('97e ZTA')->assertSee('INCONNUE');
        // Les deux classes « 97e » sont devinées et cochées.
        $apercu->assertSee('name="classes[0][]" value="'.$this->classes['A'].'" id="c0-'.$this->classes['A'].'" checked', false);

        $m = fn ($l) => base64_encode($l);
        $this->post('/pedagogie/timetable/import/enregistrer', [
            'classes' => [0 => [$this->classes['A']]],
            'matieres' => [$m('MATH') => $this->matieres['Mathématiques'], $m('ANGLAIS') => $this->matieres['Anglais'], $m('H/G') => $this->matieres['Hist-Geo'], $m('INCONNUE') => ''],
        ])->assertRedirect(route('pedagogie.timetable.import'))->assertSessionHas('resultats_edt');

        $cours = EmploiDuTemps::where('id_classe', $this->classes['A'])->where('id_annee_scolaire', $annee)->get();
        $this->assertCount(7, $cours);
        $this->assertSame([$this->enseignants['A']], $cours->pluck('id_enseignant')->unique()->values()->all());
        $lundi = $cours->where('jour', 'Lundi')->sortBy('heure_debut')->values();
        $this->assertSame(['07:45:00', '08:45:00', '10:00:00'], $lundi->pluck('heure_debut')->map(fn ($h) => (string) $h)->all());
        $grille = DB::table('emploi_du_temps_grilles')->where('id_classe', $this->classes['A'])->where('id_annee_scolaire', $annee)->first();
        // Récréation de 15 min après la 2e ligne de la grille (clé « 09:00 » = 2e ligne, pas l'heure).
        $this->assertSame(['09:00' => 15], json_decode($grille->recreations, true));
        $this->assertSame(['debut' => '07:45', 'fin' => '08:45'], json_decode($grille->horaires, true)['08:00']);

        // Copie vers la classe B : ses propres enseignants ; sans « Remplacer », une classe qui a déjà un emploi du temps est laissée.
        $this->post('/pedagogie/timetable/copier', ['id_classe' => $this->classes['A'], 'id_annee' => $annee, 'cibles' => [$this->classes['B']]])->assertSessionHas('resultats_edt');
        $copie = EmploiDuTemps::where('id_classe', $this->classes['B'])->where('id_annee_scolaire', $annee)->get();
        $this->assertCount(7, $copie);
        $this->assertSame([$this->enseignants['B']], $copie->pluck('id_enseignant')->unique()->values()->all());

        $r = $this->post('/pedagogie/timetable/copier', ['id_classe' => $this->classes['A'], 'id_annee' => $annee, 'cibles' => [$this->classes['B']]]);
        $this->assertNotNull(session('resultats_edt')[0]['saute']);
        // Enseignants par matière, en une fois : tous les cours de la matière ; un enseignant d'une autre école est refusé.
        $autre = (int) DB::table('enseignants')->insertGetId(['nom_prenom_enseignant' => 'ZTEST Prof C', 'telephone_enseignant' => '',
            'matricule' => 'ZT-EDT-C', 'id_ecole' => $this->ecole, 'is_deleted' => 0]);
        $ailleurs = (int) DB::table('enseignants')->insertGetId(['nom_prenom_enseignant' => 'ZTEST Prof X', 'telephone_enseignant' => '',
            'matricule' => 'ZT-EDT-X', 'id_ecole' => $this->ecole + 100000, 'is_deleted' => 0]);
        $this->withSession(['timetable_id_classe' => $this->classes['A'], 'timetable_id_annee' => $annee])
            ->get('/pedagogie/timetable')->assertOk()->assertSee('Enseignants par matière')->assertSee('name="enseignants['.$this->matieres['Mathématiques'].']"', false);
        $this->post('/pedagogie/timetable/enseignants', ['id_classe' => $this->classes['A'], 'id_annee' => $annee, 'dans_la_classe' => 1,
            'enseignants' => [$this->matieres['Mathématiques'] => $autre, $this->matieres['Anglais'] => $ailleurs, $this->matieres['Hist-Geo'] => '']])
            ->assertSessionHas('success');
        $cours = EmploiDuTemps::where('id_classe', $this->classes['A'])->where('id_annee_scolaire', $annee)->get();
        $this->assertSame([$autre], $cours->where('id_matiere', $this->matieres['Mathématiques'])->pluck('id_enseignant')->unique()->values()->all());
        $this->assertSame([$this->enseignants['A']], $cours->where('id_matiere', '!=', $this->matieres['Mathématiques'])->pluck('id_enseignant')->unique()->values()->all());
        $this->assertSame($autre, (int) DB::table('ligneclasse')->where('id_classe', $this->classes['A'])->where('id_matiere', $this->matieres['Mathématiques'])->value('id_enseignants'));
        $this->assertSame($this->enseignants['B'], (int) DB::table('ligneclasse')->where('id_classe', $this->classes['B'])->where('id_matiere', $this->matieres['Mathématiques'])->value('id_enseignants'));
    }

    /** PDF d'emploi du temps (vrai texte, comme un PDF exporté de Word), fait avec dompdf. */
    private function pdf(): string
    {
        $html = '<html><body style="font-family: DejaVu Sans; font-size: 11pt">'
            .'<p style="text-align:center">EMPLOI DU TEMPS DE LA 97<sup>ème</sup> ANNEE</p>'
            .'<table border="1" style="width:100%; border-collapse: collapse; text-align:center">'
            .'<tr><td>HEURES</td><td>LUNDI</td><td>MARDI</td><td>MERCREDI</td></tr>'
            .'<tr><td>08h00-08h30</td><td>Math</td><td>Anglais</td><td>Math</td></tr>'
            .'<tr><td>O8h30-0900</td><td>Anglais</td><td>Math</td><td>H/G</td></tr>'
            .'<tr><td>09h00-09h10</td><td colspan="3">RECREATION</td></tr>'
            .'<tr><td>09h10-09h40</td><td colspan="3">MATHEMATIQUES</td></tr>'
            .'</table></body></html>';
        $chemin = tempnam(sys_get_temp_dir(), 'edt').'.pdf';
        file_put_contents($chemin, \Barryvdh\DomPDF\Facade\Pdf::loadHTML($html)->setPaper('a4', 'landscape')->output());

        return $chemin;
    }

    public function test_lecture_pdf(): void
    {
        $t = \App\Support\EmploiDuTemps\LecturePdf::lire($this->pdf(), 'EDT.pdf');
        $this->assertCount(1, $t);
        $this->assertSame([
            ['debut' => '08:00', 'fin' => '08:30', 'recre' => 0],
            ['debut' => '08:30', 'fin' => '09:00', 'recre' => 10],
            ['debut' => '09:10', 'fin' => '09:40', 'recre' => 0],
        ], $t[0]['creneaux']);
        $this->assertSame(['Math', 'Anglais', 'MATHEMATIQUES'], array_values($t[0]['cases']['Lundi']));
        $this->assertSame('H/G', $t[0]['cases']['Mercredi'][1]);
        $this->assertSame('MATHEMATIQUES', $t[0]['cases']['Mardi'][2]);
        $this->assertSame([$this->classes['A'], $this->classes['B']],
            app(\App\Services\EmploiDuTemps\ImportEmploiDuTemps::class)->classesDevinees('EDT.pdf', $t[0]['titre'], app(\App\Services\EmploiDuTemps\ImportEmploiDuTemps::class)->classes($this->ecole)));

        // Par l'écran d'import, comme un fichier Word.
        $fichier = new UploadedFile($this->pdf(), 'EDT 97e.pdf', 'application/pdf', null, true);
        $this->post('/pedagogie/timetable/import', ['fichiers' => [$fichier], 'id_annee' => (int) DB::table('anneescolaire')->value('id_anneeScolaire')])
            ->assertRedirect(route('pedagogie.timetable.import.apercu'));
        $this->get('/pedagogie/timetable/import/apercu')->assertOk()->assertSee('MATHEMATIQUES');
    }

    public function test_reserve_a_qui_gere_les_emplois_du_temps(): void
    {
        $enseignant = User::withoutGlobalScopes()->where('droit', 'enseignant')->where('statut', 1)->first();
        if (!$enseignant) {
            $this->markTestSkipped('Aucun compte enseignant.');
        }
        $this->actingAs($enseignant)->get('/pedagogie/timetable/import')->assertForbidden();
    }
}
