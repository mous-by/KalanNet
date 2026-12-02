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

    <div class="alert alert-info border-0 border-start border-4 small">
        <i class="bi bi-qr-code-scan me-1"></i>Le plus rapide : scanner le QR code du bon de l'élève avec un téléphone connecté à KalanNet, puis « Enregistrer la remise ». Ici, la même chose pour toute la classe, d'un clic par élève. Une seule remise par élève et par année.
    </div>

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
        @php $servis = $eleves->filter(fn ($e) => isset($remises[$e->id_eleve][$idAnnee]))->count(); @endphp
        <div class="card theme-card shadow-sm">
            <div class="card-header theme-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span><i class="bi bi-box-seam me-1"></i>{{ $classe->nom_classe }}</span>
                <span class="badge bg-light text-dark" data-compteur>{{ $servis }} / {{ $eleves->count() }} servi(s)</span>
            </div>
            <div class="table-responsive">
                <table class="table table-striped align-middle mb-0">
                    <thead><tr><th>N°</th><th>Élève</th><th>Fournitures {{ optional($annees->firstWhere('id_anneeScolaire', $idAnnee))->annee }}</th><th class="text-end">Action</th></tr></thead>
                    <tbody>
                        @forelse($eleves as $i => $e)
                            @php $r = $remises[$e->id_eleve][$idAnnee] ?? null; @endphp
                            <tr>
                                <td class="text-muted">{{ $i + 1 }}</td>
                                <td>{{ $e->prenom_eleve }} {{ mb_strtoupper($e->nom_eleve) }} <small class="text-muted">{{ $e->matricule }}</small></td>
                                <td data-etat>
                                    @if($r)
                                        <span class="badge bg-success"><i class="bi bi-check2 me-1"></i>Remis le {{ \Illuminate\Support\Carbon::parse($r->remis_le)->format('d/m/Y') }}</span>
                                        @if($r->par)<small class="text-muted ms-1">par {{ $r->par }}</small>@endif
                                    @else
                                        <span class="badge bg-light text-dark border">À remettre</span>
                                    @endif
                                </td>
                                <td class="text-end">
                                    @unless($r)
                                        <form method="POST" action="{{ route('fournitures.remettre', $e->id_eleve) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-success"><i class="bi bi-box-seam me-1"></i>Remis</button>
                                        </form>
                                    @endunless
                                    <a href="{{ route('fournitures.verifier', $e->id_eleve) }}" class="btn btn-sm btn-light" title="Détail"><i class="bi bi-eye"></i></a>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center text-muted py-4">Aucun élève dans cette classe pour cette année.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif
@endsection
