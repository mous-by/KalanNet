<?php

namespace App\Support\EmploiDuTemps;

use Illuminate\Support\Str;

/**
 * Lecture des emplois du temps en PDF produits par Word ou Excel (du vrai texte : un PDF scanné ne peut pas être lu).
 * Chaque page qui a une ligne de jours est un emploi du temps. Le texte est reconstitué d'après sa position :
 * - colonnes : celles de l'en-tête (Heures, Lundi… Samedi, Durée) ; chaque morceau de texte va à la colonne dont il
 *   est dans les limites, puis les morceaux d'une même case sont recollés (Word coupe souvent les mots) ;
 * - lignes : une par horaire (« 08h20-8h40 », « 0800-08h20 », « O8h30-09h00 ») ; le texte d'une case écrit sur deux
 *   lignes est rattaché à l'horaire le plus proche ;
 * - une ligne où il n'y a que « Récréation » est une récréation ; une ligne en majuscules sans horaire (pause de midi,
 *   pied de page) est laissée de côté ; une matière en majuscules seule au milieu d'une ligne (« LECTURE ») vaut pour
 *   tous les jours.
 *
 * Même résultat que LectureWord, pour le même écran de vérification.
 */
class LecturePdf
{
    /** Largeur moyenne d'un caractère, en part de la taille de la police. */
    private const LARGEUR_CARACTERE = 0.48;

    public static function lire(string $chemin, string $nomFichier): array
    {
        $config = new \Smalot\PdfParser\Config();
        $config->setRetainImageContent(false);
        $config->setDataTmFontInfoHasToBeIncluded(true);
        $pdf = (new \Smalot\PdfParser\Parser([], $config))->parseFile($chemin);

        $tableaux = [];
        foreach (array_slice($pdf->getPages(), 0, 60) as $page) {
            $morceaux = [];
            foreach ($page->getDataTm() as $d) {
                $brut = preg_replace('/\s+/u', ' ', (string) ($d[1] ?? ''));
                if (trim($brut) !== '') {
                    $taille = (float) ($d[3] ?? 0) * max(abs((float) $d[0][0]), 0.01);
                    $morceaux[] = ['x' => (float) $d[0][4], 'y' => (float) $d[0][5], 't' => $brut, 'taille' => $taille > 2 && $taille < 60 ? $taille : 11.0];
                }
            }
            $tableau = self::page($morceaux);
            if ($tableau) {
                $tableaux[] = $tableau + ['fichier' => $nomFichier];
            }
        }

        return $tableaux;
    }

    private static function fin(array $m): float
    {
        return $m['x'] + mb_strlen($m['t']) * self::LARGEUR_CARACTERE * $m['taille'];
    }

    private static function milieu(array $m): float
    {
        return ($m['x'] + self::fin($m)) / 2;
    }

    /** Sans accents, minuscules, sans espaces : « RECREATIO N » → « recreation ». */
    private static function compact(string $t): string
    {
        return preg_replace('/[^a-z]/', '', Str::lower(Str::ascii($t)));
    }

    /** Morceaux regroupés en lignes (de haut en bas). */
    private static function lignes(array $morceaux): array
    {
        usort($morceaux, fn ($a, $b) => $b['y'] <=> $a['y'] ?: $a['x'] <=> $b['x']);
        $lignes = [];
        foreach ($morceaux as $m) {
            $derniere = array_key_last($lignes);
            if ($derniere !== null && abs($lignes[$derniere]['y'] - $m['y']) <= max(3.0, 0.35 * $m['taille'])) {
                $lignes[$derniere]['morceaux'][] = $m;
            } else {
                $lignes[] = ['y' => $m['y'], 'morceaux' => [$m]];
            }
        }

        return $lignes;
    }

    /** Morceaux d'une même case recollés : collés s'ils se touchent, un espace s'il y a un blanc. */
    private static function recoller(array $morceaux): string
    {
        usort($morceaux, fn ($a, $b) => $a['x'] <=> $b['x']);
        $texte = '';
        $fin = null;
        foreach ($morceaux as $m) {
            if ($texte === '') {
                $texte = $m['t'];
            } else {
                $espace = str_ends_with($texte, ' ') || str_starts_with($m['t'], ' ') || ($m['x'] - $fin) > 0.3 * $m['taille'];
                $texte = rtrim($texte).($espace ? ' ' : '').ltrim($m['t']);
            }
            $fin = max($fin ?? 0, self::fin($m));
        }

        return trim(preg_replace('/\s+/u', ' ', $texte));
    }

