<?php

namespace Tests\Integration;

use App\Models\Enseignant;
use App\Support\Modulaire\HeuresSupPayees;
use Illuminate\Support\Facades\DB;

/**
 * IFP privé : heures supplémentaires des CDI/CDD payées à part du salaire, semaine par semaine au-delà du volume
 * normal de la carrière. La règle « administration = toutes ses heures comptent » est celle du public : pas ici.
 */
class HeuresSupPayeesTest extends IntegrationTestCase
{
    use PreparationModulaire;

    private function enseignant(string $nom, array $carriere, ?int $taux, ?int $prixHeure = null): Enseignant
    {
        $id = DB::table('enseignants')->insertGetId([
            'nom_prenom_enseignant' => $nom, 'matricule' => 'ZTEST-'.uniqid(), 'telephone_enseignant' => '7'.random_int(1000000, 9999999), 'type_contrat_enseignant' => 'CDI',
            'salaire_enseignant' => 100000, 'salaire_mois_mode' => 12, 'taux_heure_sup' => $taux, 'prix_heure' => $prixHeure,
            'id_ecole' => $this->ecole, 'is_deleted' => 0,
        ]);
        DB::table('enseignants_etp')->insert($carriere + ['id_enseignant' => $id, 'id_ecole' => $this->ecole, 'created_at' => now(), 'updated_at' => now()]);

        return Enseignant::withoutGlobalScopes()->find($id);
    }

    private function emarger(Enseignant $e, string $date, float $heures): void
    {
        DB::table('emargement')->insert([
            'id_enseignant' => $e->id_enseignant, 'id_classe' => $this->classe->id_classe, 'nombre_heure' => (string) $heures,
            'id_anneeScolaire' => DB::table('anneescolaire')->value('id_anneeScolaire'), 'date_emargement' => $date.' 08:00:00',
            'id_ecole' => $this->ecole, 'valide' => 1, 'chapitre' => '',
        ]);
    }

    public function test_semaine_par_semaine_et_paiement_a_part(): void
    {
        DB::table('ecole')->where('idEcole', $this->ecole)->update(['statut' => 'prive']);
        $cdi = $this->enseignant('ZTEST Formateur', ['volume_horaire_normal' => 20], 2000);
        $admin = $this->enseignant('ZTEST Directeur des études', ['administratif' => 1, 'volume_horaire_normal' => 20], null, 1500);

        // Novembre 2026 : semaines des lundis 2, 9, 16, 23 et 30 (celle du 30 va jusqu'au 6 décembre).
        $this->emarger($cdi, '2026-10-28', 30);   // semaine du lundi 26 octobre : pas en novembre
        $this->emarger($cdi, '2026-11-03', 12);
        $this->emarger($cdi, '2026-11-05', 12);   // 24 h : 4 h sup
        $this->emarger($cdi, '2026-11-10', 18);   // 18 h : rien (pas de compensation)
        $this->emarger($cdi, '2026-12-02', 22);   // semaine du lundi 30 novembre : 2 h sup en novembre
        $this->emarger($admin, '2026-11-10', 3);  // privé : la case administration ne change rien

        $calcul = HeuresSupPayees::mois($cdi, 2026, 11);
        $this->assertSame(20.0, $calcul['normal']);
        $this->assertSame(6.0, $calcul['sup']);
        $this->assertSame(12000.0, $calcul['montant']);
        $this->assertCount(5, $calcul['semaines']);
        $this->assertSame(20.0, HeuresSupPayees::mois($admin, 2026, 11)['normal']);
        $this->assertSame(0.0, HeuresSupPayees::mois($admin, 2026, 11)['montant']);
        $this->assertStringNotContainsString('administration', \App\Support\Modulaire\HeuresSupplementaires::statut(\App\Support\Modulaire\CarriereEnseignant::lire($admin->id_enseignant), $admin));

        $page = $this->get('/enseignants/salaires?mois=11&annee=2026&source=emargement&id_enseignant='.$cdi->id_enseignant)->assertOk();
        $page->assertSee('Heures supplémentaires')->assertSee('12 000 F', false)->assertSee('name="type" value="heures_sup"', false);

        $caisse = DB::table('caisse')->where('id_ecole', $this->ecole)->where('status', 1)->value('id_caisse')
            ?? DB::table('caisse')->insertGetId(['libelle' => 'Caisse test', 'reference' => 'ZTEST-CAISSE', 'montant_initial' => 0, 'montant_net' => 0, 'id_ecole' => $this->ecole, 'status' => 1, 'created_at' => now()]);
        DB::table('caisse')->where('id_caisse', $caisse)->update(['montant_net' => 50000]);
        $payer = fn (int $montant) => $this->post(route('enseignants.salaires.pay'), [
            'id_enseignant' => $cdi->id_enseignant, 'mois' => '11', 'annee' => 2026, 'source' => 'emargement',
            'type' => 'heures_sup', 'montant_verse' => $montant, 'date_paiement' => '2026-12-05',
        ]);
        $payer(13000)->assertSessionHasErrors('montant_verse');   // plus que les heures sup dues
        $payer(5000)->assertSessionHasNoErrors();

        $hs = DB::table('salaire')->where('reference', 'SAL-HEURES_SUP-2026-11-'.$cdi->id_enseignant)->first();
        $this->assertSame('heures_sup', $hs->type_paiement);
        $this->assertSame(12000, (int) $hs->montant_a_payer);
        $this->assertSame(5000, (int) DB::table('ligne_salaire')->where('id_salaire', $hs->id_salaire)->sum('montant_verse'));
        $this->assertSame(45000, (int) DB::table('caisse')->where('id_caisse', $caisse)->value('montant_net'));
        // Le salaire fixe reste entier, sur sa propre référence.
        $this->assertFalse(DB::table('ligne_salaire')->join('salaire', 'salaire.id_salaire', '=', 'ligne_salaire.id_salaire')
            ->where('salaire.reference', 'like', 'SAL-MENSUEL-2026-11-'.$cdi->id_enseignant)->exists());
    }

