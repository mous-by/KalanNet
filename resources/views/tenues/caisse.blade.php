@extends('layouts.app')

@section('title', 'Tenue scolaire — caisse')

@section('content')
@php
    $f = fn ($m) => \App\Support\Devise::format((float) $m, session('idEcole') ?: auth()->user()->idEcole);
    $etats = ['en_attente' => ['En attente', 'bg-warning text-dark'], 'confirme' => ['Reçu par la grande caisse', 'bg-success'], 'refuse' => ['Refusé', 'bg-danger'], 'annule' => ['Annulé', 'bg-secondary']];
@endphp
@include('tenues._entete', ['actif' => 'caisse'])

@if(!$caisse)
    <div class="card theme-card shadow-sm">
        <div class="card-header theme-header"><h6 class="mb-0 fw-bold"><i class="bi bi-safe me-1"></i>Caisse Tenue</h6></div>
        <div class="card-body">
            <p>L'argent des tenues est reçu dans une caisse à part, puis versé dans la grande caisse de l'établissement.</p>
            @if($peutCaisse)
            <form method="POST" action="{{ route('tenues.caisse.store') }}" class="d-flex flex-wrap gap-2">
                @csrf
                <input type="text" name="libelle" class="form-control w-auto" required maxlength="120" value="Caisse Tenue scolaire">
                <button class="btn btn-primary"><i class="bi bi-plus-circle me-1"></i>Créer la caisse Tenue</button>
            </form>
            @else
                <p class="text-muted mb-0">La caisse Tenue n'est pas encore créée.</p>
            @endif
        </div>
    </div>
@else
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-lg-3"><div class="card shadow-sm"><div class="card-body py-2"><div class="small text-muted">{{ $caisse->libelle }} — solde</div><div class="fs-4 fw-bold">{{ $f($soldes['solde']) }}</div></div></div></div>
    <div class="col-sm-6 col-lg-3"><div class="card shadow-sm"><div class="card-body py-2"><div class="small text-muted">Reçu des élèves</div><div class="fs-5 fw-bold text-success">{{ $f($soldes['recu']) }}</div></div></div></div>
    <div class="col-sm-6 col-lg-3"><div class="card shadow-sm"><div class="card-body py-2"><div class="small text-muted">Versements en attente</div><div class="fs-5 fw-bold text-warning">{{ $f($soldes['en_attente']) }}</div></div></div></div>
    <div class="col-sm-6 col-lg-3"><div class="card shadow-sm"><div class="card-body py-2"><div class="small text-muted">Versé à la grande caisse</div><div class="fs-5 fw-bold">{{ $f($soldes['verse']) }}</div></div></div></div>
</div>

