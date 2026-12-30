@extends('layouts.app')

@section('content')
    @php
        $isEdit = $mode === 'edit';
        $isPublic = old('type_contrat', $enseignant->type_contrat_enseignant) === 'FONCTIONNAIRE';
        $action = $isEdit ? route('enseignants.update', $enseignant->id_enseignant) : route('enseignants.store');
        $contratsAutorises = $contratsAutorises ?? ['CDI' => 'CDI', 'CDD' => 'CDD', 'VCT' => 'VCT', 'FONCTIONNAIRE' => 'FONCTIONNAIRE'];
    @endphp

    <div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
        <div class="breadcrumb-title pe-3">Enseignants</div>
        <div class="ps-3">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0 p-0">
                    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}"><i class="bi bi-house-door"></i></a></li>
                    <li class="breadcrumb-item"><a href="{{ route('enseignants.index') }}">Liste des enseignants</a></li>
                    <li class="breadcrumb-item active" aria-current="page">{{ $isEdit ? 'Modification' : 'Enregistrement' }}</li>
                </ol>
            </nav>
        </div>
    </div>

    @if($errors->any())
        <div class="alert alert-danger border-0 border-start border-danger border-4">{{ $errors->first() }}</div>
    @endif
    @if(session('success'))
        <div class="alert alert-success border-0 border-start border-success border-4">{{ session('success') }}</div>
    @endif

    <form method="POST" action="{{ $action }}" enctype="multipart/form-data" id="enseignant-form">
        @csrf
        @if($isEdit)
            @method('PUT')
        @endif

        <div class="card theme-card shadow-sm">
            <div class="card-header">
                <h5 class="mb-0 fw-bold">{{ $isEdit ? 'Modifier l’enseignant' : 'Nouvel enseignant' }}</h5>
            </div>
            <div class="card-body">
                <div class="row g-4">
                    <div class="col-lg-10">
                        <h6 class="fw-bold mb-3">Informations personnelles</h6>
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label">Nom & Prénom <span class="text-danger">*</span></label>
                                <input name="nom_prenom" type="text" class="form-control" value="{{ old('nom_prenom', $enseignant->nom_prenom_enseignant) }}" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Genre</label>
                                <select name="genre" class="form-select">
                                    <option value="">Choisir...</option>
                                    <option value="Feminin" @selected(old('genre', $enseignant->genre_enseignant) === 'Feminin')>Feminin</option>
                                    <option value="Masculin" @selected(old('genre', $enseignant->genre_enseignant) === 'Masculin')>Masculin</option>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Email</label>
                                <input name="email" type="email" class="form-control" value="{{ old('email', $enseignant->email_enseignant) }}">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Téléphone <span class="text-danger">*</span></label>
                                <input name="telephone" type="tel" class="form-control" maxlength="20" inputmode="tel" placeholder="76 12 34 56" value="{{ old('telephone', $enseignant->telephone_enseignant) }}" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Date de naissance</label>
                                <input name="date_naissance" type="date" class="form-control" value="{{ old('date_naissance', $enseignant->date_naissance_enseignant) }}">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Lieu de naissance</label>
                                <input name="lieu_naissance" type="text" class="form-control" value="{{ old('lieu_naissance', $enseignant->lieu_naissance_enseignant) }}">
                            </div>
                        </div>

                        <h6 class="fw-bold mb-3 mt-4">Informations professionnelles</h6>
                        <div class="row g-3">
                            <div class="col-md-4">
                                <label class="form-label">Diplôme</label>
                                <input name="diplome" type="text" class="form-control" value="{{ old('diplome', $enseignant->diplome_enseignant) }}" @if(!empty($suggestions['diplome'])) list="liste-diplomes" autocomplete="off" @endif>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label">Spécialité</label>
                                <input name="specialite" type="text" class="form-control" value="{{ old('specialite', $enseignant->specialite) }}" placeholder="Ex: Mathématiques, Français, Sciences..." @if(!empty($suggestions['specialite'])) list="liste-specialites" autocomplete="off" @endif>
                            </div>
                            @if($ecole?->estSuperieur())
                                {{-- Supérieur : le grade fixe les heures dues et les tarifs (grille de la licence). --}}
                                <div class="col-md-4">
                                    <label class="form-label">Grade universitaire</label>
                                    <select name="grade_universitaire" class="form-select">
                                        <option value="">—</option>
                                        @foreach(\App\Support\Universite\ServiceEnseignants::GRADES as $cle => $libelle)
                                            <option value="{{ $cle }}" @selected(old('grade_universitaire', $enseignant->grade_universitaire) === $cle)>{{ $libelle }}</option>
                                        @endforeach
                                    </select>
                                    <div class="form-text">Vacataire : payé au tarif de son grade par type de cours (CM, TD, TP). Permanent : heures dues, puis heures complémentaires.</div>
                                </div>
                            @endif
                            <div class="col-md-4">
                                <label class="form-label">Type de contrat</label>
                                <select name="type_contrat" id="type_contrat" class="form-select">
                                    @foreach($contratsAutorises as $value => $label)
                                        <option value="{{ $value }}" @selected(old('type_contrat', $enseignant->type_contrat_enseignant ?: array_key_first($contratsAutorises)) === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-4 private-field">
                                <label class="form-label">Salaire</label>
                                <input name="salaire" type="number" class="form-control" min="0" step="0.01" value="{{ old('salaire', $enseignant->salaire_enseignant) }}">
                            </div>
                            <div class="col-md-4 private-field">
                                <label class="form-label">Mois payés dans l'année scolaire</label>
                                <select name="salaire_mois_mode" class="form-select">
                                    <option value="9" @selected((int) old('salaire_mois_mode', $enseignant->salaire_mois_mode ?? 12) === 9)>9 mois sur 12</option>
                                    <option value="12" @selected((int) old('salaire_mois_mode', $enseignant->salaire_mois_mode ?? 12) === 12)>12 mois sur 12</option>
                                </select>
                            </div>
                            <div class="col-md-4 cdd-field">
                                <label class="form-label">Durée du contrat</label>
                                <input name="duree_contrat" type="text" class="form-control" value="{{ old('duree_contrat', $enseignant->duree_contrat) }}">
                            </div>
                            @if(($avecCarriere ?? false) && $ecole && !$ecole->estPublique())
                                <div class="col-md-4 private-field">
                                    <label class="form-label">Taux de l'heure supplémentaire</label>
                                    <input name="taux_heure_sup" type="number" class="form-control" min="0" step="1" value="{{ old('taux_heure_sup', $enseignant->taux_heure_sup) }}" placeholder="F CFA par heure">
                                    <div class="form-text">Heures émargées au-delà du volume normal de la carrière, payées à part du salaire.</div>
                                </div>
                            @endif
                            @unless($ecole?->estSuperieur())
                            <div class="col-md-4 vct-field">
                                <label class="form-label">Nombre d'heures/semaine</label>
                                <input name="nombre_heure" type="number" class="form-control" min="0" value="{{ old('nombre_heure', $enseignant->nombre_heure) }}">
                            </div>
                            <div class="col-md-4 vct-field">
                                <label class="form-label">Prix par heure</label>
                                <input name="prix_heure" type="number" class="form-control" min="0" step="0.01" value="{{ old('prix_heure', $enseignant->prix_heure) }}">
                            </div>
                            @endunless
                        </div>

                        <div id="public-fields" class="mt-4">
                            <h6 class="fw-bold mb-3">Informations fonctionnaire</h6>
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label class="form-label">Statut matrimonial</label>
                                    <select name="statut_matrimonial" class="form-select">
                                        <option value="">Choisir...</option>
                                        @foreach(['Célibataire', 'Marié(e)', 'Divorcé(e)', 'Veuf(ve)'] as $statut)
                                            <option value="{{ $statut }}" @selected(old('statut_matrimonial', $enseignant->statut_matrimonial) === $statut)>{{ $statut }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Nombre d'enfants</label>
                                    <input name="nombre_enfants" type="number" class="form-control" min="0" value="{{ old('nombre_enfants', $enseignant->nombre_enfants ?? 0) }}">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Service employeur</label>
                                    <input name="service_employeur" type="text" class="form-control" value="{{ old('service_employeur', $enseignant->service_employeur) }}">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Ancienneté</label>
                                    <input name="anciennete_annees" id="anciennete" type="number" class="form-control" min="0" value="{{ old('anciennete_annees', $enseignant->anciennete_annees ?? 0) }}">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Nom & Prénom du père</label>
                                    <input name="pere_nom_prenom" type="text" class="form-control" value="{{ old('pere_nom_prenom', $enseignant->pere_nom_prenom) }}">
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">Nom & Prénom de la mère</label>
                                    <input name="mere_nom_prenom" type="text" class="form-control" value="{{ old('mere_nom_prenom', $enseignant->mere_nom_prenom) }}">
                                </div>
                            </div>
                        </div>

                        @if($avecCarriere ?? false)
                            @php
                                $c = fn ($champ) => old('etp.'.$champ, $carriere->{$champ} ?? null);
                                $grades = \App\Support\Modulaire\CarriereEnseignant::GRADES;
                            @endphp
                            <div class="mt-4">
                                <h6 class="fw-bold mb-1">Carrière</h6>
                                <p class="form-text mt-0 mb-3">Grade, échelon et décisions : repris sur la fiche d'actualisation et utilisés pour les heures supplémentaires.</p>
                                <input type="hidden" name="etp[present]" value="1">
                                <div class="row g-3">
                                    <div class="col-md-4">
                                        <label class="form-label">Statut</label>
                                        <select name="etp[statut_agent]" id="etp_statut" class="form-select" data-sans-recherche data-par-contrat='@json(\App\Support\Modulaire\CarriereEnseignant::STATUT_PAR_CONTRAT)'>
                                            <option value="">Choisir...</option>
                                            @foreach(\App\Support\Modulaire\CarriereEnseignant::STATUTS as $valeur => $libelle)
                                                <option value="{{ $valeur }}" @selected($c('statut_agent') === $valeur)>{{ $libelle }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label">Grade</label>
                                        <select name="etp[grade]" id="etp_grade" class="form-select" data-sans-recherche>
                                            <option value="">Choisir...</option>
                                            @foreach($grades as $grade => $heures)
                                                <option value="{{ $grade }}" data-heures="{{ $heures }}" @selected($c('grade') === $grade)>{{ $grade }}{{ $heures ? ' ('.$heures.' h/sem.)' : '' }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label">Volume horaire normal (h/semaine)</label>
                                        <input name="etp[volume_horaire_normal]" id="etp_volume" type="number" class="form-control" min="0" max="40" step="0.5" value="{{ $c('volume_horaire_normal') !== null ? (float) $c('volume_horaire_normal') : '' }}" placeholder="Celui du grade si vide">
                                    </div>
                                    @if($ecole && $ecole->estPublique())
                                    <div class="col-12">
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="etp[administratif]" value="1" id="etp_administratif" @checked((bool) $c('administratif'))>
                                            <label class="form-check-label fw-semibold" for="etp_administratif">En poste dans l'administration (il donne cours en plus)</label>
                                        </div>
                                        <div class="form-text mt-0">Directeur, directeur des études, surveillant… : son volume normal est de 0 h, toutes les heures qu'il fait en classe sont des heures supplémentaires.</div>
                                    </div>
                                    @endif
                                    <div class="col-md-4">
                                        <label class="form-label">Corps</label>
                                        <input name="etp[corps]" type="text" class="form-control" maxlength="120" value="{{ $c('corps') }}" placeholder="Ex : Professeur de l'enseignement technique" list="liste-corps" autocomplete="off">
                                    </div>
                                    <div class="col-md-2">
                                        <label class="form-label">Catégorie</label>
                                        <select name="etp[categorie]" class="form-select" data-sans-recherche>
                                            <option value="">–</option>
                                            @foreach(\App\Support\Modulaire\CarriereEnseignant::CATEGORIES as $cat)
                                                <option value="{{ $cat }}" @selected($c('categorie') === $cat)>{{ $cat }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label">Classe</label>
                                        <input name="etp[classe]" type="number" class="form-control" min="1" max="9" value="{{ $c('classe') }}">
                                    </div>
                                    <div class="col-md-3">
                                        <label class="form-label">Échelon</label>
                                        <input name="etp[echelon]" type="number" class="form-control" min="1" max="20" value="{{ $c('echelon') }}">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label">Niveau d'étude</label>
                                        <select name="etp[niveau_etude]" class="form-select" data-sans-recherche>
                                            <option value="">Choisir...</option>
                                            @foreach(\App\Support\Modulaire\CarriereEnseignant::NIVEAUX as $niveau)
                                                <option value="{{ $niveau }}" @selected($c('niveau_etude') === $niveau)>{{ $niveau }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label">Filière d'origine</label>
                                        <input name="etp[filiere]" type="text" class="form-control" maxlength="120" value="{{ $c('filiere') }}" list="liste-filieres" autocomplete="off">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label">Pays de naissance</label>
                                        <input name="etp[pays_naissance]" type="text" class="form-control" maxlength="80" value="{{ $c('pays_naissance') }}">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label">Année de recrutement</label>
                                        <input name="etp[annee_recrutement]" id="etp_recrutement" type="number" class="form-control" min="1960" max="{{ date('Y') }}" value="{{ $c('annee_recrutement') }}">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label">Date de prise de service</label>
                                        <input name="etp[date_prise_service]" type="date" class="form-control" value="{{ $c('date_prise_service') }}">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label">N° décision de recrutement</label>
                                        <input name="etp[decision_recrutement]" type="text" class="form-control" maxlength="120" value="{{ $c('decision_recrutement') }}">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label">N° décision du grade</label>
                                        <input name="etp[decision_grade]" type="text" class="form-control" maxlength="120" value="{{ $c('decision_grade') }}">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label">N° décision du dernier avancement</label>
                                        <input name="etp[decision_avancement]" type="text" class="form-control" maxlength="120" value="{{ $c('decision_avancement') }}">
                                    </div>
                                </div>
                                @foreach(['corps' => 'liste-corps', 'filiere' => 'liste-filieres', 'specialite' => 'liste-specialites', 'diplome' => 'liste-diplomes'] as $cle => $idListe)
                                    <datalist id="{{ $idListe }}">@foreach($suggestions[$cle] ?? [] as $v)<option value="{{ $v }}"></option>@endforeach</datalist>
                                @endforeach
                            </div>
                        @endif
                    </div>

                    <div class="col-lg-2">
                        <div class="card theme-card">
                            <div class="card-body">
                                <label class="form-label">Matricule</label>
                                <input type="text" name="matricule" id="matricule" class="form-control mb-3" value="{{ old('matricule', $enseignant->matricule) }}" placeholder="Auto si vide">
                                <input type="file" name="avatar" class="form-control d-none" id="avatarInput" accept="image/*">
                                <img id="avatarPreview" src="{{ asset($enseignant->avatar_enseignant ?: 'assets/images/avatars/avatar-1.png') }}" alt="Avatar" class="w-100 rounded" style="cursor:pointer; object-fit: cover; aspect-ratio: 1 / 1;" onclick="document.getElementById('avatarInput').click();">
                            </div>
                        </div>
                    </div>
                </div>

                <div class="d-flex justify-content-between mt-4">
                    <a href="{{ route('enseignants.index') }}" class="btn btn-light px-4">Retour</a>
                    <button type="submit" class="btn btn-primary px-4">{{ $isEdit ? 'Modifier' : 'Envoyer' }}</button>
                </div>
            </div>
        </div>
    </form>
@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const typeContrat = document.getElementById('type_contrat');
            const avatarInput = document.getElementById('avatarInput');
            const avatarPreview = document.getElementById('avatarPreview');

            function toggleContractFields() {
                const type = typeContrat.value;
                document.querySelectorAll('.private-field').forEach(el => el.style.display = ['CDI', 'CDD'].includes(type) ? '' : 'none');
                document.querySelectorAll('.cdd-field').forEach(el => el.style.display = type === 'CDD' ? '' : 'none');
                document.querySelectorAll('.vct-field').forEach(el => el.style.display = type === 'VCT' ? '' : 'none');
                document.getElementById('public-fields').style.display = type === 'FONCTIONNAIRE' ? '' : 'none';
            }

            typeContrat.addEventListener('change', toggleContractFields);

            // Statut proposé d'après le contrat, tant qu'il n'a pas été choisi.
            const statut = document.getElementById('etp_statut');
            if (statut) {
                const parContrat = JSON.parse(statut.dataset.parContrat || '{}');
                const proposer = () => { if (!statut.value && parContrat[typeContrat.value]) statut.value = parContrat[typeContrat.value]; };
                typeContrat.addEventListener('change', () => { if (statut.dataset.auto === '1' || !statut.value) { statut.value = parContrat[typeContrat.value] || ''; statut.dataset.auto = '1'; } });
                statut.addEventListener('change', () => { statut.dataset.auto = '0'; });
                if (!statut.value) { proposer(); statut.dataset.auto = '1'; }
            }

            // Ancienneté calculée à partir de l'année de recrutement (si elle n'est pas déjà saisie).
            const recrutement = document.getElementById('etp_recrutement');
            const anciennete = document.getElementById('anciennete');
            if (recrutement && anciennete) {
                recrutement.addEventListener('change', () => {
                    const annee = parseInt(recrutement.value, 10);
                    if (annee > 1950 && (!anciennete.value || anciennete.value === '0' || anciennete.dataset.auto === '1')) {
                        anciennete.value = Math.max(0, new Date().getFullYear() - annee);
                        anciennete.dataset.auto = '1';
                    }
                });
            }

            // Grade choisi : son volume horaire normal en indication.
            const grade = document.getElementById('etp_grade');
            const volume = document.getElementById('etp_volume');
            if (grade && volume) {
                const indiquer = () => { volume.placeholder = grade.selectedOptions[0]?.dataset.heures ? grade.selectedOptions[0].dataset.heures + ' h (grade)' : 'Celui du grade si vide'; };
                grade.addEventListener('change', indiquer);
                indiquer();
            }
            toggleContractFields();

            avatarInput.addEventListener('change', function (event) {
                const file = event.target.files[0];
                if (file && file.type.startsWith('image/')) {
                    const reader = new FileReader();
                    reader.onload = e => avatarPreview.src = e.target.result;
                    reader.readAsDataURL(file);
                }
            });
        });
    </script>
@endpush
