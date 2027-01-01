@extends('layouts.app')

@section('title', 'Tenue scolaire — ventes')

@section('content')
@php $f = fn ($m) => \App\Support\Devise::format((float) $m, session('idEcole') ?: auth()->user()->idEcole); @endphp
@include('tenues._entete', ['actif' => 'ventes'])

<form method="GET" class="row g-2 align-items-end mb-3">
    <div class="col-sm-3"><label class="form-label small">Année</label>
        <select name="id_annee" class="form-select form-select-sm" onchange="this.form.submit()">
            @foreach($annees as $a)<option value="{{ $a->id_anneeScolaire }}" @selected($a->id_anneeScolaire == $idAnnee)>{{ $a->annee }}</option>@endforeach
        </select></div>
    <div class="col-sm-3"><label class="form-label small">Classe</label>
        <select name="id_classe" class="form-select form-select-sm" onchange="this.form.submit()">
            <option value="">Toutes les classes</option>
            @foreach($classes as $c)<option value="{{ $c->id_classe }}" @selected($c->id_classe == $idClasse)>{{ $c->nom_classe }}</option>@endforeach
        </select></div>
    <div class="col-sm-3"><label class="form-label small">État</label>
        <select name="etat" class="form-select form-select-sm" onchange="this.form.submit()">
            <option value="">Toutes les ventes</option>
            <option value="reste" @selected($filtre === 'reste')>Reste à payer</option>
            <option value="solde" @selected($filtre === 'solde')>Soldées</option>
            <option value="annulee" @selected($filtre === 'annulee')>Annulées</option>
        </select></div>
</form>

<div class="row g-3 mb-3">
    <div class="col-sm-4"><div class="card shadow-sm"><div class="card-body py-2"><div class="small text-muted">Vendu</div><div class="fs-5 fw-bold">{{ $f($totaux['vendu']) }}</div></div></div></div>
    <div class="col-sm-4"><div class="card shadow-sm"><div class="card-body py-2"><div class="small text-muted">Payé</div><div class="fs-5 fw-bold text-success">{{ $f($totaux['paye']) }}</div></div></div></div>
    <div class="col-sm-4"><div class="card shadow-sm"><div class="card-body py-2"><div class="small text-muted">Reste à payer</div><div class="fs-5 fw-bold text-danger">{{ $f($totaux['reste']) }}</div></div></div></div>
</div>

