@extends('layouts.app')

@section('title', 'Comptes des enseignants')

@section('content')
@php
    $onglets = ['en_attente' => 'En attente', 'validee' => 'Validées', 'refusee' => 'Refusées', 'toutes' => 'Toutes'];
    $badges = ['en_attente' => 'bg-warning text-dark', 'validee' => 'bg-success', 'refusee' => 'bg-secondary'];
@endphp

@if(session('success'))
    <div class="alert alert-success border-0 shadow-sm">{{ session('success') }}</div>
@endif
@if(session('error'))
    <div class="alert alert-danger border-0 shadow-sm">{{ session('error') }}</div>
@endif
@if($errors->any())
    <div class="alert alert-danger border-0 shadow-sm">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
@endif

{{-- Lien d'inscription --}}
<div class="card theme-card shadow-sm mb-4">
    <div class="card-header theme-header">
        <h5 class="mb-0 fw-bold"><i class="bi bi-link-45deg me-2"></i>Lien de demande de compte</h5>
    </div>
    <div class="card-body">
        <p class="small text-muted">
            Chaque enseignant ouvre ce lien (ou scanne le QR code), donne son nom, son téléphone et choisit son mot de passe.
            Aucun compte n'est ouvert sans votre validation. Le lien peut circuler hors de l'établissement :
            ouvrez-le seulement le temps des inscriptions, et changez-le au moindre doute.
        </p>
        @if($lien)
            <div class="row g-3 align-items-center">
                <div class="col-auto"><img src="{{ $qr }}" alt="QR code du lien" width="160" height="160" class="border rounded"></div>
                <div class="col">
                    <div class="mb-2"><span class="badge bg-success">Ouvert</span> jusqu'au <strong>{{ $ouvertJusquAu->format('d/m/Y à H:i') }}</strong></div>
                    <div class="input-group mb-2">
                        <input type="text" class="form-control font-monospace" value="{{ $lien }}" id="lien-inscription" readonly>
                        <button type="button" class="btn btn-outline-secondary" id="copier-lien"><i class="bi bi-clipboard"></i> Copier</button>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <a href="{{ route('comptes-enseignants.affiche') }}" target="_blank" rel="noopener" class="btn btn-sm btn-primary"><i class="bi bi-printer me-1"></i>Imprimer l'affiche (QR code)</a>
                        <form method="POST" action="{{ route('comptes-enseignants.lien') }}" class="d-flex gap-2">
                            @csrf
                            <input type="hidden" name="action" value="ouvrir">
                            <select name="jours" class="form-select form-select-sm w-auto">
                                @foreach([1, 3, 7, 14, $joursMax] as $j)
                                    <option value="{{ $j }}" @selected($j === $joursOuverture)>{{ $j }} jour{{ $j > 1 ? 's' : '' }}</option>
                                @endforeach
                            </select>
                            <button class="btn btn-sm btn-outline-primary">Prolonger</button>
                        </form>
                        <form method="POST" action="{{ route('comptes-enseignants.lien') }}" data-confirm="Fermer le lien ?" data-confirm-text="Plus personne ne pourra envoyer de demande. Les demandes reçues restent à traiter.">
                            @csrf <input type="hidden" name="action" value="fermer">
                            <button class="btn btn-sm btn-outline-danger"><i class="bi bi-lock"></i> Fermer</button>
                        </form>
                        <form method="POST" action="{{ route('comptes-enseignants.lien') }}" data-confirm="Changer le lien ?" data-confirm-text="L'ancien lien et l'ancien QR code ne marcheront plus." data-confirm-danger="1">
                            @csrf <input type="hidden" name="action" value="changer">
                            <button class="btn btn-sm btn-outline-warning"><i class="bi bi-arrow-repeat"></i> Changer le lien</button>
                        </form>
                    </div>
                </div>
            </div>
        @else
            <div class="mb-2"><span class="badge bg-secondary">Fermé</span> personne ne peut envoyer de demande.</div>
            <form method="POST" action="{{ route('comptes-enseignants.lien') }}" class="d-flex flex-wrap gap-2 align-items-center">
                @csrf
                <input type="hidden" name="action" value="ouvrir">
                <label class="small">Ouvrir pendant</label>
                <select name="jours" class="form-select form-select-sm w-auto">
                    @foreach([1, 3, 7, 14, $joursMax] as $j)
                        <option value="{{ $j }}" @selected($j === $joursOuverture)>{{ $j }} jour{{ $j > 1 ? 's' : '' }}</option>
                    @endforeach
                </select>
                <button class="btn btn-sm btn-primary"><i class="bi bi-unlock"></i> Ouvrir le lien</button>
            </form>
        @endif
    </div>
</div>

{{-- Demandes --}}
<div class="card theme-card shadow-sm mb-4">
    <div class="card-header theme-header d-flex flex-wrap justify-content-between align-items-center gap-2">
        <h5 class="mb-0 fw-bold"><i class="bi bi-person-check me-2"></i>Demandes de compte @if($enAttente)<span class="badge bg-warning text-dark">{{ $enAttente }}</span>@endif</h5>
        <div class="btn-group btn-group-sm">
            @foreach($onglets as $cle => $libelle)
                <a href="{{ route('comptes-enseignants.index', ['statut' => $cle]) }}" class="btn {{ $statut === $cle ? 'btn-light' : 'btn-outline-light' }}">{{ $libelle }}</a>
            @endforeach
        </div>
    </div>
    <div class="card-body">
        <div class="alert alert-warning small border-0">
            <i class="bi bi-shield-exclamation me-1"></i>
            Avant de valider, vérifiez que la demande vient bien de l'enseignant : demandez-lui le <strong>code de sa demande</strong>
            (affiché après l'envoi). Une demande <span class="badge bg-danger">doublon</span> (plusieurs demandes pour un même numéro)
            ne peut être validée qu'après avoir refusé les autres.
        </div>
        @if($demandes->isEmpty())
            <p class="text-muted mb-0">Aucune demande.</p>
        @else
        <form method="POST" action="{{ route('comptes-enseignants.traiter') }}" id="form-demandes">
            @csrf
            <div class="table-responsive">
                <table class="table table-sm align-middle">
                    <thead><tr>
                        <th><input type="checkbox" class="form-check-input" id="tout-cocher" aria-label="Tout cocher"></th>
                        <th>Nom</th><th>Téléphone</th><th>Code</th><th>Fiche enseignant</th><th>Reçue le</th><th>Statut</th>
                    </tr></thead>
                    <tbody>
                    @foreach($demandes as $d)
                        <tr>
                            <td>@if($d->statut === 'en_attente')<input type="checkbox" name="ids[]" value="{{ $d->id }}" class="form-check-input case-demande">@endif</td>
                            <td>
                                {{ $d->nom }}
                                @if($d->email)<div class="small text-muted">{{ $d->email }}</div>@endif
                            </td>
                            <td>{{ $d->telephone }} @if($d->doublon)<span class="badge bg-danger">doublon</span>@endif</td>
                            <td class="font-monospace">{{ $d->reference }}</td>
                            <td>
                                @if($d->statut !== 'en_attente')
                                    {{ $d->fiche?->nom_prenom_enseignant ?? '—' }}
                                @elseif($d->fiche)
                                    {{ $d->fiche->nom_prenom_enseignant }}
                                    @if($d->nom_different)<div><span class="badge bg-warning text-dark">nom différent</span></div>@endif
                                @else
                                    <div class="small text-danger mb-1">Numéro sur aucune fiche</div>
                                    <select name="fiche[{{ $d->id }}]" class="form-select form-select-sm">
                                        <option value="">— choisir la fiche —</option>
                                        <option value="nouvelle">Créer la fiche (nom et téléphone de la demande)</option>
                                        @foreach($fiches as $f)
                                            <option value="{{ $f->id_enseignant }}">{{ $f->nom_prenom_enseignant }}{{ $f->telephone_enseignant ? ' — '.$f->telephone_enseignant : '' }}</option>
                                        @endforeach
                                    </select>
                                @endif
                            </td>
                            <td class="small">{{ \Illuminate\Support\Carbon::parse($d->created_at)->format('d/m/Y H:i') }}</td>
                            <td>
                                <span class="badge {{ $badges[$d->statut] ?? 'bg-light text-dark' }}">{{ $onglets[$d->statut] ?? $d->statut }}</span>
                                @if($d->motif)<div class="small text-muted">{{ $d->motif }}</div>@endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            @if($demandes->contains('statut', 'en_attente'))
                <div class="d-flex flex-wrap gap-2 align-items-center">
                    <button type="submit" name="action" value="valider" class="btn btn-success"
                            data-confirm="Valider les demandes cochées ?" data-confirm-text="Chaque enseignant pourra se connecter avec son téléphone et son mot de passe.">
                        <i class="bi bi-check2-all me-1"></i>Valider
                    </button>
                    <input type="text" name="motif" class="form-control w-auto" maxlength="255" placeholder="Motif du refus (facultatif)">
                    <button type="submit" name="action" value="refuser" class="btn btn-outline-danger"
                            data-confirm="Refuser les demandes cochées ?" data-confirm-danger="1">
                        <i class="bi bi-x-circle me-1"></i>Refuser
                    </button>
                </div>
            @endif
        </form>
        @endif
    </div>
</div>

{{-- Création en groupe --}}
<div class="card theme-card shadow-sm mb-4">
    <div class="card-header theme-header">
        <h5 class="mb-0 fw-bold"><i class="bi bi-people me-2"></i>Créer les comptes en groupe</h5>
    </div>
    <div class="card-body">
        <p class="small text-muted">
            Pour les enseignants qui n'ont pas de compte : identifiant = téléphone de la fiche, mot de passe temporaire
            (valable {{ \App\Services\Enseignants\ComptesEnseignants::DUREE_FICHE_HEURES / 24 }} jours, à changer à la première connexion).
            Vous téléchargez une fiche PDF à découper : remettez chaque coupon en main propre, puis détruisez la fiche.
            Les mots de passe ne sont gardés nulle part : la fiche ne peut pas être téléchargée une deuxième fois.
        </p>
        @if($sansCompte->isEmpty())
            <p class="text-muted mb-0">Tous les enseignants ont un compte.</p>
        @else
        <form method="POST" action="{{ route('comptes-enseignants.groupe') }}" id="form-groupe"
              data-confirm="Créer les comptes cochés ?" data-confirm-text="La fiche PDF des mots de passe sera téléchargée une seule fois.">
            @csrf
            <div class="table-responsive" style="max-height:420px">
                <table class="table table-sm align-middle">
                    <thead class="sticky-top bg-white"><tr>
                        <th><input type="checkbox" class="form-check-input" id="tout-cocher-groupe" aria-label="Tout cocher"></th>
                        <th>Enseignant</th><th>Téléphone</th>
                    </tr></thead>
                    <tbody>
                    @foreach($sansCompte as $e)
                        @php $tel = trim((string) $e->telephone_enseignant); @endphp
                        <tr class="{{ $tel === '' ? 'text-muted' : '' }}">
                            <td><input type="checkbox" name="enseignants[]" value="{{ $e->id_enseignant }}" class="form-check-input case-groupe" @disabled($tel === '')></td>
                            <td>{{ $e->nom_prenom_enseignant }}</td>
                            <td>{{ $tel !== '' ? $tel : 'pas de téléphone : complétez la fiche' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="row g-2 align-items-end mt-1">
                <div class="col-sm-6 col-lg-4">
                    <label for="pwd_confirmation_admin" class="form-label small">Mot de passe du compte connecté (<strong>{{ auth()->user()->nomPrenom }}</strong>)</label>
                    {{-- Pas de remplissage automatique : le navigateur y mettait un mot de passe enregistré, parfois d'un autre compte. --}}
                    <input type="password" id="pwd_confirmation_admin" name="pwd_confirmation_admin" class="form-control @error('pwd_confirmation_admin') is-invalid @enderror"
                           required autocomplete="new-password" readonly onfocus="this.removeAttribute('readonly')" value="">
                    @error('pwd_confirmation_admin')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-auto">
                    <button type="submit" class="btn btn-primary"><i class="bi bi-file-earmark-pdf me-1"></i>Créer les comptes et télécharger la fiche</button>
                </div>
            </div>
            <div class="small text-muted mt-2">Après le téléchargement, rechargez la page pour voir la liste à jour.</div>
        </form>
        @endif
    </div>
</div>
@endsection

@push('scripts')
<script>
    (function () {
        const copier = document.getElementById('copier-lien');
        if (copier) copier.addEventListener('click', function () {
            const champ = document.getElementById('lien-inscription');
            champ.select();
            (navigator.clipboard ? navigator.clipboard.writeText(champ.value) : Promise.reject()).catch(function () { document.execCommand('copy'); });
            copier.innerHTML = '<i class="bi bi-check2"></i> Copié';
        });
        [['tout-cocher', '.case-demande'], ['tout-cocher-groupe', '.case-groupe:not(:disabled)']].forEach(function (p) {
            const tout = document.getElementById(p[0]);
            if (tout) tout.addEventListener('change', function () {
                document.querySelectorAll(p[1]).forEach(function (c) { c.checked = tout.checked; });
            });
        });
    })();
</script>
@endpush
