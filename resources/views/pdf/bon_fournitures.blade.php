<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Bon de fournitures scolaires</title>
    <style>
        @page { margin: 22px 26px; }
        body { font-family: DejaVu Sans, sans-serif; color: #111; font-size: 10px; }
        .bon { page-break-after: always; }
        .bon:last-child { page-break-after: auto; }
        table { border-collapse: collapse; width: 100%; }
        .entete td { vertical-align: middle; }
        .ecole { font-size: 13px; font-weight: bold; text-transform: uppercase; }
        .titre { margin: 12px 0 4px; text-align: center; font-size: 14px; font-weight: bold; letter-spacing: 1px; border: 2px solid #111; padding: 6px; }
        .sous-titre { text-align: center; font-size: 9.5px; margin-bottom: 10px; }
        .infos td { padding: 3px 0; }
        .infos .lib { width: 34%; color: #444; }
        .infos .val { font-weight: bold; font-size: 11px; }
        .annees th, .annees td { border: 1px solid #111; padding: 7px 5px; text-align: center; }
        .annees th { background: #e9e9e9; font-size: 9.5px; }
        .annees td { height: 26px; }
        .note { margin-top: 10px; font-size: 9px; color: #333; }
        .pied td { vertical-align: top; }
        .cachet { max-width: 90px; max-height: 90px; }
        .officiel td { vertical-align: top; font-size: 8.5px; line-height: 1.35; }
        .officiel .etoiles { letter-spacing: 1px; }
    </style>
</head>
<body>
@php
    // En-tête officiel du pays de l'école (ministère / république et devise), et l'académie de l'établissement.
    $enteteGauche = $ecole?->pays?->entete_document_gauche;
    $enteteDroite = $ecole?->pays?->entete_document_droite;
    $academie = \App\Support\NomAcademie::sansPrefixe($ecole?->academieRef?->nom_academie ?? $ecole?->academie);
@endphp
@foreach($bons as $bon)
    @php $e = $bon['eleve']; @endphp
    <div class="bon">
        @if($enteteGauche || $enteteDroite || $academie)
            <table class="officiel" style="margin-bottom: 8px;">
                <tr>
                    <td style="width: 55%;">
                        @if($enteteGauche)<b>{{ $enteteGauche }}</b><br><span class="etoiles">**********</span><br>@endif
                        @if($academie)ACADÉMIE D'ENSEIGNEMENT DE {{ mb_strtoupper($academie) }}@endif
                    </td>
                    <td style="text-align: right;">@if($enteteDroite)<b>{!! nl2br(e($enteteDroite)) !!}</b>@endif</td>
                </tr>
            </table>
        @endif
        <table class="entete">
            <tr>
                @if($logo)<td style="width: 60px;"><img src="{{ $logo }}" style="max-width: 54px; max-height: 54px;"></td>@endif
                <td>
                    <div class="ecole">{{ $ecole?->nomLycee ?: $ecole?->nomEcole }}</div>
                    <div>{{ $ecole?->adresse }}@if($ecole?->telephone) · Tél. {{ $ecole->telephone }}@endif</div>
                </td>
                <td style="width: 84px; text-align: right;"><img src="{{ $bon['qr'] }}" style="width: 78px; height: 78px;"></td>
            </tr>
        </table>

        <div class="titre">BON DE GARANTIE — FOURNITURES SCOLAIRES</div>
        <div class="sous-titre">Valable pour tout le cycle secondaire de l'élève · à présenter chaque année pour recevoir ses fournitures (cahiers, bics…)</div>

        <table class="infos">
            <tr><td class="lib">Élève</td><td class="val">{{ $e->prenom_eleve }} {{ mb_strtoupper($e->nom_eleve) }}</td></tr>
            @if($e->matricule)<tr><td class="lib">Matricule</td><td class="val">{{ $e->matricule }}</td></tr>@endif
            @if($e->date_naissance)<tr><td class="lib">Né(e) le</td><td>{{ \Illuminate\Support\Carbon::parse($e->date_naissance)->format('d/m/Y') }}@if($e->lieu_naiss) à {{ $e->lieu_naiss }}@endif</td></tr>@endif
            <tr><td class="lib">Garantie (tout le cycle)</td><td>@if($bon['garantie'])<b>{{ number_format((float) $bon['garantie']->montant, 0, ',', ' ') }} F payée le {{ \Illuminate\Support\Carbon::parse($bon['garantie']->paye_le)->format('d/m/Y') }}</b>@else{{ number_format($montantGarantie, 0, ',', ' ') }} F à payer à la première remise @endif</td></tr>
            <tr><td class="lib">Classe à la remise du bon</td><td>{{ $bon['classe'] }}@if($annee) ({{ $annee->annee }})@endif</td></tr>
        </table>

        <table class="annees" style="margin-top: 12px;">
            <tr><th style="width: 24%;">Année scolaire</th><th style="width: 22%;">Classe</th><th style="width: 24%;">Fournitures remises le</th><th>Visa / cachet</th></tr>
            @foreach($bon['annees'] as $ligne)
                <tr>
                    <td><b>{{ $ligne['annee'] }}</b></td><td>{{ $ligne['classe'] }}</td>
                    @if($ligne['remise'])
                        <td><b>{{ \Illuminate\Support\Carbon::parse($ligne['remise']->remis_le)->format('d/m/Y') }}</b></td>
                        <td style="font-size: 8.5px;">Enregistré dans KalanNet @if($ligne['remise']->par)<br>par {{ $ligne['remise']->par }}@endif</td>
                    @else
                        <td>…… / …… / ……</td><td></td>
                    @endif
                </tr>
            @endforeach
        </table>

        <div class="note">Chaque année, l'établissement scanne le QR code : KalanNet vérifie le bon et enregistre la remise (une seule par année). Ce bon est personnel ; en cas de perte, s'adresser à l'administration.</div>

        <table class="pied" style="margin-top: 14px;">
            <tr>
                <td>Fait le {{ now()->format('d/m/Y') }}</td>
                <td style="text-align: center; width: 45%;">
                    <b>Le Proviseur / Le Directeur</b><br>
                    @if($cachet)<img src="{{ $cachet }}" class="cachet">@else<br><br><br>@endif
                </td>
            </tr>
        </table>
    </div>
@endforeach
</body>
</html>
