<?php

namespace App\Support\Inscriptions;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Réimport d'un fichier d'élèves complété : une ligne qui désigne un élève déjà
 * inscrit dans la classe et l'année remplit seulement les cases vides de sa
 * fiche, au lieu d'être ignorée ou de créer un doublon (ex. date de naissance
 * ajoutée dans le fichier).
 *
 * Reconnaissance : par le matricule s'il figure dans le fichier et existe ;
 * sinon par le nom et le prénom, si un seul élève de la classe les porte et
 * que les dates de naissance ne se contredisent pas.
 */
class ElevesDejaInscrits
{
    /** @var array<string, object> */
    private array $parMatricule = [];

    /** @var array<string, list<object>> */
    private array $parNom = [];

    /** @var array<int, true> élèves déjà désignés par une ligne du fichier */
    private array $utilises = [];

    public function __construct(Collection $inscrits)
    {
        foreach ($inscrits as $eleve) {
            if (trim((string) $eleve->matricule) !== '') {
                $this->parMatricule[Str::lower(trim((string) $eleve->matricule))] = $eleve;
            }
            $this->parNom[self::cleNom($eleve->prenom_eleve, $eleve->nom_eleve)][] = $eleve;
        }
    }

    public function trouver(string $prenom, string $nom, ?string $dateNaissance, ?string $matricule): ?object
    {
        $eleve = null;
        if ($matricule !== null && $matricule !== '') {
            $eleve = $this->parMatricule[Str::lower(trim($matricule))] ?? null;
        }
        if (!$eleve) {
            $candidats = array_values(array_filter(
                $this->parNom[self::cleNom($prenom, $nom)] ?? [],
                fn ($e) => !isset($this->utilises[(int) $e->id_eleve])
                    && (!$dateNaissance || empty($e->date_naissance) || substr((string) $e->date_naissance, 0, 10) === substr($dateNaissance, 0, 10))
            ));
            $eleve = count($candidats) === 1 ? $candidats[0] : null;
        }
        if ($eleve) {
            $this->utilises[(int) $eleve->id_eleve] = true;
        }

        return $eleve;
    }

    /**
     * Remplit les cases vides de la fiche (jamais ce qui est déjà rempli).
     * Vrai si quelque chose a été complété.
     */
    public static function completer(object $eleve, array $valeurs, array $etp, int $idEcole): bool
    {
        $fiche = DB::table('eleve')->where('id_eleve', $eleve->id_eleve)
            ->first(['date_naissance', 'lieu_naiss', 'adresse_eleve', 'id_matiere_lv2']);
        if (!$fiche) {
            return false;
        }

        $vide = fn ($valeur) => $valeur === null || trim((string) $valeur) === '' || trim((string) $valeur) === 'Non renseigné';
        $maj = [];
        foreach ($valeurs as $champ => $valeur) {
            if (!$vide($valeur) && $vide($fiche->{$champ} ?? null)) {
                $maj[$champ] = $valeur;
            }
        }
        if ($maj) {
            DB::table('eleve')->where('id_eleve', $eleve->id_eleve)->update($maj);
        }

        return self::completerEtp((int) $eleve->id_eleve, $etp, $idEcole) || $maj !== [];
    }

    /** Fiche ETP (cohortes modulaires) : cases vides remplies, ou fiche créée si elle n'existe pas. */
    private static function completerEtp(int $idEleve, array $etp, int $idEcole): bool
    {
        if (array_key_exists('reoriente', $etp)) {
            $etp['reoriente'] = $etp['reoriente'] === null ? null
                : in_array(Str::lower(Str::ascii((string) $etp['reoriente'])), ['oui', 'o', 'yes', '1', 'x'], true);
        }
        $etp = array_filter($etp, fn ($v) => $v !== null && $v !== '' && $v !== false);
        if ($etp === []) {
            return false;
        }

        $fiche = DB::table('eleves_etp')->where('id_eleve', $idEleve)->first();
        if (!$fiche) {
            DB::table('eleves_etp')->insert($etp + ['id_eleve' => $idEleve, 'id_ecole' => $idEcole, 'created_at' => now(), 'updated_at' => now()]);

            return true;
        }

        $maj = array_filter($etp, fn ($valeur, $champ) => $fiche->{$champ} === null || trim((string) $fiche->{$champ}) === '' || ($champ === 'reoriente' && !$fiche->reoriente), ARRAY_FILTER_USE_BOTH);
        if ($maj) {
            DB::table('eleves_etp')->where('id_eleve', $idEleve)->update($maj + ['updated_at' => now()]);
        }

        return $maj !== [];
    }

    private static function cleNom(?string $prenom, ?string $nom): string
    {
        $normaliser = fn (?string $v) => preg_replace('/\s+/', ' ', Str::lower(Str::ascii(trim((string) $v))));

        return $normaliser($nom) . '|' . $normaliser($prenom);
    }
}
