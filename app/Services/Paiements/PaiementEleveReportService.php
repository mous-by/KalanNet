<?php

namespace App\Services\Paiements;

use App\Models\AnneeScolaire;
use App\Models\EcheancePaiement;
use App\Models\Paiement;
use App\Models\PlanPaiement;
use App\Models\Planification;
use App\Support\CasSocial;
use Barryvdh\DomPDF\Facade\Pdf;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PaiementEleveReportService
{
    public function historyQuery(int $ecoleId, array $filters = [])
    {
        return PlanPaiement::with(['eleve', 'classe', 'anneeScolaire', 'echeances'])
            ->where('ecole_id', $ecoleId)
            ->when($filters['classe_id'] ?? null, fn ($q, $value) => $q->where('classe_id', $value))
            ->when($filters['annee_scolaire_id'] ?? null, fn ($q, $value) => $q->where('annee_scolaire_id', $value))
            ->orderByDesc('created_at');
    }

    public function decorateHistory($plans)
    {
        return $plans->map(function (PlanPaiement $plan) {
            $echeanceIds = $plan->echeances->pluck('id');
            $paid = Paiement::whereIn('echeance_id', $echeanceIds)
                ->where('statut', 'valide')
                ->sum(DB::raw('COALESCE(montant_paye, montant)'));
            $remaining = max(0, (float) $plan->montant_final - (float) $paid);
            $late = $plan->echeances->contains(fn (EcheancePaiement $e) => $e->date_limite->isPast() && $e->statut !== 'paye');
            $status = match (true) {
                $remaining <= 0 => 'paye',
                (float) $paid > 0 => 'partiel',
                $late => 'retard',
                default => 'non_paye',
            };

            $plan->resume_paiement = [
                'montant_attendu' => (float) $plan->montant_final,
                'montant_paye' => (float) $paid,
                'reste' => $remaining,
                'statut' => $status,
            ];

            return $plan;
        });
    }

    public function receiptPdf(Paiement $paiement)
    {
        return Pdf::loadView(...$this->vueRecu($paiement));
    }

    /** Vue et données du reçu A4 d'un paiement. */
    private function vueRecu(Paiement $paiement): array
    {
        $paiement->loadMissing(['eleve.ecole', 'classe', 'echeance.planPaiement', 'encaissement']);

        return ['pdf.finances.recu_paiement_scolaire', [
            'paiement' => $paiement,
            'ecole' => $paiement->eleve?->ecole,
            'reliquat' => $this->reliquatApres($paiement),
            'payeur' => $this->payeur($paiement),
        ]];
    }

    /**
     * Payeur du reçu : nom et téléphone enregistrés avec le paiement, sinon ceux
     * de la fiche du parent (paiements anciens ou repris, où seul le lien au
     * parent est gardé).
     *
     * @return array{nom: string, telephone: string}
     */
    public function payeur(Paiement $paiement): array
    {
        $nom = trim((string) $paiement->nom_payeur);
        $telephone = trim((string) $paiement->telephone);
        if (($nom === '' || $telephone === '') && ctype_digit(trim((string) $paiement->parent))) {
            $parent = DB::table('parents')->where('id_parent', (int) $paiement->parent)->first(['nom_prenom_parent', 'telephone_parent']);
            $nom = $nom !== '' ? $nom : trim((string) $parent?->nom_prenom_parent);
            $telephone = $telephone !== '' ? $telephone : trim((string) $parent?->telephone_parent);
        }

        return ['nom' => $nom, 'telephone' => $telephone];
    }

    /**
     * Reliquat : ce qui restait à payer juste après ce paiement (les paiements
     * suivants ne changent pas un reçu déjà remis). Null quand on ne connaît pas
     * le montant dû (paiement annulé, sans formule ni plan).
     */
    public function reliquatApres(Paiement $paiement): ?float
    {
        if ($paiement->statut !== null && $paiement->statut !== 'valide') {
            return null;
        }
        $valides = fn ($q) => $q->where(fn ($w) => $w->whereNull('statut')->orWhere('statut', 'valide'))
            ->where('idEcole', $paiement->idEcole)
            ->where('id_paiement', '<=', $paiement->id_paiement);

        if ($paiement->id_planification && $paiement->id_eleve && $paiement->id_annee) {
            $planification = Planification::withoutGlobalScopes()->find($paiement->id_planification);
            if (!$planification) {
                return null;
            }
            $paye = (float) $valides(Paiement::withoutGlobalScopes()
                ->where('id_eleve', $paiement->id_eleve)
                ->where('id_planification', $paiement->id_planification)
                ->where('id_annee', $paiement->id_annee))
                ->sum(DB::raw('COALESCE(montant_paye, montant, 0)'));

            return max(0, round(CasSocial::montantDu($planification, (int) $paiement->id_eleve, (int) $paiement->id_annee) - $paye, 2));
        }

        $plan = $paiement->echeance?->planPaiement;
        if ($plan) {
            $paye = (float) $valides(Paiement::withoutGlobalScopes()
                ->whereIn('echeance_id', $plan->echeances()->pluck('id')))
                ->sum(DB::raw('COALESCE(montant_paye, montant, 0)'));

            return max(0, round((float) $plan->montant_final - $paye, 2));
        }

        return null;
    }

    /**
     * Plusieurs reçus dans un seul PDF, un par page (paiement global : une seule impression pour tous).
     * Les pages sont celles des reçus d'un paiement seul, au même format.
     */
    public function recusPdf(iterable $paiements, bool $thermique)
    {
        $style = '';
        $pages = [];
        foreach ($paiements as $paiement) {
            [$vue, $donnees] = $thermique ? $this->vueRecuThermique($paiement) : $this->vueRecu($paiement);
            $html = view($vue, $donnees)->render();
            if ($style === '' && preg_match('#<style>(.*?)</style>#s', $html, $m)) {
                $style = $m[1];
            }
            $pages[] = preg_match('#<body[^>]*>(.*)</body>#s', $html, $m) ? $m[1] : '';
        }
        $pdf = Pdf::loadView('pdf.finances.recus_lot', ['style' => $style, 'pages' => $pages]);

        return $thermique ? $pdf->setPaper(self::PAPIER_THERMIQUE, 'portrait') : $pdf;
    }

    public function thermalReceiptPdf(Paiement $paiement)
    {
        return Pdf::loadView(...$this->vueRecuThermique($paiement))->setPaper(self::PAPIER_THERMIQUE, 'portrait');
    }

    /** Rouleau de 80 mm. */
    private const PAPIER_THERMIQUE = [0, 0, 226.77, 650];

    /** Vue et données du ticket thermique d'un paiement (avec son code QR). */
    private function vueRecuThermique(Paiement $paiement): array
    {
        $paiement->loadMissing(['eleve.ecole', 'classe', 'encaissement', 'echeance.planPaiement']);
        $ecole = $paiement->eleve?->ecole;
        $qrPayload = implode('|', [
            'KALANNET',
            'RECU:' . $paiement->numero_recu,
            'REF:' . $paiement->reference,
            'ELEVE:' . trim(($paiement->eleve?->prenom_eleve ?? '') . ' ' . ($paiement->eleve?->nom_eleve ?? '')),
            'MONTANT:' . (string) ($paiement->montant_paye ?? $paiement->montant),
            'DATE:' . optional($paiement->date_paiement)->format('Y-m-d'),
        ]);

        $qr = (new Builder())->build(
            writer: new PngWriter(),
            data: $qrPayload,
            size: 180,
            margin: 5,
        );

        return ['pdf.finances.recu_paiement_thermique', [
            'paiement' => $paiement,
            'ecole' => $ecole,
            'qrCode' => 'data:image/png;base64,' . base64_encode($qr->getString()),
            'reliquat' => $this->reliquatApres($paiement),
            'payeur' => $this->payeur($paiement),
        ]];
    }

    public function legacyHistoryQuery(int $ecoleId, array $filters = [])
    {
        return Paiement::with(['eleve', 'classe'])
            ->where('idEcole', $ecoleId)
            ->when($filters['classe_id'] ?? null, fn ($q, $value) => $q->where('id_classe', $value))
            ->when($filters['annee_scolaire_id'] ?? null, fn ($q, $value) => $q->where('id_annee', $value))
            ->when($filters['statut'] ?? null, fn ($q, $value) => $q->where('statut', $value))
            ->orderByDesc('date_paiement')
            ->orderByDesc('id_paiement');
    }

    public function legacyHistoryPdf($paiements)
    {
        return Pdf::loadView('pdf.finances.historique_paiements_legacy', [
            'paiements' => $paiements,
        ])->setPaper('A4', 'landscape');
    }

    public function legacyCsv($paiements): StreamedResponse
    {
        return response()->streamDownload(function () use ($paiements) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Date', 'Reference', 'Recu', 'Eleve', 'Classe', 'Motif', 'Montant', 'Payeur', 'Telephone', 'Statut']);
            foreach ($paiements as $paiement) {
                fputcsv($out, $this->legacyRow($paiement));
            }
            fclose($out);
        }, 'historique_paiements_eleves.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function legacyXlsx($paiements): Response|StreamedResponse
    {
        if (!class_exists(\PhpOffice\PhpSpreadsheet\Spreadsheet::class)) {
            return $this->legacyCsv($paiements);
        }

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray(['Date', 'Reference', 'Recu', 'Eleve', 'Classe', 'Motif', 'Montant', 'Payeur', 'Telephone', 'Statut'], null, 'A1');

        $line = 2;
        foreach ($paiements as $paiement) {
            $sheet->fromArray($this->legacyRow($paiement), null, 'A' . $line);
            $line++;
        }

        return response()->streamDownload(function () use ($spreadsheet) {
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet))->save('php://output');
        }, 'historique_paiements_eleves.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function historyPdf($plans)
    {
        return Pdf::loadView('pdf.finances.historique_paiements_scolaires', [
            'plans' => $plans,
        ])->setPaper('A4', 'landscape');
    }

    public function csv($plans): StreamedResponse
    {
        return response()->streamDownload(function () use ($plans) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Eleve', 'Classe', 'Annee', 'Statut financier', 'Mode', 'Montant attendu', 'Montant paye', 'Reste', 'Statut']);
            foreach ($plans as $plan) {
                fputcsv($out, $this->row($plan));
            }
            fclose($out);
        }, 'historique_paiements_scolaires.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function xlsx($plans): Response|StreamedResponse
    {
        if (!class_exists(\PhpOffice\PhpSpreadsheet\Spreadsheet::class)) {
            return $this->csv($plans);
        }

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray(['Eleve', 'Classe', 'Annee', 'Statut financier', 'Mode', 'Montant attendu', 'Montant paye', 'Reste', 'Statut'], null, 'A1');

        $line = 2;
        foreach ($plans as $plan) {
            $sheet->fromArray($this->row($plan), null, 'A' . $line);
            $line++;
        }

        return response()->streamDownload(function () use ($spreadsheet) {
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet))->save('php://output');
        }, 'historique_paiements_scolaires.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private function row(PlanPaiement $plan): array
    {
        $resume = $plan->resume_paiement ?? ['montant_attendu' => 0, 'montant_paye' => 0, 'reste' => 0, 'statut' => '-'];

        return [
            trim(($plan->eleve?->prenom_eleve ?? '') . ' ' . ($plan->eleve?->nom_eleve ?? '')),
            $plan->classe?->nom_classe,
            $plan->anneeScolaire?->annee,
            $plan->statut_paiement,
            $plan->mode_paiement,
            $resume['montant_attendu'],
            $resume['montant_paye'],
            $resume['reste'],
            $resume['statut'],
        ];
    }

    private function legacyRow(Paiement $paiement): array
    {
        return [
            optional($paiement->date_paiement)->format('d/m/Y'),
            $paiement->reference,
            $paiement->numero_recu,
            trim(($paiement->eleve?->prenom_eleve ?? '') . ' ' . ($paiement->eleve?->nom_eleve ?? '')),
            $paiement->classe?->nom_classe,
            $paiement->motif,
            (float) ($paiement->montant_paye ?? $paiement->montant),
            $paiement->nom_payeur,
            $paiement->telephone,
            $paiement->statut ?? 'valide',
        ];
    }
}
