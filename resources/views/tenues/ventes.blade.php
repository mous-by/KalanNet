@extends('layouts.app')

@section('title', 'Tenue scolaire')

@section('content')
@php $f = fn ($m) => \App\Support\Devise::format((float) $m, session('idEcole') ?: auth()->user()->idEcole); @endphp
@include('tenues._entete')

<form method="GET" class="row g-2 align-items-end mb-3">
    <div class="col-sm-3"><label class="form-label small fw-bold text-uppercase">Année</label>
        <select name="id_annee" class="form-select" onchange="this.form.submit()" data-sans-recherche>
            @foreach($annees as $a)<option value="{{ $a->id_anneeScolaire }}" @selected($a->id_anneeScolaire == $idAnnee)>{{ $a->annee }}</option>@endforeach
        </select></div>
    <div class="col-sm-4"><label class="form-label small fw-bold text-uppercase">Classe</label>
        <select name="id_classe" class="form-select" onchange="this.form.submit()">
            <option value="">— Choisir la classe —</option>
            @foreach($classes as $c)<option value="{{ $c->id_classe }}" @selected($c->id_classe == $idClasse)>{{ $c->nom_classe }}</option>@endforeach
        </select></div>
</form>


@if($classe)
    {{-- Élèves de la classe : on coche, on met le montant reçu, on encaisse. --}}
    <div class="card theme-card shadow-sm mb-4">
        <div class="card-header theme-header d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h6 class="mb-0 fw-bold"><i class="bi bi-people me-1"></i>{{ $classe->nom_classe }} — prix de la tenue :
                @if(isset($tarifs[$classe->id_classe])){{ $f($tarifs[$classe->id_classe]) }}@else<span class="text-danger">non fixé</span>@endif</h6>
            <a href="{{ route('tenues.ventes', ['id_annee' => $idAnnee]) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-left"></i> Toutes les classes</a>
        </div>
        <div class="card-body">
            @if(!isset($tarifs[$classe->id_classe]) && $eleves->whereNotNull('vente')->isEmpty())
                <div class="alert alert-warning mb-3">Fixez d'abord le prix de la tenue de cette classe (tableau « Prix de la tenue par classe » plus bas).</div>
            @endif
            @if($eleves->isEmpty())
                <p class="text-muted mb-0">Aucun élève dans cette classe pour cette année.</p>
            @else
            <form method="POST" action="{{ route('tenues.encaisser') }}" id="form-encaisser">
                @csrf
                {{-- Filtre : nom ou matricule, et situation de la tenue. --}}
                <div class="row g-2 mb-2">
                    <div class="col-sm-7 col-md-5"><input type="search" id="filtre-eleve" class="form-control form-control-sm" placeholder="Rechercher un élève (nom, prénom ou matricule)"></div>
                    <div class="col-sm-5 col-md-4">
                        <select id="filtre-etat" class="form-select form-select-sm" data-sans-recherche>
                            <option value="">Tous les élèves</option>
                            <option value="non_prise">Tenue pas encore prise</option>
                            <option value="reste">Reste à payer</option>
                            <option value="payee">Payée</option>
                        </select>
                    </div>
                    <div class="col-md-3 small text-muted align-self-center" id="filtre-compte"></div>
                </div>
                <div class="table-responsive">
                    <table class="table table-sm align-middle">
                        <thead><tr>
                            @if($peutVendre)<th style="width:32px"><input type="checkbox" class="form-check-input" id="tout" aria-label="Tout cocher"></th>@endif
                            <th>Élève</th><th class="text-end">Prix</th><th class="text-end">Payé</th><th class="text-end">Reste</th>
                            @if($peutVendre)<th style="width:150px">Montant reçu</th><th class="text-end" title="Ce qui restera à payer après ce paiement">Reliquat</th>@endif
                            <th></th>
                        </tr></thead>
                        <tbody>
                        @foreach($eleves as $e)
                            @php $solde = $e->vente && $e->reste <= 0; @endphp
                            <tr class="{{ $solde ? 'table-success' : '' }} ligne-eleve" data-nom="{{ \Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii($e->prenom_eleve.' '.$e->nom_eleve.' '.$e->nom_eleve.' '.$e->prenom_eleve.' '.$e->matricule)) }}" data-etat="{{ !$e->vente ? 'non_prise' : ($solde ? 'payee' : 'reste') }}">
                                @if($peutVendre)
                                    <td>@unless($solde || $e->prix === null)<input type="checkbox" name="eleves[{{ $e->id_eleve }}][choisi]" value="1" class="form-check-input case">@endunless</td>
                                @endif
                                <td>{{ $e->prenom_eleve }} {{ $e->nom_eleve }}</td>
                                <td class="text-end">{{ $e->prix !== null ? $f($e->prix) : '—' }}</td>
                                <td class="text-end">{{ $e->paye > 0 ? $f($e->paye) : '—' }}</td>
                                <td class="text-end">
                                    @if(!$e->vente)<span class="text-muted small">pas encore prise</span>
                                    @elseif($solde)<span class="badge bg-success">Payée</span>
                                    @else<span class="text-danger fw-semibold">{{ $f($e->reste) }}</span>@endif
                                </td>
                                @if($peutVendre)
                                    <td>@unless($solde || $e->prix === null)
                                        <input type="number" name="eleves[{{ $e->id_eleve }}][montant]" value="{{ (float) $e->reste }}" min="0" max="{{ (float) $e->reste }}" step="1" class="form-control form-control-sm montant" data-reste="{{ (float) $e->reste }}">
                                    @endunless</td>
                                    <td class="text-end text-nowrap reliquat">@unless($solde || $e->prix === null)—@endunless</td>
                                @endif
                                <td class="text-end">@if($e->vente)<a href="{{ route('tenues.vente', $e->vente) }}" class="btn btn-sm btn-outline-primary" title="Détail, reçus, annulation"><i class="bi bi-eye"></i></a>@endif</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                @if($peutVendre)
                <div class="d-flex flex-wrap align-items-center gap-3">
                    <div class="small text-muted">Le montant reçu est rempli avec le reste à payer : changez-le si le parent paie une partie, ou mettez 0 si l'élève prend la tenue et paiera plus tard.</div>
                    <div class="ms-auto fw-bold">Total : <span id="total">0</span></div>
                    <button class="btn btn-success" data-confirm="Encaisser pour les élèves cochés ?" data-confirm-text="L'argent entre dans la caisse Tenue et un reçu s'imprime pour chaque paiement."><i class="bi bi-cash-coin me-1"></i>Encaisser</button>
                </div>
                @endif
            </form>
            @endif
        </div>
    </div>
