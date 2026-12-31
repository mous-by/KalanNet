<?php

namespace App\Services\Inscriptions;

use App\Models\Classe;
use App\Models\Ecole;
use App\Models\Matiere;
use App\Support\Lv2;
use App\Support\SubventionEtat;
use PhpOffice\PhpSpreadsheet\Cell\DataValidation;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Modèle Excel de l'inscription en groupe : feuille « Élèves » à remplir (titres
 * lisibles, listes déroulantes), « Listes » (valeurs acceptées) et « Mode
 * d'emploi ». Les colonnes gardent leur position (A à J), lue telle quelle par
 * InscriptionController::importGroup() : les anciens fichiers restent valables.
 */
class ModeleInscriptionGroupe
{
    public const MAX_LIGNES = 1000;

    /** Colonne => [titre, obligatoire, largeur]. */
    public const COLONNES = [
        'A' => ['Prénom', true, 20],
        'B' => ['Nom', true, 20],
        'C' => ['Date de naissance', false, 18],
        'D' => ['Lieu de naissance', false, 20],
        'E' => ['Adresse', false, 24],
        'F' => ['Genre', true, 12],
        'G' => ['Cas social', false, 14],
        'H' => ['Matricule', false, 16],
        'I' => ['Langue LV2', false, 14],
        'J' => ['Subventionné par l\'État', false, 22],
    ];

    /** Formation modulaire : fiche ETP de l'apprenant, lue seulement pour une cohorte modulaire. */
    public const COLONNES_ETP = [
        'K' => ['def_numero_place', 'N° de place au DEF', 16],
        'L' => ['def_lieu', 'Lieu du DEF', 18],
        'M' => ['etablissement_origine', 'Établissement d\'origine', 24],
        'N' => ['cap_origine', 'CAP d\'origine', 20],
        'O' => ['reoriente', 'Réorienté ou transféré', 14],
        'P' => ['pere_prenom', 'Prénom du père', 18],
        'Q' => ['mere_nom_prenom', 'Prénom et nom de la mère', 24],
    ];

