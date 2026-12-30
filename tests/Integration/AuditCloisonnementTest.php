<?php

namespace Tests\Integration;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Once;

/**
 * Audit du cloisonnement entre écoles : l'Admin d'une école B, avec toutes les permissions, appelle chaque route
 * (web et API) qui prend un identifiant, avec des identifiants de l'école A. Il ne doit ni lire ni modifier les
 * données de A. Rapport : KALANNET_AUDIT_RAPPORT (JSON), sans aucune donnée personnelle (statuts et verdicts).
 */
class AuditCloisonnementTest extends IntegrationTestCase
{
    /** Paramètre d'adresse → table (et clé) de la donnée visée, quand le contrôleur ne la nomme pas. */
    private const REGLES = [
        '#^eleves/transferts/\{id\}#' => 'transfert:id_transfert',
        '#^assistance/\{id\}#' => 'acces_assistance:id',
        '#evaluations-communes/(territoire/)?\{id\}#' => 'evaluations_communes:id',
        '#^territoire/evaluations/\{id\}#' => 'evaluations_communes:id',
        '#timetable/\{id\}#' => 'emploi_du_temps:id',
        '#bulletins/\{id\}#' => 'eleve:id_eleve',   // identifiant d'élève (et ?id_annee=)
        '#^finances/paiements/\{id\}$#' => 'paiement:id_paiement',
        '#finances/(paiements/)?eleves/\{id\}#' => 'eleve:id_eleve',
        '#decaissements/\{id\}#' => 'decaissement:id_decaissement',
        '#retraits/\{id\}#' => 'retrait:id_retrait',
        '#^configuration/ecoles/\{id\}#' => 'ecole:idEcole',
        '#^configuration/utilisateurs/\{id\}#' => 'utilisateurs:idUtilisateur',
        '#^annonces/\{id\}#' => 'annonces_admin_gestionnaire:id_annonce',
        '#^eleves/\{id\}#' => 'eleve:id_eleve',
        '#^enseignants/\{id\}#' => 'enseignants:id_enseignant',
        '#^(universite|modulaire)/classes/\{id\}#' => 'classe:id_classe',
        '#^modulaire/anciens/\{id\}#' => 'anciens_apprenants:id_ancien',
        '#^territoire/listes-modulaires/\{id\}#' => 'transmissions_modulaires:id_transmission',
        '#^evaluations/\{id\}#' => 'evaluation:id_evaluation',
        '#^territoire/propositions-passage/\{id\}#' => 'propositions_passage:id',
        '#^pedagogie/domaines/\{id\}#' => 'domaines:id_domaine',
        '#^satisfaction/\{id\}#' => 'avis_satisfaction:id',
    ];

    /** Autres paramètres nommés. */
    private const PARAMETRES = [
        'idClasse' => 'classe:id_classe', 'eleve' => 'eleve:id_eleve', 'ecue' => 'lmd_ecue:id_ecue', 'module' => 'modules_formation:id_module',
        'experience' => 'enseignant_experiences:id_experience', 'paiement' => 'paiement:id_paiement', 'reference' => 'abonnement_paiements:reference',
    ];

    /** Routes hors périmètre : services extérieurs, pages publiques à clé, réglages sans donnée d'école. */
    private const IGNOREES = ['#^support-csb#', '#webhook#', '#verifier#', '#recu/\{numero\}#', '#^language#', '#^documentation#', '#^rapport-secondaire/\{type\}#', '#^modulaire/rapport#'];

    private int $a;
    private int $b;
    private User $admin;

