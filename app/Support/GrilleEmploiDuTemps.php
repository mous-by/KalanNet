<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Grille de l'emploi du temps d'une classe : horaires de chaque ligne et
 * récréations, enregistrés en base (emploi_du_temps_grilles).
 *
 * Les lignes gardent leurs clés fixes (« 08:00 » … « 17:00 », noms des champs
 * du formulaire) ; seuls leurs horaires réels changent. Sans grille enregistrée
 * (emplois du temps saisis avant), les horaires sont reconstitués à partir des
 * cours : la n-ième heure de début distincte occupe la n-ième ligne, et un écart
 * entre deux lignes devient une récréation.
 */
class GrilleEmploiDuTemps
{
    /** Clés des lignes (noms des champs du formulaire, pas des heures) ; 10 affichées au moins, 16 au plus. */
    public const LIGNES = ['08:00', '09:00', '10:00', '11:00', '12:00', '13:00', '14:00', '15:00', '16:00', '17:00', '18:00', '19:00', '20:00', '21:00', '22:00', '23:00'];

    public const LIGNES_MIN = 10;

    public const JOURS = ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi'];

    /** « 8:00 », « 8h00 », « 08h », « 8.00 », « 08:00:00 » -> « 08:00 » ; null si l'heure est invalide. */
    public static function normaliserHeure(?string $valeur): ?string
    {
        if (!preg_match('/^\s*(\d{1,2})\s*[:hH.]?\s*(\d{2})?(?::\d{2})?\s*$/', (string) $valeur, $m)) {
            return null;
        }
        $h = (int) $m[1];
        $min = (int) ($m[2] ?? 0);

        return $h <= 23 && $min <= 59 ? sprintf('%02d:%02d', $h, $min) : null;
    }

    /**
     * Heures saisies « 8h », « 08h00 », « 8.30 » ou « 08:00:00 » ramenées à HH:MM dans la requête, avant la
     * validation (date_format:H:i, after:…). Une valeur illisible est laissée telle quelle pour que la
     * validation la refuse.
     */
    public static function normaliserHeuresRequete(\Illuminate\Http\Request $request, array $champs = ['heure_debut', 'heure_fin']): void
    {
        $request->merge(collect($champs)
            ->filter(fn ($champ) => $request->filled($champ) && is_string($request->input($champ)))
            ->mapWithKeys(fn ($champ) => [$champ => self::normaliserHeure($request->input($champ)) ?? $request->input($champ)])
            ->all());
    }

    /**
     * Disposition de la grille : chaque cours enregistré (web ou mobile) trouve
     * une case. Un cours va dans la première ligne dont la plage contient son
     * heure de début et dont la case est libre ce jour-là ; sinon une ligne est
     * ajoutée à son horaire. Les récréations suivent leur ligne.
     *
     * @return array{lignes: array<string, array>, horaires: array<string, array{debut: string, fin: string}>, recreations: array<string, int>, placement: array<string, array<string, object>>, non_places: int}
     */
    public static function disposer(int $idClasse, int $idAnnee, Collection $cours): array
    {
        $base = self::lire($idClasse, $idAnnee, $cours);
        $plages = [];
        foreach (self::LIGNES as $cle) {
            if (isset($base['horaires'][$cle])) {
                $plages[] = ['debut' => substr($base['horaires'][$cle]['debut'], 0, 5), 'fin' => substr($base['horaires'][$cle]['fin'], 0, 5), 'recre' => (int) ($base['recreations'][$cle] ?? 0), 'jours' => $base['recreations_jours'][$cle] ?? null];
            }
        }

        $cours = $cours->filter(fn ($c) => self::normaliserHeure($c->heure_debut ?? null) && in_array($c->jour, self::JOURS, true))
            ->sortBy(fn ($c) => array_search($c->jour, self::JOURS, true).' '.self::normaliserHeure($c->heure_debut))->values();

        // Lignes ajoutées pour les cours sans case, puis nouveau placement, jusqu'à ce que tous soient placés.
        $tours = 0;
        while (true) {
            usort($plages, fn ($a, $b) => self::minutes($a['debut']) <=> self::minutes($b['debut']));
            [$placement, $restants] = self::placer($plages, $cours);
            if ($restants === [] || count($plages) >= count(self::LIGNES) || ++$tours > 20) {
                break;
            }
            foreach ($restants as $c) {
                if (count($plages) >= count(self::LIGNES)) {
                    break;
                }
                $debut = self::normaliserHeure($c->heure_debut);
                $fin = self::normaliserHeure($c->heure_fin);
                $finMinutes = $fin && self::minutes($fin) > self::minutes($debut) ? self::minutes($fin) : self::minutes($debut) + 60;
                $plages[] = ['debut' => $debut, 'fin' => sprintf('%02d:%02d', intdiv($finMinutes, 60) % 24, $finMinutes % 60), 'recre' => 0];
            }
        }

        $lignes = []; $horaires = []; $recreations = []; $recreationsJours = []; $parCle = [];
        foreach (array_slice(self::LIGNES, 0, max(self::LIGNES_MIN, count($plages))) as $i => $cle) {
            $lignes[$cle] = isset($plages[$i]) ? ['debut' => $plages[$i]['debut'], 'fin' => $plages[$i]['fin']] : [];
            if (isset($plages[$i])) {
                $horaires[$cle] = $lignes[$cle];
                if ($plages[$i]['recre'] > 0) {
                    $recreations[$cle] = $plages[$i]['recre'];
                    if (!empty($plages[$i]['jours'])) {
                        $recreationsJours[$cle] = $plages[$i]['jours'];
                    }
                }
            }
        }
        foreach ($placement as $jour => $parIndex) {
            foreach ($parIndex as $i => $c) {
                $parCle[$jour][self::LIGNES[$i]] = $c;
            }
        }

        return ['lignes' => $lignes, 'horaires' => $horaires, 'recreations' => $recreations, 'recreations_jours' => $recreationsJours, 'placement' => $parCle, 'non_places' => count($restants)];
    }

