{{-- Période d'essai : le premier paiement comprend les frais d'adhésion (une seule fois). --}}
@if(($trancheAdhesion ?? null) && ($fraisAdhesion ?? 0) > 0)
    {{-- Accord de paiement en tranches : visible de cette école seulement. --}}
    <div class="col-12">
        <div class="alert alert-warning border-0 border-start border-warning border-4 mb-0">
            <i class="bi bi-info-circle me-1"></i>
            <strong>Frais d'adhésion en {{ $trancheAdhesion['sur'] }} tranches :</strong>
            tranche {{ $trancheAdhesion['numero'] }} sur {{ $trancheAdhesion['sur'] }}, <strong>{{ number_format($trancheAdhesion['montant'], 0, ',', ' ') }} F CFA</strong>
            (reste à payer : {{ number_format($trancheAdhesion['reste'], 0, ',', ' ') }} F CFA).
            Elle est comprise dans les montants des formules ci-dessous @if($trancheSeuleProposee ?? false); vous pouvez aussi la payer seule en choisissant « Tranche d’adhésion seule »@endif.
        </div>
    </div>
@elseif(($fraisAdhesion ?? 0) > 0)
    <div class="col-12">
        <div class="alert alert-warning border-0 border-start border-warning border-4 mb-0">
            <i class="bi bi-info-circle me-1"></i>
            <strong>Premier paiement après votre période d'essai :</strong> frais d'adhésion
            <strong>{{ number_format($fraisAdhesion, 0, ',', ' ') }} F CFA</strong> (une seule fois) + la formule choisie.
            Les montants ci-dessous comprennent déjà l'adhésion ; les renouvellements suivants ne comptent que l'abonnement.
        </div>
    </div>
@endif