@endif

<div class="row g-3 mb-3">
    <div class="col-sm-4"><div class="card shadow-sm"><div class="card-body py-2"><div class="small text-muted">Tenues prises ({{ collect($annees)->firstWhere('id_anneeScolaire', $idAnnee)?->annee }})</div><div class="fs-5 fw-bold">{{ $totaux['prises'] }}</div></div></div></div>
    <div class="col-sm-4"><div class="card shadow-sm"><div class="card-body py-2"><div class="small text-muted">Payé</div><div class="fs-5 fw-bold text-success">{{ $f($totaux['paye']) }}</div></div></div></div>
    <div class="col-sm-4"><div class="card shadow-sm"><div class="card-body py-2"><div class="small text-muted">Reste à payer</div><div class="fs-5 fw-bold text-danger">{{ $f($totaux['reste']) }}</div></div></div></div>
</div>
@if($soldeCaisse > 0)
    <div class="alert alert-info d-flex flex-wrap align-items-center gap-2">
        <i class="bi bi-cash-stack"></i> Dans la caisse Tenue : <strong>{{ $f($soldeCaisse) }}</strong> à verser dans la grande caisse.
        <a href="{{ route('tenues.caisse') }}" class="btn btn-sm btn-outline-primary ms-auto">Faire un versement</a>
    </div>
@endif

