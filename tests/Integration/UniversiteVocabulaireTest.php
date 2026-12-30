<?php

namespace Tests\Integration;

use App\Models\Ecole;
use App\Support\Universite\Vocabulaire;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Once;

/** Enseignement supérieur : « étudiant » et « année universitaire » à la place d'« élève » et d'« année scolaire ». */
class UniversiteVocabulaireTest extends IntegrationTestCase
{
    private int $ecole;

    protected function setUp(): void
    {
        parent::setUp();
        $ids = DB::table('utilisateurs')->where('droit', 'Admin')->where('statut', 1)->orderBy('idEcole')->limit(300)->pluck('idEcole');
        foreach ($ids as $id) {
            if (!\App\Support\SubscriptionGate::isBlocked((int) $id)) {
                $this->ecole = (int) $id;
                break;
            }
        }
        if (!isset($this->ecole)) {
            $this->markTestSkipped('Aucune école avec Admin et abonnement en cours.');
        }
    }

    private function typer(?string $type): void
    {
        DB::table('ecole')->where('idEcole', $this->ecole)->update(['typeEcole' => $type]);
        Once::flush();
        $this->actingAs($this->adminComplet($this->ecole))->withSession(['idEcole' => $this->ecole]);
        auth()->user()->unsetRelation('ecole');
    }

    public function test_remplacement_des_mots(): void
    {
        $this->assertSame('Liste des étudiants', Vocabulaire::remplacer('Liste des élèves'));
        $this->assertSame('Une étudiante, cette étudiante, un étudiant', Vocabulaire::remplacer('Une élève, cette élève, un élève'));
        $this->assertSame('ÉTUDIANTS — Étudiant — Étudiants', Vocabulaire::remplacer('ÉLÈVES — Élève — Elèves'));
        $this->assertSame('Année universitaire, ANNÉE UNIVERSITAIRE, Année Universitaire, années universitaires',
            Vocabulaire::remplacer('Année scolaire, ANNÉE SCOLAIRE, Année Scolaire, années scolaires'));
        // Les adresses, les noms de champs et les mots qui contiennent « élève » ne bougent pas.
        $this->assertSame('<a href="/eleves" name="eleve_id">relève, élèvent</a>', Vocabulaire::remplacer('<a href="/eleves" name="eleve_id">relève, élèvent</a>'));
        $this->assertSame(['a' => 'étudiant', 'b' => [2, 'Année universitaire']], Vocabulaire::remplacerDonnees(['a' => 'élève', 'b' => [2, 'Année scolaire']]));
    }

    public function test_pages_et_pdf_d_un_etablissement_superieur(): void
    {
        $this->typer(Ecole::TYPE_SUPERIEUR);
        $this->assertTrue(Vocabulaire::actif());

        $page = $this->get('/dashboard')->assertOk()->getContent();
        $this->assertDoesNotMatchRegularExpression('/élève|Élève|ÉLÈVE/u', strip_tags($page));
        $this->assertStringContainsString('tudiant', $page);

        $pdf = Pdf::loadHTML('<p>Liste des élèves — Année scolaire</p>');
        $this->assertInstanceOf(\App\Support\Universite\PdfVocabulaire::class, $pdf);
        $this->assertStringContainsString('Liste des étudiants — Année universitaire', $pdf->getDomPDF()->getDom()->textContent);
        $this->assertStringStartsWith('%PDF', $pdf->output());
    }

    public function test_designation_de_l_etablissement(): void
    {
        $this->assertSame('Nom de la faculté', Vocabulaire::libelles(Ecole::DESIGNATIONS['faculte'])['configuration']['eco_modal_nom_label']);
        $this->assertSame('Nom de l’institut supérieur', Vocabulaire::libelles(Ecole::DESIGNATIONS['institut'])['configuration']['eco_modal_nom_label']);

        $this->typer(Ecole::TYPE_SUPERIEUR);
        DB::table('ecole')->where('idEcole', $this->ecole)->update(['designation_superieur' => 'faculte']);
        $page = $this->get('/configuration/ecoles')->assertOk()->getContent();
        $this->assertStringContainsString('Fiche de la faculté', $page);
        $this->assertSame('Nom de la faculté', __('configuration.eco_modal_nom_label'));
        $this->assertStringNotContainsString('Gestion des écoles', $page);
    }

    public function test_un_autre_etablissement_garde_son_vocabulaire(): void
    {
        $this->typer('Secondaire Général');
        $this->assertFalse(Vocabulaire::actif());

        $page = $this->get('/dashboard')->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/élève|Élève|ÉLÈVE/u', $page);
        $this->assertStringContainsString('Gestion des écoles', $this->get('/configuration/ecoles')->assertOk()->getContent());
        $this->assertStringContainsString('Liste des élèves', Pdf::loadHTML('<p>Liste des élèves</p>')->getDomPDF()->getDom()->textContent);
    }
}
