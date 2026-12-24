<?php

namespace App\Support\Modulaire;

use App\Support\SchemaExiste;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Shared\Date as DateExcel;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Maquette envoyée pour l'édition des attestations : par défaut, seulement les apprenants qui ont validé tous
 * leurs modules de compétence (sans dette). Comme les attestations arrivent tard, la direction peut y ajouter des
 * apprenants qui ont encore des modules à valider. Le fichier reste au format attendu (17 colonnes, rien ne les
 * distingue) ; le suivi interne (table attestations_modulaires) garde leur attestation à l'établissement
 * jusqu'à ce qu'ils aient tout validé.
 */
class MaquetteAttestations
{
    public const COLONNES = [
        'Academie', 'Spécialité', 'Prenom', 'Nom', "Num-d'ordre", 'Année', 'Sexe', 'N° Matricule', 'Statut', 'Date de Naissance',
        'Lieu de Naissance', "Centre d'Examen", 'Etablissement', 'Père', 'Prenom et Nom de la mère', 'Mention', 'SESSION',
    ];

    public function __construct(private DocumentsModulaires $doc)
    {
    }

    /**
     * @param list<int> $sousReserve apprenants avec dette ajoutés par la direction
     * @return Collection<int, array{ligne: array, reserve: ?string}>
     */
    public function lignes(array $sousReserve, ?string $dateSession, ?string $centre): Collection
    {
        $d = $this->doc->dettes();
        $e = $this->doc->entete();
        $retenus = $d['sans']->map(fn ($l) => $l + ['reserve' => null])
            ->concat($d['avec']->filter(fn ($l) => in_array((int) $l['apprenant']->id_eleve, $sousReserve, true))
                ->map(fn ($l) => $l + ['reserve' => $l['a_reprendre']]))
            ->sortBy(fn ($l) => mb_strtoupper($l['apprenant']->nom_eleve.' '.$l['apprenant']->prenom_eleve))->values();

        $ids = $retenus->map(fn ($l) => (int) $l['apprenant']->id_eleve)->all();
        $eleves = DB::table('eleve')->whereIn('id_eleve', $ids)->get(['id_eleve', 'date_naissance', 'lieu_naiss'])->keyBy('id_eleve');
        $etp = SchemaExiste::colonne('eleves_etp', 'pere_prenom')
            ? DB::table('eleves_etp')->whereIn('id_eleve', $ids)->get(['id_eleve', 'pere_prenom', 'mere_nom_prenom'])->keyBy('id_eleve') : collect();
        $parents = DB::table('ligneparents_eleves as l')->join('parents as p', 'p.id_parent', '=', 'l.id_parent')
            ->whereIn('l.id_eleve', $ids)->whereIn('l.lien_parent', ['Père', 'Mère'])->get(['l.id_eleve', 'l.lien_parent', 'p.nom_prenom_parent'])
            ->groupBy('id_eleve');
        $etablissement = mb_strtoupper($e['ecole']);
        $specialite = $this->doc->filiere?->nom_filiere ?? '';
        $session = $dateSession && strtotime($dateSession) ? Carbon::parse($dateSession) : now();

        return $retenus->values()->map(function ($l, $i) use ($eleves, $etp, $parents, $e, $etablissement, $specialite, $session, $centre) {
            $a = $l['apprenant'];
            $eleve = $eleves[$a->id_eleve] ?? null;
            $fiche = $etp[$a->id_eleve] ?? null;
            $parent = fn ($lien) => optional(($parents[$a->id_eleve] ?? collect())->firstWhere('lien_parent', $lien))->nom_prenom_parent;
            $naissance = $eleve?->date_naissance && strtotime((string) $eleve->date_naissance) ? Carbon::parse($eleve->date_naissance) : null;

            return ['id_eleve' => (int) $a->id_eleve, 'reserve' => $l['reserve'], 'ligne' => [
                $e['academie'], $specialite, mb_strtoupper((string) $a->prenom_eleve), mb_strtoupper((string) $a->nom_eleve), $i + 1,
                $this->doc->classe->promotion, self::sexe($a->genre_eleve), $a->matricule, 'REG', $naissance,
                mb_strtoupper((string) ($eleve?->lieu_naiss ?? '')), $centre ?: $etablissement, $etablissement,
                mb_strtoupper((string) ($fiche?->pere_prenom ?: $parent('Père'))), mb_strtoupper((string) ($fiche?->mere_nom_prenom ?: $parent('Mère'))),
                $l['mention'], $session,
            ]];
        });
    }