    public function creer(?Ecole $ecole): Spreadsheet
    {
        $classeur = new Spreadsheet;
        $classeur->getProperties()->setTitle('Modèle d\'inscription en groupe')->setCreator('KalanNet');

        $classes = $ecole ? Classe::where('idEcole', $ecole->idEcole)->get() : collect();
        $avecLv2 = $classes->contains(fn ($classe) => Lv2::classeConcernee($classe));
        $avecSubvention = $classes->contains(fn ($classe) => SubventionEtat::classeEligible($classe, $ecole));
        $langues = Matiere::lv2()->orderBy('nom_matiere')->pluck('nom_matiere')
            ->map(fn ($nom) => trim(preg_replace('/\s*LV2$/i', '', $nom)))->all();

        // Feuille « Listes » : valeurs proposées dans les listes déroulantes.
        $listes = $classeur->getActiveSheet()->setTitle('Listes');
        $listes->fromArray(['Genre', 'Cas social', 'Langue LV2', 'Subventionné'], null, 'A1');
        $listes->fromArray([['Masculin'], ['Féminin']], null, 'A2');
        $listes->fromArray([['Normal'], ['Dispensé'], ['Malade']], null, 'B2');
        foreach ($langues as $i => $langue) {
            $listes->setCellValue('C'.($i + 2), $langue);
        }
        $listes->fromArray([['Oui'], ['Non']], null, 'D2');
        $this->styleEntete($listes, 'A1:D1');
        foreach (['A' => 14, 'B' => 14, 'C' => 16, 'D' => 14] as $colonne => $largeur) {
            $listes->getColumnDimension($colonne)->setWidth($largeur);
        }

        // Feuille « Élèves » : celle qu'on remplit (première feuille du classeur).
        $feuille = $classeur->createSheet(0)->setTitle('Élèves');
        foreach (self::COLONNES as $colonne => [$titre, $obligatoire, $largeur]) {
            $feuille->setCellValue($colonne.'1', $titre.($obligatoire ? ' *' : ''));
            $feuille->getColumnDimension($colonne)->setWidth($largeur);
        }
        $this->styleEntete($feuille, 'A1:J1');
        $avecEtp = $ecole && $ecole->formation_modulaire && $classes->contains(fn ($classe) => $classe->estModulaire());
        if ($avecEtp) {
            foreach (self::COLONNES_ETP as $colonne => [, $titre, $largeur]) {
                $feuille->setCellValue($colonne.'1', $titre);
                $feuille->getColumnDimension($colonne)->setWidth($largeur);
            }
            $style = $feuille->getStyle('K1:Q1');
            $style->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
            $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('6D28D9');
        }
        $feuille->freezePane('A2');

        $fin = self::MAX_LIGNES + 1;
        $this->liste($feuille, "F2:F{$fin}", '=Listes!$A$2:$A$3', 'Genre', 'Masculin ou Féminin.');
        $this->liste($feuille, "G2:G{$fin}", '=Listes!$B$2:$B$4', 'Cas social', 'Normal (par défaut si vide), Dispensé ou Malade.');
        $this->liste($feuille, "I2:I{$fin}", '=Listes!$C$2:$C$'.max(2, count($langues) + 1), 'Langue LV2', 'Secondaire uniquement. Laissez vide si l\'élève n\'a pas de LV2.');
        $this->liste($feuille, "J2:J{$fin}", '=Listes!$D$2:$D$3', 'Subventionné par l\'État', 'Oui seulement pour un élève pris en charge par l\'État (secondaire, école privée). Non par défaut.');
        $feuille->getStyle("C2:C{$fin}")->getNumberFormat()->setFormatCode('dd/mm/yyyy');
        $feuille->getStyle("H2:H{$fin}")->getNumberFormat()->setFormatCode('@');
        if ($avecEtp) {
            $this->liste($feuille, "O2:O{$fin}", '=Listes!$D$2:$D$3', 'Réorienté ou transféré', 'Oui pour un apprenant réorienté ou transféré d\'un autre établissement. Non par défaut.');
            $feuille->getStyle("K2:K{$fin}")->getNumberFormat()->setFormatCode('@');
        }

        // Colonnes sans objet pour cette école : masquées (l'import les ignore vides).
        $feuille->getColumnDimension('I')->setVisible($avecLv2);
        $feuille->getColumnDimension('J')->setVisible($avecSubvention);

        // Feuille « Mode d'emploi ».
        $aide = $classeur->createSheet()->setTitle('Mode d\'emploi');
        $consignes = [
            'Remplissez la feuille « Élèves » : une ligne par élève, à partir de la ligne 2. Ne modifiez pas la ligne des titres.',
            'Colonnes obligatoires (*) : Prénom, Nom et Genre. Une ligne sans prénom ou sans nom est ignorée.',
            'Date de naissance : JJ/MM/AAAA (ex. 22/04/2009) ou avec le mois en lettres (ex. 22/avr/2009). Si seule l\'année est connue, écrivez « vers 2009 ». Laissez vide si elle n\'est pas connue.',
            'Genre et Cas social : choisissez dans la liste déroulante de la cellule.',
            'Matricule : laissez vide pour qu\'il soit créé automatiquement.',
        ];
        if ($avecLv2) {
            $consignes[] = 'Langue LV2 : seulement pour une classe du secondaire. Laissez vide sinon.';
        }
        if ($avecSubvention) {
            $consignes[] = 'Subventionné par l\'État : « Oui » = aucune formule ni dette familiale ; les versements globaux de l\'État sont répartis entre les élèves subventionnés.';
        }
        if ($avecEtp) {
            $consignes[] = 'Colonnes K à Q (formation modulaire) : fiche de l\'apprenant, lue seulement pour une cohorte modulaire. Toutes facultatives ; le prénom du père et le nom de la mère servent à la maquette des attestations.';
        }
        $consignes[] = 'La classe, l\'année scolaire et la formule de paiement se choisissent dans KalanNet au moment de l\'import : elles valent pour tout le fichier.';
        $consignes[] = self::MAX_LIGNES.' élèves au plus par fichier. Formats acceptés : .xlsx, .xls.';

        $lignes = [['Inscription en groupe — mode d\'emploi'], ['']];
        foreach ($consignes as $i => $consigne) {
            $lignes[] = [($i + 1).'. '.$consigne];
        }
        $lignes[] = [''];
        $lignes[] = ['Exemple : Issa | Diallo | 22/04/2009 | Ségou | Banankabougou | Masculin | Normal | (vide)'];
        $aide->fromArray($lignes, null, 'A1');
        $aide->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $aide->getColumnDimension('A')->setWidth(120);

        $classeur->setActiveSheetIndex(0);

        return $classeur;
    }

