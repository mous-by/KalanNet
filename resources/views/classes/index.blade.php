@extends('layouts.app')

@section('content')
    <div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
        <div class="breadcrumb-title pe-3">{{ __('classes.title') }}</div>
        <div class="ps-3">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0 p-0">
                    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}"><i class="bi bi-house-door"></i></a></li>
                    <li class="breadcrumb-item active" aria-current="page">{{ __('classes.breadcrumb_list') }}</li>
                </ol>
            </nav>
        </div>
    </div>

    @php $modulaireSeul = \App\Support\Modulaire\Acces::ecoleToutModulaire(); @endphp
    <div class="mb-3 d-flex justify-content-end gap-2">
        @if($classes->contains('ordreEnseignement', 'secondairegenerale'))
            <a href="{{ route('pedagogie.series') }}" class="btn btn-outline-secondary px-4">
                <i class="bi bi-signpost-split me-2"></i>{{ __('classes.serie_lien') }}
            </a>
        @endif
        @if($modulaireSeul)
            @if(\App\Support\Modulaire\Acces::peutParametrer())
                <a href="{{ route('configuration.modulaire') }}#cohortes" class="btn border-0 border-start border-primary border-4 bg-light-primary text-primary px-4">
                    <i class="bi bi-plus-lg me-2"></i>Ajouter une cohorte
                </a>
            @endif
        @elseif(auth()->user()->droit === 'SupAdmin' || auth()->user()->userHasPermission('classes_creation'))
            <a href="{{ route('classes.create') }}" class="btn border-0 border-start border-primary border-4 bg-light-primary text-primary px-4">
                <i class="bi bi-plus-lg me-2"></i>{{ __('classes.add') }}
            </a>
        @endif
    </div>

    <!-- Main Card -->
    <div class="card border-top border-4 border-primary shadow-sm mt-3">
        <div class="card-body">
            @if(session('success'))
                <div class="alert alert-success border-0 border-start border-success border-4">{{ session('success') }}</div>
            @endif
            @if(session('error'))
                <div class="alert alert-danger border-0 border-start border-danger border-4">{{ session('error') }}</div>
            @endif
            <div class="alert alert-info border-0 border-start border-info border-4" role="alert">
                <strong>{{ __('classes.info_prefix') }}</strong> {{ __('classes.info_text') }}
            </div>

            {{-- Année en cours par défaut ; les autres années (et les promotions sorties) au choix. --}}
            <form method="GET" class="d-flex flex-wrap align-items-center gap-2 mb-2">
                <label for="filtre_annee" class="fw-semibold mb-0">{{ __('classes.filtre_annee') }}</label>
                <select name="annee" id="filtre_annee" class="form-select form-select-sm w-auto" data-sans-recherche onchange="this.form.submit()">
                    @foreach($annees as $a)
                        <option value="{{ $a->id_anneeScolaire }}" @selected($annee && (int) $annee->id_anneeScolaire === (int) $a->id_anneeScolaire)>{{ $a->annee }}</option>
                    @endforeach
                    <option value="{{ \App\Support\ClassesAnnee::TOUTES }}" @selected(!$annee)>{{ __('classes.filtre_toutes') }}</option>
                </select>
                @if($masquees > 0)
                    <span class="text-muted small">{{ trans_choice('classes.filtre_masquees', $masquees, ['n' => $masquees]) }}
                        <a href="{{ route('classes.index', ['annee' => \App\Support\ClassesAnnee::TOUTES]) }}">{{ __('classes.filtre_voir_toutes') }}</a></span>
                @endif
            </form>

            {{-- Filtre immédiat ; pour les cohortes modulaires, choix du cycle, de la filière et de la promotion. --}}
            @php
                $cohortes = $classes->filter(fn ($c) => $c->estModulaire());
                $cyclesCohortes = \App\Models\CycleFormation::withoutGlobalScopes()->whereIn('id_cycle', $cohortes->pluck('id_cycle')->filter()->unique())->pluck('code', 'id_cycle');
                $filtresCohortes = $cohortes->isEmpty() ? [] : [
                    ['cle' => 'cycle', 'tous' => 'Tous les cycles', 'options' => $cyclesCohortes->sort()->all()],
                    ['cle' => 'filiere', 'tous' => 'Toutes les filières', 'options' => $cohortes->filter(fn ($c) => $c->id_filiere)->mapWithKeys(fn ($c) => [$c->id_filiere => $c->filiere->nom_filiere ?? __('classes.filiere_supprimee')])->sort()->all()],
                    ['cle' => 'promotion', 'tous' => 'Toutes les promotions', 'options' => $cohortes->pluck('promotion')->filter()->unique()->sortDesc()->mapWithKeys(fn ($p) => [$p => 'Promotion '.$p])->all()],
                ];
            @endphp
            @if($classes->count() > 1)
                @include('partials.filtre-liste', [
                    'cible' => '.ligne-classe',
                    'placeholder' => $cohortes->isEmpty() ? 'Filtrer : nom de la classe ou ordre' : 'Filtrer : nom, filière, cycle ou promotion',
                    'classe' => 'mt-3',
                    'selects' => $filtresCohortes,
                ])
            @endif

            <div class="table-responsive mt-3">
                <table class="table table-actions-fixes table-striped table-bordered align-middle" style="width:100%">
                    <thead class="bg-light">
                        <tr>
                            <th>{{ __('classes.th_nom') }}</th>
                            {{-- Rattachement au référentiel officiel : information réservée au SupAdmin. --}}
                            @if(Auth::user()->droit === 'SupAdmin')
                                <th>{{ __('classes.th_classe_officielle') }}</th>
                            @endif
                            <th>{{ __('classes.th_ordre') }}</th>
                            <th>{{ __('classes.th_effectif') }}@if($annee) <span class="fw-normal text-muted small">{{ $annee->annee }}</span>@endif</th>
                            <th class="text-center dt-no-sorting">{{ __('classes.th_action') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($classes as $classe)
                            <tr class="ligne-classe"
                                data-filtre-texte="{{ $classe->nom_classe }} {{ $classe->id_filiere ? ($classe->filiere->nom_filiere ?? '') : $classe->ordreEnseignement }} {{ $classe->estModulaire() ? ($cyclesCohortes[$classe->id_cycle] ?? '').' '.$classe->promotion.' '.$classe->groupe : '' }}"
                                @if($classe->estModulaire()) data-filtre-cycle="{{ $classe->id_cycle }}" data-filtre-filiere="{{ $classe->id_filiere }}" data-filtre-promotion="{{ $classe->promotion }}" @endif>
                                <td class="fw-bold">{{ $classe->nom_classe }}</td>
                                @if(Auth::user()->droit === 'SupAdmin')
                                    <td>{{ $classe->classeOfficielle->nom_classe_officielle ?? __('classes.non_associee') }}</td>
                                @endif
                                <td>
                                    @if($classe->id_filiere)
                                        {{ $classe->filiere->nom_filiere ?? __('classes.filiere_supprimee') }}
                                    @elseif($classe->estLmd())
                                        {{ ($parcoursLmd ??= \App\Models\LmdParcours::withoutGlobalScopes()->whereIn('id_parcours', $classes->pluck('id_lmd_parcours')->filter()->unique())->pluck('nom', 'id_parcours'))[$classe->id_lmd_parcours] ?? 'Licence' }}
                                        — {{ \App\Http\Controllers\UniversiteController::NIVEAUX[(int) $classe->niveau_lmd] ?? '' }}
                                    @else
                                        {{ $classe->ordreEnseignement }}
                                    @endif
                                </td>
                                <td><span class="badge bg-light text-primary border border-primary-subtle rounded-pill">{{ $classe->effectif_annee }} {{ __('classes.students_suffix') }}</span></td>
                                <td class="text-center">
                                    <div class="dropdown">
                                        <a class="text-muted fs-5" href="#" data-bs-toggle="dropdown">
                                            <i class="bi bi-three-dots"></i>
                                        </a>
                                        <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 rounded-3">
                                            <li>
                                                @if($classe->estModulaire())
                                                    <a class="dropdown-item py-2" href="{{ route('modulaire.classe', $classe->id_classe) }}">
                                                        <i class="bi bi-list-check text-info me-2"></i>Modules et notes
                                                    </a>
                                                @elseif($classe->estLmd())
                                                    <a class="dropdown-item py-2" href="{{ route('classes.show', $classe->id_classe) }}">
                                                        <i class="bi bi-list-check text-info me-2"></i>Notes et résultats
                                                    </a>
                                                @else
                                                <a class="dropdown-item py-2" href="{{ route('classes.show', $classe->id_classe) }}">
                                                    <i class="bi bi-eye text-info me-2"></i>{{ __('classes.action_preview') }}
                                                </a>
                                                @endif
                                            </li>
                                            @if(auth()->user()->droit === 'SupAdmin' || auth()->user()->userHasPermission('classes_modification'))
                                                <li>
                                                    <a class="dropdown-item py-2" href="{{ route('classes.edit', $classe->id_classe) }}">
                                                        <i class="bi bi-pencil text-warning me-2"></i>{{ __('classes.action_edit') }}
                                                    </a>
                                                </li>
                                            @endif
                                            @if(auth()->user()->droit === 'SupAdmin' || auth()->user()->userHasPermission('classes_reinitialiser_eleves'))
                                                <li><hr class="dropdown-divider"></li>
                                                <li>
                                                    <form action="{{ route('classes.students.reset', $classe->id_classe) }}" method="POST" data-confirm-reset-class data-class-name="{{ $classe->nom_classe }}" data-student-count="{{ $classe->effectif_total }}">
                                                        @csrf
                                                        @method('DELETE')
                                                        <input type="hidden" name="confirmation_classe">
                                                        <button type="submit" class="dropdown-item py-2 text-danger" @disabled($classe->effectif_total === 0)>
                                                            <i class="bi bi-arrow-counterclockwise me-2"></i>Réinitialiser la classe
                                                        </button>
                                                    </form>
                                                </li>
                                            @endif
                                            @unless($classe->estModulaire() || $classe->estLmd())
                                            <li>
                                                <a class="dropdown-item py-2" href="{{ route('pedagogie.timetable', ['id_classe' => $classe->id_classe]) }}">
                                                    <i class="bi bi-calendar-plus text-primary me-2"></i>{{ __('classes.action_timetable') }}
                                                </a>
                                            </li>
                                            @if(auth()->user()->droit === 'SupAdmin' || auth()->user()->userHasAnyPermission(['bulletins_apercu', 'bulletins_generation', 'bulletins_génération', 'bulletins_pdf', 'bulletins_impression', 'bulletins_publication', 'generer_bulletins', 'générer_bulletins']))
                                                <li>
                                                    <a class="dropdown-item py-2" href="{{ route('pedagogie.bulletins.index', $classe->id_classe) }}">
                                                        <i class="bi bi-card-list text-primary me-2"></i>{{ __('classes.action_bulletins') }}
                                                    </a>
                                                </li>
                                            @endif
                                            @endunless
                                            @if(auth()->user()->droit === 'SupAdmin' || auth()->user()->userHasPermission('classes_supprimer'))
                                                <li><hr class="dropdown-divider"></li>
                                                <li>
                                                    <form action="{{ route('classes.destroy', $classe->id_classe) }}" method="POST" data-confirm-delete data-confirm-title="{{ __('classes.confirm_delete_title') }}" data-confirm-text="{{ __('classes.confirm_delete_text', ['nom' => $classe->nom_classe]) }}">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="dropdown-item py-2 text-danger">
                                                            <i class="bi bi-trash me-2"></i>{{ __('classes.action_delete') }}
                                                        </button>
                                                    </form>
                                                </li>
                                            @endif
                                        </ul>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ Auth::user()->droit === 'SupAdmin' ? 5 : 4 }}" class="text-center py-4 text-muted">{{ __('classes.empty') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <style>
        .bg-light-primary { background-color: rgba(var(--bs-primary-rgb), 0.1) !important; }
    </style>
