@php $n = fn ($x) => \App\Support\Modulaire\DocumentsModulaires::note($x); $modules = $tableau['modules']; @endphp
<!DOCTYPE html>
<html lang="fr"><head><meta charset="UTF-8"><title>{{ $titre }}</title>@include('pdf.modulaire._style')
<style>table.grille th, table.grille td { padding: 2px 2px; font-size: {{ $modules->count() > 30 ? '7.5' : '8.5' }}px; }</style></head>
<body>
    @include('pdf.modulaire._entete')
    <div class="titre">{{ $titre }}</div>
    @include('pdf.modulaire._contexte')
    <table class="grille">
        <thead>
            <tr>
                <th>N°</th><th>Nom et prénom</th><th>Matricule</th>
                @foreach($modules as $m)<th title="{{ $m->intitule }}">{{ $m->numero }}</th>@endforeach
                <th>Val.</th><th>Moy.</th><th>Moy. comp.</th><th>Mention</th>
            </tr>
        </thead>
        <tbody>
            @foreach($tableau['lignes']->values() as $i => $l)
                <tr>
                    <td class="c">{{ $i + 1 }}</td>
                    <td style="white-space:nowrap">{{ mb_strtoupper($l['apprenant']->nom_eleve) }} {{ $l['apprenant']->prenom_eleve }}</td>
                    <td style="white-space:nowrap">{{ $l['apprenant']->matricule }}</td>
                    @foreach($modules as $m)
                        @php $r = $l['notes'][$m->id_module]; @endphp
                        <td class="c {{ $r['observation'] === 'session' ? 'session' : '' }}">{{ $n($r['retenue']) }}</td>
                    @endforeach
                    <td class="c">{{ $l['valides'] }}/{{ $modules->count() }}</td>
                    <td class="c b">{{ $n($l['moyenne']) }}</td>
                    <td class="c">{{ $n($l['moyenne_competences']) }}</td>
                    <td class="c">{{ $l['mention'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <p class="petit">Notes retenues sur 100 (dernière session passée) ; en orange : module à reprendre. Modules évalués : {{ $modules->count() }} sur {{ $doc->resultats->modules->count() }}. Édité le {{ $e['date'] }}.</p>
</body></html>
