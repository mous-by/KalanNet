<?php

namespace App\Support\Excel;

use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

/**
 * Écriture des fichiers Excel : un texte qui commence par « = » reste un texte, jamais une formule. Un nom ou une
 * observation saisi dans KalanNet (« =HYPERLINK(...) ») ne peut donc pas s'exécuter à l'ouverture d'un export.
 * KalanNet n'écrit lui-même aucune formule par setCellValue ; les formules des canevas chargés depuis un fichier
 * ne passent pas par ici.
 */
class TexteSansFormule extends DefaultValueBinder
{
    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (is_string($value) && strlen($value) > 1 && $value[0] === '=') {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    /** Lecture d'un fichier reçu : la valeur enregistrée d'une formule, sans la recalculer. */
    public static function lire(Cell $cell): string
    {
        return trim((string) ($cell->isFormula() ? $cell->getOldCalculatedValue() : $cell->getFormattedValue()));
    }
}
