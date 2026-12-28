@extends('layouts.app')

@section('content')
<div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
    <div class="breadcrumb-title pe-3">Abonnements</div>
    <div class="ps-3">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 p-0">
                <li class="breadcrumb-item"><a href="{{ route('dashboard') }}"><i class="bi bi-house-door"></i></a></li>
                <li class="breadcrumb-item"><a href="{{ route('abonnements.index') }}">Aperçu</a></li>
                <li class="breadcrumb-item active" aria-current="page">{{ $paiement->reference }}</li>
            </ol>
        </nav>
    </div>
</div>

@if(session('success'))
    <div class="alert alert-success border-0 border-start border-success border-4">{{ session('success') }}</div>
@endif

@if($paiement->statut === 'en_attente')
    {{-- Pendant la vérification, la page se met à jour seule : l'école voit l'activation sans recharger. --}}
    <div class="alert alert-info border-0 border-start border-info border-4 d-flex align-items-center gap-2">
        <span class="spinner-border spinner-border-sm flex-shrink-0" aria-hidden="true"></span>
        <div>Paiement reçu, vérification du dépôt en cours. Votre abonnement s'active automatiquement dès la confirmation ;
            vous serez prévenu par notification et par e-mail, avec votre reçu. Cette page se met à jour toute seule.</div>
    </div>
    @push('scripts')
        <script>
            setInterval(function () { if (document.visibilityState === 'visible') window.location.reload(); }, 30000);
        </script>
    @endpush
@endif

<div class="card theme-card shadow-sm">
    <div class="card-header theme-header d-flex align-items-center justify-content-between">
        <h5 class="fw-bold mb-0">Suivi du paiement</h5>
        <div class="d-flex align-items-center gap-2">
            @if($paiement->statut === 'paye')
                <a href="{{ route('abonnements.paiements.recu', $paiement) }}" target="_blank" rel="noopener" class="btn btn-sm btn-light"><i class="bi bi-receipt me-1"></i>Voir le reçu</a>
                <a href="{{ route('abonnements.paiements.recu', [$paiement, 'telecharger' => 1]) }}" class="btn btn-sm btn-light"><i class="bi bi-download me-1"></i>Télécharger</a>
            @endif
            <span class="badge bg-{{ $paiement->statut === 'paye' ? 'success' : 'warning' }}">{{ $paiement->statut === 'en_attente' ? 'Vérification en cours' : ucfirst(str_replace('_', ' ', $paiement->statut)) }}</span>
        </div>
    </div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-4">
                <div class="text-muted small fw-bold text-uppercase">Référence</div>
                <div class="fw-bold font-monospace">{{ $paiement->reference }}</div>
            </div>
            <div class="col-md-4">
                <div class="text-muted small fw-bold text-uppercase">Formule</div>
                <div class="fw-bold">{{ $paiement->libelle_formule }}</div>
            </div>
            <div class="col-md-4">
                <div class="text-muted small fw-bold text-uppercase">Montant</div>
                <div class="fw-bold">{{ number_format($paiement->montant, 0, ',', ' ') }} {{ $paiement->devise }}</div>
            </div>
            <div class="col-md-4">
                <div class="text-muted small fw-bold text-uppercase">Canal</div>
                <div class="fw-bold">{{ \App\Services\Abonnements\AbonnementPaymentService::PROVIDERS[$paiement->fournisseur] ?? $paiement->fournisseur }}</div>
            </div>
            <div class="col-md-4">
                <div class="text-muted small fw-bold text-uppercase">Référence transfert</div>
                <div class="fw-bold">{{ $paiement->transaction_ref ?: 'Non renseignée' }}</div>
            </div>
            <div class="col-md-4">
                <div class="text-muted small fw-bold text-uppercase">Validation</div>
                <div class="fw-bold">{{ $paiement->reviewed_at ? $paiement->reviewed_at->format('d/m/Y H:i') : 'Vérification en cours' }}</div>
            </div>
        </div>

        @if($paiement->owner_note)
            <div class="alert alert-light border mt-4 mb-0">{{ $paiement->owner_note }}</div>
        @endif

        @if($paiement->review_note)
            <div class="alert alert-info border-0 border-start border-info border-4 mt-4 mb-0">{{ $paiement->review_note }}</div>
        @endif

        @if($paiement->preuve_url)
            <a href="{{ asset(ltrim($paiement->preuve_url, '/')) }}" target="_blank" class="btn theme-action-btn mt-4">
                <i class="bi bi-image me-1"></i>Voir la preuve
            </a>
        @endif
    </div>
</div>
@endsection
