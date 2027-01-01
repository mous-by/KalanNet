<?php

namespace App\Support\EmploiDuTemps;

use Illuminate\Support\Str;

/**
 * Lecture des emplois du temps faits sous Word (.docx) : chaque tableau qui a une ligne de jours (Lundi, Mardi…)
 * est un emploi du temps. On en tire :
 * - le titre (paragraphes au-dessus du tableau) et le nom du fichier, pour deviner la classe ;
 * - les créneaux : heures de la première colonne (« 7H 45 », « 15H00-16H00 », « 16H-17H00 ») ; un bloc noté par ses
 *   deux bornes sur deux lignes (« 7H 45 » puis « 9H 45 ») est découpé en parts égales ;
 * - les pauses : lignes dont une seule case couvre tous les jours (récréation, pause de midi) ;
 * - le libellé de chaque case, une case fusionnée sur plusieurs lignes donnant un cours sur chacune.
 *
 * Aucun fichier n'est gardé : seul le résultat de la lecture sert à l'aperçu.
 */
class LectureWord
{
    private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    public const JOURS = ['lundi' => 'Lundi', 'mardi' => 'Mardi', 'mercredi' => 'Mercredi', 'jeudi' => 'Jeudi', 'vendredi' => 'Vendredi', 'samedi' => 'Samedi'];

    /** Taille maximale du texte du document (protection contre les archives piégées). */
    private const MAX_XML = 8 * 1024 * 1024;

    /**
     * @return array<int, array{titre: string, fichier: string, creneaux: array<int, array{debut: string, fin: string, recre: int}>, cases: array<string, array<int, string>>}>
     */
    public static function lire(string $chemin, string $nomFichier): array
    {
        $zip = new \ZipArchive();
        if ($zip->open($chemin) !== true) {
            throw new \RuntimeException('fichier Word illisible');
        }
        $stat = $zip->statName('word/document.xml');
        if (!$stat || $stat['size'] > self::MAX_XML) {
            $zip->close();
            throw new \RuntimeException('fichier Word illisible ou trop grand');
        }
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();

        $dom = new \DOMDocument();
        if ($xml === false || !@$dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT)) {
            throw new \RuntimeException('fichier Word illisible');
        }
        $xp = new \DOMXPath($dom);
        $xp->registerNamespace('w', self::W);
        $body = $xp->query('/w:document/w:body')->item(0);
        if (!$body) {
            return [];
        }

        $tableaux = [];
        $titre = [];
        foreach ($body->childNodes as $el) {
            if (!$el instanceof \DOMElement) {
                continue;
            }
            if ($el->localName === 'p') {
                $t = self::texte($xp, $el);
                if ($t !== '') {
                    $titre[] = $t;
                    $titre = array_slice($titre, -4);
                }
            } elseif ($el->localName === 'tbl') {
                $tableau = self::tableau($xp, $el);
                if ($tableau) {
                    $tableaux[] = $tableau + ['titre' => mb_substr(implode(' — ', $titre), 0, 300), 'fichier' => $nomFichier];
                }
                $titre = [];
            }
        }

