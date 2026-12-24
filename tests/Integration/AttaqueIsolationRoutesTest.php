<?php

namespace Tests\Integration;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/**
 * Audit de sécurité : scanner d'isolation. Un Admin (toutes permissions) de l'école A appelle chaque route à identifiant
 * avec les identifiants d'une école B. Une lecture qui renvoie les données de B, ou une écriture qui modifie une ligne
 * de B, est une faille. Tout se passe dans une transaction annulée.
 */
class AttaqueIsolationRoutesTest extends IntegrationTestCase
{
    private const A = 22;
    private const B = 29;

    /** segment d'URL ou nom de paramètre => [table, clé] */
    private const RESSOURCES = [
        'classes' => ['classe', 'id_classe'], 'idClasse' => ['classe', 'id_classe'], 'cohortes' => ['classe', 'id_classe'],
        'eleves' => ['eleve', 'id_eleve'], 'eleve' => ['eleve', 'id_eleve'],
        'enseignants' => ['enseignants', 'id_enseignant'], 'utilisateurs' => ['utilisateurs', 'idUtilisateur'],
        'parents' => ['parents', 'id_parent'], 'filieres' => ['filieres', 'id_filiere'],
        'evaluations' => ['evaluation', 'id_evaluation'], 'presences' => ['presences', 'id_presence'],
        'emargements' => ['emargement', 'id_emargement'], 'timetable' => ['emploi_du_temps', 'id'],
        'planifications' => ['planification', 'id_planification'], 'types-notes' => ['note', 'id_note'],
        'status-controles' => ['controle', 'id_controle'], 'matieres' => ['matiere', 'id_matiere'],
        'domaines' => ['domaines', 'id_domaine'], 'transferts' => ['transfert', 'id_transfert'],
        'decaissements' => ['decaissement', 'id_decaissement'], 'filiere' => ['filieres', 'id_filiere'], 'retraits' => ['retrait', 'id_retrait'],
        'banques' => ['banques', 'id_banques'], 'cycles' => ['cycles_formation', 'id_cycle'], 'modules' => ['modules_formation', 'id_module'],
        'module' => ['modules_formation', 'id_module'], 'anciens' => ['anciens_apprenants', 'id_ancien'],
        'bulletins' => ['bulletin', 'id_bulletin'], 'annees' => ['anneescolaire', 'id_anneeScolaire'],
        'programmes' => ['programme_classes', 'id_programme_classe'], 'experiences' => ['enseignant_experiences', 'id_experience'],
        'experience' => ['enseignant_experiences', 'id_experience'], 'paiements' => ['paiement', 'id_paiement'],
        'notifications' => ['app_notifications', 'id'], 'annonces' => ['annonces_admin_gestionnaire', 'id_annonce'],
    ];

    private const CONSTANTES = ['type' => 'notes', 'piece' => 'sujet', 'format' => 'pdf', 'sorte' => 'sans', 'locale' => 'fr', 'provider' => 'x'];

    public function test_aucune_route_ne_franchit_la_frontiere_des_ecoles(): void
    {
        $this->scanner(false);
    }

    public function test_aucune_route_api_ne_franchit_la_frontiere_des_ecoles(): void
    {
        $this->scanner(true);
    }

    private function scanner(bool $api): void
    {
        $jeton = $api ? $this->adminComplet(self::A)->createToken('audit')->plainTextToken : null;
        $this->app['auth']->forgetGuards();
        if (!$api) {
            $this->actingAs($this->adminComplet(self::A))->withSession(['idEcole' => self::A]);
        }
        $failles = [];
        $ids = [];
        $journal = [];

        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            if (!str_contains($uri, '{') || str_starts_with($uri, 'api/') !== $api || preg_match('~^(_|sanctum|storage|up$)~', $uri)) {
                continue;
            }
            [$url, $cible] = $this->remplir($uri, $ids);
            if ($url === null) {
                continue;
            }
            foreach (array_diff($route->methods(), ['HEAD', 'OPTIONS']) as $methode) {
                $avant = $cible ? $this->ligne($cible) : null;
                try {
                    $r = $api
                        ? $this->withHeader('Authorization', 'Bearer '.$jeton)->json($methode, '/'.$url, [])
                        : $this->call($methode, '/'.$url, ['_token' => csrf_token()]);
                } catch (\Throwable $e) {
                    continue;
                }
                $statut = $r->getStatusCode();
                $journal[] = "{$statut} {$methode} /{$url}".($cible ? " [{$cible[0]}#{$cible[2]}]" : '');
                if ($cible && $methode !== 'GET') {
                    $apres = $this->ligne($cible);
                    if ($avant != $apres) {
                        $failles[] = "{$methode} /{$url} a modifié {$cible[0]}#{$cible[2]} ({$statut})";
                    }
                } elseif ($methode === 'GET' && $statut === 200 && $cible) {
                    $type = (string) $r->headers->get('content-type');
                    $corps = str_contains($type, 'pdf') || str_contains($type, 'spreadsheet') ? null : (string) $r->getContent();
                    if ($corps === null || ($cible[3] !== '' && (str_contains($corps, e($cible[3])) || str_contains($corps, trim(json_encode($cible[3]), '"'))))) {
                        $failles[] = "GET /{$url} renvoie {$type} pour {$cible[0]}#{$cible[2]} de l'école B";
                    }
                }
                $this->app['auth']->forgetGuards();
                if (!$api) {
                    $this->actingAs($this->adminComplet(self::A))->withSession(['idEcole' => self::A]);
                }
            }
        }

