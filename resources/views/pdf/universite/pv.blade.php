<!DOCTYPE html>
<html lang="fr">
<head><meta charset="utf-8"><title>Procès-verbal de délibération</title>@include('pdf.universite._style')</head>
<body>
@php
    $f = fn ($v) => $v === null ? '—' : number_format((float) $v, 2, ',', ' ');
    $decisions = \App\Support\Universite\ResultatsLmd::DECISIONS;
    $ues = $resultats->ues;
    $classeStatut = fn ($s) => match ($s) { 'A' => 'ok', 'AC' => 'ac', 'NA' => 'ko', default => '' };
@endphp
@if(!$resultats->estArretee())<div class="provisoire">PROVISOIRE</div>@endif
@include('pdf.universite._entete')
<div class="titre">Procès-verbal de délibération</div>
<div class="sous-titre">Année universitaire {{ $annee?->annee }} · {{ $classe->nom_classe }}@if($parcours) · {{ $parcours->nom }}@endif
    @if($deliberation?->date_deliberation) · Délibération du {{ $deliberation->date_deliberation->format('d/m/Y') }}@endif</div>
<div class="regle"></div>

<table class="grille">
    <thead>
        <tr>
            <th rowspan="2">N°</th><th rowspan="2">Matricule</th><th rowspan="2">Nom et prénom(s)</th>
            @foreach($resultats->semestres as $s)
                <th colspan="{{ $ues->get($s, collect())->count() + 3 }}">Semestre {{ $s }}</th>
            @endforeach
            <th colspan="3">Année</th><th rowspan="2">Décision</th><th rowspan="2">Mention</th>
        </tr>
        <tr>
            @foreach($resultats->semestres as $s)
                @foreach($ues->get($s, collect()) as $ue)<th>{{ $ue->code }}<br>{{ $ue->credits() }} cr.</th>@endforeach
                <th>Jury</th><th>Moy.</th><th>Cr.</th>
            @endforeach
            <th>Moy.</th><th>Cr.</th><th>Rang</th>
        </tr>
    </thead>
    <tbody>
        @foreach($resultats->etudiants as $i => $etu)
            @php $c = $calcul[$etu->id_eleve]; $a = $c['annee']; @endphp
            <tr>
                <td>{{ $i + 1 }}</td><td>{{ $etu->matricule }}</td><td class="g">{{ mb_strtoupper($etu->nom_eleve) }} {{ $etu->prenom_eleve }}</td>
                @foreach($resultats->semestres as $s)
                    @php $sem = $c['semestres'][$s]; @endphp
                    @foreach($ues->get($s, collect()) as $ue)
                        @php $u = $sem['ues'][$ue->id_ue] ?? null; @endphp
                        <td class="{{ $classeStatut($u['statut'] ?? null) }}">{{ $f($u['moyenne'] ?? null) }}@if(!empty($u['capitalisee']))*@endif</td>
                    @endforeach
                    <td>{{ $sem['points_jury'] > 0 ? '+'.$f($sem['points_jury']) : '' }}</td>
                    <td><b>{{ $f($sem['moyenne']) }}</b></td><td>{{ $sem['credits_acquis'] }}</td>
                @endforeach
                <td><b>{{ $f($a['moyenne']) }}</b></td><td>{{ $a['credits_acquis'] }}/{{ $a['credits'] }}</td><td>{{ $a['rang'] ?? '—' }}</td>
                <td class="{{ $a['decision'] === 'admis' ? 'ok' : ($a['decision'] === 'ajourne' ? 'ko' : '') }}">{{ $decisions[$a['decision']] }}
                    @if($c['dettes'])<br><span style="font-size:7.5px">Dettes : {{ collect($c['dettes'])->map(fn ($d) => $d['ue']->code.' '.($d['statut'] ?? '…'))->implode(', ') }}</span>@endif</td>
                <td>{{ $a['mention'] ?? '' }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
<div class="legende">Vert : UE acquise · bleu : acquise par compensation · rouge : non acquise · * UE capitalisée (acquise une année antérieure) · Jury : points de jury ajoutés à la moyenne du semestre.</div>

<table class="bandeau">
    <tr>
        <td><div class="lab">Effectif</div><div class="val">{{ $stats['effectif'] }}</div></td>
        <td><div class="lab">Admis</div><div class="val">{{ $stats['admis'] }}</div></td>
        <td><div class="lab">Admis avec dettes</div><div class="val">{{ $stats['admis_dettes'] }}</div></td>
        <td><div class="lab">Ajournés</div><div class="val">{{ $stats['ajourne'] }}</div></td>
        <td><div class="lab">Taux de réussite</div><div class="val">{{ $stats['effectif'] ? number_format(100 * ($stats['admis'] + $stats['admis_dettes']) / $stats['effectif'], 1, ',', ' ') : '0' }} %</div></td>
    </tr>
</table>
@if($deliberation?->observations)<p><b>Observations :</b> {{ $deliberation->observations }}</p>@endif

<table class="signatures">
    <tr>
        <td style="width:34%"><b>Le Président du jury</b><br>{{ $deliberation?->president }}</td>
        <td style="width:33%"><b>Les membres du jury</b>@foreach($deliberation?->listeMembres() ?? [] as $m)<br>{{ $m }}@endforeach</td>
        <td style="width:33%; text-align:right">Fait le {{ $e['date'] }}<br><b>{{ $e['signataire_titre'] }}</b>@if($e['signataire_nom'])<br><br><br>{{ $e['signataire_nom'] }}@endif</td>
    </tr>
</table>
</body>
</html>
