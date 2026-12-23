<?php

namespace App\Support\Modulaire;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Export Excel d'un tableau des documents modulaires : titre, contexte, ligne d'en-têtes, lignes. */
class ExcelTableau
{
    /** @param list<string> $contexte @param list<string> $entetes @param iterable<list<scalar|null>> $lignes */
    public static function telecharger(string $titre, array $contexte, array $entetes, iterable $lignes, string $fichier): StreamedResponse
    {
        $classeur = new Spreadsheet;
        $classeur->getProperties()->setTitle($titre)->setCreator('KalanNet');
        $feuille = $classeur->getActiveSheet()->setTitle(mb_substr(preg_replace('~[\\\\/?*\[\]:]~', ' ', $titre), 0, 31));

        $feuille->setCellValue('A1', $titre);
        $feuille->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $ligne = 2;
        foreach ($contexte as $texte) {
            $feuille->setCellValue('A'.$ligne++, $texte);
        }
        $ligne++;
        $debut = $ligne;
        $feuille->fromArray($entetes, null, 'A'.$ligne);
        $fin = Coordinate::stringFromColumnIndex(count($entetes));
        $feuille->getStyle("A{$ligne}:{$fin}{$ligne}")->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $feuille->getStyle("A{$ligne}:{$fin}{$ligne}")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('1F4E79');
        foreach ($lignes as $valeurs) {
            $feuille->fromArray(array_values($valeurs), null, 'A'.(++$ligne), true);
        }
        for ($c = 1; $c <= count($entetes); $c++) {
            $feuille->getColumnDimension(Coordinate::stringFromColumnIndex($c))->setAutoSize(true);
        }
        $feuille->freezePane('A'.($debut + 1));

        return response()->streamDownload(function () use ($classeur) {
            (new Xlsx($classeur))->save('php://output');
        }, $fichier, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
