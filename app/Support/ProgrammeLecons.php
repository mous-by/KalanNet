<?php

namespace App\Support;

use App\Models\Classe;
use App\Models\Matiere;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Leçons du programme officiel d'une classe de l'école pour une matière.
 *
 * Un programme (programme_classes) est rattaché à une classe officielle et à une matière. La table matiere
 * contient des doublons (ex. « Mathématiques » et « Mathématiques  » avec deux ids) : l'école peut utiliser
 * l'un et le programme officiel l'autre. Un programme correspond donc à la classe si la classe officielle
 * est la même et si la matière a le même id OU le même nom (sans accents, casse ni espaces).
 */
class ProgrammeLecons
{
    /**
     * Leçons par « idClasse_idMatiere » pour des attributions (LigneClasse avec classe et matiere chargées).
     *
     * @return Collection<string, Collection<int, object{id_lecon:int, id_programme_classe:int, numero:mixed, titre:string}>>
     */
    public static function parClasseMatiere(iterable $lignes): Collection
    {
        $lignes = collect($lignes)->filter(fn ($ligne) => $ligne->classe?->id_classe_officielle && $ligne->id_matiere);
        $programmes = self::programmesDesClassesOfficielles(
            $lignes->map(fn ($ligne) => (int) $ligne->classe->id_classe_officielle)->unique()->values()->all()
        );
        if ($programmes->isEmpty()) {
            return collect();
        }

        $leconsParProgramme = DB::table('programme_lecons')
            ->whereIn('id_programme_classe', $programmes->pluck('id_programme_classe'))
            ->get(['id_lecon', 'id_programme_classe', 'numero', 'titre'])
            ->groupBy('id_programme_classe');

        $resultat = collect();
        foreach ($lignes as $ligne) {
            $cle = $ligne->id_classe . '_' . $ligne->id_matiere;
            if ($resultat->has($cle)) {
                continue;
            }

            $lecons = self::correspondants($programmes, (int) $ligne->classe->id_classe_officielle, (int) $ligne->id_matiere, $ligne->matiere?->nom_matiere)
                ->flatMap(fn ($idProgramme) => $leconsParProgramme->get($idProgramme, collect()))
                ->unique('id_lecon')
                ->sortBy([['numero', 'asc'], ['id_lecon', 'asc']])
                ->values();

            if ($lecons->isNotEmpty()) {
                $resultat->put($cle, $lecons);
            }
        }

        return $resultat;
    }

    /**
     * Ids des programmes d'une classe de l'école pour une matière, celui de même id de matière en premier
     * (vide si la classe n'est pas rattachée à une classe officielle).
     *
     * @return Collection<int, int>
     */
    public static function programmesPour(int $idClasse, int $idMatiere): Collection
    {
        $idClasseOfficielle = (int) Classe::whereKey($idClasse)->value('id_classe_officielle');
        if (!$idClasseOfficielle) {
            return collect();
        }

        return self::correspondants(
            self::programmesDesClassesOfficielles([$idClasseOfficielle]),
            $idClasseOfficielle,
            $idMatiere,
            Matiere::whereKey($idMatiere)->value('nom_matiere')
        );
    }

    /** Nom ou titre comparable : sans accents, en minuscules, ponctuation et espaces réduits. */
    public static function normaliser(?string $texte): string
    {
        return Str::of($texte ?? '')
            ->ascii()
            ->lower()
            ->replaceMatches('/[^a-z0-9]+/', ' ')
            ->squish()
            ->toString();
    }

    private static function programmesDesClassesOfficielles(array $idsClassesOfficielles): Collection
    {
        if (empty($idsClassesOfficielles)) {
            return collect();
        }

        return DB::table('programme_classes as pc')
            ->leftJoin('matiere as m', 'm.id_matiere', '=', 'pc.id_matiere')
            ->whereIn('pc.id_classe', $idsClassesOfficielles)
            ->orderBy('pc.id_programme_classe')
            ->get(['pc.id_programme_classe', 'pc.id_classe', 'pc.id_matiere', 'm.nom_matiere'])
            ->each(fn ($programme) => $programme->nom_normalise = self::normaliser($programme->nom_matiere));
    }

    private static function correspondants(Collection $programmes, int $idClasseOfficielle, int $idMatiere, ?string $nomMatiere): Collection
    {
        $nom = self::normaliser($nomMatiere);

        return $programmes
            ->filter(fn ($programme) => (int) $programme->id_classe === $idClasseOfficielle && (
                (int) $programme->id_matiere === $idMatiere || ($nom !== '' && $programme->nom_normalise === $nom)
            ))
            ->sortBy(fn ($programme) => (int) $programme->id_matiere === $idMatiere ? 0 : 1)
            ->pluck('id_programme_classe')
            ->map(fn ($id) => (int) $id)
            ->values();
    }
}
