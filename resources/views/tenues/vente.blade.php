@extends('layouts.app')

@section('title', 'Tenue scolaire — vente')

@section('content')
@php $f = fn ($m) => \App\Support\Devise::format((float) $m, session('idEcole') ?: auth()->user()->idEcole); @endphp
@include('tenues._entete', ['actif' => 'ventes'])

<a href="{{ route('tenues.ventes', ['id_annee' => $vente->id_annee]) }}" class="small"><i class="bi bi-arrow-left"></i> Toutes les ventes</a>

<div class="row g-4 mt-1">
    <div class="col-12 col-lg-7">
        <div class="card theme-card shadow-sm mb-4">
            <div class="card-header theme-header d-flex justify-content-between align-items-center">
                <h6 class="mb-0 fw-bold">{{ $vente->nom_eleve }} {{ $vente->prenom_eleve }} — {{ $vente->nom_classe }}</h6>
                @if($vente->statut === 'annulee')<span class="badge bg-secondary">Annulée</span>@elseif($reste > 0)<span class="badge bg-warning text-dark">Reste à payer</span>@else<span class="badge bg-success">Soldée</span>@endif
            </div>
            <div class="card-body">
                <div class="small text-muted mb-2">Vente du {{ \Illuminate\Support\Carbon::parse($vente->date_vente)->format('d/m/Y') }}{{ $vente->annee ? ' · '.$vente->annee : '' }}{{ $vente->matricule ? ' · '.$vente->matricule : '' }}</div>
                @if($vente->motif_annulation)<div class="alert alert-secondary py-2 small">Annulée : {{ $vente->motif_annulation }}</div>@endif
                <table class="table table-sm">
                    <thead><tr><th>Article</th><th class="text-end">Qté</th><th class="text-end">Prix</th><th class="text-end">Montant</th></tr></thead>
                    <tbody>
                    @foreach($lignes as $l)
                        <tr><td>{{ $l->libelle }}</td><td class="text-end">{{ $l->quantite }}</td><td class="text-end">{{ $f($l->prix_unitaire) }}</td><td class="text-end">{{ $f($l->montant) }}</td></tr>
                    @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="fw-bold"><td colspan="3">Total</td><td class="text-end">{{ $f($vente->montant_total) }}</td></tr>
                        <tr><td colspan="3">Payé</td><td class="text-end text-success">{{ $f($paye) }}</td></tr>
                        <tr class="fw-bold"><td colspan="3">Reste à payer</td><td class="text-end text-danger">{{ $f($reste) }}</td></tr>
                    </tfoot>
                </table>
                @if($peutAnnuler && $vente->statut === 'active' && $paye <= 0)
                <form method="POST" action="{{ route('tenues.vente.annuler', $vente->id) }}" class="d-flex gap-2" data-confirm="Annuler cette vente ?" data-confirm-text="Les articles reviendront en stock." data-confirm-danger="1">
                    @csrf
                    <input type="text" name="motif" class="form-control form-control-sm" required maxlength="255" placeholder="Motif de l'annulation">
                    <button class="btn btn-sm btn-outline-danger text-nowrap"><i class="bi bi-x-circle"></i> Annuler la vente</button>
                </form>
                @endif
            </div>
        </div>
    </div>

    <div class="col-12 col-lg-5">
        @if($peutVendre && $vente->statut === 'active' && $reste > 0)
        <div class="card theme-card shadow-sm mb-4">
            <div class="card-header theme-header"><h6 class="mb-0 fw-bold"><i class="bi bi-cash-coin me-1"></i>Nouveau paiement</h6></div>
            <div class="card-body">
                <form method="POST" action="{{ route('tenues.payer', $vente->id) }}" class="d-flex gap-2">
                    @csrf
                    <input type="number" name="montant" class="form-control" required min="1" max="{{ $reste }}" step="1" value="{{ (float) $reste }}">
                    <button class="btn btn-success text-nowrap" data-confirm="Enregistrer ce paiement ?"><i class="bi bi-check2"></i> Encaisser</button>
                </form>
            </div>
        </div>
        @endif

        <div class="card theme-card shadow-sm">
            <div class="card-header theme-header"><h6 class="mb-0 fw-bold"><i class="bi bi-clock-history me-1"></i>Paiements</h6></div>
            <div class="card-body">
                @forelse($paiements as $p)
                    <div class="border rounded p-2 mb-2 {{ $p->statut === 'annule' ? 'bg-light text-muted' : '' }}">
                        <div class="d-flex justify-content-between">
                            <strong>{{ $f($p->montant) }}</strong>
                            <span class="small">{{ \App\Http\Controllers\TenueScolaireController::numeroRecu($p) }}</span>
                        </div>
                        <div class="small">{{ \Illuminate\Support\Carbon::parse($p->date_paiement)->format('d/m/Y') }} · {{ $p->par }}</div>
                        @if($p->statut === 'annule')
                            <div class="small text-danger">Annulé : {{ $p->motif_annulation }}</div>
                        @else
                            <div class="d-flex flex-wrap gap-2 mt-1">
                                <a href="{{ route('tenues.recu', $p->id) }}" target="_blank" class="btn btn-sm btn-outline-secondary"><i class="bi bi-printer"></i> Reçu</a>
                                @if($peutAnnuler)
                                <form method="POST" action="{{ route('tenues.paiement.annuler', $p->id) }}" class="d-flex gap-1" data-confirm="Annuler ce paiement ?" data-confirm-danger="1">
                                    @csrf
                                    <input type="text" name="motif" class="form-control form-control-sm" required maxlength="255" placeholder="Motif">
                                    <button class="btn btn-sm btn-outline-danger text-nowrap">Annuler</button>
                                </form>
                                @endif
                            </div>
                        @endif
                    </div>
                @empty
                    <p class="text-muted mb-0">Aucun paiement.</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
