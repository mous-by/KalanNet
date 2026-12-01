<?php

namespace Tests\Integration;

use App\Models\Note;
use Illuminate\Support\Facades\DB;

/** Saisie rapide des notes : toutes les matières d'une classe à la suite, évaluation créée puis complétée sans doublon. */
class SaisieRapideNotesTest extends IntegrationTestCase
{
    public function test_saisie_de_toutes_les_matieres_puis_reprise(): void
    {
        $classe = DB::table('classe as c')->join('eleve as e', 'e.id_classe', '=', 'c.id_classe')
            ->join('ligneclasse as l', 'l.id_classe', '=', 'c.id_classe')
            ->where('c.idEcole', 1)->where('c.ordreEnseignement', 'fondamentale2')->where('e.etat_dossier', 0)
            ->whereNotNull('l.id_enseignants')
            ->groupBy('c.id_classe', 'e.id_annee')->havingRaw('count(distinct l.id_matiere) >= 2')
            ->select('c.id_classe', 'e.id_annee')->first();
        if (!$classe) {
            $this->markTestSkipped('Il faut une classe du Fondamental II avec élèves et deux matières attribuées.');
        }
        $this->actingAs($this->adminComplet(1))->withSession(['idEcole' => 1]);
        $devoir = Note::where('typeNote', 'devoir')->first() ?? $this->markTestSkipped('Pas de type « devoir » dans l\'école 1.');
        $sur = (float) ($devoir->valeur ?: 20);
        // Période propre au test : aucune évaluation de ce devoir ce trimestre pour la classe.
        DB::table('ligne_evaluation')->where('id_classe', $classe->id_classe)->where('id_annee_scolaire', $classe->id_annee)->where('id_trimestre', 3)->where('id_note', $devoir->id_note)->delete();
        $choix = ['id_classe' => $classe->id_classe, 'id_annee_scolaire' => $classe->id_annee, 'id_note' => $devoir->id_note, 'periode' => 't3', 'rang' => 2];

        $this->get('/evaluations')->assertOk()->assertSee('Saisie rapide des notes')->assertSee('saisieRapideModal', false);

        $donnees = $this->getJson(route('evaluations.saisie-rapide.charger', $choix))->assertOk()->json();
        $this->assertGreaterThanOrEqual(2, count($donnees['matieres']));
        [$m1, $m2] = $donnees['matieres'];
        $this->assertNull($m1['id_evaluation']);
        $e1 = $m1['eleves'][0]['id_eleve'];

        // Première matière : une note ; deuxième : vide (pas touchée).
        $notes = [$m1['id_matiere'] => [$e1 => '12,5'], $m2['id_matiere'] => array_fill_keys(array_column($m2['eleves'], 'id_eleve'), '')];
        $this->postJson(route('evaluations.saisie-rapide.enregistrer'), $choix + ['notes' => $notes, 'date_evaluation' => '2026-11-20'])
            ->assertOk()->assertJson(['matieres' => 1, 'notes' => 1, 'creees' => 1]);
        $ligne = DB::table('ligne_evaluation')->where('id_classe', $classe->id_classe)->where('id_matiere', $m1['id_matiere'])->where('id_eleve', $e1)->where('id_trimestre', 3)->where('id_note', $devoir->id_note)->first();
        $this->assertSame(12.5, (float) $ligne->note);
        $this->assertSame('Devoir 2 - 3 trimestre', DB::table('evaluation')->where('id_evaluation', $ligne->id_evaluation)->value('libeller'));
        $this->assertSame(count($m1['eleves']), DB::table('ligne_evaluation')->where('id_evaluation', $ligne->id_evaluation)->count(), 'une ligne par élève');

        // Reprise : l'évaluation existe, la note s'affiche ; on corrige sans créer de doublon.
        $repris = $this->getJson(route('evaluations.saisie-rapide.charger', $choix))->json('matieres.0');
        $this->assertSame((int) $ligne->id_evaluation, $repris['id_evaluation']);
        $this->assertSame('12,5', $repris['eleves'][0]['note']);
        $this->postJson(route('evaluations.saisie-rapide.enregistrer'), $choix + ['notes' => [$m1['id_matiere'] => [$e1 => '14']]])
            ->assertOk()->assertJson(['creees' => 0]);
        $this->assertSame(14.0, (float) DB::table('ligne_evaluation')->where('id_ligneEvaluation', $ligne->id_ligneEvaluation)->value('note'));

        // Barème dépassé : refusé.
        $this->postJson(route('evaluations.saisie-rapide.enregistrer'), $choix + ['notes' => [$m1['id_matiere'] => [$e1 => (string) ($sur + 1)]]])->assertStatus(422);
        // Période qui n'existe pas (juillet, pas de cours) : refusée.
        $this->getJson(route('evaluations.saisie-rapide.charger', ['periode' => 'm7'] + $choix))->assertStatus(422);
    }
}
