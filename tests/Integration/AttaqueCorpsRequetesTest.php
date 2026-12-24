<?php

namespace Tests\Integration;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * Audit de sécurité : identifiants d'une autre école glissés dans le corps des formulaires. Un Admin de l'école A envoie
 * à chaque route d'écriture un formulaire plausible dont les identifiants (classe, élève, enseignant, matière, caisse…)
 * sont ceux de l'école B. Aucune ligne rattachée à B ne doit apparaître ni changer. Transaction annulée à la fin.
 */
class AttaqueCorpsRequetesTest extends IntegrationTestCase
{
    private const A = 22;

    /** table => colonnes qui pointent vers une ressource d'école */
    private const SURVEILLEES = [
        'emargement' => ['id_classe', 'id_enseignant'], 'presences' => ['id_classe', 'id_enseignant'], 'ligne_evaluation' => ['id_classe', 'id_eleve'],
        'paiement' => ['id_classe', 'id_eleve'], 'inscription' => ['id_eleve'], 'ligne_inscription' => ['id_eleve'], 'reinscription' => ['id_eleve'],
        'decaissement' => ['id_caisse'], 'encaissement' => ['id_caisse'], 'retrait' => ['id_banque'], 'versement' => ['id_banque'],
        'salaire' => ['id_enseignant'], 'ligneclasse' => ['id_classe', 'id_enseignants'], 'emploi_du_temps' => ['id_classe', 'id_enseignant'],
        'ligneparents_eleves' => ['id_eleve', 'id_parent'], 'transfert' => ['id_eleve'], 'planification' => ['id_classe'],
        'controle_eleve' => ['id_eleve'], 'conduite' => ['id_eleve'], 'bulletin' => ['id_eleve'], 'notes_modules' => ['id_eleve'],
        'affectations_modules' => ['id_classe', 'id_enseignant'], 'eleve' => ['id_classe'], 'classe_maitres' => ['id_classe', 'id_enseignant'],
    ];

    public function test_aucun_identifiant_etranger_n_est_accepte_dans_un_formulaire(): void
    {
        // Aucun appel vers l'extérieur (WhatsApp, IA, support) pendant l'attaque.
        \Illuminate\Support\Facades\Http::preventStrayRequests();
        $f = $this->etrangers();
        $annee = (int) (DB::table('anneescolaire')->whereNull('id_ecole')->orderByDesc('date_debut')->value('id_anneeScolaire'));
        $formulaire = [
            'id_classe' => $f['classe'], 'idClasse' => $f['classe'], 'classe' => $f['classe'], 'id_classe_destination' => $f['classe'],
            'id_eleve' => $f['eleve'], 'eleve' => $f['eleve'], 'eleves' => [$f['eleve']], 'ids' => [$f['eleve']], 'id_eleves' => [$f['eleve']],
            'id_enseignant' => $f['enseignant'], 'id_enseignants' => $f['enseignant'], 'enseignant' => $f['enseignant'],
            'id_matiere' => $f['matiere'], 'id_parent' => $f['parent'], 'parents' => [$f['parent']], 'id_caisse' => $f['caisse'], 'id_banque' => $f['banque'],
            'id_planification' => $f['planification'], 'id_annee' => $annee, 'id_annee_scolaire' => $annee, 'id_anneeScolaire' => $annee,
            'date' => now()->toDateString(), 'date_emargement' => now()->toDateString(), 'date_presence' => now()->toDateString(),
            'date_paiement' => now()->toDateString(), 'date_decaissement' => now()->toDateString(), 'date_retrait' => now()->toDateString(),
            'montant' => 1000, 'montant_decaissement' => 1000, 'montant_retrait' => 1000, 'montant_verse' => 1000, 'nombre_heure' => 1,
            'motif' => 'ZAUDIT motif de test', 'motif_decaissement' => 'ZAUDIT', 'motif_retrait' => 'ZAUDIT', 'libelle' => 'ZAUDIT', 'libeller' => 'ZAUDIT',
            'new_lecon_titre' => 'ZAUDIT', 'chapitre' => 'ZAUDIT', 'id_trimestre' => 1, 'jour' => 'Lundi', 'heure_debut' => '08:00', 'heure_fin' => '09:00',
            'lecons' => [['titre' => 'ZAUDIT', 'nombre_heure' => 1]], 'coefficient' => 1, 'mois' => 1, 'annee' => (int) date('Y'), 'source' => 'emargement',
            'nom_eleve' => 'ZAUDIT', 'prenom_eleve' => 'ZAUDIT', 'genre_eleve' => 'Masculin', 'lieu_naiss' => 'X', 'mode_paiement' => 'Espèces',
        ];

        $avant = $this->signature($f);
        $failles = [];
        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            $methodes = array_diff($route->methods(), ['GET', 'HEAD', 'OPTIONS']);
            if (!$methodes || str_contains($uri, '{') || preg_match('~^(_|sanctum|storage|login|logout|api/v1/auth|password|webhook|abonnements/webhook|api/v1/abonnements/webhook)~', $uri)) {
                continue;
            }
            foreach ($methodes as $m) {
                $this->app['auth']->forgetGuards();
                $this->actingAs($this->adminComplet(self::A))->withSession(['idEcole' => self::A]);
                try {
                    $this->call($m, '/'.$uri, $formulaire);
                } catch (\Throwable) {
                }
                $apres = $this->signature($f);
                if ($apres !== $avant) {
                    $diff = array_keys(array_diff_assoc($apres, $avant));
                    $failles[] = "{$m} /{$uri} : ".implode(', ', $diff);
                    $avant = $apres;
                }
            }
        }

