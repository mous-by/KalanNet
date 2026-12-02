<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    {{-- Reçu de remise des fournitures (secondaire) : ticket thermique 80 mm ou A5, un reçu par élève. --}}
    <style>
        @page { margin: {{ $format === 'a5' ? '26px 30px' : '8px' }}; }
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: {{ $format === 'a5' ? '11px' : '9.5px' }}; color: #111; margin: 0; }
        .recu { page-break-after: always; }
        .recu:last-child { page-break-after: auto; }
        .center { text-align: center; }
        .line { border-top: 1px dashed #111; margin: {{ $format === 'a5' ? '10px' : '6px' }} 0; }
        table { width: 100%; border-collapse: collapse; }
        td { padding: {{ $format === 'a5' ? '4px' : '2px' }} 0; vertical-align: top; }
        .r { text-align: right; }
        .ecole { font-weight: bold; font-size: {{ $format === 'a5' ? '14px' : '11px' }}; text-transform: uppercase; }
        .titre { font-weight: bold; font-size: {{ $format === 'a5' ? '15px' : '11px' }}; }
        .montant { font-weight: bold; font-size: {{ $format === 'a5' ? '14px' : '11px' }}; }
        .officiel { font-size: {{ $format === 'a5' ? '9px' : '8px' }}; }
    </style>
</head>
<body>
@php
    $enteteGauche = $ecole?->pays?->entete_document_gauche;
    $enteteDroite = $ecole?->pays?->entete_document_droite;
@endphp
@foreach($recus as $r)
    @php $e = $r['eleve']; @endphp
    <div class="recu">
        <div class="center">
            @if($enteteDroite)<div class="officiel"><b>{!! nl2br(e($enteteDroite)) !!}</b></div>@endif
            @if($enteteGauche)<div class="officiel">{{ $enteteGauche }}</div>@endif
            @if($enteteGauche || $enteteDroite)<div class="line"></div>@endif
            <div class="ecole">{{ $ecole?->nomLycee ?: $ecole?->nomEcole }}</div>
            <div>{{ $ecole?->adresse }}@if($ecole?->telephone) · {{ $ecole->telephone }}@endif</div>
            <div class="line"></div>
            <div class="titre">REÇU — REMISE DES FOURNITURES SCOLAIRES</div>
        </div>
        <div class="line"></div>
        <table>
            <tr><td>Élève</td><td class="r"><b>{{ $e->prenom_eleve }} {{ mb_strtoupper($e->nom_eleve) }}</b></td></tr>
            @if($e->matricule)<tr><td>Matricule</td><td class="r">{{ $e->matricule }}</td></tr>@endif
            <tr><td>Classe</td><td class="r">{{ $e->classe?->nom_classe }}</td></tr>
            <tr><td>Année scolaire</td><td class="r">{{ $r['annee'] }}</td></tr>
            <tr><td>Remis le</td><td class="r">{{ \Illuminate\Support\Carbon::parse($r['remise']->remis_le)->format('d/m/Y à H:i') }}</td></tr>
            @if($r['remise']->par)<tr><td>Remis par</td><td class="r">{{ $r['remise']->par }}</td></tr>@endif
        </table>
        @if($r['garantie'])
            <div class="line"></div>
            <table>
                <tr><td>Garantie fournitures (tout le cycle)</td><td class="r montant">{{ number_format((float) $r['garantie']->montant, 0, ',', ' ') }} F</td></tr>
                <tr><td colspan="2">Payée le {{ \Illuminate\Support\Carbon::parse($r['garantie']->paye_le)->format('d/m/Y') }}, encaissée en caisse.</td></tr>
            </table>
        @endif
        <div class="line"></div>
        <div class="center">
            Fournitures (cahiers, bics…) remises pour l'année {{ $r['annee'] }}.<br>
            Signature de l'élève : ............................
            <div class="line"></div>
            {{ $ecole?->adresse ?: ($ecole?->nomLycee ?: $ecole?->nomEcole) }}
        </div>
    </div>
@endforeach
</body>
</html>
