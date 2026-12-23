<!DOCTYPE html>
<html lang="fr"><head><meta charset="UTF-8"><title>{{ $titre }}</title>@include('pdf.modulaire._style')</head>
<body>
    @include('pdf.modulaire._entete')
    <div class="titre">{{ $titre }}</div>
    @include('pdf.modulaire._contexte')
    <table class="grille">
        <thead><tr><th style="width:30px">N°</th><th>Nom</th><th>Prénom</th><th>Matricule</th><th style="width:45px">Sexe</th></tr></thead>
        <tbody>
            @forelse($doc->apprenants->values() as $i => $a)
                <tr><td class="c">{{ $i + 1 }}</td><td>{{ mb_strtoupper($a->nom_eleve) }}</td><td>{{ $a->prenom_eleve }}</td><td>{{ $a->matricule }}</td><td class="c">{{ $a->genre_eleve }}</td></tr>
            @empty
                <tr><td colspan="5" class="c">Aucun apprenant.</td></tr>
            @endforelse
        </tbody>
    </table>
    <p class="petit">Effectif : {{ $doc->apprenants->count() }} · Édité le {{ $e['date'] }}</p>
</body></html>
