{{-- Liste sans dette ou avec dette : une colonne de note par module évalué (« Numéros des modules – notes /100 »).
     $numeros : numéros des modules ; $rangs : [nom, matricule, notes (numéro => note), valides, a_reprendre, moyenne, mention] --}}
@php $n = fn ($x) => \App\Support\Modulaire\DocumentsModulaires::note($x); $taille = count($numeros) > 30 ? '7' : (count($numeros) > 18 ? '7.5' : '8.5'); @endphp
<style>table.grille th, table.grille td { padding: 2px 2px; font-size: {{ $taille }}px; }</style>
<table class="grille">
    <thead>
        @if($numeros)
            <tr>
                <th rowspan="2" style="width:22px">N°</th><th rowspan="2">Nom et prénom</th><th rowspan="2">Matricule</th>
                <th colspan="{{ count($numeros) }}">Numéros des modules – notes /100</th>
                @if($avec)<th rowspan="2">Val.</th><th rowspan="2">À reprendre (N°)</th>@else<th rowspan="2">Moy.</th><th rowspan="2">Mention</th>@endif
            </tr>
            <tr>@foreach($numeros as $num)<th>{{ $num }}</th>@endforeach</tr>
        @else
            <tr>
                <th style="width:30px">N°</th><th>Nom et prénom</th><th>Matricule</th>
                @if($avec)<th style="width:70px">Modules validés</th><th>Modules à reprendre (N°)</th>@else<th style="width:70px">Moyenne /100</th><th style="width:80px">Mention</th>@endif
            </tr>
        @endif
    </thead>
    <tbody>
        @forelse($rangs as $i => $l)
            <tr>
                <td class="c">{{ $i + 1 }}</td>
                <td style="white-space:nowrap">{{ $l['nom'] }}</td>
                <td style="white-space:nowrap">{{ $l['matricule'] }}</td>
                @foreach($numeros as $num)
                    <td class="c {{ in_array($num, $l['a_reprendre']) ? 'session' : '' }}">{{ $n($l['notes'][$num] ?? null) }}</td>
                @endforeach
                @if($avec)
                    <td class="c">{{ $l['valides'] }}/{{ $evalues }}</td><td>{{ implode(', ', $l['a_reprendre']) }}</td>
                @else
                    <td class="c b">{{ $n($l['moyenne']) }}</td><td class="c">{{ $l['mention'] }}</td>
                @endif
            </tr>
        @empty
            <tr><td colspan="{{ 5 + count($numeros) }}" class="c">Aucun apprenant.</td></tr>
        @endforelse
    </tbody>
</table>
@if($numeros && $avec)<p class="petit">En orange : module à reprendre.</p>@endif
