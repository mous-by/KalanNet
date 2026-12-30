<!DOCTYPE html>
<html lang="fr">
<head><meta charset="utf-8"><title>Relevé de notes</title>@include('pdf.universite._style')</head>
<body>
@php
    $f = fn ($v) => $v === null ? '—' : number_format((float) $v, 2, ',', ' ');
    $decisions = \App\Support\Universite\ResultatsLmd::DECISIONS;
    $libelles = ['A' => 'Acquise', 'AC' => 'Acquise par compensation', 'NA' => 'Non acquise'];
    $classeStatut = fn ($s) => match ($s) { 'A' => 'ok', 'AC' => 'ac', 'NA' => 'ko', default => '' };
    $semestres = $semestre ? [$semestre] : $resultats->semestres;
    $provisoire = !$resultats->estArretee();
@endphp
@if($provisoire)<div class="provisoire">PROVISOIRE</div>@endif
@foreach($etudiants as $n => $etu)
    @php $c = $calcul[$etu->id_eleve]; $a = $c['annee']; @endphp
    @include('pdf.universite._entete')
    <div class="titre">Relevé de notes</div>
    <div class="sous-titre">Année universitaire {{ $annee?->annee }} — {{ $semestre ? 'Semestre '.$semestre : 'Semestres '.implode(' et ', $resultats->semestres) }}</div>
    <div class="regle"></div>
    <table class="infos">
        <tr>
            <td><b>Nom :</b> {{ mb_strtoupper($etu->nom_eleve) }}<br><b>Prénom(s) :</b> {{ $etu->prenom_eleve }}<br><b>Matricule :</b> {{ $etu->matricule ?: '—' }}</td>
            <td style="text-align:right"><b>Classe :</b> {{ $classe->nom_classe }}@if($parcours)<br><b>Parcours :</b> {{ $parcours->nom }}@if($parcours->mention)<br><b>Mention :</b> {{ $parcours->mention }}@endif @endif</td>
        </tr>
    </table>

    <table class="grille">
        <thead><tr><th style="width:22%">Unité d'enseignement</th><th>Élément constitutif</th><th style="width:7%">Crédits</th><th style="width:9%">Note</th><th style="width:9%">Moy. UE</th><th style="width:15%">Résultat UE</th></tr></thead>
        <tbody>
            @foreach($semestres as $s)
                @php $sem = $c['semestres'][$s]; @endphp
                @if(!$semestre)<tr><td colspan="6" class="ue" style="text-align:center">Semestre {{ $s }}</td></tr>@endif
                @foreach($sem['ues'] as $u)
                    @php $ecues = $u['ue']->ecues; $nb = max(1, $ecues->count()); @endphp
                    @foreach($ecues as $k => $ecue)
                        <tr>
                            @if($k === 0)<td class="ue" rowspan="{{ $nb }}">{{ $u['ue']->code }} – {{ $u['ue']->intitule }}@if($u['ue']->non_compensable)<br><span style="font-size:7.5px">(non compensable)</span>@endif</td>@endif
                            <td class="g">{{ $ecue->intitule }}</td>
                            <td>{{ $ecue->credits }}</td>
                            <td>{{ !empty($u['capitalisee']) ? '' : $f($u['ecues'][$ecue->id_ecue] ?? null) }}</td>
                            @if($k === 0)
                                <td rowspan="{{ $nb }}" class="{{ $classeStatut($u['statut']) }}">{{ $f($u['moyenne']) }}</td>
                                <td rowspan="{{ $nb }}" class="{{ $classeStatut($u['statut']) }}">{{ !empty($u['capitalisee']) ? 'Capitalisée' : ($libelles[$u['statut']] ?? '—') }}</td>
                            @endif
                        </tr>
                    @endforeach
                @endforeach
                <tr><td colspan="2" style="text-align:right"><b>Semestre {{ $s }}</b>@if($sem['points_jury'] > 0) (dont {{ $f($sem['points_jury']) }} point(s) de jury)@endif</td>
                    <td><b>{{ $sem['credits_acquis'] }}/{{ $sem['credits'] }}</b></td><td colspan="2"><b>{{ $f($sem['moyenne']) }}</b></td>
                    <td class="{{ $sem['valide'] ? 'ok' : 'ko' }}">{{ $sem['valide'] === null ? 'Incomplet' : ($sem['valide'] ? 'Validé' : 'Non validé') }}</td></tr>
            @endforeach
        </tbody>
    </table>

    @if(!$semestre && $c['dettes'])
        <p style="margin:6px 0 2px"><b>Dettes des niveaux précédents</b></p>
        <table class="grille">
            <thead><tr><th style="width:40%">Unité d'enseignement</th><th>Semestre</th><th>Crédits</th><th>Moyenne</th><th>Résultat</th></tr></thead>
            <tbody>
                @foreach($c['dettes'] as $d)
                    <tr><td class="g">{{ $d['ue']->code }} – {{ $d['ue']->intitule }}</td><td>S{{ $d['ue']->semestre }}</td><td>{{ $d['credits'] }}</td>
                        <td class="{{ $classeStatut($d['statut']) }}">{{ $f($d['moyenne']) }}</td><td class="{{ $classeStatut($d['statut']) }}">{{ $d['statut'] === 'A' ? 'Soldée' : ($d['statut'] === 'NA' ? 'Non soldée' : '—') }}</td></tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @php $sem1 = $semestre ? $c['semestres'][$semestre] : null; @endphp
    <table class="bandeau">
        <tr>
            <td><div class="lab">Moyenne</div><div class="val">{{ $f($semestre ? $sem1['moyenne'] : $a['moyenne']) }}</div></td>
            <td><div class="lab">Crédits acquis</div><div class="val">{{ $semestre ? $sem1['credits_acquis'].' / '.$sem1['credits'] : $a['credits_acquis'].' / '.$a['credits'] }}</div></td>
            <td><div class="lab">{{ $semestre ? 'Semestre' : 'Rang' }}</div><div class="val">{{ $semestre ? ($sem1['valide'] === null ? '—' : ($sem1['valide'] ? 'Validé' : 'Non validé')) : ($a['rang'] ? $a['rang'].' / '.count($calcul) : '—') }}</div></td>
            <td><div class="lab">{{ $semestre ? 'Mention' : 'Décision' }}</div><div class="val" style="font-size:11px">{{ $semestre ? ($sem1['mention'] ?? '—') : $decisions[$a['decision']].($a['mention'] ? ' – '.$a['mention'] : '') }}</div></td>
        </tr>
    </table>
    <div class="legende">Note d'un élément : {{ \App\Support\Universite\ReglesLmd::formule($resultats->regles) }} · UE acquise à {{ $f($resultats->regles['seuil']) }}/20.</div>

    <table class="signatures">
        <tr>
            <td style="width:50%"></td>
            <td style="width:50%; text-align:right">Fait le {{ $e['date'] }}<br><b>{{ $e['signataire_titre'] }}</b>@if($e['signataire_nom'])<br><br><br>{{ $e['signataire_nom'] }}@endif</td>
        </tr>
    </table>
    @if(!$loop->last)<div class="saut"></div>@endif
@endforeach
</body>
</html>
