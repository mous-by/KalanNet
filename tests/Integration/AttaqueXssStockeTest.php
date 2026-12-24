<?php

namespace Tests\Integration;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Route;

/**
 * Audit de sécurité : XSS stocké. Des noms piégés (élève, parent, classe, enseignant, école) sont enregistrés, puis
 * toutes les pages web de l'école sont ouvertes par l'Admin : la charge ne doit jamais ressortir telle quelle dans le
 * HTML (balise exécutable). Transaction annulée.
 */
class AttaqueXssStockeTest extends IntegrationTestCase
{
    private const ECOLE = 22;

    /** Casse à la fois un attribut (guillemets), le texte (balise) et un bloc script (fermeture). */
    private const CHARGE = '"\'></script><b zx5>';

    private const BRUTE = '<b zx5>';

    public function test_aucune_page_ne_rend_un_nom_piege_sans_l_echapper(): void
    {
        Http::preventStrayRequests();
        $piege = fn (string $base) => $base.self::CHARGE;
        $classe = (int) DB::table('classe')->where('idEcole', self::ECOLE)->value('id_classe');
        $annee = (int) (\App\Models\AnneeScolaire::enCours(self::ECOLE)?->id_anneeScolaire ?? DB::table('anneescolaire')->value('id_anneeScolaire'));
        $enseignant = (int) DB::table('enseignants')->where('id_ecole', self::ECOLE)->value('id_enseignant');

        DB::table('classe')->where('id_classe', $classe)->update(['nom_classe' => $piege('Classe')]);
        DB::table('enseignants')->where('id_enseignant', $enseignant)->update(['nom_prenom_enseignant' => $piege('Prof')]);
        DB::table('ecole')->where('idEcole', self::ECOLE)->update(['nomEcole' => $piege('Ecole')]);
        $eleve = DB::table('eleve')->insertGetId([
            'nom_eleve' => $piege('Nom'), 'prenom_eleve' => $piege('Prenom'), 'genre_eleve' => 'M', 'lieu_naiss' => $piege('Lieu'), 'image' => '',
            'cas_social' => 0, 'date_inscription' => now()->toDateString(), 'id_classe' => $classe, 'id_annee' => $annee, 'id_ecole' => self::ECOLE,
        ]);
        $parent = DB::table('parents')->insertGetId(['nom_prenom_parent' => $piege('Parent'), 'telephone_parent' => '70000002', 'genre' => 'Masculin', 'idEcole' => self::ECOLE, 'pwd' => 'x']);
        DB::table('ligneparents_eleves')->insert(['id_eleve' => $eleve, 'id_parent' => $parent, 'informer' => 'Oui', 'lien_parent' => 'Père']);

        $ids = ['eleve' => $eleve, 'eleves' => $eleve, 'classes' => $classe, 'classe' => $classe, 'enseignants' => $enseignant, 'parents' => $parent];
        $admin = $this->adminComplet(self::ECOLE);
        $failles = [];
        $vues = 0;
        $echappees = 0;
        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            if (!in_array('GET', $route->methods(), true) || str_starts_with($uri, 'api/') || preg_match('~^(_|sanctum|storage|up$|logout)~', $uri)) {
                continue;
            }
            // Paramètre d'une ressource connue : remplacé par la ligne piégée ; sinon la route est ignorée.
            $url = preg_replace_callback('~([a-z\-_]+)/\{\w+\??\}~', fn ($m) => isset($ids[$m[1]]) ? $m[1].'/'.$ids[$m[1]] : $m[0], $uri);
            if (str_contains($url, '{')) {
                continue;
            }
            $this->app['auth']->forgetGuards();
            try {
                $r = $this->actingAs($admin)->withSession(['idEcole' => self::ECOLE])->get('/'.$url);
            } catch (\Throwable) {
                continue;
            }
            if (!str_contains((string) $r->headers->get('content-type'), 'html')) {
                continue;
            }
            $vues++;
            $corps = (string) $r->getContent();
            $echappees += (int) str_contains($corps, e(self::BRUTE));
            if (str_contains($corps, self::BRUTE)) {
                $failles[] = "GET /{$url} : charge non échappée";
            }
        }

        fwrite(STDERR, "\n{$vues} pages HTML ouvertes, charge affichée échappée sur {$echappees}\n".implode("\n", $failles)."\n");
        $this->assertGreaterThan(50, $vues);
        $this->assertGreaterThan(5, $echappees, 'Témoin : les noms piégés devraient apparaître (échappés) sur plusieurs pages.');
        $this->assertSame([], $failles);
    }
}
