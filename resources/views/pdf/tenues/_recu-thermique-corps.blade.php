{{-- Ticket de caisse (80 mm) d'un paiement de tenue : attend $ecole, $paiement, $vente, $lignes, $payeApres, $reste, $caissier. --}}
@php $fmt = fn ($m) => \App\Support\Devise::format((float) $m, $ecole); @endphp
<div class="center">
    <div class="title">{{ $ecole?->nomEcole ?? '' }}</div>
    @if($ecole?->adresse)<div>{{ $ecole->adresse }}</div>@endif
    @if($ecole?->telephone)<div>{{ $ecole->telephone }}</div>@endif
    <div class="line"></div>
    <div><strong>REÇU — TENUE SCOLAIRE</strong></div>
    <div>N° {{ \App\Http\Controllers\TenueScolaireController::numeroRecu($paiement) }}</div>
    @if($paiement->statut === 'annule')<div class="annule">PAIEMENT ANNULÉ</div>@endif
</div>
<div class="line"></div>
<table>
    <tr><td>Date</td><td class="right">{{ \Illuminate\Support\Carbon::parse($paiement->date_paiement)->format('d/m/Y H:i') }}</td></tr>
    <tr><td>Élève</td><td class="right">{{ $vente->prenom_eleve }} {{ $vente->nom_eleve }}</td></tr>
    @if($vente->matricule)<tr><td>Matricule</td><td class="right">{{ $vente->matricule }}</td></tr>@endif
    <tr><td>Classe</td><td class="right">{{ $vente->nom_classe }}</td></tr>
</table>
<div class="line"></div>
<table>
    @foreach($lignes as $l)
        <tr><td>{{ $l->libelle }} × {{ $l->quantite }}</td><td class="right">{{ $fmt($l->montant) }}</td></tr>
    @endforeach
    <tr><td>Total</td><td class="right">{{ $fmt($vente->montant_total) }}</td></tr>
</table>
<div class="line"></div>
<table>
    <tr><td>Montant payé</td><td class="right amount">{{ $fmt($paiement->montant) }}</td></tr>
    <tr><td>Total payé à ce jour</td><td class="right">{{ $fmt($payeApres) }}</td></tr>
    <tr><td>Reliquat (reste à payer)</td><td class="right amount">{{ $reste > 0 ? $fmt($reste) : '0 — soldé' }}</td></tr>
</table>
<div class="line"></div>
<div class="center">
    Reçu par : {{ $caissier }}<br>
    Merci. KalanNet - {{ now()->format('d/m/Y H:i') }}
</div>
