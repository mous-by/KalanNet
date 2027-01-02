@extends('layouts.app')

@php
    $permissionsReadOnly = $permissionsReadOnly ?? false;
    $availableSchools = $availableSchools ?? collect();
    $schoolFilter = $schoolFilter ?? null;
    $connectedUser = Auth::user();
    $icons = [
        'dashboard' => 'bx-home-circle',
        'pedagogie_eleves_parents' => 'bx-group',
        'parents' => 'bx-user-voice',
        'pedagogie_enseignants' => 'bx-user',
        'emargements_presences' => 'bx-list-check',
        'classes_cours' => 'bx-buildings',
        'programmes' => 'bx-layer',
        'evaluations' => 'bx-check-square',
        'documents_officiels' => 'bx-file',
        'formation_modulaire' => 'bx-extension',
        'enseignement_superieur' => 'bx-book-reader',
        'finances' => 'bx-money',
        'finances_caisse' => 'bx-wallet',
        'finances_banques' => 'bx-building-house',
        'tenue_scolaire' => 'bx-closet',
        'abonnements' => 'bx-credit-card',
        'communications' => 'bx-message-square-detail',
        'configuration' => 'bx-shield-quarter',
        'configuration_ecole' => 'bx-cog',
        'dae_dcap' => 'bx-sitemap',
        'revendeurs' => 'bx-store',
    ];
    $totalPermissions = collect($groupedPermissions)->flatten(1)->count();
    $checkedVisibles = collect($groupedPermissions)->flatten(1)
        ->filter(fn ($permission) => in_array((int) $permission->id, $userPermissionIds ?? [], true) || in_array($permission->name, $userPermissionNames ?? [], true))
        ->count();
@endphp

