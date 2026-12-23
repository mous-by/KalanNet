@extends('layouts.app')

@php
    $connectedUser = Auth::user();
    $administrateurs = $utilisateurs->filter(fn ($u) => empty($u->id_enseignant) && empty($u->id_parent) && !in_array($u->droit, ['DAE', 'DCAP', 'revendeur'], true));
    $revendeursUsers = $utilisateurs->filter(fn ($u) => $u->droit === 'revendeur');
    $enseignants = $utilisateurs->filter(fn ($u) => !empty($u->id_enseignant));
    $parents = $utilisateurs->filter(fn ($u) => !empty($u->id_parent));
    $daeUsers = $utilisateurs->filter(fn ($u) => $u->droit === 'DAE');
    $dcapUsers = $utilisateurs->filter(fn ($u) => $u->droit === 'DCAP');

    $tabs = [
        'administrateurs' => [
            'label' => __('configuration.ut_tab_administrateurs'),
            'permission' => 'administrateur_tabsConfig',
            'users' => $administrateurs,
        ],
        'enseignants' => [
            'label' => __('configuration.ut_tab_enseignants'),
            'permission' => 'enseignants_tabsConfig',
            'users' => $enseignants,
        ],
        'parents' => [
            'label' => __('configuration.ut_tab_parents'),
            'permission' => 'parents_tabsConfig',
            'users' => $parents,
        ],
        'dae' => [
            'label' => 'DAE',
            'permission' => 'dae_apercu',
            'users' => $daeUsers,
        ],
        'dcap' => [
            'label' => 'DCAP',
            'permission' => 'dcap_apercu',
            'users' => $dcapUsers,
        ],
        // Visible par le SupAdmin seulement (aucune permission ne l'ouvre).
        'revendeurs' => [
            'label' => __('configuration.menu_revendeurs'),
            'permission' => null,
            'users' => $revendeursUsers,
        ],
    ];

    $visibleTabs = collect($tabs)->filter(function ($tab, $key) use ($connectedUser) {
        if ($connectedUser->droit === 'SupAdmin') {
            return true;
        }

        if ($connectedUser->droit === 'Admin') {
            return in_array($key, ['administrateurs', 'enseignants', 'parents'], true);
        }

        return $tab['permission'] !== null && $connectedUser->userHasPermission($tab['permission']);
    });
    if ($visibleTabs->isEmpty()) {
        $visibleTabs = collect(['administrateurs' => $tabs['administrateurs']]);
    }
    $activeTab = in_array(request('tab'), $visibleTabs->keys()->all(), true) ? request('tab') : $visibleTabs->keys()->first();

    // 50 comptes par page et par onglet : la liste entière (des milliers de comptes pour le SupAdmin)
    // faisait une page de plusieurs mégaoctets, longue à afficher.
    $parPage = 50;
    $visibleTabs = $visibleTabs->map(function ($tab, $key) use ($parPage) {
        $nomPage = 'page_'.$key;
        $page = max(1, (int) request($nomPage, 1));
        $tab['total'] = $tab['users']->count();
        $tab['users'] = (new \Illuminate\Pagination\LengthAwarePaginator(
            $tab['users']->values()->forPage($page, $parPage), $tab['total'], $parPage, $page,
            ['path' => request()->url(), 'pageName' => $nomPage]
        ))->withQueryString()->appends('tab', $key);

        return $tab;
    });

    $canSeeDaeActions = $connectedUser->droit === 'SupAdmin' || $connectedUser->userHasPermission('dae_voiraction');
    $canSeeDcapActions = $connectedUser->droit === 'SupAdmin' || $connectedUser->userHasPermission('dcap_voiraction');
    $canAssignPermissions = in_array($connectedUser->droit, ['SupAdmin', 'Admin'], true)
        || $connectedUser->userHasAnyPermission(['permissions_assigner', 'permission_assigner']);
@endphp

