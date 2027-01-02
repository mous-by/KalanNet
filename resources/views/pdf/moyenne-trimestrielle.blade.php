<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Moyenne trimestrielle</title>
    <style>
        @page { margin: 12mm 14mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9pt; color: #111; }
        .entete { font-weight: bold; font-size: 9pt; line-height: 1.45; }
        .etoiles { font-weight: normal; letter-spacing: 1px; }
        .ecole { margin-top: 2mm; }
        h1 { text-align: center; font-size: 13pt; margin: 4mm 0 1mm; text-decoration: underline; }
        .sous-titre { text-align: center; font-size: 9.5pt; margin-bottom: 3mm; }
        table.liste { width: 100%; border-collapse: collapse; }
        table.liste th, table.liste td { border: 0.7pt solid #222; padding: 1.3mm 1.5mm; }
        table.liste th { background: #eef0f3; font-size: 8.5pt; }
        .c { text-align: center; }
        .signature { margin-top: 6mm; text-align: right; font-weight: bold; padding-right: 20mm; }
        .saut { page-break-after: always; }
    </style>
</head>
<body>
@foreach($pages as $page)
    @php $e = $page['entete']; $n = 0; @endphp
    <div class="entete">
        @if($e['academie'])ACADÉMIE D'ENSEIGNEMENT DE {{ mb_strtoupper($e['academie']) }}<br><span class="etoiles">***************************</span><br>@endif
        @if($e['cap'])CENTRE D'ANIMATION PÉDAGOGIQUE DE<br>{{ mb_strtoupper($e['cap']) }}<br>@endif
        <div class="ecole">ÉCOLE : {{ $e['ecole'] }}</div>
    </div>
    <h1>MOYENNE TRIMESTRIELLE</h1>
    <div class="sous-titre">{{ $e['classe'] }} · {{ $trimestre }} · Année scolaire {{ $annee }}</div>

    <table class="liste">
        <thead>
            <tr>
                <th style="width: 7%;">N°</th>
                <th>Prénoms et Noms</th>
                <th style="width: 12%;">Mois de {{ $mois1 }}</th>
                <th style="width: 12%;">Mois de {{ $mois2 }}</th>
                <th style="width: 10%;">Moy. test</th>
                <th style="width: 12%;">Moyenne générale</th>
                <th style="width: 8%;">Rang</th>
            </tr>
        </thead>
        <tbody>
            @forelse($page['lignes'] as $l)
                @php $n++; @endphp
                <tr>
                    <td class="c">{{ $n }}</td>
                    <td>{{ $l->nom }}</td>
                    @foreach(['mois1', 'mois2', 'test', 'generale'] as $champ)
                        <td class="c" @if($champ === 'generale') style="font-weight: bold;" @endif>{{ $l->$champ !== null ? number_format($l->$champ, 2, ',', ' ') : '—' }}</td>
                    @endforeach
                    <td class="c">{{ $l->rang ? $l->rang.($l->rang === 1 ? 'er' : 'e') : '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="c">Aucun élève dans cette classe.</td></tr>
            @endforelse
        </tbody>
    </table>
    <div class="signature">LE DIRECTEUR</div>
    @if(!$loop->last)<div class="saut"></div>@endif
@endforeach
</body>
</html>
