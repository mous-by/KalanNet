<?php

namespace App\Support\Universite;

use App\Models\LmdParcours;
use App\Models\LmdUe;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;

/**
 * Maquette d'un parcours de licence en Excel : une ligne par élément constitutif, avec son UE. Le fichier se
 * télécharge déjà rempli avec la maquette en place (ou deux lignes d'exemple), et se réimporte : UE reconnue par son
 * code, élément par son code ou son intitulé ; on ajoute et on met à jour, on ne supprime rien.
 * Le fichier est vérifié en entier ; à la moindre erreur rien n'est importé.
 */
class ExcelMaquette
{
    public const MAX_LIGNES = 300;

    /** Colonne => [clé, titre, largeur]. */
    public const COLONNES = [
        'A' => ['semestre', 'Semestre (1 à 6) *', 12],
        'B' => ['code_ue', 'Code UE *', 14],
        'C' => ['intitule_ue', 'Intitulé de l\'UE *', 40],
        'D' => ['nature', 'Nature de l\'UE', 18],
        'E' => ['non_compensable', 'UE non compensable', 14],
        'F' => ['code', 'Code élément', 14],
        'G' => ['intitule', 'Élément constitutif *', 40],
        'H' => ['credits', 'Crédits *', 10],
        'I' => ['coefficient', 'Coefficient', 12],
        'J' => ['cm', 'CM (h)', 9],
        'K' => ['td', 'TD (h)', 9],
        'L' => ['tp', 'TP (h)', 9],
        'M' => ['tpe', 'TPE (h)', 9],
    ];

