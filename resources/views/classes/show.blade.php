@extends('layouts.app')

@section('content')
<div class="container-fluid py-4">
    <div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
        <div class="breadcrumb-title pe-3">{{ __('classes.title') }}</div>
        <div class="ps-3">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0 p-0">
                    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}"><i class="bi bi-house-door"></i></a></li>
                    <li class="breadcrumb-item"><a href="{{ route('classes.index') }}">{{ __('classes.breadcrumb_list') }}</a></li>
                    <li class="breadcrumb-item active" aria-current="page">{{ $classe->nom_classe }}</li>
                </ol>
            </nav>
        </div>
        <div class="ms-auto d-flex gap-2">
            <button class="btn theme-outline-btn"><i class="bi bi-printer me-1"></i>{{ __('classes.print_list') }}</button>
            @if(auth()->user()->droit === 'SupAdmin' || auth()->user()->userHasPermission('classes_modification'))
            <a href="{{ route('classes.edit', $classe->id_classe) }}" class="btn theme-action-btn"><i class="bi bi-pencil me-1"></i>{{ __('classes.action_edit') }}</a>
            @endif
        </div>
    </div>

    {{-- Téléphone : « Modifier » (le fil d'Ariane, qui le contient, est masqué). --}}
    @if(auth()->user()->droit === 'SupAdmin' || auth()->user()->userHasPermission('classes_modification'))
    <div class="d-flex d-sm-none justify-content-end mb-3" data-classe-actions>
        <a href="{{ route('classes.edit', $classe->id_classe) }}" class="btn theme-action-btn"><i class="bi bi-pencil me-1"></i>{{ __('classes.action_edit') }}</a>
    </div>
    @endif

    <div class="row g-4">
        <!-- Stats Row -->
        <div class="col-md-4">
            <div class="card border-0 rounded-4 shadow-sm h-100 bg-primary text-white overflow-hidden position-relative">
                <div class="card-body p-4 position-relative z-1">
                    <h6 class="text-white-50 text-uppercase fw-bold small mb-4">{{ __('classes.stat_total') }}</h6>
                    <div class="d-flex align-items-center justify-content-between">
                        <h2 class="display-5 fw-bold mb-0">{{ $classe->eleves()->count() }}</h2>
                        <i class="bi bi-people fs-1 opacity-50"></i>
                    </div>
                    <p class="mt-4 mb-0 text-white-50">{{ __('classes.stat_total_desc') }}</p>
                </div>
                <div class="position-absolute bottom-0 end-0 opacity-10 p-4">
                    <i class="bi bi-building" style="font-size: 8rem;"></i>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card border-0 rounded-4 shadow-sm h-100">
                <div class="card-body p-4">
                    <h6 class="text-muted text-uppercase fw-bold small mb-4">{{ __('classes.stat_volume') }}</h6>
                    <div class="d-flex align-items-center justify-content-between">
                        <h2 class="display-5 fw-bold mb-0">--</h2>
                        <div class="widget-icon bg-info text-white rounded-3">
                            <i class="bi bi-clock fs-4"></i>
                        </div>
                    </div>
                    <p class="mt-4 mb-0 text-muted">{{ __('classes.stat_volume_desc') }}</p>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card border-0 rounded-4 shadow-sm h-100">
                <div class="card-body p-4">
                    <h6 class="text-muted text-uppercase fw-bold small mb-4">{{ __('classes.stat_nb_matieres') }}</h6>
                    <div class="d-flex align-items-center justify-content-between">
                        <h2 class="display-5 fw-bold mb-0">{{ $classe->ligneClasses()->count() }}</h2>
                        <div class="widget-icon bg-warning text-white rounded-3">
                            <i class="bi bi-journal-text fs-4"></i>
                        </div>
                    </div>
                    <p class="mt-4 mb-0 text-muted">{{ __('classes.stat_matieres_desc') }}</p>
                </div>
            </div>
        </div>

        @if(\App\Support\Ordres::sansNotes($classe->ordreEnseignement))
            <div class="col-12">
                <div class="card border-0 rounded-4 shadow-sm">
                    <div class="card-body p-4">
                        <h5 class="fw-bold mb-3">{{ __('classes.jardin_maitres') }}</h5>
                        @forelse($classe->maitres as $maitre)
                            <span class="badge bg-light text-dark border fs-6 fw-normal me-2 mb-2"><i class="bi bi-person me-1"></i>{{ $maitre->nom_prenom_enseignant }}</span>
                        @empty
                            <span class="text-danger small"><i class="bi bi-exclamation-triangle me-1"></i>{{ __('classes.not_assigned') }}</span>
                        @endforelse
                    </div>
                </div>
            </div>
        @endif

        {{-- Fondamental I, 6e année : trimestres (sur 10) en plus des compositions mensuelles, pour certaines matières --}}
        @if($trimestreF1 ?? false)
            <div class="col-12">
                <div class="card border-0 rounded-4 shadow-sm">
                    <div class="card-body p-4">
                        <h5 class="fw-bold mb-1"><i class="bi bi-calendar3-range me-2"></i>Matières composées au trimestre</h5>
                        <p class="text-muted small mb-3">En 6e année, la classe compose aussi par trimestre (notes sur 10), en plus des compositions mensuelles, mais pas dans toutes les matières.
                            Cochez celles composées au trimestre et donnez leur coefficient : seules elles pourront être programmées au trimestre et compteront dans sa moyenne (somme des notes × coefficient ÷ somme des coefficients). Les compositions mensuelles restent sans coefficient. La moyenne annuelle est celle des trimestres.
                            @if($matieresTrimestre === [])<br><strong>Aucune matière cochée pour l'instant :</strong> le trimestre retient les matières qui ont des notes.@endif
                        </p>
                        @if(auth()->user()->droit === 'SupAdmin' || auth()->user()->userHasPermission('classes_modification'))
                            <form method="POST" action="{{ route('classes.matieres-trimestre', $classe->id_classe) }}">
                                @csrf
                                @method('PUT')
                                <div class="row g-2 mb-3">
                                    @foreach($classe->ligneClasses->unique('id_matiere') as $lc)
                                        <div class="col-sm-6 col-lg-4">
                                            <div class="d-flex align-items-center gap-2">
                                                <div class="form-check flex-grow-1 mb-0">
                                                    <input class="form-check-input" type="checkbox" name="matieres[]" value="{{ $lc->id_matiere }}" id="mt{{ $lc->id_matiere }}" @checked(in_array((int) $lc->id_matiere, $matieresTrimestre, true))>
                                                    <label class="form-check-label" for="mt{{ $lc->id_matiere }}">{{ $lc->matiere->nom_matiere ?? 'N/A' }}</label>
                                                </div>
                                                <label class="small text-muted mb-0" for="mtc{{ $lc->id_matiere }}">Coef</label>
                                                <input type="number" class="form-control form-control-sm" style="width:5.5rem" name="coefficients[{{ $lc->id_matiere }}]" id="mtc{{ $lc->id_matiere }}"
                                                       min="0.25" max="20" step="0.25" value="{{ rtrim(rtrim(number_format($coefsTrimestre[(int) $lc->id_matiere] ?? 1, 2, '.', ''), '0'), '.') }}">
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                                <button class="btn btn-primary btn-sm"><i class="bi bi-check2 me-1"></i>Enregistrer</button>
                            </form>
                        @else
                            <div class="small">{{ $classe->ligneClasses->whereIn('id_matiere', $matieresTrimestre)->unique('id_matiere')->map(fn ($lc) => ($lc->matiere->nom_matiere ?? '').' (coef '.rtrim(rtrim(number_format($coefsTrimestre[(int) $lc->id_matiere] ?? 1, 2, ',', ''), '0'), ',').')')->implode(', ') ?: '—' }}</div>
                        @endif
                    </div>
                </div>
            </div>
        @endif

        <!-- Subjects and Teachers Table -->
        <div class="col-12">
            <div class="card border-0 rounded-4 shadow-sm overflow-hidden">
                <div class="card-header bg-white p-4 border-0">
                    <h5 class="fw-bold mb-0">{{ __('classes.repartition_title') }}</h5>
                </div>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="bg-light">
                            <tr>
                                <th class="px-4 py-3 border-0 small fw-bold text-muted text-uppercase">{{ __('classes.th_matiere') }}</th>
                                <th class="py-3 border-0 small fw-bold text-muted text-uppercase">{{ __('classes.th_coefficient') }}</th>
                                <th class="py-3 border-0 small fw-bold text-muted text-uppercase">{{ __('classes.th_enseignant') }}</th>
                                <th class="px-4 py-3 border-0 text-end small fw-bold text-muted text-uppercase">{{ __('classes.th_actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($classe->ligneClasses as $lc)
                                <tr>
                                    <td class="px-4 py-3">
                                        <div class="d-flex align-items-center">
                                            <div class="icon-box-sm bg-info-soft text-info rounded-3 p-2 me-3">
                                                <i class="bi bi-journal-check"></i>
                                            </div>
                                            <span class="fw-bold">{{ $lc->matiere->nom_matiere ?? 'N/A' }}</span>
                                        </div>
                                    </td>
                                    <td><span class="badge bg-light text-dark">{{ number_format($lc->coefficient, 2) }}</span></td>
                                    <td>
                                        @if($lc->enseignant)
                                            <div class="d-flex align-items-center">
                                                <img src="{{ asset($lc->enseignant->avatar_enseignant ?: 'images/default_avatar.png') }}" alt="" class="rounded-circle me-2" width="30" height="30">
                                                <span>{{ $lc->enseignant->nom_prenom_enseignant }}</span>
                                            </div>
                                        @else
                                            <span class="text-danger small italic"><i class="bi bi-exclamation-triangle me-1"></i> {{ __('classes.not_assigned') }}</span>
                                        @endif
                                    </td>
                                    <td class="px-4 text-end">
                                        <button class="btn btn-light btn-sm rounded-circle p-2"><i class="bi bi-pencil"></i></button>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="text-center py-5">
                                        <div class="text-muted">{{ __('classes.empty_matieres') }}</div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
    .widget-icon { width: 54px; height: 54px; display: flex; align-items: center; justify-content: center; }
</style>
@endsection