    public function test_audit_du_cloisonnement(): void
    {
        $rapport = getenv('KALANNET_AUDIT_RAPPORT');
        if (!$rapport) {
            $this->markTestSkipped('Audit à la demande : définir KALANNET_AUDIT_RAPPORT=chemin du rapport JSON.');
        }
        Http::fake();
        Mail::fake();
        Notification::fake();
        Queue::fake();
        Storage::fake('public');
        set_time_limit(0);

        $this->choisirEcoles();
        $resultats = [];
        foreach (app('router')->getRoutes() as $route) {
            $uri = $route->uri();
            if (!str_contains($uri, '{') || preg_match('#^(_|storage|sanctum)#', $uri)) {
                continue;
            }
            $court = preg_replace('#^api/v1/#', '', $uri);
            $ligne = ['methode' => $route->methods()[0], 'uri' => $uri, 'action' => class_basename($route->getActionName())];
            foreach (self::IGNOREES as $motif) {
                if (preg_match($motif, $court)) {
                    $resultats[] = $ligne + ['verdict' => 'ignorée'];

                    continue 2;
                }
            }

            // Valeurs des paramètres : identifiants de l'école A.
            $valeurs = [];
            $cibles = [];
            foreach ($route->parameterNames() as $nom) {
                $table = $this->tablePour($route, $court, $nom);
                if ($table) {
                    [$t, $cle] = explode(':', $table);
                    $id = $this->idDeA($t, $cle, $court);
                    if ($id === null) {
                        // Pas de donnée d'une autre école : identifiant inexistant, pour voir si le refus précède la recherche.
                        $sonde = '/'.preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => in_array($m[1], ['id', 'idClasse', 'eleve', 'experience', 'reference'], true)
                            ? '999999999' : rawurlencode($this->valeurTexte($route, $m[1])), $uri);
                        try {
                            $st = $this->appeler($ligne['methode'], $sonde, str_starts_with($uri, 'api/'))->getStatusCode();
                        } catch (\Throwable) {
                            $st = 'exception';
                        }
                        $this->rentrer();
                        $resultats[] = $ligne + ['verdict' => 'non testée', 'raison' => "aucune donnée d'une autre école dans {$t}", 'sonde' => $st];

                        continue 2;
                    }
                    $valeurs[$nom] = $id;
                    $cibles[] = [$t, $cle, $id];
                } else {
                    $valeurs[$nom] = $this->valeurTexte($route, $nom);
                }
            }

            $avant = array_map(fn ($c) => $this->instantane(...$c), $cibles);
            $marqueurs = collect($cibles)->flatMap(fn ($c) => $this->marqueurs(...$c))->unique()->values()->all();
            $url = '/'.preg_replace_callback('/\{(\w+)\??\}/', fn ($m) => rawurlencode((string) ($valeurs[$m[1]] ?? '')), $uri);
            if (preg_match('#bulletins/\{id\}#', $court)) {
                $url .= '?id_annee='.DB::table('eleve')->where('id_eleve', $valeurs['id'])->value('id_annee');
            }

            try {
                $reponse = $this->appeler($ligne['methode'], $url, str_starts_with($uri, 'api/'));
                $statut = $reponse->getStatusCode();
                $contenu = $this->texte($reponse);
            } catch (\Throwable $e) {
                $statut = 'exception';
                $contenu = '';
            }
            $apres = array_map(fn ($c) => $this->instantane(...$c), $cibles);
            $fuite = $statut !== 'exception' && $statut >= 200 && $statut < 300
                && collect($marqueurs)->contains(fn ($m) => mb_stripos($contenu, $m) !== false);
            $modifiee = $avant !== $apres;

            $resultats[] = $ligne + [
                'statut' => $statut,
                'verdict' => match (true) {
                    $modifiee => 'MODIFICATION',
                    $fuite => 'FUITE',
                    $statut === 'exception' || $statut >= 500 => 'erreur',
                    $statut >= 200 && $statut < 300 => 'à revoir',
                    default => 'refusée',
                },
            ];
            $this->rentrer();
        }

