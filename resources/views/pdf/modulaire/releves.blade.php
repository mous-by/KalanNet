@php $n = fn ($x) => \App\Support\Modulaire\DocumentsModulaires::note($x); @endphp
<!DOCTYPE html>
<html lang="fr"><head><meta charset="UTF-8"><title>{{ $competences ? 'Relevé de compétences' : 'Relevé de notes' }}@if($doc->palier) – {{ $doc->cycle->palier_code }}@endif</title>@include('pdf.modulaire._style')</head>
<body>
@foreach($releves as $r)
    <div @class(['saut' => !$loop->last])>
        @include('pdf.modulaire._entete')
        <div class="titre">{{ $competences ? 'Relevé de compétences' : 'Relevé de notes' }}@if($doc->palier) – {{ $doc->cycle->palier_code }}@endif</div>
        @include('pdf.modulaire._contexte')
        <table class="contexte">
            <tr>
                <td><b>Apprenant :</b> {{ mb_strtoupper($r['apprenant']->nom_eleve) }} {{ $r['apprenant']->prenom_eleve }}</td>
                <td class="r"><b>Matricule :</b> {{ $r['apprenant']->matricule ?: '—' }}</td>
            </tr>
        </table>
        <table class="grille">
            <thead><tr><th style="width:32px">N°</th><th>Module</th><th style="width:40px">Coef.</th><th style="width:55px">Session 1</th><th style="width:55px">Session 2</th><th style="width:80px">Observation</th></tr></thead>
            <tbody>
                @forelse($r['lignes'] as $l)
                    <tr>
                        <td class="c">{{ $l['module']->numero }}</td>
                        <td>{{ $l['module']->intitule }}</td>
                        <td class="c">{{ str_replace('.', ',', (string) $l['module']->coefficient()) }}</td>
                        <td class="c">{{ $n($l['session1']) }}</td>
                        <td class="c">{{ $n($l['session2']) }}</td>
                        <td class="c {{ $l['observation'] }}">{{ mb_strtoupper($libelles[$l['observation']]) }}@if(!empty($l['acquis']))<br><small>acquis antérieur</small>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="c">Aucun module évalué pour l'instant.</td></tr>
                @endforelse
            </tbody>
        </table>
        <table class="contexte" style="margin-top:6px">
            <tr>
                <td><b>Modules validés :</b> {{ $r['valides'] }} / {{ $r['lignes']->count() }}</td>
                <td><b>Moyenne :</b> {{ $r['moyenne'] === null ? '—' : $n($r['moyenne']).' / 100' }}</td>
                <td class="r"><b>Mention :</b> {{ $r['mention'] ?? '—' }}</td>
            </tr>
        </table>
        <p class="petit">Notes sur 100. Moyenne pondérée : compétence particulière × 3, générale ou transversale × 1,5. La mention se calcule sur le relevé de compétences.@if(!$competences) Le relevé de notes comprend aussi l'enseignement général.@endif</p>
        <table class="signatures"><tr><td style="width:50%"></td><td>Le Directeur Général</td></tr></table>
        @include('pdf.modulaire._verification', ['v' => $r['verification']])
    </div>
@endforeach
</body></html>
