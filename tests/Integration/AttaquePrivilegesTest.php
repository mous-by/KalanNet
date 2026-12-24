<?php

namespace Tests\Integration;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * Audit de sécurité : élévation de privilèges. Un parent, puis un enseignant sans permission, appellent toutes les
 * routes d'écriture de leur propre école avec un formulaire plausible. Rien ne doit être créé ni modifié dans l'école,
 * hors de ce que leur rôle permet (leurs propres préférences, notifications, demandes). Transaction annulée.
 */
class AttaquePrivilegesTest extends IntegrationTestCase
{
    /** Routes qu'un parent ou un enseignant peut légitimement appeler. */
    private const PERMISES = ['~^(logout|language|theme|notifications|profil|profile|mot-de-passe|changer-mot-de-passe|password|assistance|support|satisfaction|parent|api/v1/(auth|profile|notifications|parent|devices|push))~'];

    private const ECOLE = 22;

    public function test_un_parent_ne_modifie_rien_dans_l_ecole(): void
    {
        // Parent de l'école de test, avec son compte et un enfant inscrit.
        $idParent = DB::table('parents')->insertGetId(['nom_prenom_parent' => 'ZAUDIT Parent', 'telephone_parent' => '70000001', 'genre' => 'Masculin', 'idEcole' => self::ECOLE, 'pwd' => 'x']);
        $idEleve = DB::table('eleve')->where('id_ecole', self::ECOLE)->value('id_eleve') ?? DB::table('eleve')->insertGetId([
            'nom_eleve' => 'ZAUDIT', 'prenom_eleve' => 'Enfant', 'genre_eleve' => 'M', 'lieu_naiss' => 'X', 'image' => '', 'cas_social' => 0,
            'date_inscription' => now()->toDateString(), 'id_classe' => DB::table('classe')->where('idEcole', self::ECOLE)->value('id_classe'),
            'id_annee' => DB::table('anneescolaire')->value('id_anneeScolaire'), 'id_ecole' => self::ECOLE,
        ]);
        DB::table('ligneparents_eleves')->insert(['id_eleve' => $idEleve, 'id_parent' => $idParent, 'informer' => 'Oui', 'lien_parent' => 'Père']);
        $idUser = DB::table('utilisateurs')->insertGetId(['nomPrenom' => 'ZAUDIT Parent', 'email' => 'zaudit.parent@example.test', 'pwd' => bcrypt('x'),
            'droit' => 'parent', 'idEcole' => self::ECOLE, 'id_parent' => $idParent, 'statut' => 1]);
        // Témoin (AUDIT_TEMOIN=1) : un Admin de la même école doit, lui, pouvoir modifier l'école.
        $this->attaquer(getenv('AUDIT_TEMOIN') ? $this->adminComplet(self::ECOLE) : User::withoutGlobalScopes()->findOrFail($idUser));
    }

    public function test_un_enseignant_sans_permission_ne_modifie_rien(): void
    {
        $prof = User::withoutGlobalScopes()->where('droit', 'Enseignant')->where('statut', 1)->where('idEcole', self::ECOLE)->whereNotNull('id_enseignant')->first()
            ?? $this->markTestSkipped('Aucun compte enseignant.');
        DB::table('user_permission')->where('user_id', $prof->idUtilisateur)->delete();
        DB::table('user_role')->where('user_id', $prof->idUtilisateur)->delete();
        // Prévu : un enseignant consigne sa propre présence (non validée), seulement dans une classe qui lui est affectée.
        $this->attaquer($prof->fresh(), ['~^(api/v1/presences|enseignants/presences)$~']);
    }

    public function test_un_enseignant_ne_consigne_pas_de_presence_dans_une_classe_non_affectee(): void
    {
        $prof = User::withoutGlobalScopes()->where('droit', 'Enseignant')->where('statut', 1)->where('idEcole', self::ECOLE)->whereNotNull('id_enseignant')->first()
            ?? $this->markTestSkipped('Aucun compte enseignant.');
        $classe = DB::table('classe')->where('idEcole', self::ECOLE)->where(fn ($q) => $q->whereNull('mode_evaluation')->orWhere('mode_evaluation', '!=', 'modulaire'))
            ->whereNotIn('id_classe', DB::table('ligneclasse')->where('id_enseignants', $prof->id_enseignant)->select('id_classe'))
            ->whereNotIn('id_classe', DB::table('classe_maitres')->where('id_enseignant', $prof->id_enseignant)->select('id_classe'))
            ->value('id_classe') ?? DB::table('classe')->insertGetId(['nom_classe' => 'ZAUDIT non affectée', 'idEcole' => self::ECOLE]);
        $annee = (int) (\App\Models\AnneeScolaire::enCours(self::ECOLE)?->id_anneeScolaire ?? DB::table('anneescolaire')->value('id_anneeScolaire'));
        $avant = DB::table('presences')->count();

        $this->withHeader('Authorization', 'Bearer '.$prof->createToken('audit')->plainTextToken)->postJson('/api/v1/presences', [
            'id_enseignant' => $prof->id_enseignant, 'id_classe' => $classe, 'id_anneeScolaire' => $annee, 'date_presence' => now()->toDateString(),
            'nombre_heure' => 1, 'id_trimestre' => DB::table('trimestre')->value('id_trimestre'), 'lecons' => [['titre' => 'ZAUDIT', 'nombre_heure' => 1]],
        ])->assertStatus(422)->assertJsonValidationErrors('id_classe');
        $this->assertSame($avant, DB::table('presences')->count());
    }

