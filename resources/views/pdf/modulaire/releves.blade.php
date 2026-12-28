@php $n = fn ($x) => \App\Support\Modulaire\DocumentsModulaires::note($x); $regles = $doc->resultats->regles; $pondere = $regles->moyenne === \App\Support\Modulaire\ReglesModulaires::PONDEREE; @endphp
<!DOCTYPE html>
<html lang="fr"><head><meta charset="UTF-8"><title>{{ $competences ? 'Relevé de compétences' : 'Relevé de notes' }}@if($doc->palier) – {{ $doc->cycle->palier_code }}@endif</title>@include('pdf.modulaire._style')
<style>
    /* Un relevé tient sur une page : plus il y a de modules, plus les lignes se resserrent. */
    .releve.serre table.grille th, .releve.serre table.grille td { padding: 1.5px 4px; font-size: 9.5px; }
    .releve.tres-serre table.grille th, .releve.tres-serre table.grille td { padding: 1px 3px; font-size: 8.5px; line-height: 1.15; }
    .releve.extreme table.grille th, .releve.extreme table.grille td { padding: 0.5px 3px; font-size: 7.5px; line-height: 1.1; }
    .releve.ultra table.grille th, .releve.ultra table.grille td { padding: 0 3px; font-size: 7px; line-height: 1.05; }
    .releve.ultra .entete td { font-size: 8px; }
    .releve.ultra .logo { max-height: 40px; }
    .releve.ultra .ecole { margin: 2px 0 0; font-size: 12px; }
    .releve.ultra .titre, .releve.ultra .contexte { margin: 2px 0 3px; }
    .releve.ultra .pied .signe { height: 50px; }
    .releve.ultra .pied .verif img { width: 58px; height: 58px; }
    .releve.tres-serre .titre, .releve.extreme .titre { margin: 6px 0 4px; padding: 2px 0; font-size: 13px; }
    .releve.tres-serre .contexte, .releve.extreme .contexte { margin: 2px 0 4px; }
    .releve.extreme .entete td { font-size: 8.5px; }
    .releve.extreme .logo { max-height: 46px; }
    .pied { width: 100%; border-collapse: collapse; margin-top: 8px; }
    .pied td { vertical-align: top; }
    .pied .verif { margin-top: 0; }
    .pied .signe { text-align: center; font-weight: bold; font-size: 10px; height: 70px; }
    .releve.tres-serre .pied .signe, .releve.extreme .pied .signe { height: 58px; }
</style></head>
<body>
@foreach($releves as $r)
    @php $nb = $r['lignes']->count(); @endphp
    <div @class(['releve', 'saut' => !$loop->last, 'serre' => $nb > 22 && $nb <= 32, 'tres-serre' => $nb > 32 && $nb <= 44, 'extreme' => $nb > 44 && $nb <= 54, 'ultra' => $nb > 54])>
        @include('pdf.modulaire._entete')
        <div class="titre">{{ $competences ? 'Relevé de compétences' : 'Relevé de notes' }}@if($doc->palier) – {{ $doc->cycle->palier_code }}@endif</div>
        @include('pdf.modulaire._contexte')
        <table class="contexte">
            <tr>
                <td><b>Apprenant :</b> {{ \App\Support\NomEleve::complet($r['apprenant']) }}</td>
                <td class="r"><b>Matricule :</b> {{ $r['apprenant']->matricule ?: '—' }}</td>
            </tr>
        </table>
        <table class="grille">
            <thead><tr><th style="width:32px">N°</th><th>Module</th>@if($pondere)<th style="width:40px">Coef.</th>@endif<th style="width:55px">Session 1</th><th style="width:55px">Session 2</th><th style="width:80px">Observation</th></tr></thead>
            <tbody>
                @forelse($r['lignes'] as $l)
                    <tr>
                        <td class="c">{{ $l['module']->numero }}</td>
                        <td>{{ $l['module']->intitule }}</td>
                        @if($pondere)<td class="c">{{ str_replace('.', ',', (string) $regles->coefficient($l['module']->rubrique)) }}</td>@endif
                        <td class="c">{{ $n($l['session1']) }}</td>
                        <td class="c">{{ $n($l['session2']) }}</td>
                        <td class="c {{ $l['observation'] }}">{{ mb_strtoupper($libelles[$l['observation']]) }}@if(!empty($l['acquis']))<br><small>acquis antérieur</small>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="{{ $pondere ? 6 : 5 }}" class="c">Aucun module évalué pour l'instant.</td></tr>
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
        <p class="petit">Notes sur 100. Note retenue : {{ $regles->noteRetenue === \App\Support\Modulaire\ReglesModulaires::DERNIERE ? 'la dernière session' : 'la meilleure des deux sessions' }}. Moyenne {{ $pondere ? 'pondérée par catégorie' : 'des modules évalués' }}. La mention se calcule sur le relevé de compétences.@if(!$competences) Le relevé de notes comprend aussi les modules disciplinaires (enseignement général).@endif</p>
        {{-- Code de vérification à gauche, signature à droite : la page garde sa place pour les modules. --}}
        <table class="pied"><tr>
            <td style="width:55%">@include('pdf.modulaire._verification', ['v' => $r['verification']])</td>
            <td class="signe">Le Directeur Général</td>
        </tr></table>
    </div>
@endforeach
</body></html>
