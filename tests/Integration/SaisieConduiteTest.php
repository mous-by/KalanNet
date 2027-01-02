<?php

namespace Tests\Integration;

use App\Models\Classe;
use App\Services\Bulletins\CalculBulletin;
use App\Services\ConductNoteService;
use Illuminate\Support\Facades\DB;

/** Saisie des notes de conduite : la note saisie l'emporte sur le calcul des contrôles ; vidée, le calcul reprend. */
class SaisieConduiteTest extends IntegrationTestCase
{
    public function test_saisie_manuelle_puis_retour_au_calcul(): void
    {
        $classe = DB::table('classe as c')->join('eleve as e', 'e.id_classe', '=', 'c.id_classe')
            ->where('c.idEcole', 1)->where('c.ordreEnseignement', 'fondamentale2')->where('e.etat_dossier', 0)
            ->groupBy('c.id_classe', 'e.id_annee', 'c.idEcole')->havingRaw('count(*) >= 2')
            ->select('c.id_classe', 'e.id_annee', 'c.idEcole')->first();
        if (!$classe) {
            $this->markTestSkipped('Il faut une classe du Fondamental II avec deux élèves.');
        }
        [$a, $b] = DB::table('eleve')->where('id_classe', $classe->id_classe)->where('id_annee', $classe->id_annee)->where('etat_dossier', 0)
            ->orderBy('nom_eleve')->orderBy('prenom_eleve')->limit(2)->pluck('id_eleve')->map(fn ($id) => (int) $id)->all();
        DB::table('controle_eleve')->where('id_classe', $classe->id_classe)->where('id_trimestre', 3)->delete();
        DB::table('conduite')->where('id_classe', $classe->id_classe)->where('id_trimestre', 3)->delete();
        // A : 4 points de pénalité -> 14 calculé.
        $idControle = DB::table('controle')->insertGetId(['date_controle' => '2026-04-01 08:00:00', 'alertControle' => 'x', 'type_controle' => 'absence', 'id_emploi_du_temps' => 0, 'id_eleve' => $a, 'penalite_conduite' => 4, 'id_ecole' => $classe->idEcole]);
        DB::table('controle_eleve')->insert(['id_eleve' => $a, 'id_classe' => $classe->id_classe, 'id_matiere' => 0, 'id_annee_scolaire' => $classe->id_annee, 'id_trimestre' => 3, 'id_ecole' => $classe->idEcole, 'date' => '2026-04-01', 'libelle' => 'x', 'heure_debut' => '08:00', 'heure_fin' => '09:00', 'notifier_parent' => 0, 'id_controle' => $idControle]);
        // Un bulletin n'existe qu'avec des notes dans la période : une note de devoir pour A et B au 3e trimestre.
        $idMatiere = DB::table('ligneclasse')->where('id_classe', $classe->id_classe)->value('id_matiere');
        $idEvaluation = DB::table('evaluation')->insertGetId(['libeller' => 'ZZ conduite', 'date_evaluation' => '2026-04-02', 'heure_debut' => '08:00', 'heure_fin' => '09:00']);
        foreach ([$a, $b] as $idEleve) {
            DB::table('ligne_evaluation')->insert(['id_evaluation' => $idEvaluation, 'id_classe' => $classe->id_classe, 'id_matiere' => $idMatiere, 'id_annee_scolaire' => $classe->id_annee, 'id_trimestre' => 3, 'id_note' => 1, 'id_eleve' => $idEleve, 'note' => 12, 'validation_status' => 'valide', 'id_enseignant' => (int) DB::table('enseignants')->where('id_ecole', 1)->value('id_enseignant')]);
        }
        $choix = ['id_classe' => $classe->id_classe, 'id_annee_scolaire' => $classe->id_annee, 'id_trimestre' => 3];
        $this->actingAs($this->adminComplet(1))->withSession(['idEcole' => 1]);
        $conduite = function ($id) use ($classe) {
            CalculBulletin::oublier();

            return CalculBulletin::pour(Classe::withoutGlobalScopes()->find($classe->id_classe), (int) $classe->id_annee, 3, null, 'standard')->pourEleve($id)['note_conduite'] ?? null;
        };

        $this->get('/evaluations')->assertOk()->assertSee('Saisie des notes de conduite')->assertSee('saisieConduiteModal', false);
        $eleves = collect($this->getJson(route('evaluations.saisie-conduite.charger', $choix))->assertOk()->json('eleves'))->keyBy('id_eleve');
        $this->assertSame(['14', 'controles'], [$eleves[$a]['note'], $eleves[$a]['source']]);
        $this->assertSame(['', 'aucune'], [$eleves[$b]['note'], $eleves[$b]['source']]);

        // Saisie : 16 pour A (au lieu de 14 calculé), 12,5 pour B.
        $this->postJson(route('evaluations.saisie-conduite.enregistrer'), $choix + ['notes' => [$a => '16', $b => '12,5']])
            ->assertOk()->assertJson(['enregistrees' => 2]);
        $this->assertSame(16.0, $conduite($a), 'la note saisie l\'emporte sur les contrôles');
        $this->assertSame(12.5, $conduite($b));
        $this->assertSame(16.0, app(ConductNoteService::class)->syncStudent($a, $classe->id_classe, $classe->id_annee, 3, $classe->idEcole), 'un appel d\'épreuve ne la recalcule pas');
        $this->assertSame('manuelle', collect($this->getJson(route('evaluations.saisie-conduite.charger', $choix))->json('eleves'))->firstWhere('id_eleve', $a)['source']);

        // Champ vidé : A revient au calcul (14), B n'a plus de note.
        $this->postJson(route('evaluations.saisie-conduite.enregistrer'), $choix + ['notes' => [$a => '', $b => '']])
            ->assertOk()->assertJson(['automatiques' => 2]);
        $this->assertSame(14.0, $conduite($a));
        $this->assertNull($conduite($b));
        $this->assertFalse(DB::table('conduite')->where('id_classe', $classe->id_classe)->where('id_trimestre', 3)->where('id_eleve', $b)->exists(), 'sans contrôle : pas de 18 inventé');

        // Au-dessus de 20 : refusé ; classe du Fondamental I : pas de conduite.
        $this->postJson(route('evaluations.saisie-conduite.enregistrer'), $choix + ['notes' => [$a => '21']])->assertStatus(422);
        $fondamental1 = DB::table('classe')->where('idEcole', 1)->where('ordreEnseignement', 'fondamentale1')->value('id_classe');
        if ($fondamental1) {
            $this->getJson(route('evaluations.saisie-conduite.charger', ['id_classe' => $fondamental1] + $choix))->assertStatus(422);
        }
    }

