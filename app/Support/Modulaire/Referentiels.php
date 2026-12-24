<?php

namespace App\Support\Modulaire;

use App\Models\Filiere;
use App\Models\ModuleFormation;
use App\Support\SchemaExiste;
use Illuminate\Support\Facades\DB;

/**
 * Référentiels de modules fournis par un établissement (fichiers JSON de resources/data/referentiels),
 * chargés tels quels dans une école ; les anomalies de la liste reçue sont signalées, jamais corrigées en silence.
 */
class Referentiels
{
    public const DISPONIBLES = ['ifp_segou' => 'Référentiel de 9 filières de l\'ETP'];

    public static function lire(string $cle): array
    {
        if (!isset(self::DISPONIBLES[$cle])) {
            throw new \InvalidArgumentException("Référentiel inconnu : {$cle}");
        }

        $donnees = json_decode(file_get_contents(resource_path("data/referentiels/{$cle}.json")), true, flags: JSON_THROW_ON_ERROR);
        return $donnees;
    }

    /** Numéros manquants et intitulés répétés. */
    public static function anomalies(array $modules): array
    {
        $anomalies = [];
        $numeros = array_map(fn ($m) => (int) $m['numero'], $modules);
        if ($numeros) {
            $manquants = array_values(array_diff(range(1, max($numeros)), $numeros));
            if ($manquants) {
                $anomalies[] = (count($manquants) > 1 ? 'Numéros absents de la liste : ' : 'Numéro absent de la liste : ')
                    .self::plages($manquants).'.';
            }
        }

        $parIntitule = [];
        foreach ($modules as $m) {
            $parIntitule[mb_strtolower(trim($m['intitule']))][] = (int) $m['numero'];
        }
        foreach ($parIntitule as $nums) {
            if (count($nums) > 1) {
                $anomalies[] = 'Modules '.implode(' et ', $nums).' : même intitulé.';
            }
        }

        return $anomalies;
    }

    /** [3,4,5,7] -> "3 à 5, 7" */
    public static function plages(array $nombres): string
    {
        sort($nombres);
        $plages = [];
        $debut = $prec = array_shift($nombres);
        foreach ([...$nombres, null] as $n) {
            if ($n !== null && $n === $prec + 1) {
                $prec = $n;
                continue;
            }
            $plages[] = $debut === $prec ? (string) $debut : ($prec === $debut + 1 ? "{$debut}, {$prec}" : "{$debut} à {$prec}");
            $debut = $prec = $n;
        }

        return implode(', ', $plages);
    }

    /**
     * Crée (ou complète) les filières choisies dans l'école, avec leurs modules.
     * Une filière déjà présente (même code) garde ses modules ; seuls les numéros absents sont ajoutés.
     *
     * @return array{filieres:int, modules:int}
     */
    public static function charger(string $cle, array $codes, int $idEcole, ?int $idCycle): array
    {
        $donnees = self::lire($cle);
        $bilan = ['filieres' => 0, 'modules' => 0];

        DB::transaction(function () use ($donnees, $codes, $idEcole, $idCycle, &$bilan) {
            foreach ($donnees['filieres'] as $f) {
                if (!in_array($f['code'], $codes, true)) {
                    continue;
                }

                $filiere = Filiere::withoutGlobalScopes()->where('id_ecole', $idEcole)->where('code', $f['code'])->first();
                if (!$filiere) {
                    $filiere = Filiere::withoutGlobalScopes()->create([
                        'id_ecole' => $idEcole, 'code' => $f['code'], 'nom_filiere' => mb_substr($f['nom'], 0, 100),
                        'id_cycle' => $idCycle, 'actif' => true,
                    ] + (SchemaExiste::colonne('filieres', 'secteur') ? ['secteur' => $f['secteur'] ?? null] : []));
                    $bilan['filieres']++;
                } elseif ($idCycle && !$filiere->id_cycle) {
                    $filiere->update(['id_cycle' => $idCycle]);
                }
                if (!empty($f['secteur']) && !$filiere->secteur && SchemaExiste::colonne('filieres', 'secteur')) {
                    $filiere->update(['secteur' => $f['secteur']]);
                }

                $existants = ModuleFormation::withoutGlobalScopes()->where('id_filiere', $filiere->id_filiere)->pluck('numero')->all();
                foreach ($f['modules'] as $m) {
                    if (in_array((int) $m['numero'], $existants, true)) {
                        continue;
                    }
                    ModuleFormation::withoutGlobalScopes()->create([
                        'id_ecole' => $idEcole,
                        'id_filiere' => $filiere->id_filiere,
                        'numero' => (int) $m['numero'],
                        'intitule' => mb_substr($m['intitule'], 0, 255),
                        'rubrique' => !empty($m['enseignement_general']) ? Rubriques::DISCIPLINAIRE : (Rubriques::valide($m['rubrique'] ?? null) ? $m['rubrique'] : Rubriques::PARTICULIERE),
                        'enseignement_general' => !empty($m['enseignement_general']),
                        'seuil' => 60,
                        'actif' => true,
                    ]);
                    $bilan['modules']++;
                }
            }
        });

        return $bilan;
    }
}
