<?php

namespace App\Support\Sauvegarde;

use Illuminate\Support\Facades\DB;
use PDO;

/**
 * Export de la base de KalanNet en SQL compressé (gzip), écrit au fil de la lecture : rien n'est gardé en mémoire
 * ni sur le disque du serveur. Les grosses tables sont aussi proposées en morceaux (tranches de leur clé), pour
 * que chaque fichier tienne dans le temps qu'un hébergement mutualisé accorde à une page.
 */
class ExportSql
{
    /** Au-delà de ce nombre de lignes (estimé), la table est proposée en morceaux. */
    public const SEUIL_LIGNES = 500000;

    public const LIGNES_PAR_MORCEAU = 1000000;

    /** Données de passage, jamais exportées (seule la structure l'est) : connexions ouvertes, cache, file d'attente. */
    public const DONNEES_EXCLUES = ['sessions', 'cache', 'cache_locks', 'jobs'];

    private const TYPES_NUMERIQUES = ['tinyint', 'smallint', 'mediumint', 'int', 'integer', 'bigint', 'decimal', 'numeric', 'float', 'double'];

    private const LIGNES_PAR_INSERT = 500;

    private const TAMPON = 1048576;

    private PDO $pdo;

    private $deflate;

    private string $tampon = '';

    /** @var callable(string): void */
    private $sortie;

    private int $octets = 0;

    private int $lignes = 0;

    /**
     * Tables de la base avec leurs lignes (estimées), leur taille et, pour les grosses, leurs morceaux.
     *
     * @return array<int, array{nom: string, vue: bool, lignes: int, octets: int, cle: ?string, morceaux: array<int, array{de: ?int, a: ?int}>}>
     */
    public static function tables(): array
    {
        $base = DB::getDatabaseName();
        $cles = collect(DB::select(
            "select k.table_name as t, max(k.column_name) as c, count(*) as n, max(c.data_type) as dt
             from information_schema.key_column_usage k
             join information_schema.columns c on c.table_schema = k.table_schema and c.table_name = k.table_name and c.column_name = k.column_name
             where k.table_schema = ? and k.constraint_name = 'PRIMARY'
             group by k.table_name",
            [$base]
        ))->keyBy('t');

        $tables = [];
        foreach (DB::select(
            'select table_name as nom, table_type as type, table_rows as lignes, data_length + index_length as octets
             from information_schema.tables where table_schema = ? order by table_name',
            [$base]
        ) as $t) {
            $cle = $cles->get($t->nom);
            $cleNumerique = $cle && (int) $cle->n === 1 && in_array(strtolower($cle->dt), self::TYPES_NUMERIQUES, true) ? $cle->c : null;
            $ligne = [
                'nom' => $t->nom,
                'vue' => $t->type === 'VIEW',
                'lignes' => (int) $t->lignes,
                'octets' => (int) $t->octets,
                'cle' => $cleNumerique,
                'morceaux' => [],
            ];
            if (!$ligne['vue'] && $cleNumerique && $ligne['lignes'] >= self::SEUIL_LIGNES && !in_array($t->nom, self::DONNEES_EXCLUES, true)) {
                $ligne['morceaux'] = self::morceaux($t->nom, $cleNumerique, $ligne['lignes']);
            }
            $tables[] = $ligne;
        }

        return $tables;
    }

    /** Table découpable (clé numérique simple) et clé, ou null si la table n'existe pas ou ne se découpe pas. */
    public static function cleDe(string $table): ?string
    {
        foreach (self::tables() as $t) {
            if ($t['nom'] === $table && !$t['vue']) {
                return $t['cle'];
            }
        }

        return null;
    }