    public function test_enseignant_sans_la_permission_de_conduite(): void
    {
        $prof = $this->compte('enseignant');
        $ecole = (int) $prof->idEcole;
        DB::table('abonnements')->where('ecole_id', $ecole)->update(['statut' => 'actif', 'fin_at' => now()->addDay()]);
        $ids = DB::table('permissions')->whereIn('name', ['evaluation_apercu', 'evaluation_modification'])->pluck('id');
        DB::table('user_permission')->where('user_id', $prof->idUtilisateur)->delete();
        DB::table('user_permission')->insert($ids->map(fn ($id) => ['user_id' => $prof->idUtilisateur, 'permission_id' => $id])->all());
        $this->actingAs($prof->fresh())->withSession(['idEcole' => $ecole]);

        // Il saisit ses notes (saisie rapide), mais pas la conduite de toute la classe.
        $this->get('/evaluations')->assertOk()->assertSee('saisieRapideModal', false)->assertDontSee('saisieConduiteModal', false);
        $this->getJson(route('evaluations.saisie-conduite.charger', ['id_classe' => 1, 'id_annee_scolaire' => 1, 'id_trimestre' => 1]))->assertForbidden();

        // Déléguée par l'Admin : le bouton apparaît.
        DB::table('user_permission')->insert(['user_id' => $prof->idUtilisateur, 'permission_id' => DB::table('permissions')->where('name', 'conduite_saisie')->value('id')]);
        $this->actingAs($prof->fresh())->withSession(['idEcole' => $ecole]);
        $this->get('/evaluations')->assertOk()->assertSee('saisieConduiteModal', false);
    }
}
