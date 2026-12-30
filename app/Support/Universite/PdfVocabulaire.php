<?php

namespace App\Support\Universite;

use Barryvdh\DomPDF\PDF;

/** PDF de l'établissement : vocabulaire de l'enseignement supérieur appliqué au HTML avant le rendu (voir Vocabulaire). */
class PdfVocabulaire extends PDF
{
    public function loadHTML(string $string, ?string $encoding = null): self
    {
        return parent::loadHTML(Vocabulaire::actif() ? Vocabulaire::remplacer($string) : $string, $encoding);
    }
}