        fwrite(STDERR, "\n".implode("\n", $failles)."\n");
        $this->assertSame([], $failles);
    }

    /** Une ressource de chaque sorte, prise dans une autre école que A. */
    private function etrangers(): array
    {
        // Témoin (AUDIT_TEMOIN=1) : les identifiants de l'école A elle-même, pour vérifier que l'attaque atteint bien les écritures.
        $op = getenv('AUDIT_TEMOIN') ? '=' : '!=';
        $un = fn ($t, $cle, $col) => (int) DB::table($t)->whereNotNull($col)->where($col, $op, self::A)->value($cle);

        return [
            'classe' => $un('classe', 'id_classe', 'idEcole'), 'eleve' => $un('eleve', 'id_eleve', 'id_ecole'),
            'enseignant' => $un('enseignants', 'id_enseignant', 'id_ecole'), 'matiere' => $un('matiere', 'id_matiere', 'id_ecole'),
            'parent' => $un('parents', 'id_parent', 'idEcole'), 'caisse' => $un('caisse', 'id_caisse', 'id_ecole'),
            'banque' => $un('banques', 'id_banques', 'id_ecole'),
            'planification' => (int) DB::table('planification')->whereIn('id_classe', DB::table('classe')->where('idEcole', $op, self::A)->select('id_classe'))->value('id_planification'),
        ];
    }

    /**
     * Nouvelles lignes rattachées à une ressource de B (au-delà du plus grand identifiant connu), et état des lignes
     * de B elles-mêmes. Léger : les grandes tables ne sont lues que par leur clé primaire.
     */
    private function signature(array $f): array
    {
        $valeurs = ['id_classe' => $f['classe'], 'id_eleve' => $f['eleve'], 'id_enseignant' => $f['enseignant'], 'id_enseignants' => $f['enseignant'],
            'id_parent' => $f['parent'], 'id_caisse' => $f['caisse'], 'id_banque' => $f['banque']];
        $this->depart ??= collect(self::SURVEILLEES)->keys()->filter(fn ($t) => Schema::hasTable($t))
            ->mapWithKeys(fn ($t) => [$t => [$cle = $this->cle($t), (int) DB::table($t)->max($cle)]])->all();
        $sig = [];
        foreach ($this->depart as $table => [$cle, $max]) {
            foreach (self::SURVEILLEES[$table] as $c) {
                if ($cle && Schema::hasColumn($table, $c)) {
                    $sig["{$table}.{$c}"] = DB::table($table)->where($cle, '>', $max)->where($c, $valeurs[$c])->count();
                }
            }
        }
        $sig['eleve.ligne'] = md5(json_encode(DB::table('eleve')->where('id_eleve', $f['eleve'])->first()));
        $sig['classe.ligne'] = md5(json_encode(DB::table('classe')->where('id_classe', $f['classe'])->first()));
        $sig['enseignant.ligne'] = md5(json_encode(DB::table('enseignants')->where('id_enseignant', $f['enseignant'])->first()));
        $sig['caisse.ligne'] = md5(json_encode(DB::table('caisse')->where('id_caisse', $f['caisse'])->first()));

        return $sig;
    }

    private ?array $depart = null;

    private function cle(string $table): ?string
    {
        $pk = collect(DB::select('SHOW KEYS FROM `'.$table.'` WHERE Key_name = "PRIMARY"'))->pluck('Column_name')->all();

        return count($pk) === 1 ? $pk[0] : null;
    }
}