    /**
     * Tranches de la clé : la première sans borne basse et la dernière sans borne haute, pour ne perdre aucune
     * ligne ajoutée entre deux téléchargements.
     */
    private static function morceaux(string $table, string $cle, int $lignes): array
    {
        $bornes = DB::selectOne(sprintf('select min(%1$s) as mini, max(%1$s) as maxi from %2$s', self::id($cle), self::id($table)));
        if ($bornes->mini === null) {
            return [];
        }
        $nombre = max(1, (int) ceil($lignes / self::LIGNES_PAR_MORCEAU));
        $mini = (int) $bornes->mini;
        $largeur = max(1, (int) ceil(((int) $bornes->maxi - $mini + 1) / $nombre));

        $morceaux = [];
        for ($i = 0; $i < $nombre; $i++) {
            $morceaux[] = [
                'de' => $i === 0 ? null : $mini + $i * $largeur,
                'a' => $i === $nombre - 1 ? null : $mini + ($i + 1) * $largeur,
            ];
        }

        return $morceaux;
    }

    /**
     * Écrit l'export, compressé, par la fonction $sortie.
     *  - complet : structure et données de toutes les tables ;
     *  - socle : structure de toutes les tables et données de celles qui ne sont pas découpées ;
     *  - morceau : données de la table $table dont la clé est dans [$de, $a[ (à importer après le socle).
     *
     * @param  callable(string): void  $sortie
     * @return array{octets: int, lignes: int}
     */
    public function ecrire(string $mode, callable $sortie, ?string $table = null, ?int $de = null, ?int $a = null): array
    {
        $this->sortie = $sortie;
        $this->deflate = deflate_init(ZLIB_ENCODING_GZIP, ['level' => 6]);
        $this->pdo = $this->connexion();

        $tables = self::tables();
        $base = DB::getDatabaseName();

        $this->ecrireTexte("-- KalanNet : sauvegarde de la base `{$base}`\n"
            .'-- Générée le '.now()->format('d/m/Y à H:i:s')." (heures des données en UTC)\n"
            .'-- Contenu : '.match ($mode) {
                'complet' => 'base complète',
                'socle' => 'structure de toutes les tables et données des tables non découpées',
                default => "données de `{$table}`".($de !== null ? " à partir de {$de}" : '').($a !== null ? " jusqu'à {$a} exclu" : '').' (importer le socle avant)',
            }."\n\n"
            ."SET NAMES utf8mb4;\n"
            ."SET @OLD_TIME_ZONE=@@TIME_ZONE, TIME_ZONE='+00:00';\n"
            ."SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0;\n"
            ."SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0;\n"
            ."SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\n");

        if ($mode === 'morceau') {
            $cle = collect($tables)->firstWhere('nom', $table)['cle'] ?? null;
            $this->donnees((string) $table, $cle, $de, $a);
        } else {
            foreach ($tables as $t) {
                if (!$t['vue']) {
                    $this->structure($t['nom']);
                    if (!in_array($t['nom'], self::DONNEES_EXCLUES, true) && ($mode === 'complet' || $t['morceaux'] === [])) {
                        $this->donnees($t['nom'], $t['cle']);
                    }
                }
            }
            foreach ($tables as $t) {
                if ($t['vue']) {
                    $this->vue($t['nom']);
                }
            }
        }

        $this->ecrireTexte("SET SQL_MODE=@OLD_SQL_MODE;\n"
            ."SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS;\n"
            ."SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS;\n"
            ."SET TIME_ZONE=@OLD_TIME_ZONE;\n"
            ."-- Fin de la sauvegarde\n");
        $this->vider(true);
        $this->pdo->exec('COMMIT');
        DB::disconnect('sauvegarde_sql');

        return ['octets' => $this->octets, 'lignes' => $this->lignes];
    }

    /**
     * Connexion à part, sans mise en mémoire des résultats (lecture ligne à ligne), sur un instantané cohérent
     * de la base : les écritures faites pendant l'export n'y apparaissent pas à moitié.
     */
    private function connexion(): PDO
    {
        $defaut = config('database.default');
        $config = config('database.connections.'.$defaut);
        $tamponne = class_exists(\Pdo\Mysql::class) ? \Pdo\Mysql::ATTR_USE_BUFFERED_QUERY : PDO::MYSQL_ATTR_USE_BUFFERED_QUERY;
        $config['options'] = ($config['options'] ?? []) + [$tamponne => false];
        config(['database.connections.sauvegarde_sql' => $config]);
        DB::purge('sauvegarde_sql');

        $pdo = DB::connection('sauvegarde_sql')->getPdo();
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->exec("SET time_zone = '+00:00'");
        $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');

        return $pdo;
    }