    private static function page(array $morceaux): ?array
    {
        $lignes = self::lignes($morceaux);

        // En-tête : la ligne qui a au moins trois jours.
        $iEntete = null;
        foreach ($lignes as $i => $l) {
            if (count(array_filter($l['morceaux'], fn ($m) => LectureWord::jour($m['t']))) >= 3) {
                $iEntete = $i;
                break;
            }
        }
        if ($iEntete === null) {
            return null;
        }
        $titre = collect(array_slice($lignes, 0, $iEntete))->map(fn ($l) => self::recoller($l['morceaux']))->filter()->take(-3)->implode(' — ');

        // Colonnes de l'en-tête (jours et autres), limites à mi-chemin entre leurs milieux.
        $centres = [];
        foreach ($lignes[$iEntete]['morceaux'] as $m) {
            $centres[] = ['jour' => LectureWord::jour($m['t']), 'x' => self::milieu($m)];
        }
        usort($centres, fn ($a, $b) => $a['x'] <=> $b['x']);
        $limites = [];
        for ($i = 0; $i < count($centres) - 1; $i++) {
            $limites[] = ($centres[$i]['x'] + $centres[$i + 1]['x']) / 2;
        }
        $colonneDe = function (array $m) use ($limites) {
            $x = $m['x'] + min(4.0, (self::fin($m) - $m['x']) / 2);
            $i = 0;
            while ($i < count($limites) && $x > $limites[$i]) {
                $i++;
            }

            return $i;
        };
        $premierJour = collect($centres)->search(fn ($c) => $c['jour'] !== null);

        // Chaque ligne : texte par colonne.
        $rangs = [];
        $orphelines = [];
        foreach (array_slice($lignes, $iEntete + 1) as $l) {
            $parColonne = [];
            foreach ($l['morceaux'] as $m) {
                $col = $colonneDe($m);
                // Du texte (pas une heure) qui déborde dans la colonne des heures : c'est le début de la case du premier jour.
                if ($col < $premierJour && preg_match('/[a-gi-np-z]/iu', Str::ascii($m['t']))) {
                    $col = $premierJour;
                }
                $parColonne[$col][] = $m;
            }
            $heures = [];
            $cases = [];
            foreach ($parColonne as $col => $ms) {
                $texte = self::recoller($ms);
                if ($col < $premierJour) {
                    $heures = LectureWord::heures(self::heuresLisibles($texte)) ?: $heures;
                } elseif ($centres[$col]['jour'] ?? null) {
                    $cases[$centres[$col]['jour']] = $texte;
                }
            }
            if (count($heures) === 2) {
                $rangs[] = ['y' => $l['y'], 'heures' => $heures, 'cases' => $cases];
            } elseif ($cases !== []) {
                $orphelines[] = ['y' => $l['y'], 'cases' => $cases];
            }
        }
        if (count($rangs) < 2) {
            return null;
        }

        // Texte d'une case sur deux lignes : à l'horaire le plus proche. Lignes en majuscules sans horaire (pause de
        // midi) : laissées de côté.
        $pas = collect($rangs)->sliding(2)->map(fn ($p) => abs($p->first()['y'] - $p->last()['y']))->median() ?: 20;
        foreach ($orphelines as $o) {
            if (!preg_match('/\p{Ll}/u', implode(' ', $o['cases']))) {
                continue;
            }
            $proche = collect(array_keys($rangs))->sortBy(fn ($k) => abs($rangs[$k]['y'] - $o['y']))->first();
            if ($proche !== null && abs($rangs[$proche]['y'] - $o['y']) <= $pas * 0.75) {
                foreach ($o['cases'] as $jour => $texte) {
                    $rangs[$proche]['cases'][$jour] = trim(($rangs[$proche]['cases'][$jour] ?? '').' '.$texte);
                }
            }
        }

        $jours = collect($centres)->pluck('jour')->filter()->values()->all();
        $creneaux = [];
        $cases = [];
        foreach ($rangs as $r) {
            $parJour = array_filter($r['cases'], fn ($t) => $t !== '');
            $recreation = fn ($t) => in_array(self::compact($t), ['recreation', 'recre', 'pause'], true);
            // Récréation écrite dans une case qui couvre plusieurs jours : « RECREATIO » + « N » d'une case à l'autre.
            $resteLigne = preg_replace('/recreation|pause/', '', self::compact(implode('', $parJour)));
            if ($parJour === [] || $resteLigne === '' || collect($parJour)->every($recreation)) {
                continue; // récréation : l'écart entre les horaires la donne
            }
            // Une matière en majuscules seule dans la ligne : pour tous les jours.
            if (count($parJour) === 1 && !preg_match('/\p{Ll}/u', reset($parJour)) && mb_strlen(reset($parJour)) >= 4) {
                $parJour = array_fill_keys($jours, reset($parJour));
            }
            $n = count($creneaux);
            $creneaux[] = $r['heures'];
            foreach ($parJour as $jour => $texte) {
                if (!$recreation($texte)) {
                    $cases[$jour][$n] = mb_substr($texte, 0, 120);
                }
            }
        }
        if ($creneaux === [] || count($creneaux) > 16) {
            return null;
        }
        $resultat = [];
        foreach ($creneaux as $i => [$debut, $fin]) {
            $fin = $fin > $debut ? $fin : $debut + 30;
            $suivant = $creneaux[$i + 1][0] ?? null;
            $ecart = $suivant !== null ? $suivant - $fin : 0;
            $resultat[] = ['debut' => sprintf('%02d:%02d', intdiv($debut, 60), $debut % 60),
                'fin' => sprintf('%02d:%02d', intdiv($fin, 60), $fin % 60), 'recre' => $ecart > 0 && $ecart <= 240 ? $ecart : 0];
        }

        return ['titre' => mb_substr($titre, 0, 300), 'creneaux' => $resultat, 'cases' => $cases];
    }

    /** « O8h30 » → « 08h30 », « 0800 » → « 08h00 » : fautes de frappe courantes dans les heures. */
    public static function heuresLisibles(string $texte): string
    {
        $texte = preg_replace('/(?<![A-Za-z])[Oo](?=\d|h)/u', '0', $texte);

        return preg_replace('/(?<!\d)([01]?\d|2[0-3])([0-5]\d)(?!\d)/', '$1h$2', $texte);
    }
}