@if($peutVendre)
<div class="card theme-card shadow-sm mb-4">
    <div class="card-header theme-header"><h6 class="mb-0 fw-bold"><i class="bi bi-cart-plus me-1"></i>Nouvelle vente</h6></div>
    <div class="card-body">
        @if(!$caisse)
            <div class="alert alert-warning mb-0">Créez d'abord la caisse Tenue (onglet <a href="{{ route('tenues.caisse') }}">Caisse Tenue</a>).</div>
        @elseif($articles->isEmpty())
            <div class="alert alert-warning mb-0">Ajoutez d'abord les articles et leur stock (onglet <a href="{{ route('tenues.articles') }}">Articles et stock</a>).</div>
        @elseif(!$idClasse)
            <p class="text-muted mb-0">Choisissez la classe de l'élève ci-dessus.</p>
        @elseif($eleves->isEmpty())
            <p class="text-muted mb-0">Aucun élève dans cette classe pour cette année.</p>
        @else
        <form method="POST" action="{{ route('tenues.vendre') }}" id="form-vente">
            @csrf
            <div class="mb-3 col-md-6"><label class="form-label small">Élève</label>
                <select name="id_eleve" class="form-select" required>
                    <option value="">— choisir —</option>
                    @foreach($eleves as $e)<option value="{{ $e->id_eleve }}" @selected(old('id_eleve') == $e->id_eleve)>{{ $e->nom_eleve }} {{ $e->prenom_eleve }}{{ $e->matricule ? ' — '.$e->matricule : '' }}</option>@endforeach
                </select></div>
            <div class="table-responsive">
                <table class="table table-sm align-middle">
                    <thead><tr><th>Article</th><th class="text-end">Prix</th><th class="text-end">En stock</th><th style="width:120px">Quantité</th></tr></thead>
                    <tbody>
                    @foreach($articles as $a)
                        <tr class="{{ $a->stock > 0 ? '' : 'text-muted' }}">
                            <td>{{ $a->libelle }}{{ $a->taille ? ' ('.$a->taille.')' : '' }}</td>
                            <td class="text-end">{{ $f($a->prix) }}</td>
                            <td class="text-end">{{ $a->stock }}</td>
                            <td><input type="number" name="quantites[{{ $a->id }}]" value="{{ old('quantites.'.$a->id, 0) }}" min="0" max="{{ max(0, $a->stock) }}" step="1"
                                       class="form-control form-control-sm qte" data-prix="{{ (float) $a->prix }}" @disabled($a->stock <= 0)></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="row g-2 align-items-end">
                <div class="col-sm-4"><div class="small text-muted">Total</div><div class="fs-5 fw-bold" id="total-vente">0</div></div>
                <div class="col-sm-4"><label class="form-label small">Payé maintenant</label>
                    <input type="number" name="montant" id="montant-vente" class="form-control" min="0" step="1" value="{{ old('montant', 0) }}">
                    <div class="form-text">0 si le parent paiera plus tard ; le reste pourra être payé en une ou plusieurs fois.</div></div>
                <div class="col-sm-4"><button class="btn btn-success w-100" data-confirm="Enregistrer la vente ?"><i class="bi bi-check2 me-1"></i>Enregistrer la vente</button></div>
            </div>
        </form>
        @endif
    </div>
</div>
@endif

<div class="card theme-card shadow-sm">
    <div class="card-header theme-header"><h6 class="mb-0 fw-bold"><i class="bi bi-receipt me-1"></i>Ventes</h6></div>
    <div class="card-body">
        @if($ventes->isEmpty())
            <p class="text-muted mb-0">Aucune vente.</p>
        @else
        <div class="table-responsive">
            <table class="table table-sm align-middle">
                <thead><tr><th>Date</th><th>Élève</th><th>Classe</th><th class="text-end">Total</th><th class="text-end">Payé</th><th class="text-end">Reste</th><th></th></tr></thead>
                <tbody>
                @foreach($ventes as $v)
                    <tr class="{{ $v->statut === 'annulee' ? 'text-muted' : '' }}">
                        <td class="small">{{ \Illuminate\Support\Carbon::parse($v->date_vente)->format('d/m/Y') }}</td>
                        <td>{{ $v->nom_eleve }} {{ $v->prenom_eleve }}</td>
                        <td>{{ $v->nom_classe }}</td>
                        <td class="text-end">{{ $f($v->montant_total) }}</td>
                        <td class="text-end">{{ $f($v->paye) }}</td>
                        <td class="text-end">
                            @if($v->statut === 'annulee')<span class="badge bg-secondary">Annulée</span>
                            @elseif($v->reste > 0)<span class="text-danger fw-semibold">{{ $f($v->reste) }}</span>
                            @else<span class="badge bg-success">Soldée</span>@endif
                        </td>
                        <td class="text-end"><a href="{{ route('tenues.vente', $v->id) }}" class="btn btn-sm btn-outline-primary">Ouvrir</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @endif
    </div>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        const total = document.getElementById('total-vente');
        if (!total) return;
        const montant = document.getElementById('montant-vente');
        function calculer() {
            let t = 0;
            document.querySelectorAll('.qte').forEach(function (q) { t += (parseInt(q.value, 10) || 0) * parseFloat(q.dataset.prix); });
            total.textContent = t.toLocaleString('fr-FR');
            montant.max = t;
        }
        document.querySelectorAll('.qte').forEach(function (q) { q.addEventListener('input', calculer); });
        calculer();
    })();
</script>
@endpush