@section('content')
    <div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
        <div class="breadcrumb-title pe-3">{{ __('configuration.title') }}</div>
        <div class="ps-3">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0 p-0">
                    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}"><i class="bx bx-home"></i></a></li>
                    <li class="breadcrumb-item"><a href="{{ route('configuration.utilisateurs') }}">{{ __('configuration.menu_utilisateurs') }}</a></li>
                    <li class="breadcrumb-item active" aria-current="page">{{ __('configuration.menu_permissions') }}</li>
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
                <div class="card theme-card shadow-sm mb-4">
                    <div class="card-header theme-header d-flex align-items-center justify-content-between flex-wrap gap-2">
                        <h5 class="mb-0 fw-bold">
                            <i class="bx bx-user-check me-2"></i>{{ __('configuration.up_assignation_title') }}
                        </h5>
                        <a href="{{ route('configuration.utilisateurs') }}" class="btn btn-light px-4">
                            <i class="bx bx-arrow-back me-2"></i>{{ __('configuration.uf_retour') }}
                        </a>
                    </div>
                    <div class="card-body">
                        <form method="GET" action="{{ route('configuration.utilisateurs.permissions.assigner') }}" id="selectUserPermissionForm">
                            <div class="row g-3 align-items-end">
                                @if($connectedUser->droit === 'SupAdmin')
                                    <div class="col-md-4">
                                        <label class="form-label fw-bold">{{ __('configuration.th_ecole') }}</label>
                                        <select name="idEcole" id="permission_school_id" class="form-select">
                                            <option value="">{{ __('configuration.ut_toutes_ecoles') }}</option>
                                            @foreach($availableSchools as $school)
                                                <option value="{{ $school->idEcole }}" @selected((int) $schoolFilter === (int) $school->idEcole)>{{ $school->nomEcole }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                @endif
                                <div class="{{ $connectedUser->droit === 'SupAdmin' ? 'col-md-4' : 'col-md-8' }}">
                                    <label class="form-label fw-bold">{{ __('configuration.menu_utilisateurs') }}</label>
                                    <select name="user_id" id="permission_user_id" class="form-select" required>
                                        <option value="">{{ __('configuration.up_choisir_utilisateur') }}</option>
                                        @foreach($availableUsers as $userItem)
                                            <option value="{{ $userItem->idUtilisateur }}" @selected(optional($utilisateur)->idUtilisateur === $userItem->idUtilisateur)>
                                                {{ $userItem->nomPrenom }} - {{ $userItem->droit ?? 'N/A' }} - {{ $userItem->ecole->nomEcole ?? $userItem->academie->nom_academie ?? $userItem->cap->nom_cap ?? __('configuration.ut_toutes_ecoles') }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label fw-bold">{{ __('configuration.up_filtrer_permissions') }}</label>
                                    <input type="text" id="permissionFilter" class="form-control" placeholder="{{ __('configuration.up_filtrer_permissions_placeholder') }}">
                                </div>
                            </div>
                        </form>

                        @if($utilisateur)
                            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mt-4 pt-3 border-top">
                                <div>
                                    <h4 class="fw-bold mb-1">{{ $utilisateur->nomPrenom }}</h4>
                                    <div class="text-muted">
                                        {{ $utilisateur->email ?? __('configuration.up_email_non_renseigne') }} - {{ $utilisateur->droit ?? __('configuration.up_droit_non_renseigne') }} - {{ $utilisateur->ecole->nomEcole ?? __('configuration.ut_toutes_ecoles') }}
                                    </div>
                                    @if($utilisateur->droit === 'SupAdmin')
                                        <div class="alert alert-info py-2 px-3 mt-3 mb-0">
                                            {{ __('configuration.up_supadmin_notice') }}
                                        </div>
                                    @elseif($permissionsReadOnly)
                                        <div class="alert alert-info py-2 px-3 mt-3 mb-0">
                                            {{ __('configuration.up_readonly_notice') }}
                                        </div>
                                    @endif
                                </div>
                                <div class="text-end">
                                    <span class="badge theme-icon-soft fs-6 px-3 py-2">{{ __('configuration.up_cochees_count', ['count' => $checkedVisibles, 'total' => $totalPermissions]) }}</span>
                                </div>
                            </div>
                        @endif
                    </div>
                </div>

                @if($utilisateur)
            <form method="POST" action="{{ route('configuration.utilisateurs.permissions.update', $utilisateur->idUtilisateur) }}">
                @csrf
                @method('PUT')

                <div class="card theme-card shadow-sm mb-4">
                    <div class="card-body">
                        @if($utilisateur->droit === 'Gestionnaire' && ($utilisateur->ecole?->typeEcole === 'Complexe Scolaire'))
                            <div class="mb-4 pb-3 border-bottom">
                                <h6 class="fw-bold mb-2">{{ __('configuration.up_ordres_geres_title') }}</h6>
                                <div class="row g-2">
                                    @foreach($complexeOrders as $orderKey => $orderLabel)
                                        <div class="col-md-6">
                                            <div class="form-check theme-permission-check">
                                                <input class="form-check-input" type="checkbox" name="managed_orders[]" value="{{ $orderKey }}" id="managed_permission_order_{{ $orderKey }}" @checked(in_array($orderKey, $utilisateur->managed_orders ?? [], true)) @disabled($permissionsReadOnly)>
                                                <label class="form-check-label" for="managed_permission_order_{{ $orderKey }}">{{ $orderLabel }}</label>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                                <small class="text-muted d-block mt-2">{{ __('configuration.up_ordres_geres_help') }}</small>
                                @error('managed_orders')
                                    <div class="text-danger small mt-2">{{ $message }}</div>
                                @enderror
                            </div>
                        @endif
                        <div class="d-flex flex-wrap gap-3 align-items-center justify-content-between">
                            <div>
                                <strong>{{ __('configuration.up_organisation_label') }}</strong>
                                {{ __('configuration.up_organisation_desc') }}
                            </div>
                            <div class="d-flex align-items-center gap-3">
                                <div class="form-check m-0">
                                    <input class="form-check-input" type="checkbox" id="select_all_permissions" @disabled($permissionsReadOnly)>
                                    <label class="form-check-label fw-bold" for="select_all_permissions">{{ __('configuration.up_tout_cocher') }}</label>
                                </div>
                                @unless($permissionsReadOnly)
                                    <button type="submit" class="btn btn-primary shadow-sm" style="background-color: var(--theme-accent) !important; border-color: var(--theme-accent) !important;">
                                        <i class="bx bx-save me-2"></i>{{ __('configuration.enregistrer') }}
                                    </button>
                                @endunless
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row g-3">
                    @foreach($groupedPermissions as $module => $permissions)
                        <div class="col-12">
                            <div class="card theme-card shadow-sm">
                                <div class="card-header theme-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                                    <div class="fw-bold">
                                        <i class="bx {{ $icons[$module] ?? 'bx-key' }} me-2"></i>
                                        {{ $permissions[0]->module_display ?? ucwords(str_replace('_', ' ', $module)) }}
                                        <span class="badge theme-header-badge ms-2">{{ count($permissions) }}</span>
                                    </div>
                                    <div class="form-check m-0">
                                        <input class="form-check-input module-checkbox" type="checkbox" id="module_{{ $module }}" data-module="{{ $module }}" @disabled($permissionsReadOnly)>
                                        <label class="form-check-label" for="module_{{ $module }}">{{ __('configuration.up_tout_le_module') }}</label>
                                    </div>
                                </div>
                                <div class="card-body">
                                    <div class="row g-2">
                                        @foreach($permissions as $permission)
                                            @php
                                                $checked = in_array((int) $permission->id, $userPermissionIds, true) || in_array($permission->name, $userPermissionNames, true);
                                                $inputId = 'perm_' . $permission->id;
                                            @endphp
                                            <div class="col-md-4 col-xl-3">
                                                <div class="form-check theme-permission-check">
                                                    <input class="form-check-input permission-checkbox" type="checkbox" name="permissions[]" value="{{ $permission->id }}" id="{{ $inputId }}" data-module="{{ $module }}" data-code="{{ $permission->name }}" @checked($checked) @disabled($permissionsReadOnly)>
                                                    <label class="form-check-label" for="{{ $inputId }}">
                                                        {{ ucfirst(str_replace('_', ' ', $permission->action)) }}
                                                    </label>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="text-end mt-4 mb-5 pb-5">
                    @unless($permissionsReadOnly)
                        <button type="submit" class="btn btn-primary px-5 shadow-sm" style="background-color: var(--theme-accent) !important; border-color: var(--theme-accent) !important;">
                            <i class="bx bx-save me-2"></i>{{ __('configuration.enregistrer') }}
                        </button>
                    @endunless
                </div>
            </form>
                @else
                    <div class="card theme-card shadow-sm">
                        <div class="card-body text-center py-5 text-muted">
                            <i class="bx bx-user-check d-block mb-3" style="font-size: 3rem;"></i>
                            {{ __('configuration.up_selectionnez_utilisateur') }}
                        </div>
                    </div>
                @endif
        </div>
    </div>

    <style>
        html[data-theme] .theme-header-badge {
            background-color: var(--accent-light) !important;
            border: 1px solid rgba(255,255,255,0.28);
            color: var(--text-on-accent) !important;
        }
        html[data-theme] .theme-permission-check {
            border: 1px solid var(--border-color);
            border-radius: 8px;
            padding: 10px 12px 10px 36px;
            min-height: 64px;
            background: var(--bg-card);
        }
        html[data-theme] .theme-permission-check:has(.form-check-input:checked) {
            background: var(--accent-light);
            border-color: var(--theme-accent);
        }
    </style>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const permissionBoxes = Array.from(document.querySelectorAll('.permission-checkbox'));
            const selectAll = document.getElementById('select_all_permissions');
            const moduleBoxes = Array.from(document.querySelectorAll('.module-checkbox'));
            const userSelect = document.getElementById('permission_user_id');
            const schoolSelect = document.getElementById('permission_school_id');

            userSelect?.addEventListener('change', function () {
                if (userSelect.value) {
                    document.getElementById('selectUserPermissionForm').submit();
                }
            });

            schoolSelect?.addEventListener('change', function () {
                if (userSelect) {
                    userSelect.value = '';
                }
                document.getElementById('selectUserPermissionForm').submit();
            });

            function normalize(value) {
                return String(value || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
            }


            function syncModule(module) {
                const items = permissionBoxes.filter((box) => box.dataset.module === module);
                const moduleBox = document.querySelector(`.module-checkbox[data-module="${module}"]`);
                if (!moduleBox || items.length === 0) return;
                const checkedCount = items.filter((box) => box.checked).length;
                moduleBox.checked = checkedCount === items.length;
                moduleBox.indeterminate = checkedCount > 0 && checkedCount < items.length;
            }

            function syncAll() {
                const checkedCount = permissionBoxes.filter((box) => box.checked).length;
                if (!selectAll) return;
                selectAll.checked = checkedCount === permissionBoxes.length;
                selectAll.indeterminate = checkedCount > 0 && checkedCount < permissionBoxes.length;
                moduleBoxes.forEach((box) => syncModule(box.dataset.module));
            }

            selectAll?.addEventListener('change', function () {
                permissionBoxes.forEach((box) => box.checked = selectAll.checked);
                syncAll();
            });

            moduleBoxes.forEach((box) => {
                box.addEventListener('change', function () {
                    permissionBoxes
                        .filter((permissionBox) => permissionBox.dataset.module === box.dataset.module)
                        .forEach((permissionBox) => permissionBox.checked = box.checked);
                    syncAll();
                });
            });

            permissionBoxes.forEach((box) => box.addEventListener('change', syncAll));
            syncAll();

            // Filtre des permissions : sur le libellé, le code et le nom du module ; seuls les blocs de modules se masquent.
            const filterInput = document.getElementById('permissionFilter');
            if (filterInput) {
                const modules = Array.from(document.querySelectorAll('.module-checkbox')).map((moduleBox) => {
                    const carte = moduleBox.closest('.card');
                    const titre = normalize(carte.querySelector('.card-header .fw-bold')?.textContent);
                    const cases = Array.from(carte.querySelectorAll('.permission-checkbox')).map((box) => ({
                        bloc: box.closest('[class*="col-"]'),
                        texte: normalize(box.closest('.theme-permission-check').textContent + ' ' + box.dataset.code),
                    }));
                    return { bloc: carte.parentElement, titre, cases };
                });
                const filtrer = () => {
                    const term = normalize(filterInput.value.trim());
                    modules.forEach((m) => {
                        const moduleEntier = term === '' || m.titre.includes(term);
                        let visibles = 0;
                        m.cases.forEach((c) => {
                            const voir = moduleEntier || c.texte.includes(term);
                            c.bloc.style.display = voir ? '' : 'none';
                            visibles += voir ? 1 : 0;
                        });
                        m.bloc.style.display = visibles ? '' : 'none';
                    });
                };
                filterInput.addEventListener('input', filtrer);
                // Entrée dans le filtre : ne recharge pas la page.
                filterInput.addEventListener('keydown', (e) => { if (e.key === 'Enter') e.preventDefault(); });
            }
        });
    </script>
@endsection
