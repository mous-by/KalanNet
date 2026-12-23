@php $n = fn ($x) => \App\Support\Modulaire\DocumentsModulaires::note($x); @endphp
<!DOCTYPE html>
<html lang="fr"><head><meta charset="UTF-8"><title>{{ $titre }}</title>@include('pdf.modulaire._style')</head>
<body>
    @include('pdf.modulaire._entete')
    <div class="titre">{{ $titre }}</div>
    @include('pdf.modulaire._contexte')
    <p class="petit">{{ $d['evalues'] }} module(s) évalué(s) sur {{ $d['referentiel'] }} au référentiel de la filière.</p>
    <table class="grille">
        <thead>
            <tr>
                <th style="width:30px">N°</th><th>Nom et prénom</th><th>Matricule</th>
                @if($avec)
                    <th style="width:70px">Modules validés</th><th>Modules à reprendre (N°)</th>
                @else
                    <th style="width:70px">Moyenne /100</th><th style="width:80px">Mention</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @forelse($lignes->values() as $i => $l)
                <tr>
                    <td class="c">{{ $i + 1 }}</td>
                    <td>{{ mb_strtoupper($l['apprenant']->nom_eleve) }} {{ $l['apprenant']->prenom_eleve }}</td>
                    <td>{{ $l['apprenant']->matricule }}</td>
                    @if($avec)
                        <td class="c">{{ $l['valides'] }} / {{ $d['evalues'] }}</td>
                        <td>{{ implode(', ', $l['a_reprendre']) }}</td>
                    @else
                        <td class="c">{{ $n($l['moyenne_competences']) }}</td>
                        <td class="c">{{ $l['mention'] }}</td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="5" class="c">Aucun apprenant.</td></tr>
            @endforelse
        </tbody>
    </table>
    <p class="petit">Effectif de la liste : {{ $lignes->count() }} sur {{ $doc->apprenants->count() }} · Édité le {{ $e['date'] }}</p>
    <table class="signatures">
        <tr>
            <td style="width:33%">Le Directeur Général<br>de l'établissement</td>
            <td style="width:34%">Le Directeur de l'Académie<br>d'enseignement</td>
            <td style="width:33%">Le Directeur National de l'Enseignement<br>Technique et Professionnel</td>
        </tr>
    </table>
    @include('pdf.modulaire._verification', ['v' => $verification])
</body></html>