        return $tableaux;
    }

    private static function texte(\DOMXPath $xp, \DOMNode $noeud): string
    {
        $lignes = [];
        foreach ($xp->query('.//w:p', $noeud) as $p) {
            $t = '';
            foreach ($xp->query('.//w:t', $p) as $tn) {
                $t .= $tn->textContent;
            }
            if (trim($t) !== '') {
                $lignes[] = trim(preg_replace('/\s+/u', ' ', $t));
            }
        }
        if ($noeud->localName === 'p' && $lignes === []) {
            $t = '';
            foreach ($xp->query('.//w:t', $noeud) as $tn) {
                $t .= $tn->textContent;
            }
            $lignes = trim($t) !== '' ? [trim(preg_replace('/\s+/u', ' ', $t))] : [];
        }

        return implode(' / ', $lignes);
    }

    /** Grille du tableau : lignes de cases {texte, span, fusion (restart|suite|null)}, colonnes étendues. */
    private static function tableau(\DOMXPath $xp, \DOMElement $tbl): ?array
    {
        $lignes = [];
        foreach ($xp->query('./w:tr', $tbl) as $tr) {
            $cases = [];
            foreach ($xp->query('./w:tc', $tr) as $tc) {
                $span = (int) ($xp->query('./w:tcPr/w:gridSpan', $tc)->item(0)?->getAttributeNS(self::W, 'val') ?: 1);
                $vm = $xp->query('./w:tcPr/w:vMerge', $tc)->item(0);
                $fusion = $vm ? ($vm->getAttributeNS(self::W, 'val') === 'restart' ? 'restart' : 'suite') : null;
                $cases[] = ['texte' => self::texte($xp, $tc), 'span' => max(1, min(20, $span)), 'fusion' => $fusion];
            }
            $lignes[] = $cases;
        }

        // Ligne des jours : au moins trois jours reconnus.
        $entete = null;
        $colonnes = [];
        foreach ($lignes as $i => $cases) {
            $col = 0;
            $jours = [];
            foreach ($cases as $c) {
                $jour = self::jour($c['texte']);
                if ($jour) {
                    $jours[$col] = $jour;
                }
                $col += $c['span'];
            }
            if (count($jours) >= 3) {
                $entete = $i;
                $colonnes = $jours;
                break;
            }
        }
        if ($entete === null) {
            return null;
        }
        $premiereColonneJour = min(array_keys($colonnes));

        // Lignes de cours et pauses, dans l'ordre.
        $rangs = [];
        $dernierTexte = []; // par colonne, pour les cases fusionnées verticalement
        foreach (array_slice($lignes, $entete + 1) as $cases) {
            $etendue = [];
            $col = 0;
            foreach ($cases as $c) {
                $etendue[$col] = $c;
                $col += $c['span'];
            }
            $horaire = $etendue[0]['texte'] ?? '';
            $casesJours = array_filter($etendue, fn ($c, $k) => $k >= $premiereColonneJour, ARRAY_FILTER_USE_BOTH);
            $couvreTout = count($casesJours) === 1 && reset($casesJours)['span'] >= count($colonnes);
            if ($couvreTout || ($casesJours === [] && $horaire !== '')) {
                $rangs[] = ['pause' => true, 'heures' => self::heures($horaire.' '.(reset($casesJours)['texte'] ?? ''))];
                continue;
            }
            $cours = [];
            foreach ($colonnes as $k => $jour) {
                $c = $etendue[$k] ?? null;
                if (!$c) {
                    continue;
                }
                if ($c['fusion'] === 'suite') {
                    $texte = $dernierTexte[$k] ?? '';
                } else {
                    $texte = $c['texte'];
                    $dernierTexte[$k] = $texte;
                }
                if (trim($texte) !== '') {
                    $cours[$jour] = mb_substr(trim($texte), 0, 120);
                }
            }
            $rangs[] = ['pause' => false, 'heures' => self::heures($horaire), 'cours' => $cours];
        }

        $creneaux = self::creneaux($rangs);
        if ($creneaux === null) {
            return null;
        }
        $cases = [];
        $n = 0;
        foreach ($rangs as $r) {
            if ($r['pause']) {
                continue;
            }
            foreach ($r['cours'] as $jour => $texte) {
                $cases[$jour][$n] = $texte;
            }
            $n++;
        }

        return ['creneaux' => $creneaux, 'cases' => $cases];
    }

    public static function jour(string $texte): ?string
    {
        $t = Str::lower(Str::ascii(trim($texte)));

        return self::JOURS[$t] ?? null;
    }

    /** Heures trouvées dans un libellé, en minutes : « 7H 45 » → [465], « 9H 45-10H0 » → [585, 600], « 16H-17H00 » → [960, 1020]. */
    public static function heures(string $texte): array
    {
        preg_match_all('/(\d{1,2})\s*(?:[hH:]\s*(\d{1,2})?|(?=\s*[-–à]))/u', $texte, $m, PREG_SET_ORDER);
        $heures = [];
        foreach ($m as $x) {
            $h = (int) $x[1];
            $min = isset($x[2]) && $x[2] !== '' ? (int) $x[2] : 0;
            if ($h <= 23 && $min <= 59) {
                $heures[] = $h * 60 + $min;
            }
        }

        return array_slice($heures, 0, 2);
    }

    /**
     * Horaires des lignes de cours, et récréation après chacune (écart avec la suivante).
     *
     * @return array<int, array{debut: string, fin: string, recre: int}>|null
     */
    private static function creneaux(array $rangs): ?array
    {
        // Blocs de lignes de cours entre deux pauses (ou lignes à horaire complet).
        $resultat = [];
        $bloc = [];
        $vider = function (?int $finConnue) use (&$bloc, &$resultat) {
            if ($bloc === []) {
                return;
            }
            $seules = array_map(fn ($r) => $r['heures'][0] ?? null, $bloc);
            $k = count($bloc);
            $premiere = $seules[0];
            $derniere = $seules[$k - 1];
            if ($premiere === null) {
                // Pas d'heure lisible : on suit la ligne précédente, une heure chacune.
                $premiere = $resultat ? end($resultat)['fin_min'] : 8 * 60;
            }
            $bornes = $derniere !== null && $k >= 2 && $derniere > $premiere
                && (($finConnue !== null && $derniere === $finConnue) || ($derniere - $premiere) / $k >= 45);
            if ($bornes) {
                // Deux bornes d'un bloc notées sur ses lignes : parts égales.
                $pas = intdiv($derniere - $premiere, $k);
                for ($i = 0; $i < $k; $i++) {
                    $resultat[] = ['debut_min' => $premiere + $i * $pas, 'fin_min' => $i === $k - 1 ? $derniere : $premiere + ($i + 1) * $pas];
                }
            } else {
                for ($i = 0; $i < $k; $i++) {
                    $debut = $seules[$i] ?? ($resultat ? end($resultat)['fin_min'] : $premiere);
                    $suivante = $seules[$i + 1] ?? ($i === $k - 1 ? $finConnue : null);
                    $fin = $suivante !== null && $suivante > $debut ? $suivante : $debut + 60;
                    $resultat[] = ['debut_min' => $debut, 'fin_min' => $fin];
                }
            }
            $bloc = [];
        };

        foreach ($rangs as $i => $r) {
            if ($r['pause']) {
                $vider($r['heures'][0] ?? null);
                continue;
            }
            if (count($r['heures']) === 2) {
                $vider($r['heures'][0]);
                $resultat[] = ['debut_min' => $r['heures'][0], 'fin_min' => $r['heures'][1]];
                continue;
            }
            $bloc[] = $r;
        }
        $vider(null);

        if ($resultat === [] || count($resultat) > 16) {
            return null;
        }
        $creneaux = [];
        foreach ($resultat as $i => $c) {
            if ($c['fin_min'] <= $c['debut_min']) {
                $c['fin_min'] = $c['debut_min'] + 60;
            }
            $suivant = $resultat[$i + 1] ?? null;
            $ecart = $suivant ? $suivant['debut_min'] - $c['fin_min'] : 0;
            $creneaux[] = ['debut' => self::hhmm($c['debut_min']), 'fin' => self::hhmm($c['fin_min']), 'recre' => $ecart > 0 && $ecart <= 240 ? $ecart : 0];
        }

        return $creneaux;
    }

    private static function hhmm(int $minutes): string
    {
        $minutes = max(0, min(23 * 60 + 59, $minutes));

        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }
}
