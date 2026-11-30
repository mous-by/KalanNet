{{-- Période d'essai : le premier paiement comprend les frais d'adhésion (une seule fois). --}}
@if(($fraisAdhesion ?? 0) > 0)
    <div class="col-12">
        <div class="alert alert-warning border-0 border-start border-warning border-4 mb-0">
            <i class="bi bi-info-circle me-1"></i>
            <strong>Premier paiement après votre période d'essai :</strong> frais d'adhésion
            <strong>{{ number_format($fraisAdhesion, 0, ',', ' ') }} F CFA</strong> (une seule fois) + la formule choisie.
            Les montants ci-dessous comprennent déjà l'adhésion ; les renouvellements suivants ne comptent que l'abonnement.
        </div>
    </div>
@endif