<div class="row g-4">
    <div class="col-12 col-lg-7">
        <div class="card theme-card shadow-sm mb-4">
            <div class="card-header theme-header"><h6 class="mb-0 fw-bold"><i class="bi bi-arrow-right-circle me-1"></i>Versements vers la grande caisse</h6></div>
            <div class="card-body">
                @if($peutCaisse)
                <form method="POST" action="{{ route('tenues.verser') }}" class="row g-2 align-items-end mb-3">
                    @csrf
                    <div class="col-sm-4"><label class="form-label small">Montant</label>
                        <input type="number" name="montant" class="form-control" required min="1" max="{{ max(0, $soldes['solde']) }}" step="1" value="{{ max(0, (float) $soldes['solde']) }}"></div>
                    <div class="col-sm-5"><label class="form-label small">Motif <span class="text-muted">(facultatif)</span></label>
                        <input type="text" name="motif" class="form-control" maxlength="255" placeholder="Recettes de la semaine…"></div>
                    <div class="col-sm-3"><button class="btn btn-primary w-100" @disabled($soldes['solde'] <= 0)
                        data-confirm="Verser ce montant dans la grande caisse ?" data-confirm-text="Il y entrera quand la grande caisse aura confirmé l'avoir reçu.">Verser</button></div>
                </form>
                @endif
                <div class="small text-muted mb-2">Un versement entre dans la grande caisse seulement quand celle-ci confirme l'avoir reçu. Refusé ou annulé, le montant reste dans la caisse Tenue.</div>
                @if($versements->isEmpty())
                    <p class="text-muted mb-0">Aucun versement.</p>
                @else
                <div class="table-responsive">
                    <table class="table table-sm align-middle">
                        <thead><tr><th>Date</th><th class="text-end">Montant</th><th>Par</th><th>État</th><th></th></tr></thead>
                        <tbody>
                        @foreach($versements as $v)
                            <tr>
                                <td class="small">{{ \Illuminate\Support\Carbon::parse($v->created_at)->format('d/m/Y H:i') }}</td>
                                <td class="text-end fw-semibold">{{ $f($v->montant) }}</td>
                                <td class="small">{{ $v->auteur }}@if($v->motif)<div class="text-muted">{{ $v->motif }}</div>@endif</td>
                                <td>
                                    <span class="badge {{ $etats[$v->statut][1] ?? 'bg-light' }}">{{ $etats[$v->statut][0] ?? $v->statut }}</span>
                                    @if($v->traitant && $v->statut !== 'en_attente')<div class="small text-muted">{{ $v->traitant }}, {{ \Illuminate\Support\Carbon::parse($v->traite_le)->format('d/m/Y') }}</div>@endif
                                    @if($v->motif_refus)<div class="small text-muted">{{ $v->motif_refus }}</div>@endif
                                </td>
                                <td class="text-end">
                                    @if($v->peut_confirmer)
                                        <form method="POST" action="{{ route('tenues.versement.traiter', $v->id) }}" class="d-inline" data-confirm="Confirmer avoir reçu {{ $f($v->montant) }} ?" data-confirm-text="Le montant entrera dans la grande caisse.">
                                            @csrf <input type="hidden" name="action" value="confirmer">
                                            <button class="btn btn-sm btn-success">Confirmer la réception</button>
                                        </form>
                                        <form method="POST" action="{{ route('tenues.versement.traiter', $v->id) }}" class="d-inline-flex gap-1 mt-1" data-confirm="Refuser ce versement ?" data-confirm-danger="1">
                                            @csrf <input type="hidden" name="action" value="refuser">
                                            <input type="text" name="motif" class="form-control form-control-sm" maxlength="255" placeholder="Motif">
                                            <button class="btn btn-sm btn-outline-danger">Refuser</button>
                                        </form>
                                    @elseif($v->peut_annuler)
                                        <form method="POST" action="{{ route('tenues.versement.traiter', $v->id) }}" data-confirm="Annuler ce versement ?">
                                            @csrf <input type="hidden" name="action" value="annuler">
                                            <button class="btn btn-sm btn-outline-secondary">Annuler</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                @endif
            </div>
        </div>
    </div>
    <div class="col-12 col-lg-5">
        <div class="card theme-card shadow-sm">
            <div class="card-header theme-header"><h6 class="mb-0 fw-bold"><i class="bi bi-cash-stack me-1"></i>Derniers paiements reçus</h6></div>
            <div class="card-body">
                @if($recettes->isEmpty())
                    <p class="text-muted mb-0">Aucun paiement.</p>
                @else
                <table class="table table-sm">
                    <tbody>
                    @foreach($recettes as $r)
                        <tr class="{{ $r->statut === 'annule' ? 'text-muted text-decoration-line-through' : '' }}">
                            <td class="small">{{ \Illuminate\Support\Carbon::parse($r->date_paiement)->format('d/m/Y') }}</td>
                            <td><a href="{{ route('tenues.vente', $r->id_vente) }}">{{ $r->nom_eleve }} {{ $r->prenom_eleve }}</a></td>
                            <td class="text-end">{{ $f($r->montant) }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                @endif
            </div>
        </div>
    </div>
</div>
@endif
@endsection