    /** @return array{0: array<string, array<int, object>>, 1: array<int, object>} */
    private static function placer(array $plages, Collection $cours): array
    {
        $placement = []; $restants = [];
        foreach ($cours as $c) {
            $debut = self::minutes(self::normaliserHeure($c->heure_debut));
            $place = false;
            foreach ($plages as $i => $p) {
                if ($debut >= self::minutes($p['debut']) && $debut < max(self::minutes($p['fin']), self::minutes($p['debut']) + 1) && !isset($placement[$c->jour][$i])) {
                    $placement[$c->jour][$i] = $c;
                    $place = true;
                    break;
                }
            }
            if (!$place) {
                $restants[] = $c;
            }
        }

        return [$placement, $restants];
    }


    /** @return array{horaires: array<string, array{debut: string, fin: string}>, recreations: array<string, int>} */
    public static function lire(int $idClasse, int $idAnnee, ?Collection $cours = null): array
    {
        if (SchemaExiste::table('emploi_du_temps_grilles')) {
            $grille = DB::table('emploi_du_temps_grilles')->where('id_classe', $idClasse)->where('id_annee_scolaire', $idAnnee)->first();
            if ($grille) {
                return [
                    'horaires' => (array) json_decode((string) $grille->horaires, true),
                    'recreations' => array_map('intval', (array) json_decode((string) $grille->recreations, true)),
                    'recreations_jours' => self::joursValides((array) json_decode((string) ($grille->recreations_jours ?? ''), true)),
                ];
            }
        }

        return self::depuisCours($cours ?? collect());
    }

    /**
     * {ligne: [jours]} nettoyé : jours connus, dans l'ordre de la semaine ;
     * une récréation de tous les jours n'a pas besoin de liste.
     *
     * @return array<string, list<string>>
     */
    public static function joursValides(array $recreationsJours): array
    {
        $propres = [];
        foreach ($recreationsJours as $cle => $jours) {
            $jours = is_string($jours) ? explode(',', $jours) : (array) $jours;
            $jours = array_values(array_intersect(self::JOURS, array_map('trim', $jours)));
            if (in_array($cle, self::LIGNES, true) && $jours !== [] && count($jours) < count(self::JOURS)) {
                $propres[$cle] = $jours;
            }
        }

        return $propres;
    }

    /**
     * À partir de cette durée, une pause n'est plus une récréation : c'est la
     * grande pause de la mi-journée (ex. 12 h – 14 h), après laquelle vient le soir.
     */
    public const PAUSE_SOIR_MINUTES = 60;

    public static function estPauseSoir(int $minutes): bool
    {
        return $minutes >= self::PAUSE_SOIR_MINUTES;
    }

