<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 8px; }
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 9.5px; color: #111; margin: 0; }
        .bon { page-break-after: always; }
        .bon:last-child { page-break-after: auto; }
        .center { text-align: center; }
        .line { border-top: 1px dashed #111; margin: 6px 0; }
        table { width: 100%; border-collapse: collapse; }
        td { padding: 2px 0; vertical-align: top; }
        .ecole { font-weight: bold; font-size: 11px; text-transform: uppercase; }
        .titre { font-weight: bold; font-size: 11px; }
        .annees td, .annees th { border: 1px solid #111; padding: 3px 2px; text-align: center; font-size: 8.5px; }
        .annees td { height: 20px; }
        .qr { width: 86px; height: 86px; }
    </style>
</head>
<body>
@php
    $enteteGauche = $ecole?->pays?->entete_document_gauche;
    $enteteDroite = $ecole?->pays?->entete_document_droite;
    $academie = \App\Support\NomAcademie::sansPrefixe($ecole?->academieRef?->nom_academie ?? $ecole?->academie);
@endphp
@foreach($bons as $bon)
    @php $e = $bon['eleve']; @endphp
    <div class="bon">
        <div class="center">
            @if($enteteDroite)<div style="font-size: 8px;"><b>{!! nl2br(e($enteteDroite)) !!}</b></div>@endif
            @if($enteteGauche)<div style="font-size: 8px;">{{ $enteteGauche }}</div>@endif
            @if($academie)<div style="font-size: 8px;">Académie d'enseignement de {{ $academie }}</div>@endif
            @if($enteteGauche || $enteteDroite || $academie)<div class="line"></div>@endif
            <div class="ecole">{{ $ecole?->nomLycee ?: $ecole?->nomEcole }}</div>
            <div>{{ $ecole?->adresse }}</div>
            <div>{{ $ecole?->telephone }}</div>
            <div class="line"></div>
            <div class="titre">BON DE GARANTIE<br>FOURNITURES SCOLAIRES</div>
            <div>Valable tout le cycle secondaire</div>
        </div>
        <div class="line"></div>
        <table>
            <tr><td>Élève</td><td style="text-align: right;"><b>{{ $e->prenom_eleve }} {{ mb_strtoupper($e->nom_eleve) }}</b></td></tr>
            @if($e->matricule)<tr><td>Matricule</td><td style="text-align: right;">{{ $e->matricule }}</td></tr>@endif
            <tr><td>Garantie</td><td style="text-align: right;">@if($bon['garantie'])<b>{{ number_format((float) $bon['garantie']->montant, 0, ',', ' ') }} F payée</b>@else{{ number_format($montantGarantie, 0, ',', ' ') }} F à payer @endif</td></tr>
            <tr><td>Classe</td><td style="text-align: right;">{{ $bon['classe'] }}@if($annee) ({{ $annee->annee }})@endif</td></tr>
        </table>
        <div class="line"></div>
        <table class="annees">
            <tr><th>Année</th><th>Classe</th><th>Remis le</th><th>Visa</th></tr>
            @foreach($bon['annees'] as $ligne)
                <tr><td>{{ $ligne['annee'] }}</td><td>{{ $ligne['classe'] }}</td><td>{{ $ligne['remise'] ? \Illuminate\Support\Carbon::parse($ligne['remise']->remis_le)->format('d/m/Y') : '' }}</td><td>{{ $ligne['remise'] ? '✓' : '' }}</td></tr>
            @endforeach
        </table>
        <div class="line"></div>
        <div class="center">
            <img src="{{ $bon['qr'] }}" class="qr" alt="QR">
            <div>À présenter chaque année : le QR code est scanné et la remise enregistrée dans KalanNet (une par an). Bon personnel.</div>
            <div class="line"></div>
            {{ $ecole?->adresse ?: ($ecole?->nomLycee ?: $ecole?->nomEcole) }}
        </div>
    </div>
@endforeach
</body>
</html>