{{-- Prix par classe et résumé : un seul tableau, les prix se modifient directement. --}}
<div class="card theme-card shadow-sm">
    <div class="card-header theme-header"><h6 class="mb-0 fw-bold"><i class="bi bi-tags me-1"></i>Prix de la tenue par classe</h6></div>
    <div class="card-body">
        <form method="POST" action="{{ route('tenues.tarifs') }}">
            @csrf
            @if($peutPrix)
            <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                <span class="small">Même prix pour toutes les classes :</span>
                <input type="number" min="0" step="1" class="form-control form-control-sm" style="width:130px" id="prix-commun" placeholder="ex. 7500">
                <button type="button" class="btn btn-sm btn-outline-secondary" id="appliquer-prix">Remplir</button>
            </div>
            @endif
            <div class="table-responsive">
                <table class="table table-sm align-middle">
                    <thead><tr><th>Classe</th><th style="width:160px">Prix</th><th class="text-end">Élèves</th><th class="text-end">Tenues prises</th><th class="text-end">Payé</th><th class="text-end">Reste</th><th></th></tr></thead>
                    <tbody>
                    @foreach($resume as $r)
                        <tr>
                            <td>{{ $r->classe->nom_classe }}</td>
                            <td>@if($peutPrix)
                                    <input type="number" name="prix[{{ $r->classe->id_classe }}]" value="{{ $r->prix !== null ? (float) $r->prix : '' }}" min="0" step="1" class="form-control form-control-sm prix" placeholder="—">
                                @else{{ $r->prix !== null ? $f($r->prix) : '—' }}@endif</td>
                            <td class="text-end">{{ $r->eleves }}</td>
                            <td class="text-end">{{ $r->prises }}</td>
                            <td class="text-end">{{ $r->paye > 0 ? $f($r->paye) : '—' }}</td>
                            <td class="text-end {{ $r->reste > 0 ? 'text-danger fw-semibold' : '' }}">{{ $r->reste > 0 ? $f($r->reste) : '—' }}</td>
                            <td class="text-end"><a href="{{ route('tenues.ventes', ['id_annee' => $idAnnee, 'id_classe' => $r->classe->id_classe]) }}" class="btn btn-sm btn-outline-primary">Élèves</a></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if($peutPrix)
                <div class="d-flex align-items-center gap-3">
                    <div class="small text-muted">Laissez vide une classe sans tenue. Un nouveau prix ne change pas les tenues déjà prises.</div>
                    <button class="btn btn-primary ms-auto"><i class="bi bi-check2 me-1"></i>Enregistrer les prix</button>
                </div>
            @endif
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        const commun = document.getElementById('appliquer-prix');
        if (commun) {
            commun.addEventListener('click', function () {
                const v = document.getElementById('prix-commun').value;
                if (v === '') return;
                document.querySelectorAll('.prix').forEach(function (p) { p.value = v; });
            });
        }
        const form = document.getElementById('form-encaisser');
        if (!form) return;
        const total = document.getElementById('total');
        function calculer() {
            let t = 0;
            form.querySelectorAll('tr').forEach(function (tr) {
                const c = tr.querySelector('.case'), m = tr.querySelector('.montant');
                if (c && m && c.checked) t += parseFloat(m.value) || 0;
            });
            if (total) total.textContent = t.toLocaleString('fr-FR');
        }
        // Reliquat de chaque élève : reste à payer moins le montant reçu.
        function reliquat(m) {
            const cell = m.closest('tr').querySelector('.reliquat');
            if (!cell) return;
            const v = Math.max(0, (parseFloat(m.dataset.reste) || 0) - (parseFloat(m.value) || 0));
            cell.textContent = v > 0 ? v.toLocaleString('fr-FR') : '0';
            cell.className = 'text-end text-nowrap reliquat ' + (v > 0 ? 'text-danger' : 'text-success');
        }
        const tout = document.getElementById('tout');
        // « Tout cocher » ne coche que les élèves affichés par le filtre.
        if (tout) tout.addEventListener('change', function () { form.querySelectorAll('.ligne-eleve:not(.d-none) .case').forEach(function (c) { c.checked = tout.checked; }); calculer(); });
        const filtre = document.getElementById('filtre-eleve'), etat = document.getElementById('filtre-etat'), compte = document.getElementById('filtre-compte');
        const sansAccent = function (t) { return t.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim(); };
        function filtrer() {
            const q = sansAccent(filtre.value), e = etat.value;
            let vus = 0, total = 0;
            form.querySelectorAll('.ligne-eleve').forEach(function (tr) {
                total++;
                const ok = (!q || q.split(/\s+/).every(function (m) { return tr.dataset.nom.includes(m); })) && (!e || tr.dataset.etat === e);
                tr.classList.toggle('d-none', !ok);
                // Un élève masqué n'est pas encaissé par erreur.
                const c = tr.querySelector('.case');
                if (!ok && c) c.checked = false;
                if (ok) vus++;
            });
            compte.textContent = (q || e) ? vus + ' élève(s) sur ' + total : '';
            calculer();
        }
        if (filtre) { filtre.addEventListener('input', filtrer); etat.addEventListener('change', filtrer); }
        form.querySelectorAll('.case').forEach(function (c) { c.addEventListener('change', calculer); });
        // Taper un montant coche l'élève.
        form.querySelectorAll('.montant').forEach(function (m) {
            m.addEventListener('input', function () { const c = m.closest('tr').querySelector('.case'); if (c) c.checked = true; reliquat(m); calculer(); });
            reliquat(m);
        });
        form.addEventListener('submit', function (e) {
            if (!form.querySelector('.case:checked')) { e.preventDefault(); alert('Cochez au moins un élève.'); }
        });
        calculer();
    })();
</script>
@endpush
