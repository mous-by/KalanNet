<?php

namespace App\Support\Modulaire;

use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;

/**
 * Référentiel des modules d'une filière en Excel : modèle à remplir et lecture du fichier rempli.
 * Le fichier est vérifié en entier ; à la moindre erreur rien n'est importé.
 */
class ExcelModules
{
    public const MAX_LIGNES = 200;

    /** Colonne => [clé, titre, largeur]. */
    public const COLONNES = [
        'A' => ['numero', 'N° *', 8],
        'B' => ['intitule', 'Intitulé du module *', 60],
        'C' => ['rubrique', 'Rubrique', 26],
        'D' => ['enseignement_general', 'Enseignement général', 20],
        'E' => ['annee_formation', 'Année prévue', 14],
        'F' => ['volume_horaire', 'Volume horaire', 14],
        'G' => ['seuil', 'Seuil de validation (/100)', 22],
        'H' => ['est_stage', 'Stage', 10],
    ];

    public function modele(): Spreadsheet
    {
        $classeur = new Spreadsheet;
        $classeur->getProperties()->setTitle('Modèle du référentiel des modules')->setCreator('KalanNet');

        $listes = $classeur->getActiveSheet()->setTitle('Listes');
        $listes->fromArray([['Rubrique', 'Oui / Non'], ...array_map(null, array_values(Rubriques::LIBELLES), ['Oui', 'Non', null])], null, 'A1');
        $listes->setSheetState('hidden');

        $feuille = $classeur->createSheet(0)->setTitle('Modules');
        foreach (self::COLONNES as $col => [, $titre, $largeur]) {
            $feuille->setCellValue("{$col}1", $titre);
            $feuille->getColumnDimension($col)->setWidth($largeur);
        }
        $feuille->getStyle('A1:H1')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $feuille->getStyle('A1:H1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('1F4E79');
        $feuille->freezePane('A2');
        $feuille->fromArray([
            [1, 'Métier et formation', Rubriques::LIBELLES[Rubriques::PARTICULIERE], 'Non', 1, 30, 60, 'Non'],
            [2, 'Français', Rubriques::LIBELLES[Rubriques::DISCIPLINAIRE], 'Oui', 1, 60, 60, 'Non'],
        ], null, 'A2');

        $fin = self::MAX_LIGNES + 1;
        $this->liste($feuille, "C2:C{$fin}", '=Listes!$A$2:$A$4');
        $this->liste($feuille, "D2:D{$fin}", '=Listes!$B$2:$B$3');
        $this->liste($feuille, "H2:H{$fin}", '=Listes!$B$2:$B$3');

        $aide = $classeur->createSheet()->setTitle('Mode d\'emploi');
        $consignes = [
            'Une ligne par module, à partir de la ligne 2 (les deux lignes d\'exemple sont à remplacer). Ne modifiez pas la ligne des titres.',
            'Obligatoires : N° (nombre entier, unique dans la filière) et Intitulé.',
            'Rubrique : compétence particulière, générale (ou transversale), ou disciplinaire (enseignement général : maths, français, EPS…). Vide : particulière.',
            'Enseignement général : Oui pour EPS, français, mathématiques… (catégorie disciplinaire si la rubrique est vide). Ces modules ne figurent ni sur le relevé de compétences, ni dans la moyenne, ni dans les dettes.',
            'Année prévue : année de formation où le module est prévu (1, 2, 3…). Facultatif.',
            'Seuil de validation : note sur 100 à atteindre pour valider le module. Vide : 60.',
            'Un module dont le numéro existe déjà dans la filière est mis à jour ; les autres sont ajoutés.',
        ];
        $aide->fromArray(array_merge([['Référentiel des modules — mode d\'emploi'], ['']], array_map(fn ($c, $i) => [($i + 1).'. '.$c], $consignes, array_keys($consignes))), null, 'A1');
        $aide->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $aide->getColumnDimension('A')->setWidth(120);

        $classeur->setActiveSheetIndex(0);

        return $classeur;
    }

    /**
     * @return array{modules: list<array>, erreurs: list<string>}
     */
    public function lire(string $chemin): array
    {
        $feuille = IOFactory::load($chemin)->getSheet(0);
        $modules = [];
        $erreurs = [];
        $vus = [];

        foreach ($feuille->getRowIterator(2) as $ligne) {
            $n = $ligne->getRowIndex();
            $v = [];
            foreach (self::COLONNES as $col => [$cle]) {
                $v[$cle] = \App\Support\Excel\TexteSansFormule::lire($feuille->getCell("{$col}{$n}"));
            }
            if (implode('', $v) === '') {
                continue;
            }
            if (count($modules) + count($erreurs) >= self::MAX_LIGNES) {
                $erreurs[] = self::MAX_LIGNES.' modules au plus par fichier.';
                break;
            }

            $faute = [];
            if (!ctype_digit($v['numero']) || (int) $v['numero'] < 1) {
                $faute[] = 'le N° doit être un nombre entier positif';
            } elseif (isset($vus[(int) $v['numero']])) {
                $faute[] = "le N° {$v['numero']} figure déjà à la ligne {$vus[(int) $v['numero']]}";
            }
            if ($v['intitule'] === '') {
                $faute[] = 'l\'intitulé est vide';
            }
            $rubrique = $this->rubrique($v['rubrique']);
            if ($rubrique === false) {
                $faute[] = 'rubrique inconnue « '.$v['rubrique'].' »';
            }
            $general = $this->ouiNon($v['enseignement_general']);
            $stage = $this->ouiNon($v['est_stage']);
            if ($general === null || $stage === null) {
                $faute[] = 'Enseignement général et Stage : Oui ou Non';
            }
            foreach (['annee_formation' => 'Année prévue', 'volume_horaire' => 'Volume horaire'] as $cle => $titre) {
                if ($v[$cle] !== '' && !ctype_digit($v[$cle])) {
                    $faute[] = "{$titre} : nombre entier attendu";
                }
            }
            $seuil = str_replace(',', '.', $v['seuil']);
            if ($seuil !== '' && (!is_numeric($seuil) || $seuil < 0 || $seuil > 100)) {
                $faute[] = 'le seuil doit être compris entre 0 et 100';
            }

            if ($faute) {
                $erreurs[] = "Ligne {$n} : ".implode(' ; ', $faute).'.';
                continue;
            }

            $vus[(int) $v['numero']] = $n;
            $modules[] = [
                'numero' => (int) $v['numero'],
                'intitule' => mb_substr($v['intitule'], 0, 255),
                // « Enseignement général : Oui » rend le module disciplinaire, quelle que soit la rubrique écrite.
                'rubrique' => $general ? Rubriques::DISCIPLINAIRE : ($rubrique ?? Rubriques::PARTICULIERE),
                'enseignement_general' => $general || Rubriques::estDisciplinaire($rubrique),
                'annee_formation' => $v['annee_formation'] === '' ? null : (int) $v['annee_formation'],
                'volume_horaire' => $v['volume_horaire'] === '' ? null : (int) $v['volume_horaire'],
                'seuil' => $seuil === '' ? 60.0 : (float) $seuil,
                'est_stage' => (bool) $stage,
            ];
        }

        if (!$modules && !$erreurs) {
            $erreurs[] = 'Le fichier ne contient aucun module.';
        }

        return ['modules' => $modules, 'erreurs' => $erreurs];
    }

    /** null = vide (rubrique par défaut), false = inconnue. */
    private function rubrique(string $texte): string|false|null
    {
        if ($texte === '') {
            return null;
        }
        $t = $this->simplifier($texte);
        foreach (Rubriques::LIBELLES as $cle => $libelle) {
            if ($t === $cle || $t === $this->simplifier($libelle) || str_contains($t, $cle)) {
                return $cle;
            }
        }

        return false;
    }

    /** false pour vide ou non, true pour oui, null si illisible. */
    private function ouiNon(string $texte): ?bool
    {
        $t = $this->simplifier($texte);

        return match (true) {
            in_array($t, ['', 'non', 'n', '0', 'no'], true) => false,
            in_array($t, ['oui', 'o', '1', 'yes', 'x'], true) => true,
            default => null,
        };
    }

    private function simplifier(string $texte): string
    {
        $t = mb_strtolower(trim($texte));

        return strtr($t, ['é' => 'e', 'è' => 'e', 'ê' => 'e', 'à' => 'a', 'ç' => 'c', 'î' => 'i', 'ô' => 'o']);
    }

    private function liste($feuille, string $plage, string $source): void
    {
        $validation = $feuille->getCell(explode(':', $plage)[0])->getDataValidation();
        $validation->setType(DataValidation::TYPE_LIST)->setAllowBlank(true)->setShowDropDown(true)
            ->setShowErrorMessage(true)->setFormula1($source);
        $feuille->setDataValidation($plage, $validation);
    }
}
