<?php

namespace Tests\Integration;

use App\Models\Classe;
use App\Support\CandidatsDefDonnees;
use Illuminate\Support\Facades\DB;

/** Liste des candidats au DEF : proposition de KalanNet, saisie de l'école, PDF et Excel, cloisonnement. */
class CandidatsDefTest extends IntegrationTestCase
{
    /** @return array{0: \App\Models\User, 1: Classe, 2: int} admin complet, classe d'examen avec élèves, année */
    private function preparer(): array
    {
        $classe = Classe::where('id_classe_officielle', 9)->where('ordreEnseignement', 'fondamentale2')
            ->whereExists(fn ($q) => $q->from('eleve')->whereColumn('eleve.id_classe', 'classe.id_classe')->where('etat_dossier', 0))
            ->whereExists(fn ($q) => $q->from('utilisateurs')->whereColumn('utilisateurs.idEcole', 'classe.idEcole')->where('droit', 'Admin')->where('statut', 1))
            ->first();
        if (!$classe || CandidatsDefDonnees::classes((int) $classe->idEcole)->isEmpty()) {
            $this->markTestSkipped("Aucune classe d'examen du fondamental avec des élèves et un Admin.");
        }
        $annee = (int) DB::table('eleve')->where('id_classe', $classe->id_classe)->where('etat_dossier', 0)->value('id_annee');
        DB::table('abonnements')->where('ecole_id', $classe->idEcole)->update(['fin_at' => now()->addDay()]);

        return [$this->adminComplet((int) $classe->idEcole), $classe, $annee];
    }

    private function en($admin)
    {
        return $this->actingAs($admin)->withSession(['idEcole' => $admin->idEcole]);
    }

    public function test_liste_proposee_puis_completee_et_enregistree(): void
    {
        [$admin, $classe, $annee] = $this->preparer();
        $q = ['classe' => $classe->id_classe, 'annee' => $annee];

        $this->en($admin)->get(route('candidats-def.index', $q))->assertOk()->assertSee('candidat(s)')->assertSee('lignes_json', false);

        $lignes = CandidatsDefDonnees::lignes($classe, $annee);
        $premier = array_key_first($lignes);
        $saisie = [$premier => ['nationalite' => 'Mali', 'prenom_mere' => 'Awa', 'nom_mere' => 'Diarra', 'ajournement' => 'Oui', 'ref_ajournement' => '1234 / 2026', 'option' => 'Arabe'],
            999999999 => ['nationalite' => 'Ailleurs']];
        $this->en($admin)->post(route('candidats-def.store', $q), ['directeur' => 'Le directeur', 'statut_ecole' => 'Privé', 'date_limite' => '2026-12-31', 'lignes_json' => json_encode($saisie)])
            ->assertRedirect(route('candidats-def.index', $q));

        $fiche = DB::table('candidats_def')->where('id_classe', $classe->id_classe)->where('id_annee', $annee)->first();
        $enregistrees = json_decode($fiche->lignes, true);
        $this->assertArrayNotHasKey('999999999', $enregistrees, "un élève étranger à la classe est ignoré");
        $this->assertSame('Diarra', $enregistrees[$premier]['nom_mere']);

        $relue = CandidatsDefDonnees::lignes($classe, $annee, $enregistrees)[$premier];
        $this->assertSame('Oui', $relue['ajournement']);
        $this->assertSame('Arabe', $relue['option']);
        $this->assertNotNull($relue['annee_recrutement'], 'les champs non saisis gardent la proposition');

        // Naissance corrigée : enregistrée (jour sur deux chiffres) ; identité inchangée : pas enregistrée, elle suit la fiche.
        $prenom = $lignes[$premier]['prenom'];
        $mois = $lignes[$premier]['mois'] === '04' ? '6' : '4';
        $this->en($admin)->post(route('candidats-def.store', $q), ['directeur' => 'Le directeur', 'statut_ecole' => 'Privé', 'date_limite' => '2026-12-31',
            'lignes_json' => json_encode([$premier => ['prenom' => $prenom, 'jour' => $lignes[$premier]['jour'] === '05' ? '7' : '5', 'mois' => $mois, 'annee' => '1999', 'lieu' => 'Kita ZT']])])->assertRedirect();
        $enregistree = json_decode(DB::table('candidats_def')->where('id_classe', $classe->id_classe)->where('id_annee', $annee)->value('lignes'), true)[$premier];
        $this->assertSame([$lignes[$premier]['jour'] === '05' ? '07' : '05', str_pad($mois, 2, '0', STR_PAD_LEFT), '1999', 'Kita ZT'], [$enregistree['jour'], $enregistree['mois'], (string) $enregistree['annee'], $enregistree['lieu']]);
        $this->assertArrayNotHasKey('prenom', $enregistree);
        $this->assertSame('Kita ZT', CandidatsDefDonnees::lignes($classe, $annee, json_decode(DB::table('candidats_def')->where('id_classe', $classe->id_classe)->where('id_annee', $annee)->value('lignes'), true))[$premier]['lieu']);
    }

    public function test_pdf_et_excel(): void
    {
        [$admin, $classe, $annee] = $this->preparer();
        $q = ['classe' => $classe->id_classe, 'annee' => $annee];

        $pdf = $this->en($admin)->get(route('candidats-def.fichier', $q));
        $pdf->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $excel = $this->en($admin)->get(route('candidats-def.fichier', $q + ['format' => 'excel']));
        $excel->assertOk();
        $this->assertStringContainsString('.xlsx', (string) $excel->headers->get('Content-Disposition'));
    }

    public function test_valeurs_refusees(): void
    {
        [$admin, $classe, $annee] = $this->preparer();
        $q = ['classe' => $classe->id_classe, 'annee' => $annee];
        $premier = array_key_first(CandidatsDefDonnees::lignes($classe, $annee));

        $this->en($admin)->from(route('candidats-def.index', $q))
            ->post(route('candidats-def.store', $q), ['lignes_json' => json_encode([$premier => ['option' => 'Autre', 'sc_9e' => 15]])])
            ->assertSessionHasErrors(['lignes.'.$premier.'.option', 'lignes.'.$premier.'.sc_9e']);
    }

    public function test_cloisonnement_et_permission(): void
    {
        [$admin, $classe, $annee] = $this->preparer();
        // Une classe d'une autre école n'est jamais choisie : pas de fichier.
        $autre = Classe::where('id_classe_officielle', 9)->where('idEcole', '!=', $classe->idEcole)->value('id_classe');
        if ($autre) {
            $this->en($admin)->get(route('candidats-def.fichier', ['classe' => $autre, 'annee' => $annee]))->assertNotFound();
        }

        DB::table('user_permission')->where('user_id', $admin->idUtilisateur)
            ->where('permission_id', DB::table('permissions')->where('name', 'candidats_def_gerer')->value('id'))->delete();
        $this->en($admin->fresh())->get(route('candidats-def.index'))->assertForbidden();
    }
}
