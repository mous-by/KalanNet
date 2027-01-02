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

    /** Application mobile : un enseignant voit ses classes et ses matières seulement, et enregistre ses notes. */
    public function test_saisie_rapide_depuis_le_mobile_pour_un_enseignant(): void
    {
        $ligne = DB::table('utilisateurs as u')->join('ligneclasse as l', 'l.id_enseignants', '=', 'u.id_enseignant')
            ->join('classe as c', 'c.id_classe', '=', 'l.id_classe')->join('eleve as e', 'e.id_classe', '=', 'c.id_classe')
            ->where('u.droit', 'enseignant')->where('u.statut', 1)->where('c.ordreEnseignement', 'fondamentale2')->where('e.etat_dossier', 0)
            ->select('u.idUtilisateur', 'u.idEcole', 'u.id_enseignant', 'c.id_classe', 'e.id_annee')->first();
        if (!$ligne) {
            $this->markTestSkipped('Il faut un compte enseignant avec une classe du Fondamental II et des élèves.');
        }
        DB::table('abonnements')->where('ecole_id', $ligne->idEcole)->update(['statut' => 'actif', 'fin_at' => now()->addDay()]);
        $prof = \App\Models\User::withoutGlobalScopes()->find($ligne->idUtilisateur);
        $ids = DB::table('permissions')->whereIn('name', ['evaluation_apercu', 'evaluation_modification', 'evaluation_creation'])->pluck('id');
        DB::table('user_permission')->where('user_id', $prof->idUtilisateur)->delete();
        DB::table('user_permission')->insert($ids->map(fn ($id) => ['user_id' => $prof->idUtilisateur, 'permission_id' => $id])->all());
        $this->withToken($prof->createToken('test')->plainTextToken);

        $options = $this->getJson('/api/v1/evaluations/saisie-rapide/options')->assertOk()->json();
        $classe = collect($options['classes'])->firstWhere('id_classe', (int) $ligne->id_classe);
        $this->assertNotNull($classe, 'la classe de l\'enseignant est proposée');
        $this->assertContains('t3', array_column($classe['periodes'], 'value'));
        $this->assertContains('m10', array_column($classe['periodes'], 'value'), 'Fondamental II : mois aussi');
        $autres = DB::table('ligneclasse')->whereIn('id_classe', array_column($options['classes'], 'id_classe'))->where('id_enseignants', $ligne->id_enseignant)->distinct()->count('id_classe');
        $this->assertSame($autres, count($options['classes']), 'seulement ses classes');
        $devoir = collect($options['types'])->firstWhere('devoir', true) ?? $this->markTestSkipped('Pas de type « devoir ».');

        DB::table('ligne_evaluation')->where('id_classe', $ligne->id_classe)->where('id_annee_scolaire', $ligne->id_annee)->where('id_trimestre', 3)->where('id_note', $devoir['id_note'])->delete();
        $choix = ['id_classe' => $ligne->id_classe, 'id_annee_scolaire' => $ligne->id_annee, 'id_note' => $devoir['id_note'], 'periode' => 't3', 'rang' => 1];
        $donnees = $this->getJson('/api/v1/evaluations/saisie-rapide/charger?'.http_build_query($choix))->assertOk()->json();
        $siennes = DB::table('ligneclasse')->where('id_classe', $ligne->id_classe)->where('id_enseignants', $ligne->id_enseignant)->pluck('id_matiere')->map(fn ($m) => (int) $m)->all();
        foreach ($donnees['matieres'] as $m) {
            $this->assertContains($m['id_matiere'], $siennes, 'seulement ses matières');
        }
        $m1 = $donnees['matieres'][0];
        $e1 = $m1['eleves'][0]['id_eleve'];
        $this->postJson('/api/v1/evaluations/saisie-rapide', $choix + ['notes' => [$m1['id_matiere'] => [$e1 => '13,5']], 'date_evaluation' => '2026-11-20'])
            ->assertOk()->assertJson(['notes' => 1, 'creees' => 1]);
        $this->assertSame(13.5, (float) DB::table('ligne_evaluation')->where('id_classe', $ligne->id_classe)->where('id_matiere', $m1['id_matiere'])->where('id_eleve', $e1)->where('id_trimestre', 3)->where('id_note', $devoir['id_note'])->value('note'));

        // Une matière d'un autre enseignant : refusée.
        $autre = DB::table('ligneclasse')->where('id_classe', $ligne->id_classe)->where(fn ($q) => $q->where('id_enseignants', '!=', $ligne->id_enseignant)->orWhereNull('id_enseignants'))->value('id_matiere');
        if ($autre) {
            $this->postJson('/api/v1/evaluations/saisie-rapide', $choix + ['notes' => [$autre => [$e1 => '10']]])->assertForbidden();
        }

        // Compte enseignant sans fiche enseignant reliée : aucune classe, aucune matière (jamais toutes).
        DB::table('utilisateurs')->where('idUtilisateur', $prof->idUtilisateur)->update(['id_enseignant' => null]);
        $this->app['auth']->forgetGuards();
        $this->assertSame([], $this->getJson('/api/v1/evaluations/saisie-rapide/options')->assertOk()->json('classes'));
        $this->assertSame([], $this->getJson('/api/v1/evaluations/saisie-rapide/charger?'.http_build_query($choix))->assertOk()->json('matieres'));
    }
}
