@extends('layouts.app')

@section('title', 'Tenue scolaire — articles et stock')

@section('content')
@php $f = fn ($m) => \App\Support\Devise::format((float) $m, session('idEcole') ?: auth()->user()->idEcole); @endphp
@include('tenues._entete', ['actif' => 'articles'])

<div class="row g-4">
    @if($peutGerer)
    <div class="col-12 col-lg-4">
        <div class="card theme-card shadow-sm mb-4">
            <div class="card-header theme-header"><h6 class="mb-0 fw-bold"><i class="bi bi-plus-circle me-1"></i>Nouvel article</h6></div>
            <div class="card-body">
                <form method="POST" action="{{ route('tenues.articles.store') }}">
                    @csrf
                    <div class="mb-2"><label class="form-label small">Article</label>
                        <input type="text" name="libelle" class="form-control" required maxlength="120" placeholder="Chemise, pantalon, jupe, tenue de sport…"></div>
                    <div class="mb-2"><label class="form-label small">Taille <span class="text-muted">(facultatif)</span></label>
                        <input type="text" name="taille" class="form-control" maxlength="30" placeholder="S, M, L, 8 ans…"></div>
                    <div class="mb-3"><label class="form-label small">Prix de vente</label>
                        <input type="number" name="prix" class="form-control" required min="0" step="1"></div>
                    <button class="btn btn-primary w-100"><i class="bi bi-check2 me-1"></i>Ajouter</button>
                </form>
                <div class="small text-muted mt-2">Une ligne par taille : chaque taille a son prix et son stock.</div>
            </div>
        </div>
        <div class="card theme-card shadow-sm">
            <div class="card-header theme-header"><h6 class="mb-0 fw-bold"><i class="bi bi-box-arrow-in-down me-1"></i>Stock</h6></div>
            <div class="card-body">
                <form method="POST" action="{{ route('tenues.stock') }}">
                    @csrf
                    <div class="mb-2"><label class="form-label small">Article</label>
                        <select name="id_article" class="form-select" required>
                            <option value="">— choisir —</option>
                            @foreach($articles as $a)
                                <option value="{{ $a->id }}">{{ $a->libelle }}{{ $a->taille ? ' ('.$a->taille.')' : '' }} — stock {{ $a->stock }}</option>
                            @endforeach
                        </select></div>
                    <div class="mb-2"><label class="form-label small">Opération</label>
                        <select name="type" class="form-select" id="type-stock">
                            <option value="entree">Entrée en stock (réception)</option>
                            <option value="ajustement">Correction d'inventaire (+ ou −)</option>
                        </select></div>
                    <div class="mb-2"><label class="form-label small">Quantité</label>
                        <input type="number" name="quantite" class="form-control" required step="1"></div>
                    <div class="mb-3"><label class="form-label small">Motif <span class="text-muted" id="motif-aide">(facultatif)</span></label>
                        <input type="text" name="motif" class="form-control" maxlength="255" placeholder="Fournisseur, inventaire, article abîmé…"></div>
                    <button class="btn btn-outline-primary w-100">Enregistrer</button>
                </form>
            </div>
        </div>
    </div>
    @endif

    <div class="col-12 {{ $peutGerer ? 'col-lg-8' : '' }}">
        <div class="card theme-card shadow-sm mb-4">
            <div class="card-header theme-header"><h6 class="mb-0 fw-bold"><i class="bi bi-list-ul me-1"></i>Articles</h6></div>
            <div class="card-body">
                @if($articles->isEmpty())
                    <p class="text-muted mb-0">Aucun article pour le moment.</p>
                @else
                <div class="table-responsive">
                    <table class="table table-sm align-middle">
                        <thead><tr><th>Article</th><th>Taille</th><th class="text-end">Prix</th><th class="text-end">Stock</th><th class="text-end">Valeur du stock</th><th></th></tr></thead>
                        <tbody>
                        @foreach($articles as $a)
                            <tr class="{{ $a->actif ? '' : 'text-muted' }}">
                                <td>{{ $a->libelle }} @unless($a->actif)<span class="badge bg-secondary">retiré</span>@endunless</td>
                                <td>{{ $a->taille ?? '—' }}</td>
                                <td class="text-end">{{ $f($a->prix) }}</td>
                                <td class="text-end"><span class="badge {{ $a->stock > 0 ? 'bg-success' : 'bg-danger' }}">{{ $a->stock }}</span></td>
                                <td class="text-end">{{ $f($a->stock * $a->prix) }}</td>
                                <td class="text-end">
                                    @if($peutGerer)
                                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#modif-{{ $a->id }}"><i class="bi bi-pencil"></i></button>
                                    @endif
                                </td>
                            </tr>
                            @if($peutGerer)
                            <tr class="collapse" id="modif-{{ $a->id }}"><td colspan="6">
                                <form method="POST" action="{{ route('tenues.articles.update', $a->id) }}" class="row g-2 align-items-end">
                                    @csrf @method('PUT')
                                    <div class="col-md-4"><input type="text" name="libelle" value="{{ $a->libelle }}" class="form-control form-control-sm" required maxlength="120"></div>
                                    <div class="col-md-2"><input type="text" name="taille" value="{{ $a->taille }}" class="form-control form-control-sm" maxlength="30" placeholder="Taille"></div>
                                    <div class="col-md-2"><input type="number" name="prix" value="{{ (float) $a->prix }}" class="form-control form-control-sm" required min="0" step="1"></div>
                                    <div class="col-md-2"><div class="form-check"><input type="hidden" name="actif" value="0"><input type="checkbox" name="actif" value="1" class="form-check-input" id="actif-{{ $a->id }}" @checked($a->actif)><label class="form-check-label small" for="actif-{{ $a->id }}">En vente</label></div></div>
                                    <div class="col-md-2"><button class="btn btn-sm btn-primary w-100">Enregistrer</button></div>
                                </form>
                                <div class="small text-muted mt-1">Un nouveau prix vaut pour les ventes à venir ; les ventes déjà faites gardent leur prix.</div>
                            </td></tr>
                            @endif
                        @endforeach
                        </tbody>
                        <tfoot><tr class="fw-bold"><td colspan="3">Total</td><td class="text-end">{{ $articles->sum('stock') }}</td><td class="text-end">{{ $f($articles->sum(fn ($a) => $a->stock * $a->prix)) }}</td><td></td></tr></tfoot>
                    </table>
                </div>
                @endif
            </div>
        </div>

        <div class="card theme-card shadow-sm">
            <div class="card-header theme-header"><h6 class="mb-0 fw-bold"><i class="bi bi-clock-history me-1"></i>Dernières entrées et corrections de stock</h6></div>
            <div class="card-body">
                @if($mouvements->isEmpty())
                    <p class="text-muted mb-0">Aucun mouvement.</p>
                @else
                <div class="table-responsive">
                    <table class="table table-sm">
                        <thead><tr><th>Date</th><th>Article</th><th>Opération</th><th class="text-end">Quantité</th><th>Motif</th><th>Par</th></tr></thead>
                        <tbody>
                        @foreach($mouvements as $m)
                            <tr>
                                <td class="small">{{ \Illuminate\Support\Carbon::parse($m->created_at)->format('d/m/Y H:i') }}</td>
                                <td>{{ $m->libelle }}{{ $m->taille ? ' ('.$m->taille.')' : '' }}</td>
                                <td>{{ $m->type === 'entree' ? 'Entrée' : 'Correction' }}</td>
                                <td class="text-end {{ $m->quantite < 0 ? 'text-danger' : 'text-success' }}">{{ $m->quantite > 0 ? '+' : '' }}{{ $m->quantite }}</td>
                                <td class="small">{{ $m->motif }}</td>
                                <td class="small">{{ $m->par }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