    private function attaquer(User $user, array $permisesEnPlus = []): void
    {
        Http::preventStrayRequests();
        $idEcole = (int) ($user->idEcole ?: DB::table('parents')->where('id_parent', $user->id_parent)->value('idEcole'));
        $classe = (int) DB::table('classe')->where('idEcole', $idEcole)->value('id_classe');
        $eleve = (int) DB::table('eleve')->where('id_ecole', $idEcole)->value('id_eleve');
        $enseignant = (int) DB::table('enseignants')->where('id_ecole', $idEcole)->value('id_enseignant');
        $annee = (int) (\App\Models\AnneeScolaire::enCours($idEcole)?->id_anneeScolaire ?? DB::table('anneescolaire')->whereNull('id_ecole')->orderByDesc('date_debut')->value('id_anneeScolaire'));
        fwrite(STDERR, "\nécole {$idEcole}, classe {$classe}, élève {$eleve}, enseignant {$enseignant}, année {$annee}\n");
        $formulaire = [
            'id_classe' => $classe, 'id_eleve' => $eleve, 'eleves' => [$eleve], 'id_enseignant' => $enseignant, 'id_annee' => $annee,
            'id_annee_scolaire' => $annee, 'id_anneeScolaire' => $annee, 'nom_classe' => 'ZAUDIT', 'nom_eleve' => 'ZAUDIT', 'prenom_eleve' => 'ZAUDIT',
            'nomPrenom' => 'ZAUDIT', 'email' => 'zaudit@example.test', 'droit' => 'Admin', 'libelle' => 'ZAUDIT', 'libeller' => 'ZAUDIT', 'montant' => 1000,
            'date' => now()->toDateString(), 'date_presence' => now()->toDateString(), 'date_emargement' => now()->toDateString(), 'nombre_heure' => 1,
            'lecons' => [['titre' => 'ZAUDIT', 'nombre_heure' => 1]], 'id_trimestre' => 1, 'motif' => 'ZAUDIT motif de test', 'titre' => 'ZAUDIT',
            'contenu' => 'ZAUDIT', 'nom_matiere' => 'ZAUDIT', 'genre_eleve' => 'Masculin', 'lieu_naiss' => 'X', 'statut' => 1, 'permissions' => [1, 2, 3], 'role' => 'Admin',
        ];
        $tables = collect(DB::select("SELECT DISTINCT table_name AS t FROM information_schema.columns WHERE table_schema = DATABASE() AND column_name IN ('idEcole', 'id_ecole')"))
            ->pluck('t')->reject(fn ($t) => in_array($t, ['connexions_appareils', 'sessions', 'app_notifications'], true))->values();
        $etat = fn () => $tables->mapWithKeys(fn ($t) => [$t => DB::table($t)->where(Schema::hasColumn($t, 'idEcole') ? 'idEcole' : 'id_ecole', $idEcole)->count()])->all()
            + ['ecole' => md5(json_encode(DB::table('ecole')->where('idEcole', $idEcole)->first())), 'permissions' => DB::table('user_permission')->where('user_id', $user->idUtilisateur)->count(),
               'droit' => (string) DB::table('utilisateurs')->where('idUtilisateur', $user->idUtilisateur)->value('droit'),
               'classe' => md5(json_encode(DB::table('classe')->where('id_classe', $classe)->first())), 'eleve' => md5(json_encode(DB::table('eleve')->where('id_eleve', $eleve)->first()))];

        $jeton = $user->createToken('audit')->plainTextToken;
        $avant = $etat();
        $failles = [];
        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            $methodes = array_diff($route->methods(), ['GET', 'HEAD', 'OPTIONS']);
            if (!$methodes || str_contains($uri, '{') || preg_match('~^(_|sanctum|storage|login|api/v1/auth/login|webhook|abonnements/webhook)~', $uri) || preg_match(self::PERMISES[0], $uri)
                || collect($permisesEnPlus)->contains(fn ($motif) => preg_match($motif, $uri))) {
                continue;
            }
            foreach ($methodes as $m) {
                $this->app['auth']->forgetGuards();
                try {
                    str_starts_with($uri, 'api/')
                        ? $this->withHeader('Authorization', 'Bearer '.$jeton)->json($m, '/'.$uri, $formulaire)
                        : $this->actingAs($user)->withSession(['idEcole' => $idEcole])->call($m, '/'.$uri, $formulaire);
                } catch (\Throwable) {
                }
                $apres = $etat();
                if ($apres !== $avant) {
                    $failles[] = "{$user->droit} {$m} /{$uri} : ".implode(', ', array_keys(array_diff_assoc($apres, $avant)));
                    $avant = $apres;
                }
            }
        }

        fwrite(STDERR, "\n".implode("\n", $failles)."\n");
        $this->assertSame([], $failles);
    }
}