    /**
     * $recreationsJours : {ligne: ["Mercredi", …]} pour une récréation de
     * certains jours seulement ; null garde ce qui était enregistré (ex.
     * enregistrement depuis l'application mobile, qui ne gère pas encore les jours).
     */
    public static function enregistrer(int $idClasse, int $idAnnee, array $horaires, array $recreations, ?array $recreationsJours = null): void
    {
        $horaires = array_filter(
            array_intersect_key($horaires, array_flip(self::LIGNES)),
            fn ($h) => is_array($h) && self::heure($h['debut'] ?? null) && self::heure($h['fin'] ?? null)
        );
        $recreations = array_filter(
            array_map('intval', array_intersect_key($recreations, array_flip(self::LIGNES))),
            fn ($minutes) => $minutes > 0 && $minutes <= 240
        );
        if ($recreationsJours === null) {
            $recreationsJours = self::lire($idClasse, $idAnnee)['recreations_jours'] ?? [];
        }
        // Seules les récréations (moins d'1 h) peuvent être limitées à certains jours.
        $recreationsJours = array_filter(
            array_intersect_key(self::joursValides($recreationsJours), $recreations),
            fn ($jours, $cle) => !self::estPauseSoir($recreations[$cle]),
            ARRAY_FILTER_USE_BOTH
        );

        DB::table('emploi_du_temps_grilles')->updateOrInsert(
            ['id_classe' => $idClasse, 'id_annee_scolaire' => $idAnnee],
            ['horaires' => json_encode($horaires), 'recreations' => json_encode($recreations)]
                + (SchemaExiste::colonne('emploi_du_temps_grilles', 'recreations_jours') ? ['recreations_jours' => $recreationsJours ? json_encode($recreationsJours) : null] : [])
                + ['updated_at' => now(), 'created_at' => now()]
        );
    }

    /**
     * Ajoute une ligne d'une heure juste après la ligne $apres (après sa
     * récréation s'il y en a une), raccourcie si la ligne suivante commence plus tôt.
     * Null si la grille est pleine.
     *
     * Avec $avantPause, l'heure se place juste après la ligne, avant sa
     * récréation, qui passe alors après la nouvelle heure.
     *
     * @return array{0: array<string, array{debut: string, fin: string}>, 1: array{debut: string, fin: string}, 2: array<string, int>, 3: string}|null
     */
    public static function insererApres(array $horaires, array $recreations, string $apres, bool $avantPause = false): ?array
    {
        $cle = collect(self::LIGNES)->first(fn ($c) => !isset($horaires[$c]));
        if ($cle === null) {
            return null;
        }

        $pause = max(0, (int) ($recreations[$apres] ?? 0));
        $avantPause = $avantPause && $pause > 0 && isset($horaires[$apres]);
        if ($avantPause) {
            $debut = self::minutes($horaires[$apres]['fin']);
            unset($recreations[$apres]);
            $recreations[$cle] = $pause;
        } elseif (isset($horaires[$apres])) {
            $debut = self::minutes($horaires[$apres]['fin']) + $pause;
        } else {
            $fins = array_map(fn ($h) => self::minutes($h['fin']), $horaires);
            $debut = $fins ? max($fins) : 8 * 60;
        }
        $suivantes = array_filter(array_map(fn ($h) => self::minutes($h['debut']), $horaires), fn ($m) => $m >= $debut);
        $fin = $debut + 60;
        if ($avantPause) {
            // Avant la pause : l'heure garde sa durée ; la suite se règle ensuite à la main.
        } elseif ($suivantes && min($suivantes) - $debut >= 30) {
            $fin = min($fin, min($suivantes));
        }
        $debut = min($debut, 23 * 60);
        $fin = min(max($fin, $debut + 30), 23 * 60 + 59);

        $nouvelle = ['debut' => sprintf('%02d:%02d', intdiv($debut, 60), $debut % 60), 'fin' => sprintf('%02d:%02d', intdiv($fin, 60), $fin % 60)];
        $horaires[$cle] = $nouvelle;

        return [$horaires, $nouvelle, $recreations, $cle];
    }

    /** Horaires et récréations déduits des cours enregistrés. */
    public static function depuisCours(Collection $cours): array
    {
        $plages = $cours
            ->filter(fn ($c) => self::normaliserHeure($c->heure_debut ?? null) && self::normaliserHeure($c->heure_fin ?? null))
            ->groupBy(fn ($c) => self::normaliserHeure($c->heure_debut))
            ->map(fn ($groupe, $debut) => ['debut' => $debut, 'fin' => $groupe->map(fn ($c) => self::normaliserHeure($c->heure_fin))->max()])
            ->sortKeys()
            ->values()
            ->take(count(self::LIGNES));

        $horaires = []; $recreations = [];
        foreach ($plages as $i => $plage) {
            $cle = self::LIGNES[$i];
            $horaires[$cle] = $plage;
            $suivante = $plages[$i + 1] ?? null;
            if ($suivante) {
                $ecart = self::minutes($suivante['debut']) - self::minutes($plage['fin']);
                if ($ecart > 0 && $ecart <= 240) {
                    $recreations[$cle] = $ecart;
                }
            }
        }

        return ['horaires' => $horaires, 'recreations' => $recreations, 'recreations_jours' => []];
    }

    private static function heure(?string $valeur): bool
    {
        return (bool) preg_match('/^\d{2}:\d{2}(:\d{2})?$/', (string) $valeur);
    }

    private static function minutes(string $heure): int
    {
        [$h, $m] = array_map('intval', explode(':', $heure) + [0, 0]);

        return $h * 60 + $m;
    }
}
