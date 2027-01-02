<?php

namespace App\Services\Rapports;

use App\Support\CandidatsBacDonnees as Donnees;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\NamedRange;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Candidats au BAC au format de la maquette de saisie du Centre national des examens : feuille « NOUVEAUX CANDIDATS
 * {session} », mêmes colonnes (A à X) dans le même ordre, mêmes valeurs et mêmes listes de choix, pour que l'académie
 * reprenne le fichier tel quel.
 */
class ExcelCandidatsBac
{
    public const COLONNES = [
        'N° Ordre', 'PRENOMS', 'NOM', 'SEXE', 'JOUR DE NAISSANCE', 'MOIS DE NAISSANCE', 'ANNÉE DE NAISSANCE', 'LIEU DE NAISS',
        'N° MLE', 'ETABLIS', 'STATUT ETAB', 'PRENOMS DU PERE', 'NOMS DU PERE', 'PRENOMS DE LA MERE', 'NOMS DE LA MERE',
        'NATIONALITE', 'ANNEE_DEF', 'AJOURNEMENT', "N° DECISION D'AJOURNEMENT SCOLARITE", 'SERIE', 'LV1',
        'LV2 / OU / OPTIONS ARTS', 'STATUT ELEVE', 'OPTION',
    ];

    /** Une ligne de la feuille (valeurs des colonnes A à X). */
    public static function ligne(int $numero, array $l, array $e): array
    {
        $maj = fn ($v) => ($v = trim((string) $v)) === '' ? null : Str::upper($v);

        return [
            $numero, $l['prenom'], $maj($l['nom']), $l['sexe'], is_numeric($l['jour']) ? (int) $l['jour'] : $l['jour'], $l['mois'], $l['annee'] !== null ? (is_numeric($l['annee']) ? (int) $l['annee'] : $l['annee']) : null,
            $l['lieu'], $l['matricule'], $e['sigle'], $e['statut_etab'], $l['prenom_pere'], $maj($l['nom_pere']), $l['prenom_mere'],
            $maj($l['nom_mere']), $maj($l['nationalite']), $l['annee_def'], ($l['ajournement'] ?? 'Non') === 'Oui' ? 1 : 0,
            ($l['ajournement'] ?? 'Non') === 'Oui' ? ($l['ref_ajournement'] ?: null) : 0, $e['serie'], $l['lv1'], $l['lv2'],
            $l['statut_eleve'], $l['option'],
        ];
    }

    public static function classeur(array $e, array $lignes): Spreadsheet
    {
        $classeur = new Spreadsheet();
        $f = $classeur->getActiveSheet();
        $f->setTitle('NOUVEAUX CANDIDATS '.$e['session']);
        $f->fromArray(self::COLONNES, null, 'A1');
        $f->getStyle('A1:X1')->getFont()->setBold(true);
        $f->getStyle('A1:X1')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('D9E1F2');
        $f->getStyle('A1:X1')->getAlignment()->setWrapText(true)->setVertical('center');
        $f->getRowDimension(1)->setRowHeight(42);

        $r = 2;
        foreach ($lignes as $i => $l) {
            foreach (self::ligne($i + 1, $l, $e) as $c => $valeur) {
                $cellule = $f->getCell([$c + 1, $r]);
                // Matricule, noms, références : toujours du texte (pas de zéro initial perdu ni de notation scientifique).
                if (is_string($valeur) && !in_array($c, [4, 6], true)) {
                    $cellule->setValueExplicit($valeur, DataType::TYPE_STRING);
                } else {
                    $cellule->setValue($valeur);
                }
            }
            $r++;
        }
        $derniere = max(1000, $r + 100);
        self::listes($classeur, $f, $derniere);

        foreach (['A' => 7, 'B' => 20, 'C' => 16, 'D' => 6, 'E' => 8, 'F' => 12, 'G' => 8, 'H' => 18, 'I' => 18, 'J' => 14, 'K' => 7,
            'L' => 18, 'M' => 14, 'N' => 18, 'O' => 14, 'P' => 12, 'Q' => 9, 'R' => 8, 'S' => 16, 'T' => 8, 'U' => 11, 'V' => 16, 'W' => 8, 'X' => 11] as $col => $largeur) {
            $f->getColumnDimension($col)->setWidth($largeur);
        }
        $f->freezePane('D2');
        $f->setAutoFilter('A1:X'.max(1, $r - 1));
        $f->getPageSetup()->setOrientation('landscape')->setFitToWidth(1)->setFitToHeight(0);

        return $classeur;
    }

    /** Listes de choix de la maquette ; la colonne V dépend de la série (plages nommées d'une feuille cachée). */
    private static function listes(Spreadsheet $classeur, Worksheet $f, int $derniere): void
    {
        $liste = function (string $colonne, string $formule) use ($f, $derniere) {
            $v = new DataValidation();
            $v->setType(DataValidation::TYPE_LIST)->setAllowBlank(true)->setShowDropDown(true)->setShowErrorMessage(true)
                ->setErrorTitle('Valeur non prévue')->setError('Choisissez une valeur de la liste.')->setFormula1($formule);
            $v->setSqref($colonne.'2:'.$colonne.$derniere);
            $f->setDataValidation($colonne.'2:'.$colonne.$derniere, $v);
        };
        $liste('D', '"M,F"');
        $liste('E', '"'.implode(',', array_merge(range(1, 31), ['VERS'])).'"');
        $liste('F', '"'.implode(',', array_merge(Donnees::MOIS, ['VERS'])).'"');
        $liste('K', '"'.implode(',', array_keys(Donnees::STATUTS_ETAB)).'"');
        $liste('T', '"'.implode(',', Donnees::SERIES).'"');
        $liste('U', '"'.implode(',', Donnees::LV1).'"');
        $liste('W', '"'.implode(',', array_keys(Donnees::STATUTS_ELEVE)).'"');
        $liste('X', '"'.implode(',', Donnees::OPTIONS).'"');

        $m = $classeur->createSheet();
        $m->setTitle('MATIERES');
        $col = 1;
        foreach (Donnees::LV2_PAR_SERIE as $serie => $choix) {
            $lettre = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($col);
            $m->setCellValue($lettre.'1', $serie);
            foreach ($choix as $k => $valeur) {
                $m->setCellValue($lettre.($k + 2), $valeur);
            }
            $classeur->addNamedRange(new NamedRange($serie, $m, '$'.$lettre.'$2:$'.$lettre.'$'.(count($choix) + 1)));
            $col++;
        }
        $m->setSheetState(Worksheet::SHEETSTATE_VERYHIDDEN);
        $liste('V', 'INDIRECT(T2)');
        $classeur->setActiveSheetIndex(0);
    }

    public static function telecharger(array $e, array $lignes, string $nom)
    {
        $classeur = self::classeur($e, $lignes);

        return response()->streamDownload(function () use ($classeur) {
            (new Xlsx($classeur))->save('php://output');
            $classeur->disconnectWorksheets();
        }, $nom.'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Cache-Control' => 'no-store, private']);
    }
}