        if (getenv('SCAN_JOURNAL')) {
            file_put_contents(getenv('SCAN_JOURNAL').($api ? '.api' : ''), implode("\n", $journal));
        }
        fwrite(STDERR, "\n".implode("\n", $failles)."\n");
        $this->assertSame([], $failles);
    }

    /** @return array{0: ?string, 1: ?array} URL remplie, et [table, clé, id, libellé] de la ressource de l'école B */
    private function remplir(string $uri, array &$ids): array
    {
        $cible = null;
        $url = preg_replace_callback('~(?:([a-z\-_]+)/)?\{(\w+)\??\}~', function ($m) use (&$cible, &$ids) {
            [$segment, $param] = [$m[1] ?? '', $m[2]];
            if (isset(self::CONSTANTES[$param])) {
                return ($segment ? $segment.'/' : '').self::CONSTANTES[$param];
            }
            $res = self::RESSOURCES[$param] ?? self::RESSOURCES[$segment] ?? null;
            if (!$res) {
                return ($segment ? $segment.'/' : '').'1';
            }
            $c = $ids[$res[0]] ??= $this->etranger(...$res);
            if (!$c) {
                return ($segment ? $segment.'/' : '').'0';
            }
            $cible ??= $c;

            return ($segment ? $segment.'/' : '').$c[2];
        }, $uri);

        return [$url, $cible];
    }

    private function etranger(string $table, string $cle): ?array
    {
        if (!Schema::hasTable($table) || !Schema::hasColumn($table, $cle)) {
            return null;
        }
        $q = DB::table($table);
        $col = collect(['idEcole', 'id_ecole'])->first(fn ($c) => Schema::hasColumn($table, $c));
        // Une ligne d'une autre école (l'école B si elle en a, sinon n'importe quelle école autre que A).
        $autre = fn ($q2, $c) => $q2->whereNotNull($c)->where($c, '!=', self::A)->orderByRaw($c.' = ? desc', [self::B]);
        if ($col) {
            $autre($q, $col);
        } elseif (Schema::hasColumn($table, 'id_classe')) {
            $q->whereIn('id_classe', DB::table('classe')->where('idEcole', '!=', self::A)->select('id_classe'));
        } elseif ($table === 'evaluation') {
            $q->whereIn('id_evaluation', DB::table('ligne_evaluation as le')->join('classe as c', 'c.id_classe', '=', 'le.id_classe')->where('c.idEcole', self::B)->select('le.id_evaluation'));
        } elseif ($table === 'app_notifications') {
            $q->whereIn('user_id', DB::table('utilisateurs')->where('idEcole', '!=', self::A)->select('idUtilisateur'));
        } elseif ($table === 'decaissement') {
            $q->whereIn('id_caisse', DB::table('caisse')->where('id_ecole', '!=', self::A)->select('id_caisse'));
        } elseif ($table === 'retrait') {
            $q->whereIn('id_banque', DB::table('banques')->where('id_ecole', '!=', self::A)->select('id_banques'));
        } elseif ($table === 'bulletin') {
            $q->whereIn('id_eleve', DB::table('eleve')->where('id_ecole', '!=', self::A)->select('id_eleve'));
        } else {
            return null;
        }
        $row = $q->first();
        if (!$row) {
            return null;
        }
        $libelle = collect(['nom_classe', 'nom_eleve', 'nom_prenom_enseignant', 'nomPrenom', 'nom_prenom_parent', 'nom_filiere', 'libeller', 'nom_matiere', 'intitule', 'titre', 'nom'])
            ->map(fn ($c) => $row->{$c} ?? null)->first(fn ($v) => is_string($v) && mb_strlen($v) >= 4) ?? '';

        return [$table, $cle, $row->{$cle}, $libelle];
    }

    private function ligne(array $c): ?array
    {
        $row = DB::table($c[0])->where($c[1], $c[2])->first();

        return $row ? collect((array) $row)->except(['updated_at', 'last_activity'])->all() : null;
    }
}
