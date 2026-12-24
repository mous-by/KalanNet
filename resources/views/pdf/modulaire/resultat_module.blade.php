@php $n = fn ($x) => \App\Support\Modulaire\DocumentsModulaires::note($x); @endphp
<!DOCTYPE html>
<html lang="fr"><head><meta charset="UTF-8"><title>{{ $titre }}</title>@include('pdf.modulaire._style')</head>
<body>
    @include('pdf.modulaire._entete')
    <div class="titre">{{ $titre }}</div>
    @include('pdf.modulaire._contexte')
    <p><b>Module {{ $module->numero }} :</b> {{ $module->intitule }}<br>
       <b>Seuil de validation :</b> {{ $n($module->seuil) }} % · <b>Rubrique :</b> {{ $rubriques[$module->rubrique] ?? $module->rubrique }} (coef. {{ str_replace('.', ',', (string) $module->coefficient()) }})</p>
    <table class="grille">
        <thead><tr><th style="width:30px">N°</th><th>Nom et prénom</th><th>Matricule</th><th style="width:60px">Session 1</th><th style="width:60px">Session 2</th><th style="width:80px">Observation</th></tr></thead>
        <tbody>
            @foreach($lignes as $i => $l)
                <tr>
                    <td class="c">{{ $i + 1 }}</td>
                    <td>{{ mb_strtoupper($l['apprenant']->nom_eleve) }} {{ $l['apprenant']->prenom_eleve }}</td>
                    <td>{{ $l['apprenant']->matricule }}</td>
                    <td class="c">{{ $n($l['session1']) }}</td>
                    <td class="c">{{ $n($l['session2']) }}</td>
                    <td class="c {{ $l['observation'] }}">{{ mb_strtoupper($libelles[$l['observation']]) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    @php $obs = $lignes->countBy('observation'); @endphp
    <p class="petit">Validé : {{ $obs['valide'] ?? 0 }} · Session : {{ $obs['session'] ?? 0 }} · Effectif : {{ $lignes->count() }} · Édité le {{ $e['date'] }}</p>
    <table class="signatures"><tr><td style="width:50%">Le formateur</td><td>Le Directeur des études</td></tr></table>
</body></html>