@section('content')
    <div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
        <div class="breadcrumb-title pe-3">{{ __('configuration.title') }}</div>
        <div class="ps-3">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0 p-0">
                    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}"><i class="bx bx-home"></i></a></li>
                    <li class="breadcrumb-item"><a href="{{ route('configuration.index') }}">{{ __('configuration.menu_apercu') }}</a></li>
                    <li class="breadcrumb-item active" aria-current="page">{{ __('configuration.menu_utilisateurs') }}</li>
                </ol>
            </nav>
        </div>
    </div>

    @include('configuration.partials.flash')

    <div class="row g-4">
        <div class="col-12 col-lg-3">
            @include('configuration._menu')
        </div>
        <div class="col-12 col-lg-9">
            <div class="card theme-card shadow-sm">
                <div class="card-header theme-header d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <h5 class="mb-0 fw-bold"><i class="bx bx-group me-2"></i>{{ __('configuration.ut_liste_title') }}
                        @if($connectedUser->droit === 'SupAdmin' && !session()->has('assistance'))
                            <a href="{{ route('assistance.journal') }}" class="btn btn-link btn-sm fw-normal ms-2 p-0"><i class="bx bx-history me-1"></i>{{ __('assistance.journal') }}</a>
                        @endif
                    </h5>
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <form action="{{ route('configuration.utilisateurs') }}" method="GET" data-auto-filter="true">
                            <div class="d-flex flex-wrap gap-2">
                                <input type="text" name="search" class="form-control" placeholder="{{ __('configuration.ut_search_placeholder') }}" value="{{ request('search') }}" style="max-width: 220px;">
                                @if($connectedUser->droit === 'SupAdmin')
                                    <select name="idEcole" class="form-select" style="max-width: 260px;">
                                        <option value="">{{ __('configuration.ut_toutes_ecoles') }}</option>
                                        @foreach($availableSchools as $school)
                                            <option value="{{ $school->idEcole }}" @selected((int) $schoolFilter === (int) $school->idEcole)>{{ $school->nomEcole }}</option>
                                        @endforeach
                                    </select>
                                @endif
                            </div>
                        </form>
                        @if(in_array($connectedUser->droit, ['SupAdmin', 'Admin'], true) || $connectedUser->userHasPermission('utilisateurs_creation'))
                            <a href="{{ route('configuration.utilisateurs.create') }}"
                               class="btn btn-sm d-flex align-items-center gap-1 shadow-sm text-white"
                               style="background-color: var(--theme-accent) !important; color: var(--text-on-accent) !important; border: none;">
                                <i class="bi bi-plus-lg"></i>
                                <span>{{ __('configuration.ajouter') }}</span>
                            </a>
                        @endif
                    </div>
                </div>
                <div class="card-body">
                    <ul class="nav nav-tabs mb-3" role="tablist">
                        @foreach($visibleTabs as $key => $tab)
                            <li class="nav-item" role="presentation">
                                <button class="nav-link {{ $key === $activeTab ? 'active theme-pill-active' : '' }}" id="{{ $key }}-tab" data-bs-toggle="tab" data-bs-target="#{{ $key }}" type="button" role="tab">
                                    {{ $tab['label'] }}
                                    <span class="badge theme-icon-soft ms-1">{{ $tab['total'] }}</span>
                                </button>
                            </li>
                        @endforeach
                    </ul>

                    <div class="tab-content">
                        @foreach($visibleTabs as $key => $tab)
                            <div class="tab-pane fade {{ $key === $activeTab ? 'show active' : '' }}" id="{{ $key }}" role="tabpanel">
                                @if($key === 'dae')
                                    @include('configuration.partials.users-table', [
                                        'users' => $tab['users'],
                                        'columns' => ['name', 'email', 'fonction', 'telephone', 'academie'],
                                        'showActions' => $canSeeDaeActions || $canAssignPermissions,
                                        'permissionAllowed' => $canAssignPermissions || $connectedUser->userHasPermission('dae_permission'),
                                        'editAllowed' => $connectedUser->droit === 'SupAdmin' || $connectedUser->userHasPermission('utilisateurs_modification'),
                                        'statusAllowed' => $connectedUser->droit === 'SupAdmin' || $connectedUser->userHasPermission('dae_activer'),
                                        'deleteAllowed' => $connectedUser->droit === 'SupAdmin' || $connectedUser->userHasPermission('utilisateurs_supprimer'),
                                    ])
                                @elseif($key === 'dcap')
                                    @include('configuration.partials.users-table', [
                                        'users' => $tab['users'],
                                        'columns' => ['name', 'email', 'fonction', 'telephone', 'cap'],
                                        'showActions' => $canSeeDcapActions || $canAssignPermissions,
                                        'permissionAllowed' => $canAssignPermissions || $connectedUser->userHasPermission('dcap_permission'),
                                        'editAllowed' => $connectedUser->droit === 'SupAdmin' || $connectedUser->userHasPermission('utilisateurs_modification'),
                                        'statusAllowed' => $connectedUser->droit === 'SupAdmin' || $connectedUser->userHasPermission('dcap_activer'),
                                        'deleteAllowed' => $connectedUser->droit === 'SupAdmin' || $connectedUser->userHasPermission('utilisateurs_supprimer'),
                                    ])
                                @elseif($key === 'revendeurs')
                                    <div class="alert alert-info py-2 small">{{ __('configuration.revendeur_modifier_ici') }}</div>
                                    @include('configuration.partials.users-table', [
                                        'users' => $tab['users'],
                                        'columns' => ['name', 'email', 'telephone'],
                                        'showActions' => true,
                                        'permissionAllowed' => false,
                                        'editAllowed' => true,
                                        'statusAllowed' => false,
                                        'deleteAllowed' => false,
                                    ])
                                @elseif($key === 'enseignants' || $key === 'parents')
                                    @include('configuration.partials.users-table', [
                                        'users' => $tab['users'],
                                        'columns' => ['name', 'email', 'ecole', 'telephone'],
                                        'showActions' => true,
                                        'permissionAllowed' => $canAssignPermissions,
                                        'editAllowed' => in_array($connectedUser->droit, ['SupAdmin', 'Admin'], true) || $connectedUser->userHasPermission('utilisateurs_modification'),
                                        'statusAllowed' => $connectedUser->droit === 'SupAdmin' || $connectedUser->droit === 'Admin',
                                        'deleteAllowed' => $connectedUser->droit === 'SupAdmin' || $connectedUser->userHasPermission('utilisateurs_supprimer'),
                                    ])
                                @else
                                    @include('configuration.partials.users-table', [
                                        'users' => $tab['users'],
                                        'columns' => ['name', 'email', 'ecole', 'fonction', 'genre', 'telephone'],
                                        'showActions' => true,
                                        'permissionAllowed' => $canAssignPermissions,
                                        'editAllowed' => in_array($connectedUser->droit, ['SupAdmin', 'Admin'], true) || $connectedUser->userHasPermission('utilisateurs_modification'),
                                        'statusAllowed' => $connectedUser->droit === 'SupAdmin' || $connectedUser->droit === 'Admin',
                                        'deleteAllowed' => $connectedUser->droit === 'SupAdmin' || $connectedUser->userHasPermission('utilisateurs_supprimer'),
                                    ])
                                @endif
                                @if($tab['users']->hasPages())
                                    <div class="mt-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
                                        <span class="small text-muted">{{ $tab['users']->firstItem() }} à {{ $tab['users']->lastItem() }} sur {{ $tab['total'] }}</span>
                                        {{ $tab['users']->links() }}
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const i18nConfirmDeleteTitle = @json(__('configuration.ut_confirm_delete_title'));
            const i18nOuiSupprimer = @json(__('configuration.ut_oui_supprimer'));
            const i18nAnnuler = @json(__('configuration.annuler'));

            document.querySelectorAll('select[name="idEcole"]').forEach(function (select) {
                select.addEventListener('change', function () {
                    select.closest('form')?.submit();
                });
            });

            // Réinitialisation du mot de passe : confirmation SweetAlert.
            document.querySelectorAll('[data-confirm-reset]').forEach(function (form) {
                form.addEventListener('submit', function (event) {
                    event.preventDefault();
                    if (!window.Swal) {
                        if (confirm(form.dataset.confirmTitle)) form.submit();
                        return;
                    }
                    Swal.fire({
                        title: form.dataset.confirmTitle,
                        text: form.dataset.confirmText,
                        icon: 'question',
                        showCancelButton: true,
                        confirmButtonText: @json(__('securite.reinitialiser_bouton')),
                        cancelButtonText: i18nAnnuler,
                        confirmButtonColor: '#0d6efd',
                        cancelButtonColor: '#6c757d',
                    }).then(result => {
                        if (result.isConfirmed) form.submit();
                    });
                });
            });

            document.querySelectorAll('[data-confirm-delete]').forEach(function (form) {
                form.addEventListener('submit', function (event) {
                    event.preventDefault();
                    const title = form.dataset.confirmTitle || i18nConfirmDeleteTitle;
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
                        confirmButtonText: i18nOuiSupprimer,
                        cancelButtonText: i18nAnnuler,
                        confirmButtonColor: '#dc3545',
                        cancelButtonColor: '#6c757d',
                    }).then(result => {
                        if (result.isConfirmed) form.submit();
                    });
                });
            });
        });
    </script>
@endpush
