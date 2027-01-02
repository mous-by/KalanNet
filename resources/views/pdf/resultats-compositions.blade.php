<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Résultats des compositions</title>
    <style>
        @page { margin: 10mm 12mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 8pt; color: #111; }
        .entete { font-weight: bold; font-size: 8.5pt; line-height: 1.4; }
        .etoiles { font-weight: normal; letter-spacing: 1px; }
        h1 { text-align: center; font-size: 11.5pt; margin: 3mm 0 1.5mm; text-decoration: underline; }
        h2 { font-size: 9.5pt; margin: 2mm 0 2mm; }
        table.t { width: 100%; border-collapse: collapse; margin-bottom: 2mm; }
        table.t th, table.t td { border: 0.7pt solid #222; padding: 1.1mm 1mm; text-align: center; }
        table.t th { background: #eef0f3; font-size: 7.4pt; }
        table.t td.g { text-align: left; font-weight: bold; }
        table.t td.nom { text-align: left; }
        .pied { margin-top: 3mm; }
        .pied td { padding: 0; font-weight: bold; }
        .vide { color: #999; }
        .saut { page-break-after: always; }
    </style>
</head>
<body>
@php
    $f = fn ($v, $d = 2) => $v === null || $v === false ? '—' : number_format($v, $d, ',', ' ');
    $entete = function (array $e) {
        return '<div class="entete">'
            .($e['academie'] ? "ACADÉMIE D'ENSEIGNEMENT DE ".e(mb_strtoupper($e['academie'])).'<br><span class="etoiles">***************************</span><br>' : '')
            .($e['cap'] ? "CENTRE D'ANIMATION PÉDAGOGIQUE DE<br>".e(mb_strtoupper($e['cap'])).'<br>' : '')
            .'ÉCOLE : '.e($e['ecole']).'</div>';
    };
    $pied = '<table class="pied" style="width:100%"><tr><td>Fait à ………………………………… le ……… / ……… / 20………</td><td style="text-align:right; padding-right: 20mm;">LE DIRECTEUR</td></tr></table>';
    $titreTrimestre = mb_strtoupper($trimestre);
@endphp
@foreach($pages as $page)
    @php $e = $page['entete']; $matieres = $page['matieres']; @endphp

    {{-- 1. Résultats : garçons, filles, total ; 2. tableau statistique par matière. --}}
    {!! $entete($e) !!}
    <h1>RÉSULTATS DES COMPOSITIONS DU {{ $titreTrimestre }}</h1>
    <h2>{{ $e['classe'] }} : Moyenne des moyennes : {{ $f($page['moyenne_des_moyennes']) }} / {{ $page['sur'] }} <span style="font-weight: normal;">— Année scolaire {{ $annee }}</span></h2>
    @if($matieres === [])
        <p class="vide">Aucune note de composition n'est enregistrée pour {{ !empty($mensuel) ? 'ce mois' : 'ce trimestre' }}.</p>
    @else
        <table class="t">
            <thead>
                <tr>
                    <th></th><th>Effectif</th><th>Ont composé</th><th>Ont obtenu la moyenne</th>
                    @foreach($matieres as $m)<th>{{ $m->nom }}</th>@endforeach
                    <th>Moyenne</th>
                </tr>
            </thead>
            <tbody>
                @foreach($page['groupes'] as $libelle => $g)
                    <tr @if($libelle === 'Total') style="font-weight: bold;" @endif>
                        <td class="g">{{ $libelle }}</td>
                        <td>{{ $g['effectif'] }}</td><td>{{ $g['ont_compose'] }}</td><td>{{ $g['moyenne_obtenue'] }}</td>
                        @foreach($matieres as $m)<td>{{ $f($g['matieres'][$m->id] ?? null) }}</td>@endforeach
                        <td><strong>{{ $f($g['moyenne']) }}</strong></td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <h1 style="margin-top: 5mm;">TABLEAU STATISTIQUE DES RÉSULTATS DES COMPOSITIONS DU {{ $titreTrimestre }}</h1>
        <table class="t">
            <thead>
                <tr><th rowspan="2">Matières</th><th colspan="3">Effectif</th><th colspan="3">Ont composé</th><th colspan="3">Ont obtenu la moyenne</th><th colspan="3">Taux de réussite (%)</th></tr>
                <tr>@for($i = 0; $i < 4; $i++)<th>G</th><th>F</th><th>T</th>@endfor</tr>
            </thead>
            <tbody>
                @foreach($page['statistiques'] as $matiere => $s)
                    <tr @if($loop->last) style="font-weight: bold;" @endif>
                        <td class="g">{{ $matiere }}</td>
                        @foreach(['effectif', 'ont_compose', 'moyenne_obtenue'] as $champ)
                            @foreach(['G', 'F', 'T'] as $x)<td>{{ $s[$x][$champ] }}</td>@endforeach
                        @endforeach
                        @foreach(['G', 'F', 'T'] as $x)<td>{{ $s[$x]['taux'] === null ? '—' : $f($s[$x]['taux']) }}</td>@endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
    {!! $pied !!}

    {{-- 3. Tableau d'analyse : notes de composition de chaque élève. --}}
    @if($matieres !== [])
        <div class="saut"></div>
        {!! $entete($e) !!}
        <h1>TABLEAU D'ANALYSE DES RÉSULTATS DU {{ $titreTrimestre }}</h1>
        <h2>{{ $e['classe'] }} <span style="font-weight: normal;">— notes de composition sur {{ $page['sur'] }}</span></h2>
        <table class="t">
            <thead>
                <tr>
                    <th style="width: 4%;">N°</th><th style="width: 19%;">Prénoms et Noms</th>
                    @foreach($matieres as $m)<th>{{ $m->nom }}</th>@endforeach
                    <th>MOYENNE</th>
                </tr>
            </thead>
            <tbody>
                @php $n = 0; @endphp
                @foreach($page['eleves'] as $el)
                    @php $n++; @endphp
                    <tr>
                        <td>{{ $n }}</td>
                        <td class="nom">{{ $el->nom }}</td>
                        @foreach($matieres as $m)<td>{{ $el->notes[$m->id] === false ? '' : $f($el->notes[$m->id] ?? null) }}</td>@endforeach
                        <td><strong>{{ $f($el->moyenne) }}</strong></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        {!! $pied !!}
    @endif
    @if(!$loop->last)<div class="saut"></div>@endif
@endforeach
</body>
</html>