        file_put_contents($rapport, json_encode(['a' => $this->a, 'b' => $this->b, 'routes' => $resultats], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $this->assertNotEmpty($resultats);
    }

    /** B : une école avec Admin et abonnement en cours ; A : l'autre école la plus fournie en données. */
    private function choisirEcoles(): void
    {
        foreach (DB::table('utilisateurs')->where('droit', 'Admin')->where('statut', 1)->orderBy('idEcole')->pluck('idEcole')->unique() as $id) {
            if (!\App\Support\SubscriptionGate::isBlocked((int) $id)) {
                $this->b = (int) $id;
                break;
            }
        }
        $tables = ['eleve' => 'id_ecole', 'enseignants' => 'id_ecole', 'classe' => 'idEcole', 'paiement' => 'idEcole',
            'emploi_du_temps' => null, 'annonces_admin_gestionnaire' => 'id_ecole', 'transfert' => 'id_ecole', 'parents' => 'idEcole', 'domaines' => 'id_ecole'];
        $scores = [];
        foreach (DB::table('eleve')->where('id_ecole', '!=', $this->b)->groupBy('id_ecole')->orderByRaw('COUNT(*) DESC')->limit(25)->pluck('id_ecole') as $id) {
            $scores[$id] = collect($tables)->filter(fn ($col, $t) => $col && \App\Support\SchemaExiste::colonne($t, $col)
                && DB::table($t)->where($col, $id)->exists())->count();
        }
        arsort($scores);
        $this->a = (int) array_key_first($scores);
        $this->admin = $this->adminComplet($this->b);
        $this->rentrer();
    }

    private function rentrer(): void
    {
        Once::flush();
        app('auth')->forgetGuards();
        $this->actingAs($this->admin->fresh())->withSession(['idEcole' => $this->b]);
    }

    private function appeler(string $methode, string $url, bool $api)
    {
        if ($api) {
            \Laravel\Sanctum\Sanctum::actingAs($this->admin->fresh(), ['*']);

            return $this->json($methode, $url, []);
        }

        return $methode === 'GET' ? $this->get($url) : $this->call($methode, $url, ['_token' => csrf_token()]);
    }

    private function tablePour($route, string $court, string $nom): ?string
    {
        if ($nom === 'id' || $nom === 'idClasse') {
            if ($nom === 'id') {
                foreach (self::REGLES as $motif => $table) {
                    if (preg_match($motif, $court)) {
                        return $table;
                    }
                }
            }
            $modele = $this->modeleDetecte($route);
            if ($modele) {
                $m = new $modele;

                return $m->getTable().':'.$m->getKeyName();
            }
        }

        return self::PARAMETRES[$nom] ?? null;
    }

    /** Modèle chargé par le contrôleur avec l'identifiant (liaison typée ou Modele::…find($id)). */
    private function modeleDetecte($route): ?string
    {
        $action = $route->getActionName();
        if (!str_contains($action, '@')) {
            return null;
        }
        [$classe, $methode] = explode('@', $action);
        try {
            $rm = new \ReflectionMethod($classe, $methode);
            foreach ($rm->getParameters() as $p) {
                $t = $p->getType();
                if ($t instanceof \ReflectionNamedType && is_subclass_of($t->getName(), \Illuminate\Database\Eloquent\Model::class)) {
                    return $t->getName();
                }
            }
            $source = implode('', array_slice(file($rm->getFileName()), $rm->getStartLine() - 1, $rm->getEndLine() - $rm->getStartLine() + 1));
            if (preg_match('/([A-Z]\w+)::(?:[^;]*?)(?:findOrFail|find|firstOrFail|whereKey)\(\s*\$(id|idClasse)\b/s', $source, $m)) {
                $fqcn = 'App\\Models\\'.$m[1];

                return class_exists($fqcn) ? $fqcn : null;
            }
        } catch (\Throwable) {
        }

        return null;
    }

    /** Un identifiant d'une autre école que B (directement ou par sa classe, son élève, sa caisse, sa banque…). */
    private function idDeA(string $table, string $cle, string $court): mixed
    {
        if (!\App\Support\SchemaExiste::table($table)) {
            return null;
        }
        $b = $this->b;
        $q = DB::table($table);
        $col = fn ($c) => \App\Support\SchemaExiste::colonne($table, $c);
        $autre = fn ($query, $c) => $query->whereNotNull($c)->where($c, '!=', $b);
        $classes = DB::table('classe')->where('idEcole', '!=', $b)->select('id_classe');
        if ($table === 'classe') {
            $q->where('idEcole', '!=', $b);
            if (str_starts_with($court, 'universite/')) {
                $q->where('mode_evaluation', 'lmd');
            } elseif (str_starts_with($court, 'modulaire/')) {
                $q->where('mode_evaluation', 'modulaire');
            }
        } elseif ($table === 'evaluation') {
            // 65 millions de lignes : une classe d'une autre école d'abord, puis une de ses évaluations (index sur la classe).
            foreach (DB::table('classe')->where('idEcole', '!=', $b)->orderByDesc('id_classe')->limit(200)->pluck('id_classe') as $c) {
                if ($id = DB::table('ligne_evaluation')->where('id_classe', $c)->value('id_evaluation')) {
                    return $id;
                }
            }

            return null;
        } elseif ($table === 'utilisateurs') {
            $autre($q, 'idEcole')->where('droit', '!=', 'SupAdmin');
        } elseif ($table === 'ecole') {
            $q->where('idEcole', '!=', $b);
        } elseif ($col('id_ecole')) {
            $autre($q, 'id_ecole');
        } elseif ($col('idEcole')) {
            $autre($q, 'idEcole');
        } elseif ($col('ecole_id')) {
            $autre($q, 'ecole_id');
        } elseif ($col('id_classe')) {
            $q->whereIn('id_classe', $classes);
        } elseif ($col('id_eleve')) {
            $q->whereIn('id_eleve', DB::table('eleve')->where('id_ecole', '!=', $b)->select('id_eleve'));
        } elseif ($col('id_caisse')) {
            $q->whereIn('id_caisse', DB::table('caisse')->where('id_ecole', '!=', $b)->select('id_caisse'));
        } elseif ($col('id_banque')) {
            $q->whereIn('id_banque', DB::table('banques')->where('id_ecole', '!=', $b)->select('id_banques'));
        } elseif ($col('id_evaluation')) {
            $ev = $this->idDeA('evaluation', 'id_evaluation', $court);
            $q->where('id_evaluation', $ev);
        } elseif ($col('id_ue')) {
            $q->whereIn('id_ue', DB::table('lmd_ue')->where('id_ecole', '!=', $b)->select('id_ue'));
        } elseif ($col('user_id')) {
            $q->where('user_id', '!=', $this->admin->idUtilisateur);
        }
        // Sinon : donnée commune (pays, académies, offres…) que seul le SupAdmin gère ; n'importe quelle ligne.

        return $q->orderByDesc($cle)->value($cle);
    }

    private function instantane(string $table, string $cle, $id): ?string
    {
        $ligne = DB::table($table)->where($cle, $id)->first();

        return $ligne ? md5(json_encode($ligne)) : null;
    }

    /** Textes propres à la ligne (noms, intitulés, matricule…), pour la reconnaître dans une réponse. */
    private function marqueurs(string $table, string $cle, $id): array
    {
        $ligne = (array) DB::table($table)->where($cle, $id)->first();

        return collect($ligne)->filter(fn ($v, $c) => is_string($v) && mb_strlen(trim($v)) >= 5
            && preg_match('/nom|prenom|titre|intitule|libelle|matricule|email|telephone|contenu|designation|reference|objet|motif|message/i', $c)
            && !preg_match('/^\d[\d\s\-:\/]*$/', $v))
            ->map(fn ($v) => trim($v))->values()->all();
    }

    private function valeurTexte($route, string $nom): string
    {
        $motif = $route->wheres[$nom] ?? null;
        if ($motif) {
            $premier = explode('|', $motif)[0];

            return preg_replace('/\[(\d)-\d\]/', '$1', $premier);
        }

        return match ($nom) {
            'type' => 'notes', 'piece' => 'sujet', 'sorte' => 'modules', default => '1',
        };
    }

    /** Texte de la réponse ; un PDF est converti en texte, puis le fichier est supprimé. */
    private function texte($reponse): string
    {
        $contenu = method_exists($reponse, 'streamedContent') && $reponse->baseResponse instanceof \Symfony\Component\HttpFoundation\StreamedResponse
            ? $reponse->streamedContent() : (string) $reponse->getContent();
        if (str_starts_with($contenu, '%PDF')) {
            $fichier = tempnam(sys_get_temp_dir(), 'audit');
            file_put_contents($fichier, $contenu);
            $contenu = (string) shell_exec('pdftotext '.escapeshellarg($fichier).' - 2>/dev/null');
            @unlink($fichier);
        }

        return html_entity_decode($contenu, ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
