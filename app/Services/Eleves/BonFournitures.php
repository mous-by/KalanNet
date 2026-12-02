<?php

namespace App\Services\Eleves;

use App\Models\AnneeScolaire;
use App\Models\Ecole;
use App\Support\ClasseSuivante;
use Barryvdh\DomPDF\Facade\Pdf;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Support\Collection;

/**
 * Bon de garantie des fournitures scolaires (secondaire) : remis une fois, valable pour tout le cycle. Chaque année,
 * l'élève le présente pour recevoir ses fournitures (cahiers, bics) ; l'établissement note la date et vise la ligne
 * de l'année. Format A5 (une page par élève) ou ticket thermique 80 mm.
 */
class BonFournitures
{
    public const FORMATS = ['a5', 'thermique'];

    /**
     * Années du cycle à partir de la classe actuelle : 10e -> 11e -> 12e (Terminale). Niveau inconnu : trois années
     * sans nom de classe, à compléter à la main.
     *
     * @return array<int, array{annee: string, classe: string}>
     */
    public static function anneesDuCycle(string $nomClasse, ?string $annee): array
    {
        $niveau = ClasseSuivante::niveau($nomClasse);
        if ($niveau === null && preg_match('/\bterm|^\s*T\s*[A-Z]{1,3}\b/iu', $nomClasse)) {
            $niveau = 12;
        }
        $debut = preg_match('/^\s*(\d{4})/', (string) $annee, $m) ? (int) $m[1] : (int) now()->format('Y');
        $niveaux = $niveau !== null && $niveau >= 10 && $niveau <= 12 ? range($niveau, 12) : [null, null, null];
        $libelle = fn (?int $n) => match ($n) { null => '', 10 => '10e', 11 => '11e', 12 => 'Terminale (12e)', default => $n.'e' };

        return array_map(fn ($n, $i) => ['annee' => ($debut + $i).'-'.($debut + $i + 1), 'classe' => $libelle($n)], $niveaux, array_keys($niveaux));
    }

    public function pdf(Collection $eleves, ?Ecole $ecole, ?AnneeScolaire $annee, string $format)
    {
        $format = in_array($format, self::FORMATS, true) ? $format : 'a5';
        // Remises déjà enregistrées : la colonne « Remis le » se remplit seule à la réimpression.
        $remises = \App\Http\Controllers\FournituresController::remises($eleves->pluck('id_eleve'));
        $libellesAnnees = AnneeScolaire::pluck('annee', 'id_anneeScolaire');
        $garanties = RemiseFournitures::garanties($eleves->pluck('id_eleve'));
        $bons = $eleves->map(function ($eleve) use ($annee, $remises, $libellesAnnees, $garanties) {
            // Le QR code ouvre la page de vérification de l'élève dans KalanNet (remise déjà faite ou non, à enregistrer).
            $qr = (new Builder())->build(writer: new PngWriter(), data: route('fournitures.verifier', $eleve->id_eleve), size: 170, margin: 4);
            $faites = collect($remises[$eleve->id_eleve] ?? [])->mapWithKeys(fn ($r, $idAnnee) => [(string) ($libellesAnnees[$idAnnee] ?? '') => $r]);

            return [
                'eleve' => $eleve,
                'garantie' => $garanties[$eleve->id_eleve] ?? null,
                'classe' => $eleve->classe?->nom_classe ?? '',
                'annees' => array_map(fn ($ligne) => $ligne + ['remise' => $faites->get($ligne['annee'])], self::anneesDuCycle((string) ($eleve->classe?->nom_classe ?? ''), $annee?->annee)),
                'qr' => 'data:image/png;base64,'.base64_encode($qr->getString()),
            ];
        })->values();

        $logo = $ecole && $ecole->logoEcole && file_exists(public_path(ltrim($ecole->logoEcole, '/'))) ? public_path(ltrim($ecole->logoEcole, '/')) : null;
        $cachet = $ecole && $ecole->cachet && file_exists(public_path(ltrim($ecole->cachet, '/'))) ? public_path(ltrim($ecole->cachet, '/')) : null;
        $montantGarantie = RemiseFournitures::montantGarantie($ecole?->idEcole ? (int) $ecole->idEcole : null);
        $vue = compact('bons', 'ecole', 'annee', 'logo', 'cachet', 'format', 'montantGarantie');

        return $format === 'thermique'
            ? Pdf::loadView('pdf.bon_fournitures_thermique', $vue)->setPaper([0, 0, 226.77, 450], 'portrait')
            : Pdf::loadView('pdf.bon_fournitures', $vue)->setPaper('a5', 'portrait');
    }
}
