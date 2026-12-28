@php $f = fn ($n) => number_format((float) $n, 0, ',', ' '); @endphp
<!DOCTYPE html>
<html lang="fr"><head><meta charset="UTF-8"><title>État des frais de correction</title>@include('pdf.modulaire._style')</head>
<body>
    <table class="entete"><tr>
        <td style="width:20%">@if($logo)<img src="{{ $logo }}" class="logo" alt="">@endif</td>
        <td class="centre"><div class="ecole">{{ $ecole->nomProfessionnel ?: $ecole->nomEcole }}</div>@if($ecole->adresse)<div class="coord">{{ $ecole->adresse }}</div>@endif</td>
        <td style="width:20%"></td>
    </tr></table>
    @php $fiche = $etat['enseignants']->count() === 1 && $seul; @endphp
    <div class="titre">{{ $fiche ? 'Fiche des frais de correction' : 'État des frais de correction' }} · {{ $periode }}</div>

    @forelse($etat['enseignants'] as $e)
        <p style="margin:10px 0 4px"><b>{{ $e['enseignant']->nom_prenom_enseignant }}</b> @if($e['enseignant']->type_contrat_enseignant)({{ $e['enseignant']->type_contrat_enseignant }})@endif</p>
        <table class="grille">
            <thead><tr><th>Classe</th><th>Module</th><th style="width:45px">Session</th><th style="width:60px">Date</th><th style="width:45px">Copies</th><th style="width:55px">Tarif</th><th style="width:70px">Montant</th></tr></thead>
            <tbody>
                @foreach($e['lignes'] as $l)
                    <tr>
                        <td>{{ $l['classe'] }}</td>
                        <td>{{ $l['module']?->numero }} – {{ $l['module']?->intitule }}</td>
                        <td class="c">{{ $l['session']->numero }}</td>
                        <td class="c">{{ $l['date']?->format('d/m/Y') }}</td>
                        <td class="c">{{ $l['session']->copies }}</td>
                        <td class="r">{{ $f($l['session']->tarif_correction) }}@if($l['session']->mode_correction === 'module') /mod.@endif</td>
                        <td class="r">{{ $f($l['session']->frais_correction) }}</td>
                    </tr>
                @endforeach
                <tr><td colspan="4" class="r b">Total</td><td class="c b">{{ $e['copies'] }}</td><td></td><td class="r b">{{ $f($e['du']) }}</td></tr>
                <tr><td colspan="6" class="r">Déjà payé</td><td class="r">{{ $f($e['paye']) }}</td></tr>
                <tr><td colspan="6" class="r b">Reste à payer</td><td class="r b">{{ $f($e['reste']) }}</td></tr>
            </tbody>
        </table>
    @empty
        <p>Aucune session corrigée et arrêtée sur la période.</p>
    @endforelse

    @if($etat['enseignants']->count() > 1)
        <p class="r b" style="margin-top:10px">Total général : {{ $f($etat['total']) }} F CFA · payé {{ $f($etat['paye']) }} · reste {{ $f($etat['total'] - $etat['paye']) }}</p>
    @endif
    <p class="petit">Montants en F CFA. Copies corrigées : notes présentes à l'arrêt de la session, sans les absents. Édité le {{ now()->format('d/m/Y') }}.</p>
    @if($fiche)
        <table class="signatures"><tr><td style="width:33%">L'enseignant(e)</td><td style="width:34%">Le Comptable</td><td>Le Directeur Général</td></tr></table>
    @else
        <table class="signatures"><tr><td style="width:50%">Le Comptable</td><td>Le Directeur Général</td></tr></table>
    @endif
</body></html>
