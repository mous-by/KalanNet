@extends('layouts.app')

@section('content')
@php
    $statusClass = fn ($status) => $status === 'paye' ? 'success' : ($status === 'echec' ? 'danger' : ($status === 'annule' ? 'secondary' : 'warning'));
@endphp

<div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
    <div class="breadcrumb-title pe-3">Abonnements</div>
    <div class="ps-3">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 p-0">
                <li class="breadcrumb-item"><a href="{{ route('dashboard') }}"><i class="bi bi-house-door"></i></a></li>
                <li class="breadcrumb-item active" aria-current="page">Mode manuel</li>
            </ol>
        </nav>
    </div>
</div>

@if(session('success'))
    <div class="alert alert-success border-0 border-start border-success border-4">{{ session('success') }}</div>
@endif
@if(session('error'))
    <div class="alert alert-danger border-0 border-start border-danger border-4">{{ session('error') }}</div>
@endif
@if($errors->any())
    <div class="alert alert-danger border-0 border-start border-danger border-4">{{ $errors->first() }}</div>
@endif

{{-- Comment payer, étape par étape (premier paiement : abonnement + adhésion ; ensuite : abonnement seul). --}}
@if($canSubmitManual)
    @include('abonnements._etapes-paiement')
@endif

<div class="row g-4">
    <div class="col-lg-4">
        <div class="card theme-card shadow-sm h-100">
            <div class="card-header theme-header">
                <h5 class="fw-bold mb-0"><i class="bi bi-shield-check me-2"></i>État de l'abonnement</h5>
            </div>
            <div class="card-body">
                @if($abonnement)
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <span class="text-muted fw-bold text-uppercase small">Statut</span>
                        <span class="badge bg-{{ $abonnement->statut === 'actif' ? 'success' : 'warning' }}">{{ ucfirst(str_replace('_', ' ', $abonnement->statut)) }}</span>
                    </div>
                    <div class="mb-3">
                        <div class="text-muted small fw-bold text-uppercase">Formule</div>
                        <div class="fs-5 fw-bold">{{ $abonnement->offre?->nom }}</div>
                    </div>
                    <div class="mb-3">
                        <div class="text-muted small fw-bold text-uppercase">Validité</div>
                        <div class="fw-bold">{{ $abonnement->fin_at ? $abonnement->fin_at->format('d/m/Y') : 'En attente de validation' }}</div>
                    </div>
                @else
                    <div class="text-muted">Aucun abonnement actif pour cette école.</div>
                @endif
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card theme-card shadow-sm">
            <div class="card-header theme-header">
                <h5 class="fw-bold mb-0"><i class="bi bi-receipt me-2"></i>Soumettre un paiement manuel</h5>
            </div>
            <div class="card-body">
                @if($canSubmitManual)
                <form method="POST" action="{{ route('abonnements.paiements.manual') }}" enctype="multipart/form-data" class="row g-3">
                    @csrf
                    @include('abonnements._adhesion', ['trancheSeuleProposee' => true])
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">Formule</label>
                        <select name="offre_id" class="form-select" required>
                            <option value="">Choisir</option>
                            @if($trancheAdhesion ?? null)
                                <option value="adhesion" @selected(old('offre_id') === 'adhesion') data-du="{{ (int) round($trancheAdhesion['montant']) }}" data-detail="tranche d’adhésion {{ $trancheAdhesion['numero'] }}/{{ $trancheAdhesion['sur'] }} : {{ number_format($trancheAdhesion['montant'], 0, ',', ' ') }}">
                                    Tranche d’adhésion seule ({{ $trancheAdhesion['numero'] }} sur {{ $trancheAdhesion['sur'] }}) - {{ number_format($trancheAdhesion['montant'], 0, ',', ' ') }} XOF
                                </option>
                            @endif
                            @foreach($offres as $offre)
                                <option value="{{ $offre->id }}" @selected(old('offre_id') == $offre->id) data-du="{{ (int) round($offre->montant_effectif ?? $offre->montant) }}" data-detail="{{ $offre->montant_du_detail ?? '' }}">
                                    {{ $offre->nom }} - {{ number_format($offre->montant_effectif ?? $offre->montant, 0, ',', ' ') }} {{ $offre->devise }} / {{ $offre->duree_jours }} jours @if(($fraisAdhesion ?? 0) > 0)(dont adhésion {{ number_format($fraisAdhesion, 0, ',', ' ') }})@endif
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">Canal de transfert</label>
                        <select name="mode_paiement" class="form-select" required>
                            @foreach($manualModes as $key => $label)
                                <option value="{{ $key }}" @selected(old('mode_paiement') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-bold">Référence transfert</label>
                        <input name="transaction_ref" class="form-control" value="{{ old('transaction_ref') }}" placeholder="Ex: OM-TRX-...">
                    </div>
                    <div class="col-md-6 js-receipt-wrapper">
                        <label class="form-label small fw-bold">Preuve photo</label>
                        <div class="input-group">
                            <input type="file" name="receipt" class="form-control js-receipt-input" accept="image/jpeg,image/png,image/webp" required>
                            <button type="button" class="btn btn-outline-secondary js-btn-camera" title="Prendre une photo"><i class="bi bi-camera"></i></button>
                        </div>
                        <div class="js-camera-container d-none mt-2 text-center rounded border p-2 bg-light">
                            <video class="js-camera-video w-100 rounded mb-2 bg-dark" autoplay playsinline style="max-height: 200px; object-fit: contain;"></video>
                            <div>
                                <button type="button" class="btn btn-primary btn-sm js-btn-capture"><i class="bi bi-camera-fill me-1"></i>Capturer</button>
                                <button type="button" class="btn btn-secondary btn-sm js-btn-close-camera"><i class="bi bi-x-circle me-1"></i>Annuler</button>
                            </div>
                        </div>
                        <div class="js-receipt-preview d-none mt-2 text-center position-relative d-inline-block">
                            <img src="" class="img-fluid rounded border js-preview-img" style="max-height: 150px;">
                            <button type="button" class="btn btn-danger btn-sm position-absolute top-0 end-0 m-1 js-btn-remove-receipt" title="Supprimer l'image"><i class="bi bi-trash"></i></button>
                        </div>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-bold">Note</label>
                        <textarea name="owner_note" rows="2" class="form-control" placeholder="Précision utile pour le superadmin">{{ old('owner_note') }}</textarea>
                    </div>
                    <div class="col-12">
                        <button class="btn theme-action-btn" type="submit">
                            <i class="bi bi-send-check me-1"></i>Envoyer la demande
                        </button>
                    </div>
                </form>
                @else
                    <div class="alert alert-warning mb-0">Sélectionnez une école avant de soumettre une demande d'abonnement.</div>
                @endif
            </div>
        </div>
    </div>
</div>

{{-- Mes reçus de paiement : un reçu A5 par paiement validé, à voir ou télécharger à tout moment. --}}
@if($recus->isNotEmpty())
@php $recuService = app(\App\Services\Abonnements\RecuAbonnement::class); @endphp
<div class="card theme-card shadow-sm mt-4" id="mes-recus">
    <div class="card-header theme-header d-flex align-items-center justify-content-between">
        <h5 class="fw-bold mb-0"><i class="bi bi-receipt-cutoff me-2"></i>Mes reçus de paiement</h5>
        <span class="badge bg-success">{{ $recus->count() }}</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Reçu n°</th>
                    <th>Payé le</th>
                    <th>Formule</th>
                    <th class="text-end">Montant</th>
                    <th>Période couverte</th>
                    <th class="text-end">Reçu</th>
                </tr>
            </thead>
            <tbody>
            @foreach($recus as $recu)
                <tr>
                    <td class="fw-bold font-monospace">{{ $recuService->numero($recu) }}</td>
                    <td>{{ $recu->paye_at?->format('d/m/Y') }}</td>
                    <td>{{ $recu->libelle_formule }}@if($recu->offre && (float) $recu->frais_adhesion > 0)<div class="small text-muted">avec frais d’adhésion @if($recu->adhesion_tranche)(tranche {{ str_replace('/', ' sur ', $recu->adhesion_tranche) }})@endif</div>@endif</td>
                    <td class="text-end fw-bold">{{ number_format($recu->montant, 0, ',', ' ') }} {{ $recu->devise === 'XOF' ? 'F CFA' : $recu->devise }}</td>
                    <td>
                        @if($recu->abonnement?->debut_at && $recu->abonnement?->fin_at)
                            du {{ $recu->abonnement->debut_at->format('d/m/Y') }} au <strong>{{ $recu->abonnement->fin_at->format('d/m/Y') }}</strong>
                        @elseif($recu->abonnement?->debut_at)
                            depuis le {{ $recu->abonnement->debut_at->format('d/m/Y') }}, sans date de fin
                        @else
                            —
                        @endif
                    </td>
                    <td class="text-end text-nowrap">
                        <a href="{{ route('abonnements.paiements.recu', $recu) }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-success"><i class="bi bi-eye me-1"></i>Voir</a>
                        <a href="{{ route('abonnements.paiements.recu', [$recu, 'telecharger' => 1]) }}" class="btn btn-sm btn-outline-secondary" title="Télécharger le PDF (A5)"><i class="bi bi-download"></i></a>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
@endif

<div class="card theme-card shadow-sm mt-4">
    <div class="card-header theme-header">
        <h5 class="fw-bold mb-0">Historique de mes demandes</h5>
    </div>
    <div class="table-responsive">
        <table class="table table-striped table-bordered align-middle mb-0">
            <thead>
                <tr>
                    <th>Référence</th>
                    <th>Formule</th>
                    <th>Canal</th>
                    <th class="text-end">Montant</th>
                    <th>Statut</th>
                    <th>Preuve</th>
                    <th>Date</th>
                </tr>
            </thead>
            <tbody>
            @forelse($paiements as $paiement)
                <tr>
                    <td><a href="{{ route('abonnements.paiements.show', $paiement->reference) }}" class="fw-bold">{{ $paiement->reference }}</a></td>
                    <td>{{ $paiement->libelle_formule }}</td>
                    <td>{{ $paiement->fournisseur }}</td>
                    <td class="text-end fw-bold">{{ number_format($paiement->montant, 0, ',', ' ') }} {{ $paiement->devise }}</td>
                    <td><span class="badge bg-{{ $statusClass($paiement->statut) }}">{{ \App\Services\Abonnements\AbonnementPaymentService::statusLabel($paiement->statut) }}</span>
                        @if($paiement->statut === 'paye')
                            <a href="{{ route('abonnements.paiements.recu', $paiement) }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-success ms-1 py-0" title="Reçu de paiement (PDF)"><i class="bi bi-receipt me-1"></i>Reçu</a>
                        @endif
                    </td>
                    <td>
                        @if($paiement->preuve_url)
                            <button type="button" class="btn btn-sm btn-outline-primary btn-view-proof" data-proof-url="{{ asset(ltrim($paiement->preuve_url, '/')) }}" data-proof-title="Preuve {{ $paiement->reference }}" data-bs-toggle="modal" data-bs-target="#proofPreviewModal">Voir</button>
                        @else
                            -
                        @endif
                    </td>
                    <td>{{ $paiement->created_at?->format('d/m/Y H:i') }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-center text-muted py-4">Aucune demande d'abonnement.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>

@if($canReview)
<div class="card theme-card shadow-sm mt-4">
    <div class="card-header theme-header d-flex align-items-center justify-content-between">
        <h5 class="fw-bold mb-0"><i class="bi bi-check2-square me-2"></i>Demandes à valider</h5>
        <form method="GET" action="{{ route('abonnements.index') }}" class="d-flex gap-2">
            <select name="status" class="form-select form-select-sm" onchange="this.form.submit()">
                <option value="">Tous</option>
                <option value="en_attente" @selected(request('status') === 'en_attente')>En attente</option>
                <option value="paye" @selected(request('status') === 'paye')>Payé</option>
                <option value="echec" @selected(request('status') === 'echec')>Échoué</option>
                <option value="annule" @selected(request('status') === 'annule')>Annulé</option>
            </select>
        </form>
    </div>
    <div class="table-responsive">
        <table class="table table-striped table-bordered align-middle mb-0">
            <thead>
                <tr>
                    <th>École</th>
                    <th>Référence</th>
                    <th>Formule</th>
                    <th>Montant</th>
                    <th>Statut</th>
                    <th>Preuve</th>
                    <th>Action</th>
                </tr>
            </thead>
            <tbody>
            @forelse($adminPaiements as $paiement)
                <tr>
                    <td>{{ $paiement->ecole?->nomEcole ?? '-' }}</td>
                    <td class="fw-bold">{{ $paiement->reference }}</td>
                    <td>{{ $paiement->libelle_formule }}</td>
                    <td>{{ number_format($paiement->montant, 0, ',', ' ') }} {{ $paiement->devise }}
                        @include('abonnements._controle-montant', ['paiement' => $paiement])
                    </td>
                    <td><span class="badge bg-{{ $statusClass($paiement->statut) }}">{{ \App\Services\Abonnements\AbonnementPaymentService::statusLabel($paiement->statut) }}</span>
                        @if($paiement->statut === 'paye')
                            <a href="{{ route('abonnements.paiements.recu', $paiement) }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-success ms-1 py-0" title="Reçu de paiement (PDF)"><i class="bi bi-receipt me-1"></i>Reçu</a>
                        @endif
                    </td>
                    <td>
                        @if($paiement->preuve_url)
                            <button type="button" class="btn btn-sm btn-outline-primary btn-view-proof" data-proof-url="{{ asset(ltrim($paiement->preuve_url, '/')) }}" data-proof-title="Preuve {{ $paiement->ecole?->nomEcole ?? '' }}" data-bs-toggle="modal" data-bs-target="#proofPreviewModal">Voir</button>
                        @else
                            -
                        @endif
                    </td>
                    <td style="min-width: 230px;">
                        @if($paiement->statut === 'en_attente')
                            <form method="POST" action="{{ route('abonnements.paiements.approve', $paiement) }}" class="mb-2">
                                @csrf
                                <input name="review_note" class="form-control form-control-sm mb-1" placeholder="Note optionnelle">
                                <button class="btn btn-sm btn-success w-100" type="submit">Valider</button>
                            </form>
                            <form method="POST" action="{{ route('abonnements.paiements.reject', $paiement) }}">
                                @csrf
                                <input name="review_note" class="form-control form-control-sm mb-1" placeholder="Motif optionnel">
                                <button class="btn btn-sm btn-danger w-100" type="submit">Rejeter</button>
                            </form>
                        @else
                            <span class="text-muted small">{{ $paiement->reviewed_at?->format('d/m/Y H:i') ?? 'Aucune action' }}</span>
                            @if($paiement->statut === 'paye')
                                <form method="POST" action="{{ route('abonnements.paiements.recu.renvoyer', $paiement) }}" class="mt-1">
                                    @csrf
                                    <button class="btn btn-sm btn-outline-primary w-100" type="submit" title="Renvoyer le reçu à l’Admin et au Gestionnaire de l’école (notification et e-mail)"><i class="bi bi-send me-1"></i>Renvoyer le reçu</button>
                                </form>
                            @endif
                            @include('abonnements._annulation', ['paiement' => $paiement])
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="text-center text-muted py-4">Aucune demande trouvée.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>
@endif

@if($canConfigure)
{{-- Frais d'adhésion : payés une fois par une nouvelle école, annoncés dans son message de bienvenue. --}}
@php $fmt = [\App\Support\TarifsBienvenue::class, 'montant']; @endphp
<div class="card theme-card shadow-sm mt-4">
    <div class="card-header theme-header d-flex align-items-center justify-content-between">
        <h5 class="fw-bold mb-0"><i class="bi bi-door-open me-2"></i>Frais d’adhésion des nouvelles écoles</h5>
        <span class="badge bg-primary">Superadmin</span>
    </div>
    <div class="card-body">
        <p class="text-muted small mb-3">Payés une seule fois, à l’inscription d’une école, en plus de l’abonnement annuel. Ces montants apparaissent dans le message de bienvenue de l’Admin d’une nouvelle école. L’abonnement annuel vient de la tarification ci-dessous (formule de 365 jours de chaque type d’école).</p>
        <form method="POST" action="{{ route('abonnements.frais_adhesion.update') }}" class="row g-3">
            @csrf
            @method('PUT')
            @foreach(['public' => ['Écoles publiques', 'bi-bank2'], 'prive' => ['Écoles privées', 'bi-building']] as $statut => [$libelle, $icone])
                @php $tarif = $tarifsAdhesion[$statut]; @endphp
                <div class="col-md-6">
                    <div class="border rounded-3 p-3 h-100">
                        <label class="form-label fw-bold" for="adhesion-{{ $statut }}"><i class="bi {{ $icone }} me-1"></i>{{ $libelle }} — frais d’adhésion</label>
                        <div class="input-group">
                            <input type="number" min="0" step="1" class="form-control text-end frais-adhesion" id="adhesion-{{ $statut }}" name="{{ $statut }}" value="{{ old($statut, $tarif['adhesion']) }}" data-annuel="{{ $tarif['annuel'] }}" data-total="#total-{{ $statut }}" required>
                            <span class="input-group-text">F CFA</span>
                        </div>
                        <div class="small mt-2 text-muted">
                            + abonnement annuel {{ $fmt($tarif['annuel']) }} =
                            <strong class="text-body">première année <span id="total-{{ $statut }}">{{ $fmt($tarif['premiere_annee']) }}</span></strong>,
                            puis {{ $fmt($tarif['annuel']) }} par an.
                        </div>
                    </div>
                </div>
            @endforeach
            <div class="col-12 text-end">
                <button class="btn theme-action-btn" type="submit"><i class="bi bi-check2 me-1"></i>Enregistrer les frais d’adhésion</button>
            </div>
        </form>
    </div>
</div>
{{-- Numéros de dépôt de la plateforme et codes QR facultatifs : affichés aux écoles sans revendeur (ou dont le revendeur n'a pas de numéros). --}}
@if($depotPlateforme)
@php
    $champsDepot = ['canaux', 'retirer_qr', 'retirer_qr.*'];
    foreach (array_keys(\App\Support\CanauxDepot::CANAUX) as $c) {
        array_push($champsDepot, "canaux.$c.type", "canaux.$c.valeur", "canaux.$c.actif", "qr.$c");
    }
@endphp
<div class="card theme-card shadow-sm mt-4">
    <div class="card-header theme-header d-flex align-items-center justify-content-between">
        <h5 class="fw-bold mb-0"><i class="bi bi-phone me-2"></i>Canaux de dépôt de la plateforme</h5>
        <span class="badge bg-primary">Superadmin</span>
    </div>
    <div class="card-body">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div class="d-flex flex-wrap gap-4">
                @foreach($depotPlateforme as $canal)
                    <div class="{{ $canal['actif'] ? '' : 'opacity-50' }}">
                        <div class="small text-muted">{{ $canal['libelle'] }} · {{ $canal['type'] === 'marchand' ? 'code marchand' : 'numéro' }}</div>
                        <div class="fw-bold fs-5">{{ $canal['valeur'] !== '' ? $canal['valeur'] : '—' }}@if($canal['qr']) <i class="bi bi-qr-code ms-1" title="Code QR"></i>@endif</div>
                        <span class="badge {{ $canal['actif'] ? 'bg-success' : 'bg-secondary' }}">{{ $canal['actif'] ? 'Actif' : 'Inactif' }}</span>
                    </div>
                @endforeach
            </div>
            <button type="button" class="btn theme-action-btn" data-bs-toggle="modal" data-bs-target="#numerosDepotModal"><i class="bi bi-pencil-square me-1"></i>Modifier les canaux</button>
        </div>
        <p class="small text-muted mt-3 mb-0">Les écoles ne voient que les canaux actifs. Celles d’un revendeur qui a renseigné ses numéros voient ceux du revendeur.</p>
    </div>
</div>
@endif
<script>
    document.querySelectorAll('.frais-adhesion').forEach(function (champ) {
        champ.addEventListener('input', function () {
            const total = (parseInt(champ.value, 10) || 0) + parseInt(champ.dataset.annuel, 10);
            document.querySelector(champ.dataset.total).textContent = total.toLocaleString('fr-FR').replace(/\u202f|\u00a0/g, ' ') + ' F CFA';
        });
    });
</script>

<div class="card theme-card shadow-sm mt-4">
    <div class="card-header theme-header d-flex align-items-center justify-content-between">
        <h5 class="fw-bold mb-0"><i class="bi bi-sliders me-2"></i>Tarification abonnement</h5>
        <span class="badge bg-primary">Superadmin</span>
    </div>
    <div class="card-body">
        <form method="POST" action="{{ route('abonnements.offres.store') }}" class="row g-3 align-items-end mb-4">
            @csrf
            <div class="col-md-2"><label class="form-label small fw-bold">Code</label><input name="code" class="form-control" placeholder="mensuel" required></div>
            <div class="col-md-3"><label class="form-label small fw-bold">Libellé</label><input name="nom" class="form-control" placeholder="Abonnement mensuel" required></div>
            <div class="col-md-2"><label class="form-label small fw-bold">Prix</label><input name="montant" type="number" min="1" step="1" class="form-control" required></div>
            <div class="col-md-1"><label class="form-label small fw-bold">Devise</label><input name="devise" class="form-control" value="XOF" required></div>
            <div class="col-md-2"><label class="form-label small fw-bold">Durée (jours)</label><input name="duree_jours" type="number" min="0" class="form-control" value="30" required></div>
            <div class="col-md-2">
                <label class="form-label small fw-bold">École cible</label>
                <select name="type_ecole_cible" class="form-select">
                    <option value="">Toutes</option>
                    <option value="public">Publique</option>
                    <option value="prive">Privée</option>
                </select>
            </div>
            <div class="col-md-1"><div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="actif" value="1" id="new-offre-active" checked><label class="form-check-label small fw-bold" for="new-offre-active">Actif</label></div></div>
            <div class="col-md-1"><button class="btn theme-action-btn w-100" type="submit"><i class="bi bi-plus-lg"></i></button></div>
            <div class="col-12"><label class="form-label small fw-bold">Description</label><input name="description" class="form-control" placeholder="Accès complet à KalanNet pendant la durée choisie."></div>
        </form>

        <div class="table-responsive">
            <table class="table table-striped table-bordered align-middle mb-0">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Libellé</th>
                        <th class="text-end">Prix</th>
                        <th>Devise</th>
                        <th>Durée</th>
                        <th>École cible</th>
                        <th>Actif</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                @foreach($allOffres as $offre)
                    <tr>
                        <td colspan="7">
                            <form method="POST" action="{{ route('abonnements.offres.update', $offre) }}" class="row g-2 align-items-center">
                                @csrf
                                @method('PUT')
                                <div class="col-md-1"><input name="code" class="form-control form-control-sm" value="{{ $offre->code }}" required></div>
                                <div class="col-md-3">
                                    <input name="nom" class="form-control form-control-sm mb-1" value="{{ $offre->nom }}" required>
                                    <input name="description" class="form-control form-control-sm" value="{{ $offre->description }}" placeholder="Description">
                                </div>
                                <div class="col-md-2"><input name="montant" type="number" min="1" step="1" class="form-control form-control-sm text-end" value="{{ (int) $offre->montant }}" required></div>
                                <div class="col-md-1"><input name="devise" class="form-control form-control-sm" value="{{ $offre->devise }}" required></div>
                                <div class="col-md-2"><input name="duree_jours" type="number" min="0" class="form-control form-control-sm" value="{{ $offre->duree_jours }}" required></div>
                                <div class="col-md-2">
                                    <select name="type_ecole_cible" class="form-select form-select-sm">
                                        <option value="" @selected(!$offre->type_ecole_cible)>Toutes</option>
                                        <option value="public" @selected($offre->type_ecole_cible === 'public')>Publique</option>
                                        <option value="prive" @selected($offre->type_ecole_cible === 'prive')>Privée</option>
                                    </select>
                                </div>
                                <div class="col-md-1">
                                    <select name="actif" class="form-select form-select-sm">
                                        <option value="1" @selected($offre->actif)>Oui</option>
                                        <option value="0" @selected(!$offre->actif)>Non</option>
                                    </select>
                                </div>
                                <div class="col-md-2 text-end">
                                    <button class="btn btn-sm btn-primary" type="submit">Mettre à jour</button>
                                </div>
                            </form>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endif

@if(session('open_subscription_renewal_modal') && $canSubmitManual)
<div class="modal fade" id="renewalModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title fw-bold">Renouvellement abonnement</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fermer"></button>
            </div>
            <form method="POST" action="{{ route('abonnements.paiements.manual') }}" enctype="multipart/form-data">
                @csrf
                <div class="modal-body">
                    <div class="alert alert-warning border-0 border-start border-warning border-4">
                        Votre abonnement est expiré. Envoyez une demande de renouvellement pour restaurer l’accès complet.
                    </div>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Formule</label>
                            <select name="offre_id" class="form-select" required>
                                <option value="">Choisir</option>
                                @foreach($offres as $offre)
                                    <option value="{{ $offre->id }}" data-du="{{ (int) round($offre->montant_effectif ?? $offre->montant) }}" data-detail="{{ $offre->montant_du_detail ?? '' }}">
                                        {{ $offre->nom }} - {{ number_format($offre->montant_effectif ?? $offre->montant, 0, ',', ' ') }} {{ $offre->devise }} / {{ $offre->duree_jours }} jours
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Canal de transfert</label>
                            <select name="mode_paiement" class="form-select" required>
                                @foreach($manualModes as $key => $label)
                                    <option value="{{ $key }}">{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label small fw-bold">Référence transfert</label>
                            <input name="transaction_ref" class="form-control" placeholder="Ex: OM-TRX-...">
                        </div>
                        <div class="col-md-6 js-receipt-wrapper">
                            <label class="form-label small fw-bold">Preuve photo</label>
                            <div class="input-group">
                                <input type="file" name="receipt" class="form-control js-receipt-input" accept="image/jpeg,image/png,image/webp" required>
                                <button type="button" class="btn btn-outline-secondary js-btn-camera" title="Prendre une photo"><i class="bi bi-camera"></i></button>
                            </div>
                            <div class="js-camera-container d-none mt-2 text-center rounded border p-2 bg-light">
                                <video class="js-camera-video w-100 rounded mb-2 bg-dark" autoplay playsinline style="max-height: 200px; object-fit: contain;"></video>
                                <div>
                                    <button type="button" class="btn btn-primary btn-sm js-btn-capture"><i class="bi bi-camera-fill me-1"></i>Capturer</button>
                                    <button type="button" class="btn btn-secondary btn-sm js-btn-close-camera"><i class="bi bi-x-circle me-1"></i>Annuler</button>
                                </div>
                            </div>
                            <div class="js-receipt-preview d-none mt-2 text-center position-relative d-inline-block">
                                <img src="" class="img-fluid rounded border js-preview-img" style="max-height: 150px;">
                                <button type="button" class="btn btn-danger btn-sm position-absolute top-0 end-0 m-1 js-btn-remove-receipt" title="Supprimer l'image"><i class="bi bi-trash"></i></button>
                            </div>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-bold">Note</label>
                            <textarea name="owner_note" rows="2" class="form-control" placeholder="Précision utile pour le superadmin"></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Plus tard</button>
                    <button class="btn theme-action-btn" type="submit">
                        <i class="bi bi-send-check me-1"></i>Envoyer la demande
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endif

@if($depotPlateforme)
{{-- Fenêtre de modification des numéros de dépôt et des codes QR (rouverte d'elle-même si la saisie est refusée). --}}
<div class="modal fade" id="numerosDepotModal" tabindex="-1" aria-labelledby="numerosDepotModalTitre" aria-hidden="true" data-ouvrir="{{ $errors->hasAny($champsDepot) ? '1' : '0' }}">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="numerosDepotModalTitre"><i class="bi bi-phone me-2"></i>Canaux de dépôt de la plateforme</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
            </div>
            <form method="POST" action="{{ route('abonnements.numeros_depot.update') }}" enctype="multipart/form-data">
                @csrf
                <div class="modal-body">
                    <p class="text-muted small mb-3">Pour chaque canal : un numéro de téléphone ou un code marchand, un code QR facultatif, et actif ou non. Les écoles ne voient que les canaux actifs (formulaire de paiement et étape 3 de « Comment payer votre abonnement »). Un numéro vide reprend le numéro par défaut ; un code marchand est obligatoire. Les écoles d’un revendeur qui a renseigné ses numéros voient ceux du revendeur.</p>
                    @if($errors->hasAny($champsDepot))
                        <div class="alert alert-danger small py-2">
                            @foreach($champsDepot as $champ)
                                @foreach($errors->get($champ) as $message)<div>{{ is_array($message) ? implode(' ', $message) : $message }}</div>@endforeach
                            @endforeach
                        </div>
                    @endif
                    <div class="row g-3">
                        @foreach($depotPlateforme as $code => $canal)
                            @php
                                $typeChoisi = old("canaux.$code.type", $canal['type']);
                                $actifChoisi = old('_token') ? (bool) old("canaux.$code.actif") : $canal['actif'];
                                $valeurSaisie = old("canaux.$code.valeur", $canal['valeur']);
                            @endphp
                            <div class="col-md-4">
                                <div class="border rounded-3 p-3 h-100 canal-depot">
                                    <div class="d-flex align-items-center justify-content-between mb-2">
                                        <span class="fw-bold">{{ $canal['libelle'] }}</span>
                                        <div class="form-check form-switch mb-0">
                                            <input type="hidden" name="canaux[{{ $code }}][actif]" value="0">
                                            <input class="form-check-input" type="checkbox" role="switch" name="canaux[{{ $code }}][actif]" value="1" id="actif_{{ $code }}" @checked($actifChoisi)>
                                            <label class="form-check-label small" for="actif_{{ $code }}">Actif</label>
                                        </div>
                                    </div>
                                    <label class="form-label small fw-semibold" for="type_{{ $code }}">Type</label>
                                    <select class="form-select form-select-sm mb-2 canal-depot-type" id="type_{{ $code }}" name="canaux[{{ $code }}][type]" data-sans-recherche>
                                        @foreach(\App\Support\CanauxDepot::TYPES as $type => $libelleType)
                                            <option value="{{ $type }}" @selected($typeChoisi === $type)>{{ $libelleType }}</option>
                                        @endforeach
                                    </select>
                                    <label class="form-label small fw-semibold canal-depot-libelle" for="valeur_{{ $code }}">{{ $typeChoisi === 'marchand' ? 'Code marchand' : 'Numéro' }}</label>
                                    <input type="text" class="form-control form-control-sm mb-2" id="valeur_{{ $code }}" name="canaux[{{ $code }}][valeur]" maxlength="40" value="{{ $valeurSaisie }}" placeholder="{{ $typeChoisi === 'marchand' ? 'Ex : 123456' : \App\Support\CanauxDepot::CANAUX[$code]['defaut'] }}" data-defaut="{{ \App\Support\CanauxDepot::CANAUX[$code]['defaut'] }}">
                                    <label class="form-label small fw-semibold" for="qr_{{ $code }}"><i class="bi bi-qr-code me-1"></i>Code QR <span class="fw-normal text-muted">(facultatif)</span></label>
                                    @if($canal['qr'])
                                        <div class="text-center mb-2"><img src="{{ asset($canal['qr']) }}" alt="Code QR {{ $canal['libelle'] }} actuel" class="img-thumbnail" style="max-height: 120px;"></div>
                                        <div class="form-check mb-2">
                                            <input class="form-check-input" type="checkbox" name="retirer_qr[]" value="{{ $code }}" id="retirer_qr_{{ $code }}">
                                            <label class="form-check-label small" for="retirer_qr_{{ $code }}">Retirer ce code QR</label>
                                        </div>
                                    @endif
                                    <input type="file" class="form-control form-control-sm" id="qr_{{ $code }}" name="qr[{{ $code }}]" accept="image/png,image/jpeg,image/webp">
                                    <div class="small text-muted mt-1">{{ $canal['qr'] ? 'Choisir une image pour le remplacer.' : 'PNG, JPG ou WebP, 2 Mo au plus.' }}
                                        Recadrez l'image sur le code QR seul (pas l'affiche entière ni une photo floue) : il sera affiché en grand et se scannera mieux.</div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Annuler</button>
                    <button class="btn theme-action-btn" type="submit"><i class="bi bi-check2 me-1"></i>Enregistrer</button>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        var fenetre = document.getElementById('numerosDepotModal');
        if (fenetre && fenetre.dataset.ouvrir === '1' && window.bootstrap) {
            bootstrap.Modal.getOrCreateInstance(fenetre).show();
        }
        // Le libellé et l'exemple du champ suivent le type choisi (numéro ou code marchand).
        document.querySelectorAll('.canal-depot-type').forEach(function (choix) {
            choix.addEventListener('change', function () {
                var bloc = choix.closest('.canal-depot');
                var champ = bloc.querySelector('input[type=text]');
                var marchand = choix.value === 'marchand';
                bloc.querySelector('.canal-depot-libelle').textContent = marchand ? 'Code marchand' : 'Numéro';
                champ.placeholder = marchand ? 'Ex : 123456' : champ.dataset.defaut;
            });
        });
    });
</script>
@endif

<div class="modal fade" id="proofPreviewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="proofPreviewTitle">Preuve d'abonnement</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body text-center">
                <img id="proofPreviewImg" src="" alt="Preuve abonnement" class="img-fluid rounded border" style="max-height:70vh;">
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const renewalModal = document.getElementById('renewalModal');
    if (renewalModal && window.bootstrap) {
        new bootstrap.Modal(renewalModal).show();
    }

    document.querySelectorAll('.btn-view-proof').forEach(function (button) {
        button.addEventListener('click', function () {
            document.getElementById('proofPreviewImg').src = this.dataset.proofUrl || '';
            document.getElementById('proofPreviewTitle').textContent = this.dataset.proofTitle || 'Preuve d\'abonnement';
        });
    });
});
</script>
@include('abonnements._receipt-capture-script')
@endpush
@endsection