@endsection

@php
    $classesIndexI18n = [
        'confirmDefault' => __('classes.swal_confirm_default'),
        'yesDelete' => __('classes.swal_yes_delete'),
        'cancel' => __('classes.cancel'),
    ];
@endphp

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const i18n = @json($classesIndexI18n);
            // Après l'enregistrement d'une classe : proposer la classe suivante avec les mêmes matières.
            const suivante = @json(session('classe_suivante'));
            if (suivante && window.Swal) {
                const remplacer = (texte) => texte.replace(':classe', suivante.nom).replace(':suivante', suivante.suivante);
                Swal.fire({
                    title: @json(__('classes.suite_question_titre')),
                    text: remplacer(@json(__('classes.suite_question'))),
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonText: remplacer(@json(__('classes.suite_oui'))),
                    cancelButtonText: @json(__('classes.suite_non')),
                    confirmButtonColor: getComputedStyle(document.documentElement).getPropertyValue('--theme-accent').trim() || '#198754',
                    reverseButtons: true,
                }).then(function (result) {
                    if (result.isConfirmed) {
                        window.location.href = @json(route('classes.create')) + '?depuis=' + encodeURIComponent(suivante.id);
                    }
                });
            }

            document.querySelectorAll('[data-confirm-delete]').forEach(function (form) {
                form.addEventListener('submit', function (event) {
                    event.preventDefault();
                    const title = form.dataset.confirmTitle || i18n.confirmDefault;
                    const text = form.dataset.confirmText || '';
                    if (!window.Swal) {
                        if (confirm(title)) form.submit();
                        return;
                    }
                    Swal.fire({
                        title,
                        text,
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonText: i18n.yesDelete,
                        cancelButtonText: i18n.cancel,
                        confirmButtonColor: '#dc3545',
                        cancelButtonColor: '#6c757d',
                    }).then(function (result) {
                        if (result.isConfirmed) form.submit();
                    });
                });
            });

            document.querySelectorAll('[data-confirm-reset-class]').forEach(function (form) {
                form.addEventListener('submit', function (event) {
                    event.preventDefault();
                    const className = form.dataset.className;
                    const studentCount = form.dataset.studentCount;
                    if (!window.Swal) {
                        if (prompt('Cette opération efface définitivement les élèves sans activité. Saisissez le nom exact de la classe « ' + className + ' » pour confirmer.') === className) {
                            form.querySelector('[name="confirmation_classe"]').value = className;
                            form.submit();
                        }
                        return;
                    }

                    Swal.fire({
                        title: 'Réinitialiser cette classe ?',
                        text: studentCount + ' élève(s) seront supprimés définitivement. L’opération sera refusée si des données métier existent pour l’un d’eux. Saisissez le nom exact de la classe pour confirmer.',
                        input: 'text',
                        inputPlaceholder: className,
                        showCancelButton: true,
                        confirmButtonText: 'Supprimer définitivement',
                        cancelButtonText: i18n.cancel,
                        confirmButtonColor: '#dc3545',
                        inputValidator: function (value) {
                            return value === className ? undefined : 'Le nom saisi ne correspond pas à la classe.';
                        },
                    }).then(function (result) {
                        if (!result.isConfirmed) return;
                        form.querySelector('[name="confirmation_classe"]').value = result.value;
                        form.submit();
                    });
                });
            });
        });
    </script>
@endpush