    public function classeur(LmdParcours $parcours): Spreadsheet
    {
        $classeur = new Spreadsheet;
        $classeur->getProperties()->setTitle('Maquette '.$parcours->code)->setCreator('KalanNet');

        $listes = $classeur->getActiveSheet()->setTitle('Listes');
        $natures = array_values(LmdUe::NATURES);
        $listes->fromArray([['Nature', 'Oui / Non'], ...array_map(null, $natures, ['Oui', 'Non', null, null])], null, 'A1');
        $listes->setSheetState('hidden');

        $feuille = $classeur->createSheet(0)->setTitle('Maquette');
        foreach (self::COLONNES as $col => [, $titre, $largeur]) {
            $feuille->setCellValue("{$col}1", $titre);
            $feuille->getColumnDimension($col)->setWidth($largeur);
        }
        $feuille->getStyle('A1:M1')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $feuille->getStyle('A1:M1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('1F4E79');
        $feuille->freezePane('A2');

        $lignes = [];
        foreach ($parcours->ues()->with('ecues')->get() as $ue) {
            foreach ($ue->ecues as $e) {
                $lignes[] = [$ue->semestre, $ue->code, $ue->intitule, LmdUe::NATURES[$ue->nature] ?? '', $ue->non_compensable ? 'Oui' : 'Non',
                    $e->code, $e->intitule, $e->credits, $e->coefficient, $e->cm ?: null, $e->td ?: null, $e->tp ?: null, $e->tpe ?: null];
            }
        }
        $feuille->fromArray($lignes ?: [
            [1, 'UEF1.1', 'Algorithmique et programmation', 'Fondamentale', 'Non', 'ALGO1', 'Algorithmique 1', 4, null, 20, 15, 10, 30],
            [1, 'UEF1.1', 'Algorithmique et programmation', 'Fondamentale', 'Non', 'PROG1', 'Programmation C', 2, null, 10, 10, 10, 20],
        ], null, 'A2', true);

        $fin = self::MAX_LIGNES + 1;
        $this->liste($feuille, "D2:D{$fin}", '=Listes!$A$2:$A$5');
        $this->liste($feuille, "E2:E{$fin}", '=Listes!$B$2:$B$3');

        $aide = $classeur->createSheet()->setTitle('Mode d\'emploi');
        $consignes = [
            'Une ligne par élément constitutif (matière), à partir de la ligne 2. Ne modifiez pas la ligne des titres.',
            'Les lignes d\'une même UE répètent son semestre et son code ; l\'intitulé, la nature et « non compensable » sont pris sur la première ligne de l\'UE.',
            'Semestre : 1 à 6 (L1 = S1 et S2, L2 = S3 et S4, L3 = S5 et S6). Chaque semestre compte 30 crédits.',
            'Nature : Fondamentale, Méthodologique, Transversale ou Découverte. Vide : Fondamentale.',
            'UE non compensable : Oui pour une UE à acquérir pour elle-même (projet tutoré, stage).',
            'Crédits : nombre entier. Coefficient : vide, il vaut les crédits.',
            'CM, TD, TP : heures de cours magistral, de travaux dirigés et de travaux pratiques ; TPE : travail personnel de l\'étudiant.',
            'Une UE dont le code existe déjà est mise à jour, et un élément est reconnu par son code (sinon par son intitulé) ; rien n\'est supprimé.',
        ];
        $aide->fromArray(array_merge([['Maquette de la licence — mode d\'emploi'], ['']], array_map(fn ($c, $i) => [($i + 1).'. '.$c], $consignes, array_keys($consignes))), null, 'A1');
        $aide->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $aide->getColumnDimension('A')->setWidth(120);

        $classeur->setActiveSheetIndex(0);

        return $classeur;
    }

    /**
     * @return array{ues: array<string, array{semestre: int, code: string, intitule: string, nature: string, non_compensable: bool, ecues: list<array>}>, erreurs: list<string>}
     */
    public function lire(string $chemin): array
    {
        $feuille = IOFactory::load($chemin)->getSheet(0);
        $ues = [];
        $erreurs = [];
        $nb = 0;
        $natures = [];
        foreach (LmdUe::NATURES as $cle => $libelle) {
            $natures[$this->simplifier($libelle)] = $cle;
            $natures[$cle] = $cle;
        }

        foreach ($feuille->getRowIterator(2) as $ligne) {
            $n = $ligne->getRowIndex();
            $v = [];
            foreach (self::COLONNES as $col => [$cle]) {
                $v[$cle] = \App\Support\Excel\TexteSansFormule::lire($feuille->getCell("{$col}{$n}"));
            }
            if (implode('', $v) === '') {
                continue;
            }
            if (++$nb > self::MAX_LIGNES) {
                $erreurs[] = self::MAX_LIGNES.' lignes au plus par fichier.';
                break;
            }

            $faute = [];
            if (!ctype_digit($v['semestre']) || (int) $v['semestre'] < 1 || (int) $v['semestre'] > 6) {
                $faute[] = 'le semestre doit être un nombre de 1 à 6';
            }
            $codeUe = mb_strtoupper($v['code_ue']);
            if ($codeUe === '' || !preg_match('/^[\pL\pN.\-_]{1,20}$/u', $codeUe)) {
                $faute[] = 'code UE vide ou incorrect (lettres, chiffres, points, tirets ; 20 caractères au plus)';
            }
            $nature = $v['nature'] === '' ? 'fondamentale' : ($natures[$this->simplifier($v['nature'])] ?? null);
            if ($nature === null) {
                $faute[] = 'nature inconnue « '.$v['nature'].' »';
            }
            $nc = $this->ouiNon($v['non_compensable']);
            if ($nc === null) {
                $faute[] = 'UE non compensable : Oui ou Non';
            }
            if ($v['intitule'] === '') {
                $faute[] = 'l\'élément constitutif n\'a pas d\'intitulé';
            }
            if (!ctype_digit($v['credits']) || (int) $v['credits'] < 1 || (int) $v['credits'] > 30) {
                $faute[] = 'crédits : nombre entier de 1 à 30';
            }
            $coef = str_replace(',', '.', $v['coefficient']);
            if ($coef !== '' && (!is_numeric($coef) || $coef < 0.5 || $coef > 30)) {
                $faute[] = 'coefficient : nombre de 0,5 à 30';
            }
            foreach (['cm' => 'CM', 'td' => 'TD', 'tp' => 'TP', 'tpe' => 'TPE'] as $cle => $titre) {
                if ($v[$cle] !== '' && (!ctype_digit($v[$cle]) || (int) $v[$cle] > 1000)) {
                    $faute[] = "{$titre} : nombre d'heures entier";
                }
            }
            if (!$faute && isset($ues[$codeUe]) && $ues[$codeUe]['semestre'] !== (int) $v['semestre']) {
                $faute[] = "l'UE {$codeUe} est déjà au semestre {$ues[$codeUe]['semestre']} plus haut";
            }
            if (!$faute && !isset($ues[$codeUe]) && $v['intitule_ue'] === '') {
                $faute[] = "l'intitulé de l'UE {$codeUe} est vide";
            }

            if ($faute) {
                $erreurs[] = "Ligne {$n} : ".implode(' ; ', $faute).'.';
                continue;
            }

            $ues[$codeUe] ??= [
                'semestre' => (int) $v['semestre'], 'code' => $codeUe, 'intitule' => mb_substr($v['intitule_ue'], 0, 255),
                'nature' => $nature, 'non_compensable' => (bool) $nc, 'ecues' => [],
            ];
            $ues[$codeUe]['ecues'][] = [
                'code' => $v['code'] === '' ? null : mb_substr(mb_strtoupper($v['code']), 0, 20),
                'intitule' => mb_substr($v['intitule'], 0, 255),
                'credits' => (int) $v['credits'],
                'coefficient' => $coef === '' ? null : (float) $coef,
                'cm' => (int) $v['cm'], 'td' => (int) $v['td'], 'tp' => (int) $v['tp'], 'tpe' => (int) $v['tpe'],
            ];
        }

        if (!$ues && !$erreurs) {
            $erreurs[] = 'Le fichier ne contient aucun élément constitutif.';
        }

        return ['ues' => $ues, 'erreurs' => $erreurs];
    }

    /** false pour vide ou non, true pour oui, null si illisible. */
    private function ouiNon(string $texte): ?bool
    {
        return match ($this->simplifier($texte)) {
            '', 'non', 'n', '0', 'no' => false,
            'oui', 'o', '1', 'yes', 'x' => true,
            default => null,
        };
    }

    private function simplifier(string $texte): string
    {
        return mb_strtolower(\Illuminate\Support\Str::ascii(trim($texte)));
    }

    private function liste($feuille, string $plage, string $source): void
    {
        $validation = $feuille->getCell(explode(':', $plage)[0])->getDataValidation();
        $validation->setType(DataValidation::TYPE_LIST)->setAllowBlank(true)->setShowDropDown(true)
            ->setShowErrorMessage(true)->setFormula1($source);
        $feuille->setDataValidation($plage, $validation);
    }
}
