@extends('layouts.app')

@section('content')
    <div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
        <div class="breadcrumb-title pe-3">Communications</div>
        <div class="ps-3">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0 p-0">
                    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}"><i class="bi bi-house-door"></i></a></li>
                    <li class="breadcrumb-item active">Annonces</li>
                </ol>
            </nav>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success border-0 border-start border-success border-4">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger border-0 border-start border-danger border-4">{{ session('error') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger border-0 border-start border-danger border-4">{{ $errors->first() }}</div>
    @endif

    <div class="row g-4">
        @if(auth()->user()->droit === 'SupAdmin' || auth()->user()->userHasPermission('annonces_creation'))
            <div class="col-lg-4">
                <div class="card theme-card shadow-sm">
                    <div class="card-header theme-header">
                        <h5 class="mb-0 fw-bold"><i class="bi bi-megaphone me-2"></i>Nouvelle publication</h5>
                    </div>
                    <div class="card-body">
                        <form action="{{ route('annonces.store') }}" method="POST" enctype="multipart/form-data" class="row g-3">
                            @csrf
                            <div class="col-12">
                                <label class="form-label">Titre</label>
                                <input type="text" name="titre" class="form-control" value="{{ old('titre') }}" required>
                            </div>
                            @if(auth()->user()->droit === 'SupAdmin')
                                <div class="col-12">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" name="global" value="1" id="announcement-global" @checked(old('global', !session('idEcole')))>
                                        <label class="form-check-label fw-bold" for="announcement-global">
                                            Diffuser à toutes les écoles (tous les Admin)
                                        </label>
                                    </div>
                                    <div class="form-text">Réservé au SupAdmin — visible par tous les directeurs d'école, toutes écoles confondues.
                                        @if(!session('idEcole'))<br><strong>Aucune école n'est choisie : l'annonce ne peut viser que toutes les écoles.</strong>@endif</div>
                                </div>
                            @endif
                            <div class="col-12" id="announcement-public-wrap">
                                <label class="form-label">Public</label>
                                <select name="public_cible" id="announcement-public" class="form-select" required>
                                    <option value="tous" @selected(old('public_cible') === 'tous')>Tous</option>
                                    <option value="parents" @selected(old('public_cible') === 'parents')>Parents</option>
                                    <option value="enseignants" @selected(old('public_cible') === 'enseignants')>Enseignants</option>
                                    <option value="gestionnaires" @selected(old('public_cible') === 'gestionnaires')>Administration</option>
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Statut</label>
                                <select name="statut_annonce" class="form-select" required>
                                    <option value="publie" @selected(old('statut_annonce') === 'publie')>Publier maintenant</option>
                                    <option value="brouillon" @selected(old('statut_annonce') === 'brouillon')>Brouillon</option>
                                </select>
                            </div>
                            <div class="col-12">
                                <label class="form-label">Contenu</label>
                                <textarea name="contenu" class="form-control" rows="6" required>{{ old('contenu') }}</textarea>
                            </div>
                            <div class="col-12">
                                <div class="d-flex align-items-center justify-content-between mb-2">
                                    <label class="form-label mb-0">Pièces jointes</label>
                                    <button type="button" class="btn btn-sm btn-outline-primary" id="add-file-row">
                                        <i class="bi bi-plus-lg me-1"></i>Ajouter
                                    </button>
                                </div>
                                <div id="announcement-files">
                                    <div class="file-row border rounded p-2 mb-2">
                                        <input type="text" name="titres_fichiers[]" class="form-control form-control-sm mb-2" placeholder="Titre du fichier">
                                        <input type="file" name="fichiers[]" class="form-control form-control-sm" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx">
                                    </div>
                                </div>
                            </div>
                            <div class="col-12">
                                <button type="submit" class="btn btn-primary w-100">
                                    <i class="bi bi-send me-1"></i>Enregistrer
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @endif

        <div class="{{ auth()->user()->droit === 'SupAdmin' || auth()->user()->userHasPermission('annonces_creation') ? 'col-lg-8' : 'col-12' }}">
            {{-- Annonces reçues de l'académie (DAE) et du CAP (DCAP) de l'école. --}}
            @php($annoncesTerritoire = \App\Support\Territoire\AnnoncesTerritoire::visibles(auth()->user(), session('idEcole') ?: auth()->user()->idEcole, 10))
            @if($annoncesTerritoire->isNotEmpty())
                <div class="card theme-card shadow-sm mb-4">
                    <div class="card-header theme-header">
                        <h5 class="mb-0 fw-bold"><i class="bi bi-bank me-2"></i>Annonces de l'académie et du CAP</h5>
                    </div>
                    <div class="card-body">
                        @foreach($annoncesTerritoire as $annonceTerritoire)
                            <div class="border-bottom py-2">
                                <div class="d-flex justify-content-between gap-2 flex-wrap">
                                    <div class="fw-bold">{{ $annonceTerritoire->titre }}</div>
                                    <span class="badge bg-light text-dark border">{{ $annonceTerritoire->source_label }}</span>
                                </div>
                                <div class="small text-muted">{{ \Carbon\Carbon::parse($annonceTerritoire->date_publication)->format('d/m/Y H:i') }}@if($annonceTerritoire->auteur) · {{ $annonceTerritoire->auteur }}@endif</div>
                                <p class="mb-1 mt-1" style="white-space: pre-line;">{{ $annonceTerritoire->contenu }}</p>
                                @if($annonceTerritoire->fichier_joint)<a href="{{ asset($annonceTerritoire->fichier_joint) }}" target="_blank" rel="noopener" class="small"><i class="bi bi-paperclip"></i> Pièce jointe</a>@endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
            <div class="card theme-card shadow-sm">
                <div class="card-header theme-header">
                    <h5 class="mb-0 fw-bold">Publications</h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-striped table-bordered align-middle">
                            <thead>
                                <tr>
                                    <th>Titre</th>
                                    <th>Public</th>
                                    <th>Statut</th>
                                    <th>Date</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($annonces as $annonce)
                                    <tr>
                                        <td>
                                            <div class="fw-bold">
                                                {{ $annonce->titre }}
                                                @if(is_null($annonce->id_ecole))
                                                    <span class="badge bg-primary ms-1"><i class="bi bi-broadcast me-1"></i>Toutes les écoles</span>
                                                @endif
                                            </div>
                                            <div class="small text-muted">{{ \Illuminate\Support\Str::limit($annonce->contenu, 100) }}</div>
                                        </td>
                                        <td>{{ ucfirst($annonce->public_cible) }}</td>
                                        <td>
                                            <span class="badge {{ ($annonce->statut_annonce ?? 'publie') === 'publie' ? 'bg-success' : (($annonce->statut_annonce ?? '') === 'archive' ? 'bg-secondary' : 'bg-warning text-dark') }}">
                                                {{ ucfirst($annonce->statut_annonce ?? 'publie') }}
                                            </span>
                                        </td>
                                        <td>{{ $annonce->date_publication ? \Carbon\Carbon::parse($annonce->date_publication)->format('d/m/Y H:i') : 'Non publiée' }}</td>
                                        <td class="text-end">
                                            @if(auth()->user()->droit === 'SupAdmin' || auth()->user()->userHasPermission('annonces_creation'))
                                                <button type="button" class="btn btn-sm btn-outline-primary btn-announcement-readers" data-url="{{ route('annonces.readers', $annonce->id_annonce) }}" data-titre="{{ $annonce->titre }}">
                                                    <i class="bi bi-eye me-1"></i>Lecteurs
                                                </button>
                                            @endif
                                            @if(($annonce->statut_annonce ?? 'publie') !== 'publie' && (auth()->user()->droit === 'SupAdmin' || auth()->user()->userHasPermission('annonces_creation')))
                                                <form action="{{ route('annonces.publish', $annonce->id_annonce) }}" method="POST" class="d-inline">
                                                    @csrf
                                                    @method('PATCH')
                                                    <button type="submit" class="btn btn-sm btn-outline-success">Publier</button>
                                                </form>
                                            @endif
                                            @if(($annonce->statut_annonce ?? 'publie') !== 'archive' && (auth()->user()->droit === 'SupAdmin' || auth()->user()->userHasPermission('annonces_creation')))
                                                <form action="{{ route('annonces.archive', $annonce->id_annonce) }}" method="POST" class="d-inline">
                                                    @csrf
                                                    @method('PATCH')
                                                    <button type="submit" class="btn btn-sm btn-outline-secondary">Archiver</button>
                                                </form>
                                            @endif
                                            @if(auth()->user()->droit === 'SupAdmin' || auth()->user()->userHasPermission('annonces_supprimer'))
                                                <form action="{{ route('annonces.destroy', $annonce->id_annonce) }}" method="POST" class="d-inline" data-confirm-delete data-confirm-title="Supprimer cette annonce ?" data-confirm-text="Cette publication ne sera plus visible.">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-sm btn-outline-danger">Supprimer</button>
                                                </form>
                                            @endif
                                        </td>
                                    </tr>
                                    @php($files = $filesByAnnouncement[$annonce->id_annonce] ?? collect())
                                    @if($files->isEmpty() && $annonce->fichier_joint)
                                        @php($files = collect([(object) ['nom_fichier' => $annonce->fichier_joint, 'type_mime' => $annonce->type_fichier ?? null, 'titre' => null, 'nom_original' => 'Pièce jointe']]))
                                    @endif
                                    @if($files->isNotEmpty())
                                        <tr>
                                            <td colspan="5" class="bg-light border-top-0">
                                                @include('annonces.partials.attachments-carousel', ['files' => $files, 'carouselId' => 'annonceCarousel' . $annonce->id_annonce])
                                            </td>
                                        </tr>
                                    @endif
                                @empty
                                    <tr>
                                        <td colspan="5" class="text-center py-4 text-muted">Aucune annonce enregistrée.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    @if(method_exists($annonces, 'hasPages') && $annonces->hasPages())
                        {{ $annonces->links() }}
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="readersModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content border-0 rounded-4 shadow">
                <div class="modal-header theme-header">
                    <h5 class="modal-title fw-bold" id="readersModalTitle">Lecteurs</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fermer"></button>
                </div>
                <div class="modal-body">
                    <div id="readersModalLoading" class="text-center text-muted py-4">Chargement...</div>
                    <div id="readersModalError" class="alert alert-danger d-none"></div>
                    <div id="readersModalContent" class="d-none">
                        <p class="fw-bold mb-3"><span id="readersModalCount"></span> ont lu cette annonce</p>
                        <ul class="list-group" id="readersModalList"></ul>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const addFileRow = document.getElementById('add-file-row');
            const filesContainer = document.getElementById('announcement-files');
            if (addFileRow && filesContainer) {
                addFileRow.addEventListener('click', function () {
                    const row = document.createElement('div');
                    row.className = 'file-row border rounded p-2 mb-2 position-relative';
                    row.innerHTML = `
                        <button type="button" class="btn-close position-absolute top-0 end-0 m-2" aria-label="Retirer"></button>
                        <input type="text" name="titres_fichiers[]" class="form-control form-control-sm mb-2 pe-4" placeholder="Titre du fichier">
                        <input type="file" name="fichiers[]" class="form-control form-control-sm" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,.xls,.xlsx">
                    `;
                    row.querySelector('.btn-close').addEventListener('click', () => row.remove());
                    filesContainer.appendChild(row);
                });
            }

            const globalCheckbox = document.getElementById('announcement-global');
            const publicWrap = document.getElementById('announcement-public-wrap');
            const publicSelect = document.getElementById('announcement-public');
            if (globalCheckbox && publicWrap && publicSelect) {
                const syncGlobalToggle = function () {
                    const isGlobal = globalCheckbox.checked;
                    publicWrap.classList.toggle('d-none', isGlobal);
                    publicSelect.required = !isGlobal;
                };
                globalCheckbox.addEventListener('change', syncGlobalToggle);
                syncGlobalToggle();
            }

            document.querySelectorAll('[data-confirm-delete]').forEach(function (form) {
                form.addEventListener('submit', function (event) {
                    event.preventDefault();
                    const title = form.dataset.confirmTitle || 'Confirmer ?';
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
                        confirmButtonText: 'Oui, supprimer',
                        cancelButtonText: 'Annuler',
                        confirmButtonColor: '#dc3545',
                        cancelButtonColor: '#6c757d',
                    }).then(result => {
                        if (result.isConfirmed) form.submit();
                    });
                });
            });

            const readersModalEl = document.getElementById('readersModal');
            const readersModal = readersModalEl ? new bootstrap.Modal(readersModalEl) : null;
            document.querySelectorAll('.btn-announcement-readers').forEach(function (button) {
                button.addEventListener('click', function () {
                    const loading = document.getElementById('readersModalLoading');
                    const errorBox = document.getElementById('readersModalError');
                    const content = document.getElementById('readersModalContent');
                    document.getElementById('readersModalTitle').textContent = 'Lecteurs — ' + button.dataset.titre;
                    loading.classList.remove('d-none');
                    errorBox.classList.add('d-none');
                    content.classList.add('d-none');
                    readersModal.show();

                    fetch(button.dataset.url, { headers: { 'Accept': 'application/json' } })
                        .then(function (response) {
                            if (!response.ok) throw new Error('http_' + response.status);
                            return response.json();
                        })
                        .then(function (data) {
                            document.getElementById('readersModalCount').textContent = data.lus + '/' + data.total;
                            const list = document.getElementById('readersModalList');
                            list.innerHTML = '';
                            data.lecteurs.forEach(function (lecteur) {
                                const item = document.createElement('li');
                                item.className = 'list-group-item d-flex justify-content-between align-items-center';
                                // Noms affichés comme du texte : un nom modifiable par son titulaire ne doit pas contenir de HTML exécuté.
                                const nom = document.createElement('span');
                                nom.textContent = lecteur.nom;
                                if (lecteur.ecole) {
                                    const ecole = document.createElement('span');
                                    ecole.className = 'text-muted small';
                                    ecole.textContent = ' (' + lecteur.ecole + ')';
                                    nom.appendChild(ecole);
                                }
                                const badge = document.createElement('span');
                                badge.className = 'badge ' + (lecteur.lu_le ? 'bg-success' : 'bg-secondary');
                                badge.textContent = lecteur.lu_le ? 'Lu le ' + lecteur.lu_le : 'Non lu';
                                item.append(nom, badge);
                                list.appendChild(item);
                            });
                            if (data.lecteurs.length === 0) {
                                list.innerHTML = '<li class="list-group-item text-muted text-center">Aucun destinataire trouvé.</li>';
                            }
                            loading.classList.add('d-none');
                            content.classList.remove('d-none');
                        })
                        .catch(function () {
                            loading.classList.add('d-none');
                            errorBox.textContent = 'Impossible de charger la liste des lecteurs.';
                            errorBox.classList.remove('d-none');
                        });
                });
            });
        });
    </script>
@endpush
