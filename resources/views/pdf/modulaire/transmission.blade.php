@php $avec = $t->sorte === 'avec'; @endphp
<!DOCTYPE html>
<html lang="fr"><head><meta charset="UTF-8"><title>{{ $t->titre }}</title>@include('pdf.modulaire._style')</head>
<body>
    @include('pdf.modulaire._entete')
    <div class="titre">{{ $t->titre }}</div>
    @include('pdf.modulaire._contexte')
    <p class="petit">{{ $d['evalues'] }} module(s) évalué(s) sur {{ $d['referentiel'] }} · Liste transmise par l'établissement le {{ \Illuminate\Support\Carbon::parse($t->created_at)->format('d/m/Y à H:i') }} (copie numérique ; le document signé fait foi).</p>
    {{-- Listes transmises avant l'ajout des notes : sans colonnes de modules. --}}
    @include('pdf.modulaire._grille_dettes', ['numeros' => $d['modules'] ?? [], 'evalues' => $d['evalues'], 'rangs' => $d['lignes']])
    <p class="petit">Effectif de la liste : {{ count($d['lignes']) }} sur {{ $d['effectif'] }}</p>
</body></html>
