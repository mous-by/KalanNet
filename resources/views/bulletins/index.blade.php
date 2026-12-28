@extends('layouts.app')

@section('content')
    <div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
        <a href="{{ route('pedagogie.bulletins.classes') }}" class="btn btn-primary rounded-circle p-2 me-3" title="{{ __('bulletins.back_tooltip') }}">
            <i class="bi bi-arrow-left"></i>
        </a>
        <div class="breadcrumb-title pe-3">{{ __('bulletins.title') }}</div>
        <div class="ps-3">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0 p-0">
                    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}"><i class="bi bi-house-door"></i></a></li>
                    <li class="breadcrumb-item"><a href="{{ route('classes.index') }}">{{ __('classes.title') }}</a></li>
                    <li class="breadcrumb-item active" aria-current="page">{{ $classe->nom_classe }}</li>
                </ol>
            </nav>
        </div>
    </div>

    @include('partials.guide-vocal', ['guide' => 'bulletins'])

    @if(session('error'))
        <div class="alert alert-danger border-0 border-start border-danger border-4">{{ session('error') }}</div>
    @endif
    @if(session('success'))
        <div class="alert alert-success border-0 border-start border-success border-4">{{ session('success') }}</div>
    @endif

    <div class="card theme-card shadow-sm mb-4">
        <div class="card-header theme-header">
            <h5 class="mb-0 fw-bold">{{ __('bulletins.bulletins_list_title', ['classe' => $classe->nom_classe]) }}</h5>
        </div>
        <div class="card-body">
            @php
                $moisLabels = [
                    1 => __('bulletins.month_1'), 2 => __('bulletins.month_2'), 3 => __('bulletins.month_3'),
                    4 => __('bulletins.month_4'), 5 => __('bulletins.month_5'), 6 => __('bulletins.month_6'),
                    7 => __('bulletins.month_7'), 8 => __('bulletins.month_8'), 9 => __('bulletins.month_9'),
                    10 => __('bulletins.month_10'), 11 => __('bulletins.month_11'), 12 => __('bulletins.month_12'),
                ];
            @endphp
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">{{ __('bulletins.mode_label') }}</label>
                    <select class="form-select" id="periode_mode">
                        <option value="trimestre">{{ __('bulletins.mode_trimestriel') }}</option>
                        <option value="mois">{{ __('bulletins.mode_mensuel') }}</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">{{ __('eleves.label_annee') }}</label>
                    <select class="form-select" id="id_annee">
                        <option value="">{{ __('bulletins.select_annee') }}</option>
                        @foreach($annees as $annee)
                            <option value="{{ $annee->id_anneeScolaire }}">{{ $annee->annee }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4 trimestre-field">
                    <label class="form-label">{{ __('bulletins.periode_label') }}</label>
                    <select class="form-select" id="id_trimestre">
                        <option value="">{{ __('bulletins.select_periode') }}</option>
                        @foreach($trimestres as $trimestre)
                            <option value="{{ $trimestre->id_trimestre }}">{{ $trimestre->nom_trimestre }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4 mois-field">
                    <label class="form-label">{{ __('bulletins.mois_label') }}</label>
                    <select class="form-select" id="mois">
                        <option value="">{{ __('bulletins.select_mois') }}</option>
                        @foreach($moisOptions as $value => $label)
                            <option value="{{ $value }}">{{ $moisLabels[$value] ?? $label }}</option>
                        @endforeach
                    </select>
                    {{-- Compositions mensuelles : la moyenne annuelle s'imprime sur demande (fin d'année). --}}
                    <div class="form-check mt-2">
                        <input class="form-check-input" type="checkbox" id="fin_annee">
                        <label class="form-check-label small" for="fin_annee">{{ __('bulletins.fin_annee_label') }}</label>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card theme-card shadow-sm mb-4" id="modele-bulletin-card">
        <div class="card-header theme-header d-flex align-items-center justify-content-between flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-bold">{{ __('bulletins.modele_title') }}</h5>
                <small class="opacity-75">{{ __('bulletins.modele_desc') }}</small>
            </div>
        </div>
        <div class="card-body">
            <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-3 g-3">
                @foreach($modeles as $code => $infos)
                    <div class="col">
                        <label class="modele-tuile h-100 {{ $code === $modeleActuel ? 'is-selected' : '' }}" data-modele="{{ $code }}">
                            <input type="radio" name="modele_bulletin" value="{{ $code }}" class="visually-hidden" @checked($code === $modeleActuel)>
                            <div class="mini mini-{{ $code }} {{ ($infos['orientation'] ?? '') === 'landscape' ? 'mini-paysage' : 'mini-'.strtolower($infos['format']) }}" aria-hidden="true">
                                @include('bulletins.partials.miniature', ['code' => $code])
                            </div>
                            <div class="d-flex align-items-center justify-content-between gap-2 mt-2">
                                <span class="fw-bold">{{ $infos['nom'] }}</span>
                                <span class="format-badge {{ $infos['format'] === 'A4' ? 'is-a4' : '' }}">{{ ($infos['orientation'] ?? '') === 'landscape' ? __('bulletins.modele_a4_paysage') : ($infos['format'] === 'A4' ? __('bulletins.modele_a4') : __('bulletins.modele_a5')) }}</span>
                            </div>
                            <p class="small text-muted mb-2 mt-1">{{ $infos['description'] }}</p>
                            @if(\App\Support\ModelesBulletin::demiPage($code) && isset(\App\Support\ModelesBulletin::EQUIVALENT_A4[$code]) && $nbMatieres > \App\Support\ModelesBulletin::MAX_MATIERES_A5)
                                <p class="small text-warning-emphasis mb-2"><i class="bi bi-exclamation-triangle me-1"></i>{{ __('bulletins.modele_trop_matieres', ['count' => $nbMatieres, 'a4' => $modeles[\App\Support\ModelesBulletin::EQUIVALENT_A4[$code]]['nom']]) }}</p>
                            @endif
                            @if($infos['calcul'] === 'domaines')
                                <p class="small text-muted mb-2"><i class="bi bi-diagram-3 me-1"></i>{{ __('bulletins.modele_domaines_info') }}</p>
                            @endif
                            <div class="d-flex align-items-center justify-content-between mt-auto">
                                <span class="small fw-semibold text-success modele-coche"><i class="bi bi-check-circle-fill me-1"></i>{{ __('bulletins.modele_choisi') }}</span>
                                <button type="button" class="btn btn-sm btn-outline-secondary ms-auto modele-apercu" data-modele="{{ $code }}">
                                    <i class="bi bi-eye me-1"></i>{{ __('bulletins.modele_apercu') }}
                                </button>
                            </div>
                        </label>
                    </div>
                @endforeach
            </div>
            <div class="small text-success mt-2 d-none" id="modele-enregistre"><i class="bi bi-check2 me-1"></i>{{ __('bulletins.modele_enregistre') }}</div>
        </div>
    </div>

    <div class="modal fade" id="apercuModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">{{ __('bulletins.apercu_titre') }} · <span id="apercu-nom"></span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-0" style="height: 78vh;">
                    <iframe id="apercu-iframe" title="{{ __('bulletins.apercu_titre') }}" style="width:100%; height:100%; border:0;"></iframe>
                </div>
            </div>
        </div>
    </div>

    <div class="card theme-card shadow-sm">
        <div class="card-header theme-header d-flex align-items-center justify-content-between flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-bold">{{ __('bulletins.available_bulletins_title') }}</h5>
                <small class="opacity-75">{{ __('bulletins.available_bulletins_desc') }}</small>
            </div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <span class="badge bg-light text-dark border" id="selected-bulletins-count">{{ __('bulletins.selection_count', ['count' => 0]) }}</span>
                <button type="button" class="btn theme-action-btn px-4" id="print-selected-bulletins" disabled>
                    <span class="spinner-border spinner-border-sm me-2 d-none" role="status" aria-hidden="true"></span>
                    <i class="bi bi-printer me-2"></i><span class="btn-label">{{ __('bulletins.print_selection_button') }}</span>
                </button>
                <button type="button" class="btn theme-outline-btn px-4" id="print-all-bulletins" disabled>
                    <span class="spinner-border spinner-border-sm me-2 d-none" role="status" aria-hidden="true"></span>
                    <i class="bi bi-files me-2"></i><span class="btn-label">{{ __('bulletins.print_all_button') }}</span>
                </button>
                <button type="button" class="btn theme-outline-btn px-4" id="tableau-notes" disabled title="Toute la classe sur une feuille A4 en paysage, par ordre de mérite">
                    <i class="bi bi-table me-2"></i><span class="btn-label">Tableau des notes (1 feuille)</span>
                </button>
                @if(auth()->user()->droit === 'SupAdmin' || auth()->user()->userHasPermission('bulletins_publication'))
                    <button type="button" class="btn btn-success px-4" id="publish-bulletins" disabled>
                        <i class="bi bi-check2-circle me-2"></i>{{ __('bulletins.publish_button') }}
                    </button>
                    <button type="button" class="btn btn-outline-secondary px-4" id="unpublish-bulletins" disabled>
                        <i class="bi bi-eye-slash me-2"></i>{{ __('bulletins.unpublish_button') }}
                    </button>
                @endif
            </div>
        </div>
        <div class="card-body">
            <form id="publish-bulletins-form" method="POST" action="{{ route('pedagogie.bulletins.publish', $classe->id_classe) }}" class="d-none">
                @csrf
                <input type="hidden" name="id_annee" class="publish-id-annee">
                <input type="hidden" name="id_trimestre" class="publish-id-trimestre">
                <input type="hidden" name="mois" class="publish-mois">
            </form>
            <form id="unpublish-bulletins-form" method="POST" action="{{ route('pedagogie.bulletins.unpublish', $classe->id_classe) }}" class="d-none">
                @csrf
                @method('DELETE')
                <input type="hidden" name="id_annee" class="publish-id-annee">
                <input type="hidden" name="id_trimestre" class="publish-id-trimestre">
                <input type="hidden" name="mois" class="publish-mois">
            </form>
            <div class="table-responsive">
                <table class="table table-striped table-bordered align-middle">
                    <thead>
                        <tr>
                            <th class="text-center" style="width: 48px;">
                                <input type="checkbox" class="form-check-input" id="select-all-bulletins" aria-label="{{ __('bulletins.select_all_aria') }}" disabled>
                            </th>
                            <th>{{ __('eleves.label_matricule') }}</th>
                            <th>{{ __('bulletins.th_nom_prenom') }}</th>
                            <th>{{ __('eleves.label_genre') }}</th>
                            <th>{{ __('bulletins.th_moyenne') }}</th>
                            <th>{{ __('bulletins.th_rang') }}</th>
                            <th class="text-center">{{ __('classes.th_action') }}</th>
                        </tr>
                    </thead>
                    <tbody id="bulletins-body">
                        <tr><td colspan="7" class="text-center py-4 text-muted">{{ __('bulletins.select_year_period_prompt') }}</td></tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    @php
        $bulletinsI18n = [
            'locale' => app()->getLocale(),
            'selectYearPeriodPrompt' => __('bulletins.select_year_period_prompt'),
            'loadingBulletins' => __('bulletins.loading_bulletins'),
            'loadError' => __('bulletins.load_error'),
            'emptyBulletinsPeriod' => __('bulletins.empty_bulletins_period'),
            'loadErrorDetailed' => __('bulletins.load_error_detailed'),
            'selectThisAria' => __('bulletins.select_this_aria'),
            'selectionCount' => __('bulletins.selection_count'),
            'exaequoSuffix' => __('bulletins.exaequo_suffix'),
            'apercuChoisirPeriode' => __('bulletins.apercu_choisir_periode'),
            'apercuAucunEleve' => __('bulletins.apercu_aucun_eleve'),
            'notesEnAttente' => __('bulletins.notes_en_attente'),
            'modeles' => collect($modeles)->map(fn ($m) => $m['nom']),
        ];
    @endphp
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const i18n = @json($bulletinsI18n);
            const ordre = @json($classe->ordreEnseignement);
            const periodeMode = document.getElementById('periode_mode');
            const annee = document.getElementById('id_annee');
            const trimestre = document.getElementById('id_trimestre');
            const mois = document.getElementById('mois');
            const body = document.getElementById('bulletins-body');
            const trimestreField = document.querySelector('.trimestre-field');
            const moisField = document.querySelector('.mois-field');
            const finAnnee = document.getElementById('fin_annee');
            const selectAll = document.getElementById('select-all-bulletins');
            const printSelected = document.getElementById('print-selected-bulletins');
            const printAll = document.getElementById('print-all-bulletins');
            const tableauNotes = document.getElementById('tableau-notes');
            const selectedCount = document.getElementById('selected-bulletins-count');
            const publishButton = document.getElementById('publish-bulletins');
            const unpublishButton = document.getElementById('unpublish-bulletins');
            const publishForm = document.getElementById('publish-bulletins-form');
            const unpublishForm = document.getElementById('unpublish-bulletins-form');

            let premierEleve = null;
            let messageVide = null;
            const reglagesUrl = "{{ route('pedagogie.bulletins.reglages', $classe->id_classe) }}";
            const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '{{ csrf_token() }}';
            const enregistre = document.getElementById('modele-enregistre');

            function avertir(message, icone) {
                if (window.Swal) {
                    Swal.fire({
                        text: message,
                        icon: icone,
                        confirmButtonText: 'OK',
                        confirmButtonColor: getComputedStyle(document.documentElement).getPropertyValue('--theme-accent').trim() || '#198754',
                    });
                } else {
                    alert(message);
                }
            }

            function modeleChoisi() {
                return document.querySelector('input[name="modele_bulletin"]:checked')?.value;
            }

            function enregistrerReglages() {
                fetch(reglagesUrl, {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf},
                    body: JSON.stringify({modele_bulletin: modeleChoisi()}),
                }).then(response => {
                    if (!response.ok) throw new Error();
                    enregistre.classList.remove('d-none');
                    setTimeout(() => enregistre.classList.add('d-none'), 2500);
                    // Les modèles par domaines ou principales / secondaires changent les moyennes et les rangs.
                    loadBulletins();
                }).catch(() => avertir(i18n.loadError, 'error'));
            }

            document.querySelectorAll('.modele-tuile').forEach(tuile => {
                tuile.addEventListener('click', event => {
                    if (event.target.closest('.modele-apercu')) return;
                    const radio = tuile.querySelector('input');
                    if (radio.checked) return;
                    radio.checked = true;
                    document.querySelectorAll('.modele-tuile').forEach(t => t.classList.toggle('is-selected', t === tuile));
                    enregistrerReglages();
                });
            });

            document.querySelectorAll('.modele-apercu').forEach(bouton => {
                bouton.addEventListener('click', event => {
                    event.preventDefault();
                    event.stopPropagation();
                    const mode = periodeMode.value;
                    if (!annee.value || (mode === 'mois' ? !mois.value : !trimestre.value)) {
                        avertir(i18n.apercuChoisirPeriode, 'info');
                        return;
                    }
                    if (!premierEleve) {
                        avertir(messageVide || i18n.apercuAucunEleve, 'info');
                        return;
                    }
                    const params = new URLSearchParams({id_annee: annee.value, modele: bouton.dataset.modele});
                    if (mode === 'mois') params.set('mois', mois.value);
                    if (mode === 'mois' && finAnnee.checked) params.set('fin_annee', '1');
                    else params.set('id_trimestre', trimestre.value);
                    document.getElementById('apercu-nom').textContent = i18n.modeles[bouton.dataset.modele] || '';
                    document.getElementById('apercu-iframe').src = "{{ url('/pedagogie/bulletins') }}/" + premierEleve + '/download?' + params.toString();
                    bootstrap.Modal.getOrCreateInstance(document.getElementById('apercuModal')).show();
                });
            });
            document.getElementById('apercuModal').addEventListener('hidden.bs.modal', () => {
                document.getElementById('apercu-iframe').src = 'about:blank';
            });

            if (ordre === 'fondamentale1') {
                periodeMode.value = 'mois';
            }
            updatePeriodFields();

            function ordinalSuffix(n) {
                if (i18n.locale === 'en') {
                    if (n % 10 === 1 && n % 100 !== 11) return 'st';
                    if (n % 10 === 2 && n % 100 !== 12) return 'nd';
                    if (n % 10 === 3 && n % 100 !== 13) return 'rd';
                    return 'th';
                }
                if (i18n.locale === 'ar') return '';
                return n === 1 ? 'er' : 'e';
            }

            function rangLabel(row) {
                const suffix = row.rang + ordinalSuffix(row.rang);
                return row.exaequo ? suffix + ' ' + i18n.exaequoSuffix : suffix;
            }

            function loadBulletins() {
                const idAnnee = annee.value;
                const mode = periodeMode.value;
                const idTrimestre = trimestre.value;
                const moisValue = mois.value;
                resetBulkActions();
                syncPublicationButtons(false);
                premierEleve = null;
                if (!idAnnee || (mode === 'mois' ? !moisValue : !idTrimestre)) {
                    body.innerHTML = '<tr><td colspan="7" class="text-center py-4 text-muted">' + i18n.selectYearPeriodPrompt + '</td></tr>';
                    return;
                }

                const params = new URLSearchParams({id_annee: idAnnee});
                if (mode === 'mois') params.set('mois', moisValue);
                else params.set('id_trimestre', idTrimestre);

                body.innerHTML = '<tr><td colspan="7" class="text-center py-4 text-muted"><span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>' + i18n.loadingBulletins + '</td></tr>';
                let enAttente = 0;
                fetch("{{ route('pedagogie.bulletins.data', $classe->id_classe) }}?" + params.toString())
                    .then(response => {
                        if (!response.ok) {
                            throw new Error(i18n.loadError);
                        }
                        enAttente = parseInt(response.headers.get('X-Notes-En-Attente') || '0', 10);
                        return response.json();
                    })
                    .then(rows => {
                        premierEleve = rows.length ? rows[0].id_eleve : null;
                        body.innerHTML = rows.map(row => {
                            const printParams = new URLSearchParams({id_annee: idAnnee});
                            if (mode === 'mois') printParams.set('mois', moisValue);
                            else printParams.set('id_trimestre', idTrimestre);
                            if (mode === 'mois' && finAnnee.checked) printParams.set('fin_annee', '1');
                            return '<tr>' +
                                '<td class="text-center"><input type="checkbox" class="form-check-input bulletin-checkbox" value="' + row.id_eleve + '" aria-label="' + i18n.selectThisAria + '"></td>' +
                                '<td>' + escapeHtml(row.matricule || '') + '</td>' +
                                '<td class="fw-bold">' + escapeHtml((row.prenom_eleve || '') + ' ' + (row.nom_eleve || '')) + '</td>' +
                                '<td>' + escapeHtml(row.genre_eleve || '') + '</td>' +
                                '<td>' + Number(row.moyenne || 0).toFixed(2) + '</td>' +
                                '<td>' + rangLabel(row) + '</td>' +
                                '<td class="text-center"><a class="btn btn-light btn-sm p-2" target="_blank" href="{{ url('/pedagogie/bulletins') }}/' + row.id_eleve + '/download?' + printParams.toString() + '"><i class="bi bi-printer text-primary"></i></a></td>' +
                            '</tr>';
                        }).join('') || '<tr><td colspan="7" class="text-center py-4 text-muted">' + (enAttente > 0 ? i18n.notesEnAttente.replace(':n', enAttente) : i18n.emptyBulletinsPeriod) + '</td></tr>';
                        messageVide = enAttente > 0 ? i18n.notesEnAttente.replace(':n', enAttente) : i18n.apercuAucunEleve;
                        printAll.disabled = rows.length === 0;
                        tableauNotes.disabled = rows.length === 0;
                        selectAll.disabled = rows.length === 0;
                        syncPublicationButtons(rows.length > 0);
                        bindSelection();
                    })
                    .catch(() => {
                        body.innerHTML = '<tr><td colspan="7" class="text-center py-4 text-danger">' + i18n.loadErrorDetailed + '</td></tr>';
                        resetBulkActions();
                        syncPublicationButtons(false);
                    });
            }

            function bindSelection() {
                document.querySelectorAll('.bulletin-checkbox').forEach(checkbox => {
                    checkbox.addEventListener('change', updateSelectionState);
                });
                updateSelectionState();
            }

            function selectedIds() {
                return Array.from(document.querySelectorAll('.bulletin-checkbox:checked')).map(checkbox => checkbox.value);
            }

            function updateSelectionState() {
                const checkboxes = Array.from(document.querySelectorAll('.bulletin-checkbox'));
                const checked = selectedIds();
                selectedCount.textContent = i18n.selectionCount.replace(':count', checked.length);
                printSelected.disabled = checked.length === 0;
                selectAll.checked = checkboxes.length > 0 && checked.length === checkboxes.length;
                selectAll.indeterminate = checked.length > 0 && checked.length < checkboxes.length;
            }

            function resetBulkActions() {
                selectAll.checked = false;
                selectAll.indeterminate = false;
                selectAll.disabled = true;
                printSelected.disabled = true;
                printAll.disabled = true;
                tableauNotes.disabled = true;
                selectedCount.textContent = i18n.selectionCount.replace(':count', 0);
            }

            function syncPublicationButtons(enabled) {
                if (publishButton) publishButton.disabled = !enabled;
                if (unpublishButton) unpublishButton.disabled = !enabled;
            }

            function fillPublicationForm(form) {
                form.querySelectorAll('.publish-id-annee').forEach(input => input.value = annee.value);
                form.querySelectorAll('.publish-id-trimestre').forEach(input => input.value = periodeMode.value === 'mois' ? '' : trimestre.value);
                form.querySelectorAll('.publish-mois').forEach(input => input.value = periodeMode.value === 'mois' ? mois.value : '');
            }

            function submitBulk(ids) {
                const params = new URLSearchParams({ id_annee: annee.value });
                if (periodeMode.value === 'mois') params.set('mois', mois.value);
                if (periodeMode.value === 'mois' && finAnnee.checked) params.set('fin_annee', '1');
                else params.set('id_trimestre', trimestre.value);
                if (ids && ids.length > 0) params.set('ids', JSON.stringify(ids));
                const url = "{{ route('pedagogie.bulletins.generator', $classe->id_classe) }}?" + params.toString();
                window.open(url, 'kn-bulletin-gen', 'width=1200,height=760,resizable=yes,scrollbars=yes');
            }

            function updatePeriodFields() {
                const mode = periodeMode.value;
                trimestreField.style.display = mode === 'mois' ? 'none' : '';
                moisField.style.display = mode === 'mois' ? '' : 'none';
                if (mode === 'mois') trimestre.value = '';
                else mois.value = '';
                loadBulletins();
            }


            function escapeHtml(value) {
                return String(value).replace(/[&<>"']/g, c => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;'}[c]));
            }

            selectAll.addEventListener('change', function () {
                document.querySelectorAll('.bulletin-checkbox').forEach(checkbox => {
                    checkbox.checked = selectAll.checked;
                });
                updateSelectionState();
            });
            printSelected.addEventListener('click', () => submitBulk(selectedIds()));
            printAll.addEventListener('click', () => submitBulk([]));
            tableauNotes.addEventListener('click', () => {
                const params = new URLSearchParams({ id_annee: annee.value });
                if (periodeMode.value === 'mois') params.set('mois', mois.value);
                else params.set('id_trimestre', trimestre.value);
                window.open("{{ route('pedagogie.bulletins.tableau', $classe->id_classe) }}?" + params.toString(), '_blank');
            });
            if (publishButton && publishForm) {
                publishButton.addEventListener('click', () => {
                    fillPublicationForm(publishForm);
                    publishForm.submit();
                });
            }
            if (unpublishButton && unpublishForm) {
                unpublishButton.addEventListener('click', () => {
                    fillPublicationForm(unpublishForm);
                    unpublishForm.submit();
                });
            }
            periodeMode.addEventListener('change', updatePeriodFields);
            annee.addEventListener('change', loadBulletins);
            trimestre.addEventListener('change', loadBulletins);
            mois.addEventListener('change', loadBulletins);
        });
    </script>
