<?php

namespace Tests\Integration;

use Illuminate\Support\Facades\DB;

/**
 * Pages Salaires et État de paiement : chaque mois de l'année (septembre à décembre compris) reste
 * sélectionné dans la liste après filtrage, et les heures validées du mois
 * (émargements ou présences) remontent pour un vacataire.
 */
class SalaireMoisTest extends IntegrationTestCase
{
    public function test_chaque_mois_reste_selectionne_et_remonte_ses_heures(): void
    {
        $ligne = DB::table('ligneclasse')->join('classe', 'classe.id_classe', '=', 'ligneclasse.id_classe')
            ->join('utilisateurs', fn ($j) => $j->on('utilisateurs.idEcole', '=', 'classe.idEcole')->where('utilisateurs.droit', 'Admin')->where('utilisateurs.statut', 1))
            ->whereNotNull('ligneclasse.id_enseignants')->select('ligneclasse.*', 'classe.idEcole as ecole')->first();
        if (!$ligne) {
            $this->markTestSkipped('Aucune école avec un Admin et un enseignant affecté.');
        }
        $ecole = (int) $ligne->ecole;
        $admin = $this->adminComplet($ecole);
        // Abonnement en cours (annulé avec la transaction du test), sinon la page renvoie vers Abonnements.
        $offre = DB::table('abonnements')->value('offre_id') ?? DB::table('abonnement_offres')->value('id');
        DB::table('abonnements')->insert(['ecole_id' => $ecole, 'offre_id' => $offre, 'statut' => 'actif',
            'debut_at' => now()->subMonth(), 'fin_at' => now()->addYears(2), 'created_at' => now(), 'updated_at' => now()]);
        $id = (int) $ligne->id_enseignants;
        DB::table('enseignants')->where('id_enseignant', $id)
            ->update(['type_contrat_enseignant' => 'VCT', 'prix_heure' => 1000, 'nombre_heure' => 0, 'id_ecole' => $ecole]);
        DB::table('emargement')->where('id_enseignant', $id)->delete();
        DB::table('presences')->where('id_enseignant', $id)->delete();

        $mois = ['09' => 2, '10' => 3, '11' => 4, '12' => 5, '01' => 6];
        foreach ($mois as $m => $heures) {
            $date = ($m === '01' ? '2027' : '2026').'-'.$m.'-10';
            $idAnnee = (int) DB::table('anneescolaire')->whereNull('id_ecole')->where('date_debut', '<=', $date)->where('date_fin', '>=', $date)->value('id_anneeScolaire');
            DB::table('emargement')->insert(['id_enseignant' => $id, 'id_classe' => $ligne->id_classe, 'id_matiere' => $ligne->id_matiere,
                'chapitre' => 'Test', 'id_lecon' => 0, 'nombre_heure' => $heures, 'id_trimestre' => 1, 'id_anneeScolaire' => $idAnnee, 'date_emargement' => $date, 'id_ecole' => $ecole, 'valide' => 1]);
            DB::table('presences')->insert(['id_enseignant' => $id, 'id_classe' => $ligne->id_classe, 'date_presence' => $date,
                'nombre_heure' => $heures, 'id_trimestre' => 1, 'id_anneeScolaire' => $idAnnee, 'id_ecole' => $ecole, 'valide' => 1]);
        }

        foreach ($mois as $m => $heures) {
            $annee = $m === '01' ? '2027' : '2026';
            foreach (['/enseignants/salaires', '/enseignants/salaires/etat'] as $page)
            foreach (['emargement', 'presence'] as $source) {
                $html = $this->actingAs($admin)->withSession(['idEcole' => $ecole])
                    ->get("$page?mois=$m&annee=$annee&source=$source&id_enseignant=$id");
                $this->assertSame(200, $html->status(), 'Redirigé vers '.$html->headers->get('Location'));
                $html = $html->getContent();

                $this->assertMatchesRegularExpression('/<option value="'.$m.'"\s+selected/', $html, "$page : le mois $m doit rester sélectionné ($source)");
                $this->assertStringContainsString(number_format($heures * 1000, 0, ',', ' '), $html, "$page : montant du mois $m ($source)");
            }
        }
    }
}