    public function test_ecole_publique_pas_de_paiement_mais_l_administratif_compte_dans_l_etat(): void
    {
        DB::table('ecole')->where('idEcole', $this->ecole)->update(['statut' => 'public']);
        $admin = $this->enseignant('ZTEST Surveillant', ['administratif' => 1], 2000);
        $this->assertFalse(HeuresSupPayees::concerne($admin));

        $this->post(route('enseignants.salaires.pay'), [
            'id_enseignant' => $admin->id_enseignant, 'mois' => '11', 'annee' => 2026, 'source' => 'emargement',
            'type' => 'heures_sup', 'montant_verse' => 1000, 'date_paiement' => '2026-12-05',
        ])->assertSessionHasErrors('type');

        // Dans l'état des heures supplémentaires (public comme privé), son volume normal est nul.
        $this->assertSame(0.0, \App\Support\Modulaire\CarriereEnseignant::volumeNormal(\App\Support\Modulaire\CarriereEnseignant::lire($admin->id_enseignant), $admin));
    }

    public function test_fiche_enseignant_case_administration_au_public_et_taux_au_prive(): void
    {
        DB::table('ecole')->where('idEcole', $this->ecole)->update(['statut' => 'prive']);
        $this->get('/enseignants/create')->assertOk()
            ->assertDontSee('En poste dans l\'administration', false)->assertSee('Taux de l\'heure supplémentaire', false);

        DB::table('ecole')->where('idEcole', $this->ecole)->update(['statut' => 'public']);
        auth()->user()->unsetRelation('ecole');
        \Illuminate\Support\Once::flush();
        $this->get('/enseignants/create')->assertOk()
            ->assertSee('En poste dans l\'administration', false)->assertDontSee('Taux de l\'heure supplémentaire', false);
    }

    public function test_lycee_public_a_la_carriere_et_l_etat_mais_pas_le_lycee_prive(): void
    {
        DB::table('ecole')->where('idEcole', $this->ecole)->update(['formation_modulaire' => false, 'statut' => 'public', 'typeEcole' => 'Secondaire Generale']);
        $admin = $this->enseignant('ZTEST Censeur', ['administratif' => 1, 'volume_horaire_normal' => 18], null);
        $this->assertSame(0.0, \App\Support\Modulaire\CarriereEnseignant::volumeNormal(\App\Support\Modulaire\CarriereEnseignant::lire($admin->id_enseignant), $admin));

        $this->get('/enseignants/create')->assertOk()->assertSee('name="etp[present]"', false)
            ->assertSee('En poste dans l\'administration', false)->assertDontSee('Taux de l\'heure supplémentaire', false);
        $this->get('/enseignants/heures-supplementaires')->assertOk()->assertSee('value="Le Proviseur"', false);
        $this->get('/enseignants')->assertSee(route('enseignants.heures-sup'), false);

        DB::table('ecole')->where('idEcole', $this->ecole)->update(['statut' => 'prive']);
        auth()->user()->unsetRelation('ecole');
        \Illuminate\Support\Once::flush();
        $this->get('/enseignants/create')->assertOk()->assertDontSee('name="etp[present]"', false);
        $this->get('/enseignants/heures-supplementaires')->assertNotFound();
        $this->assertFalse(HeuresSupPayees::ecoleConcernee(\App\Models\Ecole::withoutGlobalScopes()->find($this->ecole)));
    }
}