@endpush

@push('styles')
    <style>
        html[data-theme] .theme-action-btn {
            background-color: var(--theme-accent) !important;
            border-color: var(--theme-accent) !important;
            color: #fff !important;
        }
        .modele-tuile { display: flex; flex-direction: column; cursor: pointer; border: 1px solid var(--border-color, #dee2e6); border-radius: .75rem; padding: .75rem; background: var(--bs-body-bg); transition: border-color .15s ease, box-shadow .15s ease; }
        .modele-tuile:hover { border-color: var(--theme-accent); }
        .modele-tuile.is-selected { border: 2px solid var(--theme-accent); box-shadow: 0 0 0 .2rem rgba(25, 135, 84, .12); }
        .modele-tuile .modele-coche { visibility: hidden; }
        .format-badge { flex-shrink: 0; font-size: .72rem; font-weight: 700; padding: .15rem .5rem; border-radius: 999px; border: 1px solid #94a3b8; color: #334155; background: #f8fafc; white-space: nowrap; }
        .format-badge.is-a4 { background: #1e293b; border-color: #1e293b; color: #fff; }
        .modele-tuile.is-selected .modele-coche { visibility: visible; }
        .mini { margin: 0 auto; background: #fff; border: 1px solid #d5dae2; border-radius: 3px; box-shadow: 0 2px 6px rgba(15, 23, 42, .08); padding: 7px; overflow: hidden; display: flex; flex-direction: column; gap: 3px; }
        .mini-a4 { width: 106px; height: 150px; }
        .mini-a5 { width: 92px; height: 130px; }
        .mini-paysage { width: 150px; height: 106px; flex-direction: row; gap: 0; padding: 0; }
        .mini-paysage .ex { flex: 1; padding: 5px; display: flex; flex-direction: column; gap: 3px; }
        .mini-paysage .ex + .ex { border-left: 1px dashed #222; }
        .mini i { display: block; height: 3px; border-radius: 2px; background: #d9dee6; font-style: normal; }
        .mini .w40 { width: 40%; } .mini .w60 { width: 60%; } .mini .w80 { width: 80%; } .mini .c { margin: 0 auto; }
        .mini .band { height: 7px; border-radius: 1px; }
        .mini .rows { display: flex; flex-direction: column; gap: 2px; margin-top: 2px; }
        .mini .rows i { height: 3px; }
        .mini .dom { height: 4px; }
        .mini .boxes { display: flex; gap: 3px; margin-top: auto; }
        .mini .boxes b { flex: 1; height: 13px; border-radius: 2px; border: 1px solid #d9dee6; }
        .mini .bar { display: flex; align-items: center; gap: 3px; }
        .mini .bar i { flex: 1; } .mini .bar s { display: block; height: 3px; border-radius: 2px; text-decoration: none; }
        .mini-classique .band, .mini-classique .boxes b.f { background: #222; border-color: #222; }
        .mini-domaines .band, .mini-domaines_compact .band, .mini-domaines .boxes b.f, .mini-domaines_compact .boxes b.f { background: #222; border-color: #222; }
        .mini-domaines .dom, .mini-domaines_compact .dom { background: #9ca3af; }
        .mini-essentiel .band { background: transparent; border-top: 2px solid #222; border-radius: 0; height: 4px; }
        .mini-essentiel .boxes b.f { background: #222; border-color: #222; }
        html[data-theme] .theme-outline-btn {
            background: var(--accent-light) !important;
            border-color: var(--border-color) !important;
            color: var(--theme-accent) !important;
        }
    </style>
@endpush
