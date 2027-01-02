@extends('layouts.app')

@php
    $isEdit = isset($utilisateur);
    $selectedType = old('type_utilisateur', $selectedType ?? 1);
    $formAction = $isEdit
        ? route('configuration.utilisateurs.update', $utilisateur->idUtilisateur)
        : route('configuration.utilisateurs.store');
@endphp

@section('content')
    <div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
        <div class="breadcrumb-title pe-3">{{ __('configuration.title') }}</div>
        <div class="ps-3">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0 p-0">
                    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}"><i class="bx bx-home"></i></a></li>
                    <li class="breadcrumb-item"><a href="{{ route('configuration.utilisateurs') }}">{{ __('configuration.menu_utilisateurs') }}</a></li>
                    <li class="breadcrumb-item active" aria-current="page">{{ $isEdit ? __('configuration.uf_breadcrumb_modification') : __('configuration.uf_breadcrumb_enregistrement') }}</li>
                </ol>
            </nav>
        </div>
    </div>

    @unless($isEdit)
        @include('partials.guide-vocal', ['variantes' => ['1' => 'compte_administrateur', '0' => 'compte_enseignant', '2' => 'compte_parent'], 'selon' => '.user-type-radio', 'defaut' => 'compte_administrateur'])
    @endunless

    @include('configuration.partials.flash')

    <div class="row g-4">
        <div class="col-12 col-lg-3">
            @include('configuration._menu')
        </div>
        <div class="col-12 col-lg-9">
            <div class="card theme-card shadow-sm">
                <div class="card-header theme-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <h5 class="mb-0 fw-bold">
                        <i class="bx {{ $isEdit ? 'bx-edit' : 'bx-user-plus' }} me-2"></i>{{ $isEdit ? __('configuration.uf_title_modification') : __('configuration.uf_title_enregistrement') }}
                    </h5>
                    <a href="{{ route('configuration.utilisateurs') }}" class="btn btn-light px-4">
                        <i class="bx bx-arrow-back me-2"></i>{{ __('configuration.uf_retour') }}
                    </a>
                </div>
                <div class="card-body">
                    <form method="POST" action="{{ $formAction }}">
                        @csrf
                        @if($isEdit)
                            @method('PUT')
                            <input type="hidden" name="type_utilisateur" value="{{ $selectedType }}">
                            @if($selectedType == 0)
                                <input type="hidden" name="id_enseignant" value="{{ old('id_enseignant', $utilisateur->id_enseignant) }}">
                            @elseif($selectedType == 2)
                                <input type="hidden" name="id_parent" value="{{ old('id_parent', $utilisateur->id_parent) }}">
                            @endif
                        @endif

                        <div class="mb-4">
                            <h6 class="text-center fw-bold">{{ __('configuration.uf_type_utilisateur') }}</h6>
                            <div class="border rounded-3 d-flex justify-content-center p-3 flex-wrap gap-3">
                                {{-- DAE et DCAP : comptes créés par le SupAdmin seulement (refusés aux autres). --}}
                                @foreach([
                                    1 => __('configuration.ut_tab_administrateurs'),
                                    0 => __('configuration.ut_tab_enseignants'),
                                    2 => __('configuration.ut_tab_parents'),
                                ] + ((Auth::user()->droit === 'SupAdmin' || $isEdit) ? [3 => 'DAE', 4 => 'DCAP'] : []) as $value => $label)
                                    <div class="form-check">
                                        <input type="radio" name="type_utilisateur" id="type_{{ $value }}" class="form-check-input user-type-radio" value="{{ $value }}" @checked((int) $selectedType === $value) @disabled($isEdit)>
                                        <label class="form-check-label" for="type_{{ $value }}">{{ $label }}</label>
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        <div class="row g-3">
                            <div class="col-md-4 js-field js-manual">
                                <label class="form-label">{{ __('configuration.ut_th_nom_prenom') }} <span class="text-danger">*</span></label>
                                <input type="text" name="nomPrenom" class="form-control" value="{{ old('nomPrenom', $utilisateur->nomPrenom ?? '') }}" placeholder="{{ __('configuration.ut_th_nom_prenom') }}">
                            </div>

                            <div class="col-md-4 js-field js-enseignant d-none">
                                <label class="form-label">{{ __('configuration.uf_enseignant_label') }} <span class="text-danger">*</span></label>
                                @unless($isEdit)
                                    <input type="search" class="form-control form-control-sm mb-2 js-recherche-personne" data-type="enseignant" data-cible="id_enseignant"
                                           placeholder="Rechercher : 2 lettres du nom ou début du téléphone" autocomplete="off">
                                @endunless
                                <select name="id_enseignant" id="id_enseignant" class="form-select" @disabled($isEdit) @unless($isEdit) data-sans-recherche @endunless>
                                    <option value="">{{ __('configuration.uf_choisir_enseignant') }}</option>
                                    @foreach($enseignants as $enseignant)
                                        <option value="{{ $enseignant->id_enseignant }}" data-email="{{ $enseignant->email_enseignant }}" data-contact="{{ $enseignant->telephone_enseignant }}" @selected(old('id_enseignant', $utilisateur->id_enseignant ?? null) == $enseignant->id_enseignant)>
                                            {{ strtoupper($enseignant->nom_prenom_enseignant) }}
                                        </option>
                                    @endforeach
                                </select>
                                @if(!$isEdit && app(\App\Services\Notifications\WhatsApp::class)->actif())
                                    <div class="form-check mt-2">
                                        <input type="hidden" name="envoyer_whatsapp" value="0">
                                        <input type="checkbox" class="form-check-input" name="envoyer_whatsapp" id="envoyer_whatsapp" value="1" @checked(old('envoyer_whatsapp', '1') === '1')>
                                        <label class="form-check-label small" for="envoyer_whatsapp"><i class="bi bi-whatsapp text-success me-1"></i>{{ __('securite.whatsapp_case') }}</label>
                                    </div>
                                @endif
                            </div>

                            <div class="col-md-4 js-field js-parent d-none">
                                <label class="form-label">{{ __('configuration.ut_tab_parents') }} <span class="text-danger">*</span></label>
                                @unless($isEdit)
                                    <input type="search" class="form-control form-control-sm mb-2 js-recherche-personne" data-type="parent" data-cible="id_parent"
                                           placeholder="Rechercher : 2 lettres du nom ou début du téléphone" autocomplete="off">
                                @endunless
                                <select name="id_parent" id="id_parent" class="form-select" @disabled($isEdit) @unless($isEdit) data-sans-recherche @endunless>
                                    <option value="">{{ __('configuration.uf_choisir_parent') }}</option>
                                    @foreach($parents as $parent)
                                        <option value="{{ $parent->id_parent }}" data-email="{{ $parent->email_parent }}" data-contact="{{ $parent->telephone_parent }}" @selected(old('id_parent', $utilisateur->id_parent ?? null) == $parent->id_parent)>
                                            {{ strtoupper($parent->nom_prenom_parent) }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="col-md-4 js-field js-manual">
                                <label class="form-label">{{ __('configuration.uf_email_label') }} <span class="text-danger">*</span></label>
                                <input type="email" id="email_utilisateurs" name="email" class="form-control" value="{{ old('email', $utilisateur->email ?? '') }}" placeholder="{{ __('configuration.uf_email_label') }}">
                            </div>
                            <div class="col-md-4 js-field js-manual">
                                <label class="form-label">{{ __('configuration.uf_contact_label') }} <span class="text-danger">*</span></label>
                                <input type="text" id="contact_utilisateur" name="telephone" class="form-control" value="{{ old('telephone', $utilisateur->telephone ?? '') }}" placeholder="{{ __('configuration.uf_contact_label') }}">
                            </div>
                            <div class="col-md-4 js-field js-manual">
                                <label class="form-label">{{ __('configuration.ut_th_genre') }} <span class="text-danger">*</span></label>
                                <select name="genre" class="form-select">
                                    <option value="feminin" @selected(old('genre', $utilisateur->genre ?? '') === 'feminin')>F</option>
                                    <option value="masculin" @selected(old('genre', $utilisateur->genre ?? '') === 'masculin')>M</option>
                                </select>
                            </div>
                            <div class="col-md-4 js-field js-manual">
                                <label class="form-label">{{ __('configuration.th_fonction') }}</label>
                                <input type="text" name="fonction" id="fonction" class="form-control" value="{{ old('fonction', $utilisateur->fonction ?? '') }}" placeholder="{{ __('configuration.th_fonction') }}">
                            </div>
                            @unless($isEdit)
                                <div class="col-12">
                                    <div class="alert alert-info py-2 small mb-0"><i class="bx bx-key me-1"></i>{{ __('securite.info_creation') }}</div>
                                </div>
                            @endunless

                            <div class="col-md-6 js-field js-dae d-none">
                                <label class="form-label">{{ __('configuration.menu_academies') }} <span class="text-danger">*</span></label>
                                <select name="id_academie" class="form-select">
                                    <option value="">{{ __('configuration.uf_choisir_academie') }}</option>
                                    @foreach($academies as $academie)
                                        <option value="{{ $academie->id_academie }}" @selected(old('id_academie', $utilisateur->id_academie ?? null) == $academie->id_academie)>{{ $academie->nom_academie }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6 js-field js-dcap d-none">
                                <label class="form-label">{{ __('configuration.menu_caps') }} <span class="text-danger">*</span></label>
                                <select name="id_cap" class="form-select">
                                    <option value="">{{ __('configuration.uf_choisir_cap') }}</option>
                                    @foreach($caps as $cap)
                                        <option value="{{ $cap->id_cap }}" @selected(old('id_cap', $utilisateur->id_cap ?? null) == $cap->id_cap)>{{ $cap->nom_cap }} - {{ $cap->academie->nom_academie ?? 'N/A' }}</option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="col-md-6 js-field js-admin">
                                <label class="form-label">{{ __('configuration.th_ecole') }}</label>
                                <select name="idEcole" class="form-select">
                                    <option value="">{{ __('configuration.uf_choisir_ecole') }}</option>
                                    @foreach($ecoles as $ecole)
                                        <option value="{{ $ecole->idEcole }}" data-type="{{ $ecole->typeEcole }}" @selected(old('idEcole', $utilisateur->idEcole ?? session('idEcole')) == $ecole->idEcole)>{{ $ecole->nomEcole }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6 js-field js-admin">
                                <label class="form-label">{{ __('configuration.uf_droit_label') }} <span class="text-danger">*</span></label>
                                <select name="droit" class="form-select">
                                    <option value="">{{ __('configuration.uf_choisir_droit') }}</option>
                                    @if(Auth::user()->droit === 'SupAdmin')
                                        <option value="SupAdmin" @selected(old('droit', $utilisateur->droit ?? '') === 'SupAdmin')>SupAdmin</option>
                                        <option value="Admin" @selected(old('droit', $utilisateur->droit ?? '') === 'Admin')>Admin</option>
                                    @endif
                                    <option value="Gestionnaire" @selected(old('droit', $utilisateur->droit ?? '') === 'Gestionnaire')>Gestionnaire</option>
                                </select>
                            </div>
                            <div class="col-12 js-field js-admin js-managed-orders d-none">
                                <label class="form-label fw-bold">{{ __('configuration.uf_ordres_a_gerer_label') }}</label>
                                <div class="border rounded-3 p-3">
                                    <div class="row g-2">
                                        @foreach($complexeOrders as $orderKey => $orderLabel)
                                            <div class="col-md-6">
                                                <div class="form-check">
                                                    <input class="form-check-input" type="checkbox" name="managed_orders[]" value="{{ $orderKey }}" id="managed_order_{{ $orderKey }}" @checked(in_array($orderKey, old('managed_orders', $utilisateur->managed_orders ?? []), true))>
                                                    <label class="form-check-label" for="managed_order_{{ $orderKey }}">{{ $orderLabel }}</label>
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                    <small class="text-muted d-block mt-2">{{ __('configuration.uf_ordres_help') }}</small>
                                    @error('managed_orders')
                                        <div class="text-danger small mt-2">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>
                        </div>

                        <div class="text-end mt-4">
                            <button type="submit" class="btn btn-primary px-5">{{ $isEdit ? __('configuration.enregistrer') : __('configuration.fil_envoyer') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const radios = document.querySelectorAll('.user-type-radio');
            const fields = document.querySelectorAll('.js-field');
            const schoolSelect = document.querySelector('select[name="idEcole"]');
            const droitSelect = document.querySelector('select[name="droit"]');
            const managedOrders = document.querySelector('.js-managed-orders');

            function setVisibility() {
                const type = Number(document.querySelector('.user-type-radio:checked')?.value || 1);
                fields.forEach((field) => field.classList.add('d-none'));

                if (type === 0) {
                    document.querySelectorAll('.js-enseignant').forEach((el) => el.classList.remove('d-none'));
                } else if (type === 2) {
                    document.querySelectorAll('.js-parent').forEach((el) => el.classList.remove('d-none'));
                } else {
                    document.querySelectorAll('.js-manual').forEach((el) => el.classList.remove('d-none'));
                    if (type === 3) {
                        document.querySelectorAll('.js-dae').forEach((el) => el.classList.remove('d-none'));
                        document.getElementById('fonction').value ||= 'DAE';
                    } else if (type === 4) {
                        document.querySelectorAll('.js-dcap').forEach((el) => el.classList.remove('d-none'));
                        document.getElementById('fonction').value ||= 'DCAP';
                    } else {
                        document.querySelectorAll('.js-admin').forEach((el) => el.classList.remove('d-none'));
                    }
                }

                syncManagedOrders();
            }

            function syncManagedOrders() {
                if (!managedOrders || !schoolSelect || !droitSelect) return;
                const type = Number(document.querySelector('.user-type-radio:checked')?.value || 1);
                const selectedSchoolType = schoolSelect.selectedOptions[0]?.dataset.type || '';
                const visible = type === 1 && droitSelect.value === 'Gestionnaire' && selectedSchoolType === 'Complexe Scolaire';
                managedOrders.classList.toggle('d-none', !visible);
                if (!visible) {
                    managedOrders.querySelectorAll('input[type="checkbox"]').forEach((box) => {
                        box.checked = false;
                    });
                }
            }

            function fillFromSelect(selectId) {
                const select = document.getElementById(selectId);
                if (!select) return;
                select.addEventListener('change', function () {
                    const option = select.selectedOptions[0];
                    document.getElementById('email_utilisateurs').value = option?.dataset.email || '';
                    document.getElementById('contact_utilisateur').value = option?.dataset.contact || '';
                });
            }

            radios.forEach((radio) => radio.addEventListener('change', setVisibility));
            schoolSelect?.addEventListener('change', syncManagedOrders);
            droitSelect?.addEventListener('change', syncManagedOrders);
            // Recherche à la frappe : la liste ne contient que les 20 fiches trouvées.
            // Adresse relative : la recherche part toujours vers le site affiché (localhost ou 127.0.0.1), avec la session.
            const urlRecherche = @json(route('configuration.utilisateurs.recherche-personnes', [], false));
            const remplirContact = function (email, contact) {
                document.getElementById('email_utilisateurs').value = email || '';
                document.getElementById('contact_utilisateur').value = contact || '';
            };
            const libelle = function (p) { return p.nom + (p.ecole ? ' — ' + p.ecole : '') + (p.contact ? ' (' + p.contact + ')' : ''); };
            document.querySelectorAll('.js-recherche-personne').forEach(function (champ) {
                const select = document.getElementById(champ.dataset.cible);
                const premiere = select.options[0].cloneNode(true);
                // Liste avec recherche (Select2) : on tape directement dans la liste, la recherche se fait sur le serveur.
                if (window.jQuery && jQuery.fn.select2) {
                    champ.classList.add('d-none');
                    jQuery(select).select2({
                        theme: 'bootstrap4', width: '100%', placeholder: premiere.textContent.trim(), allowClear: true,
                        minimumInputLength: 2, dropdownParent: jQuery(document.body),
                        language: {
                            inputTooShort: function () { return 'Tapez au moins 2 lettres du nom, ou le début du téléphone'; },
                            noResults: function () { return 'Aucune fiche trouvée'; },
                            searching: function () { return 'Recherche…'; },
                            errorLoading: function () { return 'Recherche impossible : rechargez la page (session expirée ?)'; }
                        },
                        ajax: {
                            url: urlRecherche, dataType: 'json', delay: 300,
                            headers: { 'X-Requested-With': 'XMLHttpRequest' },
                            data: function (params) {
                                const d = { type: champ.dataset.type, q: (params.term || '').trim() };
                                if (schoolSelect && schoolSelect.value) d.idEcole = schoolSelect.value;
                                return d;
                            },
                            processResults: function (liste) {
                                return { results: liste.map(function (p) { return { id: p.id, text: libelle(p), email: p.email, contact: p.contact }; }) };
                            }
                        }
                    }).on('select2:select', function (e) {
                        remplirContact(e.params.data.email, e.params.data.contact);
                    }).on('select2:clear', function () {
                        remplirContact('', '');
                    });
                    return;
                }
                let minuteur = null;
                let derniere = 0;
                champ.addEventListener('input', function () {
                    clearTimeout(minuteur);
                    const q = champ.value.trim();
                    if (q.length < 2) return;
                    minuteur = setTimeout(function () {
                        const numero = ++derniere;
                        const params = new URLSearchParams({ type: champ.dataset.type, q: q });
                        if (schoolSelect && schoolSelect.value) params.set('idEcole', schoolSelect.value);
                        fetch(urlRecherche + '?' + params, { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                            .then(function (r) {
                                if (!r.ok || !(r.headers.get('content-type') || '').includes('json')) throw new Error();
                                return r.json();
                            })
                            .then(function (liste) {
                                if (numero !== derniere) return; // une frappe plus récente est partie
                                select.replaceChildren(premiere.cloneNode(true));
                                select.options[0].textContent = liste.length ? (liste.length + ' fiche(s) trouvée(s) : choisissez') : 'Aucune fiche trouvée';
                                liste.forEach(function (p) {
                                    const o = new Option(libelle(p), p.id);
                                    o.dataset.email = p.email || '';
                                    o.dataset.contact = p.contact || '';
                                    select.add(o);
                                });
                                if (liste.length === 1) { select.selectedIndex = 1; select.dispatchEvent(new Event('change')); }
                            })
                            .catch(function () {
                                if (numero !== derniere) return;
                                select.replaceChildren(premiere.cloneNode(true));
                                select.options[0].textContent = 'Recherche impossible : rechargez la page (session expirée ?)';
                            });
                    }, 300);
                });
            });

            fillFromSelect('id_enseignant');
            fillFromSelect('id_parent');
            setVisibility();
        });
    </script>
@endsection