    public static function sexe(?string $genre): string
    {
        $g = mb_strtoupper(mb_substr(trim((string) $genre), 0, 1));

        return in_array($g, ['F', 'M'], true) ? $g : '';
    }

    /** Envoi noté dans le suivi des attestations (date, apprenant ajouté avec des modules à valider). */
    public function noter(Collection $lignes): void
    {
        if (!SchemaExiste::table('attestations_modulaires')) {
            return;
        }
        $classe = $this->doc->classe;
        foreach ($lignes as $l) {
            DB::table('attestations_modulaires')->updateOrInsert(
                ['id_eleve' => (int) $l['id_eleve'], 'palier' => $this->doc->palier],
                ['id_ecole' => $classe->idEcole, 'id_classe' => $classe->id_classe, 'envoye_le' => now()->toDateString(),
                    'avec_dette' => (bool) $l['reserve'], 'updated_at' => now(), 'created_at' => now()],
            );
        }
    }

    public function telecharger(array $sousReserve, ?string $dateSession, ?string $centre, string $fichier): StreamedResponse
    {
        $lignes = $this->lignes($sousReserve, $dateSession, $centre);
        $this->noter($lignes);
        $classeur = new Spreadsheet;
        $classeur->getProperties()->setTitle('Maquette des attestations')->setCreator('KalanNet');
        $feuille = $classeur->getActiveSheet()->setTitle('MAQUETTE');
        $feuille->fromArray(self::COLONNES, null, 'A1');
        $feuille->getStyle('A1:Q1')->getFont()->setBold(true);
        foreach ($lignes as $n => $l) {
            $r = $n + 2;
            $valeurs = $l['ligne'];
            foreach ([9, 16] as $c) {
                $valeurs[$c] = $valeurs[$c] ? DateExcel::PHPToExcel($valeurs[$c]) : null;
            }
            $feuille->fromArray($valeurs, null, 'A'.$r, true);
            $feuille->getStyle('J'.$r)->getNumberFormat()->setFormatCode('dd/mm/yyyy');
            $feuille->getStyle('Q'.$r)->getNumberFormat()->setFormatCode('dd/mm/yyyy');
            $feuille->getStyle('H'.$r)->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
        }
        foreach (range('A', 'Q') as $col) {
            $feuille->getColumnDimension($col)->setAutoSize(true);
        }
        $feuille->freezePane('A2');

        return response()->streamDownload(fn () => (new Xlsx($classeur))->save('php://output'), $fichier,
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    /**
     * Suivi des attestations de la cohorte : apprenants envoyés, et pour chacun l'état (en attente, à remettre,
     * gardée tant qu'un module reste à valider, remise).
     */
    public function suivi(): Collection
    {
        if (!SchemaExiste::table('attestations_modulaires')) {
            return collect();
        }
        $dettes = $this->doc->dettes()['avec']->mapWithKeys(fn ($l) => [(int) $l['apprenant']->id_eleve => $l['a_reprendre']]);
        $apprenants = $this->doc->apprenants->keyBy('id_eleve');

        return DB::table('attestations_modulaires')->where('id_classe', $this->doc->classe->id_classe)->where('palier', $this->doc->palier)
            ->get()
            ->filter(fn ($a) => isset($apprenants[$a->id_eleve]))
            ->map(function ($a) use ($dettes, $apprenants) {
                $aValider = $dettes[(int) $a->id_eleve] ?? [];
                $a->apprenant = $apprenants[$a->id_eleve];
                $a->a_valider = $aValider;
                $a->etat = match (true) {
                    (bool) $a->remise_le => 'remise',
                    $aValider !== [] => 'gardee',
                    (bool) $a->recue_le => 'a_remettre',
                    default => 'attente',
                };

                return $a;
            })
            ->sortBy(fn ($a) => mb_strtoupper($a->apprenant->nom_eleve.' '.$a->apprenant->prenom_eleve))->values();
    }
}
