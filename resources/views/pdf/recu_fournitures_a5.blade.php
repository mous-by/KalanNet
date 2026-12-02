<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Reçu de remise des fournitures</title>
    {{-- Reçu A5 de remise des fournitures : même présentation que le bon de garantie A5 (en-tête officiel, logo, cachet). --}}
    <style>
        @page { margin: 22px 26px; }
        body { font-family: DejaVu Sans, sans-serif; color: #111; font-size: 10px; }
        .recu { page-break-after: always; }
        .recu:last-child { page-break-after: auto; }
        table { border-collapse: collapse; width: 100%; }
        .officiel td { vertical-align: top; font-size: 8.5px; line-height: 1.35; }
        .entete td { vertical-align: middle; }
        .ecole { font-size: 13px; font-weight: bold; text-transform: uppercase; }
        .titre { margin: 12px 0 10px; text-align: center; font-size: 14px; font-weight: bold; letter-spacing: 1px; border: 2px solid #111; padding: 6px; }
        .infos td { padding: 4px 0; }
        .infos .lib { width: 38%; color: #444; }
        .infos .val { font-weight: bold; font-size: 11px; }
        .garantie { margin-top: 12px; border: 1px solid #111; padding: 8px 10px; }
        .garantie .montant { font-size: 13px; font-weight: bold; }
        .note { margin-top: 10px; font-size: 9px; color: #333; }
        .pied td { vertical-align: top; }
        .cachet { max-width: 90px; max-height: 90px; }
    </style>
</head>
<body>
@php
    $enteteGauche = $ecole?->pays?->entete_document_gauche;
    $enteteDroite = $ecole?->pays?->entete_document_droite;
    $academie = \App\Support\NomAcademie::sansPrefixe($ecole?->academieRef?->nom_academie ?? $ecole?->academie);
@endphp
@foreach($recus as $r)
    @php $e = $r['eleve']; @endphp
    <div class="recu">
        @if($enteteGauche || $enteteDroite || $academie)
            <table class="officiel" style="margin-bottom: 8px;">
                <tr>
                    <td style="width: 55%;">
                        @if($enteteGauche)<b>{{ $enteteGauche }}</b><br>**********<br>@endif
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
                <td style="width: 84px; text-align: right;"><img src="{{ $r['qr'] }}" style="width: 78px; height: 78px;"></td>
            </tr>
        </table>

        <div class="titre">REÇU — REMISE DES FOURNITURES SCOLAIRES</div>

        <table class="infos">
            <tr><td class="lib">Élève</td><td class="val">{{ $e->prenom_eleve }} {{ mb_strtoupper($e->nom_eleve) }}</td></tr>
            @if($e->matricule)<tr><td class="lib">Matricule</td><td class="val">{{ $e->matricule }}</td></tr>@endif
            <tr><td class="lib">Classe</td><td>{{ $e->classe?->nom_classe }}</td></tr>
            <tr><td class="lib">Année scolaire</td><td>{{ $r['annee'] }}</td></tr>
            <tr><td class="lib">Fournitures remises le</td><td><b>{{ \Illuminate\Support\Carbon::parse($r['remise']->remis_le)->format('d/m/Y à H:i') }}</b></td></tr>
            @if($r['remise']->par)<tr><td class="lib">Remises par</td><td>{{ $r['remise']->par }}</td></tr>@endif
        </table>

        @if($r['garantie'])
            <div class="garantie">
                <table>
                    <tr><td>Garantie des fournitures (valable tout le cycle secondaire)</td><td style="text-align: right;" class="montant">{{ number_format((float) $r['garantie']->montant, 0, ',', ' ') }} F</td></tr>
                    <tr><td colspan="2">Payée le {{ \Illuminate\Support\Carbon::parse($r['garantie']->paye_le)->format('d/m/Y') }}, encaissée dans la caisse de l'établissement.</td></tr>
                </table>
            </div>
        @endif

        <div class="note">Fournitures scolaires (cahiers, bics…) remises pour l'année {{ $r['annee'] }}. Remise enregistrée dans KalanNet : une seule par année scolaire.</div>

        <table class="pied" style="margin-top: 18px;">
            <tr>
                <td>Signature de l'élève<br><br><br>..............................</td>
                <td style="text-align: center; width: 45%;">
                    <b>Le Proviseur / Le Directeur</b><br>
                    @if($cachet)<img src="{{ $cachet }}" class="cachet">@else<br><br><br>@endif
                </td>
            </tr>
        </table>
        <div class="note" style="text-align: right;">Fait le {{ now()->format('d/m/Y') }}</div>
    </div>
@endforeach
</body>
</html>
