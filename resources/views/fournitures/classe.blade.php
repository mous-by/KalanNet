@extends('layouts.app')

@section('content')
    <div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
        <div class="breadcrumb-title pe-3">{{ __('eleves.title') }}</div>
        <div class="ps-3">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0 p-0">
                    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}"><i class="bi bi-house-door"></i></a></li>
                    <li class="breadcrumb-item active" aria-current="page">Remise des fournitures (secondaire)</li>
                </ol>
            </nav>
        </div>
    </div>

    @if(session('success'))<div class="alert alert-success border-0 border-start border-success border-4">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="alert alert-danger border-0 border-start border-danger border-4">{{ session('error') }}</div>@endif
    @include('fournitures._recus')

    <div class="alert alert-info border-0 border-start border-4 small">
        <i class="bi bi-qr-code-scan me-1"></i>Le plus rapide pour un élève : scanner le QR code de son bon. Ici, toute la classe : un clic par élève, ou cochez plusieurs élèves pour une <b>remise globale</b>.
        La première année, la garantie de {{ number_format($montantGarantie, 0, ',', ' ') }} F est encaissée dans la caisse à la remise. Une seule remise par élève et par année ; chaque remise a son reçu.
    </div>

    @if($peutRegler)
        {{-- Montant de la garantie, propre à l'école (Admin). --}}
        <form method="POST" action="{{ route('fournitures.montant') }}" class="card theme-card shadow-sm mb-3">
            @csrf
            <div class="card-body d-flex flex-wrap align-items-end gap-3">
                <div>
                    <label class="form-label fw-bold small mb-1" for="montant_garantie">Montant de la garantie de l'école (F)</label>
                    <input type="number" min="0" step="1" id="montant_garantie" name="montant_garantie" class="form-control form-control-sm" style="width: 180px;" value="{{ (int) $montantGarantie }}">
                </div>
                <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-check2 me-1"></i>Enregistrer</button>
                <div class="small text-muted">Payé une seule fois, à la première remise ; vide = {{ number_format(\App\Services\Eleves\RemiseFournitures::MONTANT_GARANTIE, 0, ',', ' ') }} F. Les garanties déjà payées ne changent pas.</div>
            </div>
        </form>
    @endif

    <div class="card theme-card shadow-sm mb-3">
        <div class="card-body">
            <form method="GET" action="{{ route('fournitures.classe') }}" class="row g-3 align-items-end">
                <div class="col-md-5">
                    <label class="form-label fw-bold" for="f_classe">Classe du secondaire</label>
                    <select id="f_classe" name="id_classe" class="form-select" onchange="this.form.submit()">
                        <option value="">Choisir la classe</option>
                        @foreach($classes as $c)
                            <option value="{{ $c->id_classe }}" @selected($classe && (int) $classe->id_classe === (int) $c->id_classe)>{{ $c->nom_classe }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-bold" for="f_annee">Année scolaire</label>
                    <select id="f_annee" name="id_annee" class="form-select" onchange="this.form.submit()">
                        @foreach($annees as $a)
                            <option value="{{ $a->id_anneeScolaire }}" @selected((int) $a->id_anneeScolaire === $idAnnee)>{{ $a->annee }}</option>
                        @endforeach
                    </select>
                </div>
            </form>
        </div>
    </div>

    @if($classe)
        @php
            $servis = $eleves->filter(fn ($e) => isset($remises[$e->id_eleve][$idAnnee]))->count();
            $libelleAnnee = optional($annees->firstWhere('id_anneeScolaire', $idAnnee))->annee;
        @endphp
        <form method="POST" action="{{ route('fournitures.remise-globale') }}" id="form-remise-globale">
            @csrf
            <div class="card theme-card shadow-sm">
                <div class="card-header theme-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <span><i class="bi bi-box-seam me-1"></i>{{ $classe->nom_classe }}</span>
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge bg-light text-dark">{{ $servis }} / {{ $eleves->count() }} servi(s)</span>
                        <button type="submit" class="btn btn-sm btn-light fw-bold" id="btn-remise-globale" disabled><i class="bi bi-boxes me-1"></i>Remise globale (<span data-nb>0</span>)</button>
                    </div>
                </div>
                <div class="table-responsive">
                    <table class="table table-striped align-middle mb-0">
                        <thead><tr>
                            <th style="width:44px;"><input type="checkbox" class="form-check-input" id="tout-cocher" aria-label="Cocher tous les élèves à servir"></th>
                            <th>N°</th><th>Élève</th><th>Garantie</th><th>Fournitures {{ $libelleAnnee }}</th><th class="text-end">Action</th>
                        </tr></thead>
                        <tbody>
                            @forelse($eleves as $i => $e)
                                @php $r = $remises[$e->id_eleve][$idAnnee] ?? null; $g = $garanties[$e->id_eleve] ?? null; @endphp
                                <tr>
                                    <td>@unless($r)<input type="checkbox" class="form-check-input case-eleve" name="eleves[]" value="{{ $e->id_eleve }}" data-garantie="{{ $g ? 0 : 1 }}" aria-label="Servir {{ $e->prenom_eleve }} {{ $e->nom_eleve }}">@endunless</td>
                                    <td class="text-muted">{{ $i + 1 }}</td>
                                    <td>{{ $e->prenom_eleve }} {{ mb_strtoupper($e->nom_eleve) }} <small class="text-muted">{{ $e->matricule }}</small></td>
                                    <td>
                                        @if($g)
                                            <span class="badge bg-success"><i class="bi bi-shield-check me-1"></i>Payée</span>
                                        @else
                                            <span class="badge bg-warning text-dark">À payer · {{ number_format($montantGarantie, 0, ',', ' ') }} F</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if($r)
                                            <span class="badge bg-success"><i class="bi bi-check2 me-1"></i>Remis le {{ \Illuminate\Support\Carbon::parse($r->remis_le)->format('d/m/Y') }}</span>
                                            @if($r->par)<small class="text-muted ms-1">par {{ $r->par }}</small>@endif
                                        @else
                                            <span class="badge bg-light text-dark border">À remettre</span>
                                        @endif
                                    </td>
                                    <td class="text-end text-nowrap">
                                        @if($r)
                                            <a href="{{ route('fournitures.recus', ['eleves' => $e->id_eleve, 'format' => 'thermique']) }}" target="_blank" class="btn btn-sm btn-outline-success" title="Reçu thermique"><i class="bi bi-receipt"></i></a>
                                            <a href="{{ route('fournitures.recus', ['eleves' => $e->id_eleve, 'format' => 'a5']) }}" target="_blank" class="btn btn-sm btn-outline-success" title="Reçu A5"><i class="bi bi-file-earmark-text"></i></a>
                                        @else
                                            <button type="submit" form="remise-{{ $e->id_eleve }}" class="btn btn-sm btn-success"><i class="bi bi-box-seam me-1"></i>{{ $g ? 'Remis' : 'Encaisser et remettre' }}</button>
                                        @endif
                                        <a href="{{ route('fournitures.verifier', $e->id_eleve) }}" class="btn btn-sm btn-light" title="Détail"><i class="bi bi-eye"></i></a>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-center text-muted py-4">Aucun élève dans cette classe pour cette année.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </form>
        {{-- Remise individuelle : un formulaire par élève, hors du formulaire de remise globale. --}}
        @foreach($eleves as $e)
            @unless(isset($remises[$e->id_eleve][$idAnnee]))
                <form method="POST" action="{{ route('fournitures.remettre', $e->id_eleve) }}" id="remise-{{ $e->id_eleve }}" class="d-none" @unless(isset($garanties[$e->id_eleve])) data-confirmer="Encaisser {{ number_format($montantGarantie, 0, ',', ' ') }} F de garantie pour {{ $e->prenom_eleve }} {{ $e->nom_eleve }} et remettre ses fournitures ?" @endunless>@csrf</form>
            @endunless
        @endforeach
    @endif
@endsection

@push('scripts')
<script>
(function () {
    const form = document.getElementById('form-remise-globale');
    if (!form) return;
    const montant = {{ (int) $montantGarantie }};
    const cases = () => [...form.querySelectorAll('.case-eleve')];
    const bouton = document.getElementById('btn-remise-globale');
    const maj = () => {
        const n = cases().filter((c) => c.checked).length;
        bouton.querySelector('[data-nb]').textContent = n;
        bouton.disabled = n === 0;
    };
    form.addEventListener('change', maj);
    document.getElementById('tout-cocher')?.addEventListener('change', (e) => { cases().forEach((c) => { c.checked = e.target.checked; }); maj(); });
    const confirmer = (texte, suite) => (typeof Swal !== 'undefined'
        ? Swal.fire({ icon: 'question', text: texte, showCancelButton: true, confirmButtonText: 'Oui, enregistrer', cancelButtonText: 'Annuler' }).then((r) => r.isConfirmed && suite())
        : (confirm(texte) && suite()));
    // Remise globale : le total des garanties à encaisser est annoncé avant.
    form.addEventListener('submit', (e) => {
        if (form.dataset.confirme) return;
        e.preventDefault();
        const choisis = cases().filter((c) => c.checked);
        const aPayer = choisis.filter((c) => c.dataset.garantie === '1').length;
        const texte = `Enregistrer la remise des fournitures pour ${choisis.length} élève(s) ?`
            + (aPayer ? ` ${aPayer} garantie(s) seront encaissées : ${(aPayer * montant).toLocaleString('fr-FR')} F.` : '');
        confirmer(texte, () => { form.dataset.confirme = '1'; form.submit(); });
    });
    document.querySelectorAll('form[data-confirmer]').forEach((f) => f.addEventListener('submit', (e) => {
        if (f.dataset.confirme) return;
        e.preventDefault();
        confirmer(f.dataset.confirmer, () => { f.dataset.confirme = '1'; f.submit(); });
    }));
})();
</script>
@endpush
