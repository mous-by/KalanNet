{{-- Billet d'entrée en classe (retard) : A6 paysage, ou ticket de 80 mm. --}}
@php $logo = $thermique ? null : \App\Support\LogoEcole::dataUri($ecole); @endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Billet d'entrée</title>
    <style>
        @page { margin: {{ $thermique ? '8px 8px' : '14px 18px' }}; }
        body { font-family: DejaVu Sans, sans-serif; font-size: {{ $thermique ? '10px' : '11px' }}; color: #000; }
        .ecole { text-align: center; font-weight: bold; font-size: {{ $thermique ? '11px' : '13px' }}; text-transform: uppercase; }
        .titre { text-align: center; font-weight: bold; font-size: {{ $thermique ? '13px' : '15px' }}; margin: 6px 0 2px; letter-spacing: 1px; }
        .num { text-align: center; font-size: 9px; margin-bottom: 6px; }
        table.l { width: 100%; border-collapse: collapse; }
        table.l td { padding: 2px 0; vertical-align: top; }
        table.l td.k { width: {{ $thermique ? '38%' : '30%' }}; }
        .grand { font-size: {{ $thermique ? '12px' : '13px' }}; font-weight: bold; }
        .sign { width: 100%; margin-top: {{ $thermique ? '12px' : '16px' }}; }
        .sign td { width: 50%; text-align: center; font-size: 9.5px; padding-top: 2px; vertical-align: top; }
        .trait { border-top: 1px dashed #000; margin: 6px 0; }
    </style>
</head>
<body>
    @if($logo)<div style="text-align:center"><img src="{{ $logo }}" style="max-height: 34px" alt=""></div>@endif
    <div class="ecole">{{ $ecole->nomLycee ? \App\Support\NomEtablissement::prefixer('Lycée ', $ecole->nomLycee) : $ecole->nomEcole }}</div>
    <div class="titre">BILLET D'ENTRÉE</div>
    <div class="num">N° {{ str_pad((string) $billet->id_controle_eleve, 5, '0', STR_PAD_LEFT) }}</div>
    <div class="trait"></div>
    <table class="l">
        <tr><td class="k">Élève :</td><td class="grand">{{ $billet->prenom_eleve }} {{ mb_strtoupper((string) $billet->nom_eleve) }}</td></tr>
        <tr><td class="k">Classe :</td><td class="grand">{{ $billet->nom_classe }}</td></tr>
        <tr><td class="k">Date :</td><td>{{ \Illuminate\Support\Carbon::parse($billet->date)->format('d/m/Y') }}</td></tr>
        <tr><td class="k">Arrivé(e) à :</td><td class="grand">{{ substr((string) $billet->heure_debut, 0, 5) }}</td></tr>
        <tr><td class="k">Motif :</td><td>{{ $motif !== '' ? $motif : '………………………………' }}</td></tr>
    </table>
    <div class="trait"></div>
    <div style="font-size: 9.5px">L'élève est autorisé(e) à entrer en classe.</div>
    <table class="sign">
        <tr><td>Le Surveillant</td><td>Le Professeur</td></tr>
    </table>
</body>
</html>
