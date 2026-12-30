@extends('layouts.app')

@section('content')
<div class="page-breadcrumb d-none d-sm-flex align-items-center mb-4 mt-2">
    <div class="breadcrumb-title pe-3">Superadmin</div>
    <div class="ps-3">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 p-0">
                <li class="breadcrumb-item"><a href="{{ route('dashboard') }}"><i class="bi bi-house-door"></i></a></li>
                <li class="breadcrumb-item active" aria-current="page">Contrôle Global</li>
            </ol>
        </nav>
    </div>
</div>

@if(session('success'))
    <div class="alert alert-success border-0 border-start border-success border-4">{{ session('success') }}</div>
@endif
@if($errors->any())
    <div class="alert alert-danger border-0 border-start border-danger border-4">{{ $errors->first() }}</div>
@endif

@php
    $campagne = \App\Support\CampagnePaiement::reglage();
    $campagneEnCours = \App\Support\CampagnePaiement::enCours($campagne);
@endphp
{{-- Replié par défaut : un bouton d'une ligne, déplié au clic (et ouvert après un enregistrement). --}}
<div class="card theme-card shadow-sm mb-4 {{ $campagneEnCours ? 'border-warning' : '' }}">
    <button type="button" class="btn w-100 text-start d-flex align-items-center gap-2 px-4 py-3 border-0" data-bs-toggle="collapse" data-bs-target="#campagne-paiement-reglage" aria-expanded="{{ session('success') && str_contains((string) session('success'), 'Message de') ? 'true' : 'false' }}" aria-controls="campagne-paiement-reglage">
        <i class="bi bi-megaphone {{ $campagneEnCours ? 'text-warning' : '' }}"></i>
        <span class="fw-bold">Message de paiement aux écoles</span>
        @if($campagneEnCours)
            <span class="badge bg-warning text-dark">Actif jusqu'au {{ \Illuminate\Support\Carbon::parse($campagne->fin_at)->format('d/m/Y') }}</span>
        @else
            <span class="badge bg-light text-dark border">Désactivé</span>
        @endif
        <i class="bi bi-chevron-down ms-auto"></i>
    </button>
    <div class="collapse {{ session('success') && str_contains((string) session('success'), 'Message de') ? 'show' : '' }}" id="campagne-paiement-reglage">
    <div class="card-body p-4 pt-0">
        <div class="d-flex align-items-center gap-3 mb-3">
            <div class="widget-icon rounded-3 {{ $campagneEnCours ? 'bg-warning-subtle text-warning' : 'theme-icon-box' }}"><i class="bi bi-megaphone fs-4"></i></div>
            <div>
                <h5 class="fw-bold mb-1">Message de paiement (abonnement + frais d'adhésion)</h5>
                @if($campagneEnCours)
                    <div class="fw-bold text-warning-emphasis">Affiché jusqu'au {{ \Illuminate\Support\Carbon::parse($campagne->fin_at)->format('d/m/Y') }} : {{ \App\Support\CampagnePaiement::ecolesConcernees($campagne) }} école(s) visée(s), aux Admin et gestionnaires (pas au SupAdmin), sauf celles dont l'abonnement court au-delà de la date limite.</div>
                @elseif($campagne->actif)
                    <div class="text-muted small">Délai d'affichage terminé le {{ \Illuminate\Support\Carbon::parse($campagne->fin_at)->format('d/m/Y') }} : le message s'est arrêté. Réenregistrez pour le relancer.</div>
                @else
                    <div class="text-muted small">Désactivé. Cochez « Activer » pour avertir les écoles (Admin et gestionnaires) ; le message s'arrête seul à la fin du délai, et pour chaque école dès qu'elle a payé.</div>
                @endif
            </div>
        </div>
        <form method="POST" action="{{ route('configuration.campagne-paiement') }}" class="row g-2 align-items-end">
            @csrf
            <div class="col-sm-6 col-lg-2">
                <div class="form-check form-switch mb-2">
                    <input class="form-check-input" type="checkbox" role="switch" id="campagne_actif" name="actif" value="1" @checked($campagne->actif)>
                    <label class="form-check-label fw-bold" for="campagne_actif">Activer</label>
                </div>
            </div>
            <div class="col-sm-6 col-lg-2">
                <label class="form-label small fw-bold" for="campagne_niveau">Type</label>
                <select id="campagne_niveau" name="niveau" class="form-select form-select-sm" data-sans-recherche>
                    @foreach(\App\Support\CampagnePaiement::NIVEAUX as $code => $libelle)
                        <option value="{{ $code }}" @selected($campagne->niveau === $code)>{{ $libelle }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-sm-6 col-lg-2">
                <label class="form-label small fw-bold" for="campagne_cible">Qui le reçoit</label>
                <select id="campagne_cible" name="cible" class="form-select form-select-sm" data-sans-recherche>
                    @foreach(\App\Support\CampagnePaiement::CIBLES as $code => $libelle)
                        <option value="{{ $code }}" @selected($campagne->cible === $code)>{{ $libelle }} ({{ \App\Support\CampagnePaiement::ecolesConcernees((object) ['cible' => $code]) }})</option>
                    @endforeach
                </select>
            </div>
            <div class="col-sm-6 col-lg-2">
                <label class="form-label small fw-bold" for="campagne_limite">Payer au plus tard le</label>
                <input type="date" id="campagne_limite" name="date_limite" class="form-control form-control-sm" value="{{ $campagne->date_limite ?: \App\Support\CampagnePaiement::dateLimiteParDefaut() }}" required>
            </div>
            <div class="col-sm-6 col-lg-2">
                <label class="form-label small fw-bold" for="campagne_duree">Afficher pendant (jours)</label>
                <input type="number" id="campagne_duree" name="duree_jours" min="1" max="365" class="form-control form-control-sm" value="{{ $campagne->duree_jours ?: 30 }}" required>
            </div>
            <div class="col-sm-6 col-lg-4">
                <label class="form-label small fw-bold" for="campagne_apparitions">Nombre d'apparitions</label>
                <div class="input-group input-group-sm">
                    <input type="number" id="campagne_apparitions" name="apparitions" min="1" max="20" class="form-control" value="{{ $campagne->apparitions }}" required>
                    <span class="input-group-text">fois</span>
                    <select name="periode" class="form-select" aria-label="Période" data-sans-recherche>
                        @foreach(\App\Support\CampagnePaiement::PERIODES as $code => $libelle)
                            <option value="{{ $code }}" @selected($campagne->periode === $code)>{{ $libelle }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-text">Pour chaque utilisateur. Au moins 3 h entre deux apparitions (24 h si « par semaine » ou « en tout »).</div>
            </div>
            <div class="col-lg-8">
                <label class="form-label small fw-bold" for="campagne_message">Message (facultatif)</label>
                <textarea id="campagne_message" name="message" rows="1" class="form-control form-control-sm" placeholder="Vide : message automatique avec les montants de chaque école">{{ $campagne->message }}</textarea>
                <div class="form-text">Variables : {{ implode(' ', \App\Support\CampagnePaiement::VARIABLES) }}</div>
            </div>
            <div class="col-12 d-flex flex-wrap align-items-center gap-2">
                @if($apercu = \App\Support\CampagnePaiement::apercu())
                    <div class="small me-auto"><span class="fw-bold">Aperçu (une école concernée) :</span> <span class="text-muted">{{ $apercu }}</span></div>
                @endif
                <button type="submit" class="btn btn-sm btn-primary px-4 ms-auto"><i class="bi bi-check2 me-1"></i>Enregistrer</button>
            </div>
        </form>
    </div>
    </div>
</div>

<div class="card theme-card shadow-sm mb-4">
    <div class="card-body p-4 d-flex align-items-center justify-content-between flex-wrap gap-3">
        <div class="d-flex align-items-center gap-3">
            <div class="widget-icon rounded-3 theme-icon-box"><i class="bi bi-database-down fs-4"></i></div>
            <div>
                <h5 class="fw-bold mb-1">Sauvegarde de la base</h5>
                <div class="text-muted small">Télécharger toute la base de KalanNet en SQL (mot de passe redemandé, téléchargements notés dans un journal).</div>
            </div>
        </div>
        <a href="{{ route('configuration.sauvegarde') }}" class="btn btn-sm btn-outline-primary">Ouvrir</a>
    </div>
</div>

<div class="card theme-card shadow-sm mb-4 {{ $maintenance->actif ? 'border-danger' : '' }}">
    <div class="card-body p-4 d-flex align-items-center justify-content-between flex-wrap gap-3">
        <div class="d-flex align-items-center gap-3">
            <div class="widget-icon rounded-3 {{ $maintenance->actif ? 'bg-danger-soft text-danger' : 'theme-icon-box' }}">
                <i class="bi bi-tools fs-4"></i>
            </div>
            <div>
                <h5 class="fw-bold mb-1">Mode maintenance</h5>
                @if($maintenance->actif)
                    <div class="text-danger fw-bold">Activé — l'application est inaccessible aux autres utilisateurs</div>
                    <div class="text-muted small">Depuis le {{ $maintenance->active_at?->format('d/m/Y H:i') }} par {{ $maintenance->activePar?->nomPrenom ?? '—' }}</div>
                @else
                    <div class="text-muted small">L'application est accessible normalement. En cas de besoin, activez ce mode pour bloquer l'accès à tout le monde sauf vous.</div>
                @endif
            </div>
        </div>
        <form method="POST" action="{{ route('configuration.maintenance.toggle') }}" class="d-flex align-items-center gap-2 flex-wrap" id="maintenance-toggle-form" @if(!$maintenance->actif) data-confirm-activation @endif>
            @csrf
            <textarea name="message" class="form-control form-control-sm" rows="1" style="min-width:260px" placeholder="Message affiché aux utilisateurs">{{ $maintenance->message ?: \App\Models\MaintenanceMode::DEFAULT_MESSAGE }}</textarea>
            <button type="submit" class="btn btn-sm {{ $maintenance->actif ? 'btn-success' : 'btn-danger' }}">
                {{ $maintenance->actif ? 'Désactiver' : 'Activer' }}
            </button>
        </form>
    </div>
</div>

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const form = document.getElementById('maintenance-toggle-form');
        if (!form || !form.hasAttribute('data-confirm-activation')) return;
        form.addEventListener('submit', function (event) {
            event.preventDefault();
            const title = 'Activer le mode maintenance ?';
            const text = "L'application deviendra inaccessible à tous les autres utilisateurs immédiatement.";
            if (!window.Swal) {
                if (confirm(title)) form.submit();
                return;
            }
            Swal.fire({
                title,
                text,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonText: 'Oui, activer',
                cancelButtonText: 'Annuler',
                confirmButtonColor: '#dc3545',
                cancelButtonColor: '#6c757d',
            }).then(result => {
                if (result.isConfirmed) form.submit();
            });
        });
    });
</script>
@endpush

<!-- Santé de l'Application -->
<h5 class="fw-bold mb-3 mt-4"><i class="bi bi-heart-pulse text-danger me-2"></i>Santé de l'Application</h5>
<div class="row g-4 mb-4">
    <div class="col-md-6 col-lg-3">
        <div class="card theme-card shadow-sm h-100 {{ $health['app_debug'] ? 'border-danger' : '' }}">
            <div class="card-body p-4 d-flex align-items-center justify-content-between">
                <div>
                    <p class="text-muted text-uppercase small fw-bold mb-1">Mode Debug</p>
                    <h3 class="fw-bold mb-0 {{ $health['app_debug'] ? 'text-danger' : 'text-success' }}">
                        {{ $health['app_debug'] ? 'ACTIVÉ' : 'DÉSACTIVÉ' }}
                    </h3>
                    <small class="{{ $health['app_debug'] ? 'text-danger' : 'text-muted' }} d-block mt-2">
                        @if($health['app_debug'])
                            <i class="bi bi-exclamation-triangle"></i> Faille de sécurité potentielle
                        @else
                            <i class="bi bi-shield-check"></i> Sécurisé
                        @endif
                    </small>
                </div>
                <div class="widget-icon rounded-3 {{ $health['app_debug'] ? 'bg-danger-soft text-danger' : 'theme-icon-box' }}">
                    <i class="bi bi-bug fs-4"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-6 col-lg-3">
        <div class="card theme-card shadow-sm h-100">
            <div class="card-body p-4 d-flex align-items-center justify-content-between">
                <div>
                    <p class="text-muted text-uppercase small fw-bold mb-1">Environnement</p>
                    <h3 class="fw-bold mb-0">{{ strtoupper($health['app_env']) }}</h3>
                    <small class="text-muted d-block mt-2">PHP {{ $health['php_version'] }}</small>
                </div>
                <div class="widget-icon theme-icon-box rounded-3">
                    <i class="bi bi-server fs-4"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-6 col-lg-3">
        <div class="card theme-card shadow-sm h-100 {{ $health['db_connection'] !== 'OK' ? 'border-danger' : '' }}">
            <div class="card-body p-4 d-flex align-items-center justify-content-between">
                <div>
                    <p class="text-muted text-uppercase small fw-bold mb-1">Base de Données</p>
                    <h3 class="fw-bold mb-0 {{ $health['db_connection'] === 'OK' ? 'text-success' : 'text-danger' }}">
                        {{ $health['db_connection'] }}
                    </h3>
                    <small class="text-muted d-block mt-2">Connexion active</small>
                </div>
                <div class="widget-icon theme-icon-box rounded-3">
                    <i class="bi bi-database fs-4"></i>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-6 col-lg-3">
        <div class="card theme-card shadow-sm h-100">
            <div class="card-body p-4 d-flex align-items-center justify-content-between">
                <div>
                    <p class="text-muted text-uppercase small fw-bold mb-1">Espace Disque</p>
                    <h3 class="fw-bold mb-0">
                        @if($health['disk_free_space'] !== 'N/A' && $health['disk_total_space'] !== 'N/A')
                            {{ $health['disk_free_space'] }} / {{ $health['disk_total_space'] }} Go
                        @else
                            Non disponible
                        @endif
                    </h3>
                    <small class="text-muted d-block mt-2">
                        @if($health['disk_free_space'] !== 'N/A' && $health['disk_total_space'] !== 'N/A')
                            {{ round((($health['disk_total_space'] - $health['disk_free_space']) / $health['disk_total_space']) * 100) }}% utilisé
                        @endif
                    </small>
                </div>
                <div class="widget-icon theme-icon-box rounded-3">
                    <i class="bi bi-hdd fs-4"></i>
                </div>
            </div>
        </div>
    </div>
</div>

@if($reversementsDusCount > 0)
<div class="alert alert-warning border-0 shadow-sm d-flex align-items-center justify-content-between flex-wrap gap-2 mb-4">
    <div class="d-flex align-items-center gap-3">
        <i class="bi bi-cash-stack fs-3"></i>
        <div>
            <div class="fw-bold">{{ number_format($reversementsDus, 0, ',', ' ') }} XOF à recevoir des revendeurs</div>
            <div class="small">{{ $reversementsDusCount }} paiement(s) validé(s) par un revendeur, prix de gros pas encore reversé.</div>
        </div>
    </div>
    <a href="{{ route('configuration.revendeurs') }}" class="btn btn-sm btn-dark">Voir le détail</a>
</div>
@endif

<div class="row g-4">
    <!-- Ecoles -->
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm rounded-4 bg-card mb-4" id="vue-ecoles">
            <div class="card-header bg-transparent border-0 p-4 pb-0 d-flex align-items-center justify-content-between flex-wrap gap-2">
                <h5 class="fw-bold mb-0"><i class="bi bi-calendar-check me-2"></i>Vue Globale des Écoles <span class="badge bg-primary ms-2">{{ number_format($totalEcoles, 0, ',', ' ') }}</span></h5>
                <a href="{{ route('configuration.ecoles') }}" class="btn btn-sm btn-outline-primary">Gérer Écoles</a>
            </div>
            <div class="card-body p-4">
                {{-- Filtre : nom de l'école et état de l'abonnement ; 15 écoles par page. --}}
                <form method="GET" action="{{ route('dashboard') }}#vue-ecoles" class="row g-2 align-items-end mb-3">
                    <div class="col-sm-5">
                        <input type="search" name="ecole_q" value="{{ $filtreEcole }}" class="form-control form-control-sm" placeholder="Rechercher une école">
                    </div>
                    <div class="col-sm-4">
                        <select name="ecole_etat" class="form-select form-select-sm" onchange="this.form.submit()">
                            <option value="">Tous les états ({{ number_format($totalEcoles, 0, ',', ' ') }})</option>
                            @foreach($etatsAbonnement as $cle => $libelle)
                                <option value="{{ $cle }}" @selected($filtreEtat === $cle)>{{ $libelle }} ({{ number_format($comptesEtats[$cle] ?? 0, 0, ',', ' ') }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-sm-3 d-flex gap-2">
                        <button class="btn btn-sm btn-primary flex-grow-1"><i class="bi bi-search me-1"></i>Filtrer</button>
                        @if($filtreEcole !== '' || $filtreEtat)
                            <a href="{{ route('dashboard') }}#vue-ecoles" class="btn btn-sm btn-light" title="Effacer le filtre"><i class="bi bi-x-lg"></i></a>
                        @endif
                    </div>
                </form>
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>École</th>
                                <th>Formule</th>
                                <th>Statut</th>
                                <th>Début</th>
                                <th>Fin</th>
                                <th>Reste</th>
                                <th class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                        @forelse($subscriptionOverview as $row)
                            @php
                                $abonnementRow = $row['abonnement'];
                                $remaining = $row['days_remaining'];
                            @endphp
                            <tr>
                                <td class="fw-bold">{{ $row['ecole']->nomEcole }}</td>
                                <td>{{ $abonnementRow?->offre?->nom ?? 'Non défini' }}</td>
                                <td>
                                    @if($abonnementRow)
                                        <span class="badge bg-{{ $abonnementRow->statut === 'actif' ? 'success' : 'warning' }}">{{ ucfirst($abonnementRow->statut) }}</span>
                                    @else
                                        <span class="badge bg-secondary">Aucun</span>
                                    @endif
                                </td>
                                @if($abonnementRow)
                                    @if(is_null($abonnementRow->fin_at) && $abonnementRow->statut === 'actif')
                                    <td colspan="4" class="text-center">
                                        <span class="badge bg-info text-dark"><i class="bi bi-infinity me-1"></i>Licence à vie — accès illimité</span>
                                    </td>
                                    @else
                                    @php
                                        $subscriptionFormId = 'subscription-dates-'.$abonnementRow->id;
                                    @endphp
                                    <td style="min-width: 130px;">
                                        <input form="{{ $subscriptionFormId }}" type="date" name="debut_at" class="form-control form-control-sm" value="{{ $abonnementRow->debut_at?->format('Y-m-d') }}" required>
                                    </td>
                                    <td style="min-width: 130px;">
                                        <input form="{{ $subscriptionFormId }}" type="date" name="fin_at" class="form-control form-control-sm" value="{{ $abonnementRow->fin_at?->format('Y-m-d') }}" required>
                                    </td>
                                    <td>
                                        @if($remaining !== null)
                                            <span class="badge bg-{{ $remaining < 0 ? 'danger' : ($remaining <= 7 ? 'warning' : 'success') }}">
                                                {{ $remaining < 0 ? 'Expiré' : $remaining.' j' }}
                                            </span>
                                        @else
                                            -
                                        @endif
                                    </td>
                                    <td class="text-end">
                                        <form id="{{ $subscriptionFormId }}" method="POST" action="{{ route('dashboard.abonnements.dates', $abonnementRow) }}">
                                            @csrf
                                            @method('PUT')
                                            <button class="btn btn-sm btn-primary" type="submit">Sauver</button>
                                        </form>
                                    </td>
                                    @endif
                                @else
                                    <td>-</td>
                                    <td>-</td>
                                    <td>-</td>
                                    <td class="text-end"><a href="{{ route('configuration.ecoles') }}" class="btn btn-sm btn-outline-primary">Attribuer</a></td>
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center text-muted py-4">Aucune école trouvée.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                @if($subscriptionOverview->total() > 0)
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-3">
                        <span class="small text-muted">{{ $subscriptionOverview->firstItem() }} à {{ $subscriptionOverview->lastItem() }} sur {{ number_format($subscriptionOverview->total(), 0, ',', ' ') }} école(s)</span>
                        {{ $subscriptionOverview->links() }}
                    </div>
                @endif
            </div>
        </div>
    </div>

    <!-- Utilisateurs Connectés -->
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm rounded-4 bg-card mb-4 h-100">
            <div class="card-header bg-transparent border-0 p-4 pb-0 d-flex align-items-center justify-content-between">
                <h5 class="fw-bold mb-0"><i class="bi bi-people me-2"></i>En Ligne (15 min)</h5>
                <span class="badge bg-success rounded-pill">{{ $connectedUsers->count() }}</span>
            </div>
            <div class="card-body p-4">
                <div class="table-responsive" style="max-height: 400px; overflow-y: auto;">
                    <table class="table table-hover align-middle mb-0 small">
                        <tbody>
                            @forelse($connectedUsers as $u)
                                <tr>
                                    <td>
                                        <div class="d-flex align-items-center gap-2">
                                            <div class="rounded-circle bg-primary-soft text-primary d-flex align-items-center justify-content-center" style="width:32px; height:32px;">
                                                {{ strtoupper(substr($u->nomPrenom, 0, 1)) }}
                                            </div>
                                            <div>
                                                <div class="fw-bold">{{ $u->nomPrenom }}</div>
                                                <div class="text-muted" style="font-size: 11px;">
                                                    {{ $u->droit }} 
                                                    @if($u->ecole) - <span class="text-primary">{{ $u->ecole->nomEcole }}</span> @endif
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="text-end">
                                        <div class="text-muted" style="font-size: 10px;">Connecté à:</div>
                                        <div class="fw-bold">{{ $u->last_login_at ? $u->last_login_at->format('H:i') : 'N/A' }}</div>
                                        <div class="text-success" style="font-size: 10px;">{{ $u->last_activity ? $u->last_activity->diffForHumans(null, true, true) : 'Maintenant' }}</div>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="2" class="text-center text-muted py-3">Aucun utilisateur connecté récemment.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

@if($pendingValidations->isNotEmpty())
<div class="modal fade" id="pendingValidationsModal" tabindex="-1" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow">
            <div class="modal-header bg-warning">
                <h5 class="modal-title fw-bold text-dark"><i class="bi bi-exclamation-triangle-fill me-2"></i>Abonnements en attente de validation</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted">Vous avez <strong>{{ $pendingValidations->count() }}</strong> demande(s) d'abonnement en attente. Veuillez les traiter pour débloquer l'accès aux écoles concernées.</p>
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>École</th>
                                <th>Formule</th>
                                <th>Montant</th>
                                <th>Preuve</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($pendingValidations->take(5) as $pending)
                            <tr>
                                <td class="fw-bold">
                                    {{ $pending->ecole?->nomEcole ?? 'Inconnue' }}
                                    @if($pending->ecole?->revendeur)
                                        <br><span class="badge bg-info text-dark fw-normal mt-1"><i class="bi bi-briefcase-fill me-1"></i>Revendeur : {{ $pending->ecole->revendeur->nom }}</span>
                                    @endif
                                </td>
                                <td>
                                    {{ $pending->offre?->nom }}<br>
                                    <small class="text-muted">{{ $pending->reference }}</small>
                                </td>
                                <td>{{ number_format($pending->montant, 0, ',', ' ') }} {{ $pending->devise }}@include('abonnements._controle-montant', ['paiement' => $pending])</td>
                                <td>
                                    @if($pending->preuve_url)
                                        <button type="button" class="btn btn-sm btn-outline-primary btn-view-proof" data-proof-url="{{ asset(ltrim($pending->preuve_url, '/')) }}" data-proof-title="Preuve {{ $pending->ecole?->nomEcole ?? '' }}" data-bs-toggle="modal" data-bs-target="#proofPreviewModal">Voir</button>
                                    @else
                                        -
                                    @endif
                                </td>
                                <td style="min-width: 200px;">
                                    <form method="POST" action="{{ route('abonnements.paiements.approve', $pending) }}" class="d-inline-block w-100 mb-1">
                                        @csrf
                                        <div class="input-group input-group-sm">
                                            <input name="review_note" class="form-control" placeholder="Note (opt)">
                                            <button class="btn btn-success" type="submit" title="Valider"><i class="bi bi-check-lg" style="color: white !important; font-weight: bold;"></i></button>
                                        </div>
                                    </form>
                                    <form method="POST" action="{{ route('abonnements.paiements.reject', $pending) }}" class="d-inline-block w-100">
                                        @csrf
                                        <div class="input-group input-group-sm">
                                            <input name="review_note" class="form-control" placeholder="Motif (opt)">
                                            <button class="btn btn-danger" type="submit" title="Rejeter"><i class="bi bi-x-lg" style="color: white !important; font-weight: bold;"></i></button>
                                        </div>
                                    </form>
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @if($pendingValidations->count() > 5)
                    <div class="text-center mt-2 small text-muted">Et {{ $pendingValidations->count() - 5 }} autre(s) demande(s)... <a href="{{ route('abonnements.index', ['status' => 'en_attente']) }}">Voir tout</a></div>
                @endif
            </div>
            <div class="modal-footer bg-light">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Fermer</button>
            </div>
        </div>
    </div>
</div>

<!-- Modal de prévisualisation de la preuve -->
<div class="modal fade" id="proofPreviewModal" tabindex="-1" aria-hidden="true" style="z-index: 1060;">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="proofPreviewTitle">Preuve d'abonnement</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close" data-bs-toggle="modal" data-bs-target="#pendingValidationsModal"></button>
            </div>
            <div class="modal-body text-center">
                <img id="proofPreviewImg" src="" alt="Preuve abonnement" class="img-fluid rounded border" style="max-height:70vh;">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal" data-bs-toggle="modal" data-bs-target="#pendingValidationsModal">Retour aux validations</button>
            </div>
        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const pendingModal = document.getElementById('pendingValidationsModal');
        if (pendingModal && window.bootstrap) {
            new bootstrap.Modal(pendingModal).show();
        }

        document.querySelectorAll('.btn-view-proof').forEach(function (button) {
            button.addEventListener('click', function () {
                document.getElementById('proofPreviewImg').src = this.dataset.proofUrl || '';
                document.getElementById('proofPreviewTitle').textContent = this.dataset.proofTitle || 'Preuve d\'abonnement';
            });
        });
    });
</script>
@endif

<style>
    .widget-icon { width: 54px; height: 54px; display: flex; align-items: center; justify-content: center; }
    .bg-primary-soft { background-color: rgba(var(--bs-primary-rgb), 0.1); }
    .bg-success-soft { background-color: rgba(var(--bs-success-rgb), 0.1); }
    .bg-danger-soft { background-color: rgba(var(--bs-danger-rgb), 0.1); }
</style>
@endsection