    private function structure(string $table): void
    {
        $requete = $this->pdo->query('SHOW CREATE TABLE '.self::id($table));
        $creation = $requete->fetch(PDO::FETCH_NUM)[1];
        $requete->closeCursor();

        $this->ecrireTexte("--\n-- Table `{$table}`\n--\n\nDROP TABLE IF EXISTS ".self::id($table).";\n{$creation};\n\n");
    }

    private function vue(string $vue): void
    {
        $requete = $this->pdo->query('SHOW CREATE VIEW '.self::id($vue));
        $creation = $requete->fetch(PDO::FETCH_NUM)[1];
        $requete->closeCursor();

        $this->ecrireTexte("DROP VIEW IF EXISTS ".self::id($vue).";\n{$creation};\n\n");
    }

    private function donnees(string $table, ?string $cle, ?int $de = null, ?int $a = null): void
    {
        $requete = $this->pdo->query('SHOW COLUMNS FROM '.self::id($table));
        $colonnes = $requete->fetchAll(PDO::FETCH_ASSOC);
        $requete->closeCursor();

        $noms = [];
        $numeriques = [];
        foreach ($colonnes as $colonne) {
            $noms[] = self::id($colonne['Field']);
            $numeriques[] = in_array(strtolower(preg_split('/[\s(]/', $colonne['Type'])[0]), self::TYPES_NUMERIQUES, true);
        }
        $debut = 'INSERT INTO '.self::id($table).' ('.implode(', ', $noms).") VALUES\n";

        $sql = 'SELECT * FROM '.self::id($table);
        if ($cle !== null && ($de !== null || $a !== null)) {
            $conditions = [];
            if ($de !== null) {
                $conditions[] = self::id($cle).' >= '.(int) $de;
            }
            if ($a !== null) {
                $conditions[] = self::id($cle).' < '.(int) $a;
            }
            $sql .= ' WHERE '.implode(' AND ', $conditions).' ORDER BY '.self::id($cle);
        }

        $requete = $this->pdo->query($sql);
        $lot = [];
        while (($ligne = $requete->fetch(PDO::FETCH_NUM)) !== false) {
            foreach ($ligne as $i => $valeur) {
                if ($valeur === null) {
                    $ligne[$i] = 'NULL';
                } elseif (!($numeriques[$i] && is_numeric($valeur))) {
                    $ligne[$i] = $this->pdo->quote((string) $valeur);
                }
            }
            $lot[] = '('.implode(',', $ligne).')';
            $this->lignes++;
            if (count($lot) >= self::LIGNES_PAR_INSERT) {
                $this->ecrireTexte($debut.implode(",\n", $lot).";\n");
                $lot = [];
            }
        }
        $requete->closeCursor();
        if ($lot !== []) {
            $this->ecrireTexte($debut.implode(",\n", $lot).";\n");
        }
        $this->ecrireTexte("\n");
    }

    private function ecrireTexte(string $texte): void
    {
        $this->tampon .= $texte;
        if (strlen($this->tampon) >= self::TAMPON) {
            $this->vider(false);
        }
    }

    private function vider(bool $fin): void
    {
        $compresse = deflate_add($this->deflate, $this->tampon, $fin ? ZLIB_FINISH : ZLIB_SYNC_FLUSH);
        $this->tampon = '';
        if ($compresse !== '') {
            $this->octets += strlen($compresse);
            ($this->sortie)($compresse);
        }
    }

    private static function id(string $nom): string
    {
        return '`'.str_replace('`', '``', $nom).'`';
    }
}