    /**
     * Export de la liste des élèves au format même du modèle : feuille « Élèves » remplie à partir de la ligne 2,
     * pour qu'un fichier exporté se réimporte tel quel (classe et année se choisissent à l'import).
     *
     * @param  iterable<\App\Models\Eleve>  $eleves
     */
    public function remplir(Spreadsheet $classeur, iterable $eleves): Spreadsheet
    {
        $feuille = $classeur->getSheet(0);
        $avecEtp = trim((string) $feuille->getCell('K1')->getValue()) !== '';
        $eleves = collect($eleves);
        $lv2 = Matiere::whereIn('id_matiere', $eleves->pluck('id_matiere_lv2')->filter()->unique())->pluck('nom_matiere', 'id_matiere')
            ->map(fn ($nom) => trim(preg_replace('/\s*LV2$/i', '', $nom)));
        $etp = $avecEtp && \App\Support\SchemaExiste::table('eleves_etp')
            ? \Illuminate\Support\Facades\DB::table('eleves_etp')->whereIn('id_eleve', $eleves->pluck('id_eleve'))->get()->keyBy('id_eleve')
            : collect();

        $ligne = 2;
        foreach ($eleves as $eleve) {
            $casSocial = \Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii(trim((string) $eleve->cas_social)));
            $valeurs = [
                'A' => $eleve->prenom_eleve,
                'B' => $eleve->nom_eleve,
                'C' => \App\Support\DateNaissance::pourSaisie($eleve->date_naissance),
                'D' => \App\Support\DateNaissance::lieu($eleve->lieu_naiss),
                'E' => $eleve->adresse_eleve,
                'F' => \App\Support\PropositionPassageDonnees::fille($eleve->genre_eleve) ? 'Féminin' : 'Masculin',
                'G' => match (true) {
                    str_starts_with($casSocial, 'dip') || str_starts_with($casSocial, 'disp') => 'Dispensé',
                    $casSocial === 'malade' => 'Malade',
                    default => 'Normal',
                },
                'H' => $eleve->matricule,
                'I' => $lv2[$eleve->id_matiere_lv2] ?? null,
                'J' => $eleve->statut_paiement === 'subventionne' ? 'Oui' : null,
            ];
            if ($avecEtp && ($fiche = $etp->get($eleve->id_eleve))) {
                foreach (self::COLONNES_ETP as $colonne => [$champ]) {
                    $valeurs[$colonne] = $champ === 'reoriente' ? ($fiche->reoriente ? 'Oui' : null) : $fiche->{$champ};
                }
            }
            foreach ($valeurs as $colonne => $valeur) {
                if ($valeur !== null && $valeur !== '') {
                    // Texte tel quel : ni date convertie par Excel, ni matricule tronqué de ses zéros.
                    $feuille->setCellValueExplicit($colonne.$ligne, (string) $valeur, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
                }
            }
            $ligne++;
        }

        return $classeur;
    }

    private function styleEntete(Worksheet $feuille, string $plage): void
    {
        $style = $feuille->getStyle($plage);
        $style->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $style->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('1D4E89');
    }

    private function liste(Worksheet $feuille, string $plage, string $formule, string $titre, string $aide): void
    {
        $validation = new DataValidation;
        $validation->setType(DataValidation::TYPE_LIST)->setErrorStyle(DataValidation::STYLE_STOP)->setAllowBlank(true)
            ->setShowDropDown(true)->setShowInputMessage(true)->setShowErrorMessage(true)
            ->setPromptTitle($titre)->setPrompt($aide)->setErrorTitle($titre)->setError($aide)
            ->setFormula1($formule);
        $feuille->setDataValidation($plage, $validation);
    }
}
