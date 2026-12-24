@php $n = fn ($x) => \App\Support\Modulaire\DocumentsModulaires::note($x); $avec = $t->sorte === 'avec'; @endphp
<!DOCTYPE html>
<html lang="fr"><head><meta charset="UTF-8"><title>{{ $t->titre }}</title>@include('pdf.modulaire._style')</head>
<body>
    @include('pdf.modulaire._entete')
    <div class="titre">{{ $t->titre }}</div>
    @include('pdf.modulaire._contexte')
    <p class="petit">{{ $d['evalues'] }} module(s) évalué(s) sur {{ $d['referentiel'] }} · Liste transmise par l'établissement le {{ \Illuminate\Support\Carbon::parse($t->created_at)->format('d/m/Y à H:i') }} (copie numérique ; le document signé fait foi).</p>
    <table class="grille">
        <thead><tr><th style="width:30px">N°</th><th>Nom et prénom</th><th>Matricule</th>
            @if($avec)<th style="width:70px">Modules validés</th><th>Modules à reprendre (N°)</th>@else<th style="width:70px">Moyenne /100</th><th style="width:80px">Mention</th>@endif
        </tr></thead>
        <tbody>
            @forelse($d['lignes'] as $i => $l)
                <tr>
                    <td class="c">{{ $i + 1 }}</td><td>{{ $l['nom'] }}</td><td>{{ $l['matricule'] }}</td>
                    @if($avec)<td class="c">{{ $l['valides'] }} / {{ $d['evalues'] }}</td><td>{{ implode(', ', $l['a_reprendre']) }}</td>
                    @else<td class="c">{{ $n($l['moyenne']) }}</td><td class="c">{{ $l['mention'] }}</td>@endif
                </tr>
            @empty
                <tr><td colspan="5" class="c">Aucun apprenant.</td></tr>
            @endforelse
        </tbody>
    </table>
    <p class="petit">Effectif de la liste : {{ count($d['lignes']) }} sur {{ $d['effectif'] }}</p>
</body></html>
