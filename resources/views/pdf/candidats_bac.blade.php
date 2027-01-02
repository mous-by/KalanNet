<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Liste provisoire des candidats au BAC {{ $e['session'] }}</title>
    <style>
        @page { margin: 8mm 7mm 10mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 6.6pt; color: #111; }
        table.entete { width: 100%; border-collapse: collapse; font-size: 7.6pt; font-weight: bold; }
        table.entete td { vertical-align: top; text-align: center; padding: 0; }
        .etoiles { letter-spacing: 1px; font-weight: normal; }
        .infos { width: 100%; border-collapse: collapse; margin-top: 3mm; font-size: 7.6pt; }
        .infos td { padding: 1mm 0; }
        h1 { text-align: center; font-size: 10pt; margin: 2.5mm 0 2.5mm; line-height: 1.35; }
        table.liste { width: 100%; border-collapse: collapse; }
        table.liste th, table.liste td { border: 0.6pt solid #333; padding: 0.8mm 0.7mm; }
        table.liste th { background: #e5e7eb; font-size: 6pt; text-align: center; }
        .c { text-align: center; }
        .saut { page-break-after: always; }
        .pied { margin-top: 2mm; font-size: 6.4pt; color: #555; }
    </style>
</head>
<body>
@php $total = array_sum(array_map('count', $pages)); $n = 0; @endphp
@foreach($pages as $p => $lignes)
    <table class="entete">
        <tr>
            <td style="width: 45%;">
                MINISTERE DE L'EDUCATION NATIONALE<br><span class="etoiles">**************</span><br>
                CENTRE NATIONAL DES EXAMENS ET<br>CONCOURS DE L'EDUCATION<br><span class="etoiles">**************</span><br>
                @if($e['academie'])ACADEMIE D'ENSEIGNEMENT DE {{ mb_strtoupper($e['academie']) }}@endif
            </td>
            <td></td>
            <td style="width: 30%;">REPUBLIQUE DU MALI<br><span style="font-weight: normal;">UN PEUPLE UN BUT UNE FOI</span><br><span class="etoiles">**************</span></td>
        </tr>
    </table>
    <table class="infos">
        <tr>
            <td style="width: 34%;"><strong>ETAB :</strong> {{ $e['sigle'] ?: $e['ecole'] }} ({{ $e['statut_etab'] }})</td>
            <td style="width: 22%;"><strong>Num Tel :</strong> {{ $e['telephone'] }}</td>
            <td style="width: 26%;"><strong>Email :</strong> {{ $e['email'] }}</td>
            <td><strong>EFFECTIFS CANDIDATS :</strong> {{ $total }}</td>
        </tr>
    </table>
    <h1>LISTE PROVISOIRE DES CANDIDATS AU BACCALAUREAT MALIEN<br>SESSION DE {{ $e['mois_session'] }} {{ $e['session'] }} — SÉRIE {{ $e['serie'] }}</h1>

    <table class="liste">
        <thead>
            <tr>
                <th>N°ORD</th><th>PRENOMS</th><th>NOMS</th><th>SEXE</th><th>JOUR NAIS</th><th>MOIS NAIS</th><th>ANNEE NAISS</th>
                <th>LIEU NAISS</th><th>MATRICULE</th><th>PRENOMS PERE</th><th>NOMS PERE</th><th>PRENOMS MERE</th><th>NOMS MERE</th>
                <th>SERIE</th><th>STATUT ELEVE</th><th>LV1</th><th>LV2 / OPTIONS ARTS</th><th>ETABLISSEMENT</th>
            </tr>
        </thead>
        <tbody>
            @foreach($lignes as $l)
                @php $n++; @endphp
                <tr>
                    <td class="c">{{ $n }}</td>
                    <td>{{ $l['prenom'] }}</td>
                    <td>{{ mb_strtoupper($l['nom']) }}</td>
                    <td class="c">{{ $l['sexe'] }}</td>
                    <td class="c">{{ $l['jour'] }}</td>
                    <td class="c">{{ $l['mois'] }}</td>
                    <td class="c">{{ $l['annee'] }}</td>
                    <td>{{ $l['lieu'] }}</td>
                    <td>{{ $l['matricule'] }}</td>
                    <td>{{ $l['prenom_pere'] }}</td>
                    <td>{{ mb_strtoupper((string) $l['nom_pere']) }}</td>
                    <td>{{ $l['prenom_mere'] }}</td>
                    <td>{{ mb_strtoupper((string) $l['nom_mere']) }}</td>
                    <td class="c">{{ $e['serie'] }}</td>
                    <td class="c">{{ $l['statut_eleve'] }}</td>
                    <td class="c">{{ $l['lv1'] }}</td>
                    <td class="c">{{ $l['lv2'] }}</td>
                    <td class="c">{{ $e['sigle'] ?: $e['ecole'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <div class="pied">Classe : {{ $e['classe'] }} · Année scolaire {{ $e['annee'] }} · Page {{ $p + 1 }} / {{ count($pages) }} · Édité le {{ now()->format('d/m/Y') }}</div>
    @if(!$loop->last)<div class="saut"></div>@endif
@endforeach
@if($pages === [])
    <p>Aucun candidat.</p>
@endif
</body>
</html>
