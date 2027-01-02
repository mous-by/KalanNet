@extends('layouts.app')

@section('content')
@php $lv2ParClasse = \App\Support\Lv2::parClasse($classes); @endphp
    <div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
        <div class="breadcrumb-title pe-3">{{ __('eleves.title') }}</div>
        <div class="ps-3">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0 p-0">
                    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}"><i class="bi bi-house-door"></i></a></li>
                    <li class="breadcrumb-item"><a href="{{ route('eleves.index') }}">{{ __('eleves.list_link') }}</a></li>
                    <li class="breadcrumb-item active">{{ __('eleves.breadcrumb_edit') }}</li>
                </ol>
            </nav>
        </div>
    </div>

    @if($errors->any())
        <div class="alert alert-danger border-0 border-start border-danger border-4">{{ $errors->first() }}</div>
    @endif

    <div class="card theme-card shadow-sm">
        <div class="card-header theme-header">
            <h5 class="mb-0 fw-bold">{{ __('eleves.edit_title') }}</h5>
        </div>
        <div class="card-body p-4 p-lg-5">
            <form action="{{ route('eleves.update', $eleve->id_eleve) }}" method="POST" enctype="multipart/form-data">
                @csrf
                @method('PUT')
                <div class="row g-4">
                    <div class="col-md-4">
                        <label class="form-label small fw-bold text-uppercase">{{ __('eleves.label_prenom') }} <span class="text-danger">*</span></label>
                        <input type="text" name="prenom_eleve" class="form-control" value="{{ old('prenom_eleve', $eleve->prenom_eleve) }}" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold text-uppercase">{{ __('eleves.label_nom') }} <span class="text-danger">*</span></label>
                        <input type="text" name="nom_eleve" class="form-control" value="{{ old('nom_eleve', $eleve->nom_eleve) }}" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold text-uppercase">{{ __('eleves.label_matricule') }}</label>
                        <input type="text" name="matricule" class="form-control" value="{{ old('matricule', $eleve->matricule) }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold text-uppercase">{{ __('eleves.label_genre') }} <span class="text-danger">*</span></label>
                        <select name="genre_eleve" class="form-select" required>
                            <option value="Masculin" @selected(old('genre_eleve', $eleve->genre_eleve) === 'Masculin')>{{ __('eleves.genre_masculin') }}</option>
                            <option value="Féminin" @selected(old('genre_eleve', $eleve->genre_eleve) === 'Féminin')>{{ __('eleves.genre_feminin') }}</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold text-uppercase">{{ __('eleves.label_date_naissance') }}</label>
                        <input type="text" name="date_naissance" class="form-control" value="{{ old('date_naissance', \App\Support\DateNaissance::pourSaisie($eleve->date_naissance)) }}" placeholder="{{ __('eleves.date_naissance_placeholder') }}" maxlength="30" autocomplete="off">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold text-uppercase">{{ __('eleves.label_lieu_naissance') }}</label>
                        <input type="text" name="lieu_naiss" class="form-control" value="{{ old('lieu_naiss', $eleve->lieu_naiss) }}">
                    </div>
                    @if(str_starts_with((string) optional(\App\Models\Classe::find($eleve->id_classe))->ordreEnseignement, 'secondaire') || $eleve->annee_def)
                        <div class="col-md-4">
                            <label class="form-label small fw-bold text-uppercase" for="annee_def">Année du DEF (CG)</label>
                            <input type="number" name="annee_def" id="annee_def" class="form-control" min="1980" max="{{ date('Y') + 1 }}" value="{{ old('annee_def', $eleve->annee_def) }}" placeholder="ex. 2026 pour CG26">
                            <div class="form-text">Compte la scolarité au lycée dans les rapports du secondaire.</div>
                        </div>
                    @endif
                    @php
                        $classeEtp = \App\Models\Classe::find($eleve->id_classe);
                        $etp = $eleve->id_eleve ? \Illuminate\Support\Facades\DB::table('eleves_etp')->where('id_eleve', $eleve->id_eleve)->first() : null;
                    @endphp
                    @if($classeEtp?->estModulaire() || $etp)
                        <div class="col-12"><div class="fw-bold small text-uppercase text-muted mt-2">Formation modulaire (ETP)</div></div>
                        <div class="col-md-4"><label class="form-label small fw-bold text-uppercase" for="etp_def_lieu">Lieu du DEF</label>
                            <input type="text" name="etp[def_lieu]" id="etp_def_lieu" class="form-control" maxlength="120" value="{{ old('etp.def_lieu', $etp?->def_lieu) }}"></div>
                        <div class="col-md-4"><label class="form-label small fw-bold text-uppercase" for="etp_def_numero">N° de place au DEF</label>
                            <input type="text" name="etp[def_numero_place]" id="etp_def_numero" class="form-control" maxlength="30" value="{{ old('etp.def_numero_place', $etp?->def_numero_place) }}"></div>
                        <div class="col-md-4"><label class="form-label small fw-bold text-uppercase" for="etp_cap">CAP d'origine</label>
                            <input type="text" name="etp[cap_origine]" id="etp_cap" class="form-control" maxlength="190" value="{{ old('etp.cap_origine', $etp?->cap_origine) }}" placeholder="Pour un BT après un CAP"></div>
                        <div class="col-md-4"><div class="form-check mt-4"><input type="hidden" name="etp[reoriente]" value="0">
                            <input class="form-check-input" type="checkbox" name="etp[reoriente]" value="1" id="etp_reoriente" @checked(old('etp.reoriente', $etp?->reoriente))>
                            <label class="form-check-label" for="etp_reoriente">Réorienté ou transféré</label></div></div>
                        <div class="col-md-8"><label class="form-label small fw-bold text-uppercase" for="etp_origine">Établissement d'origine</label>
                            <input type="text" name="etp[etablissement_origine]" id="etp_origine" class="form-control" maxlength="190" value="{{ old('etp.etablissement_origine', $etp?->etablissement_origine) }}"></div>
                        <div class="col-md-8"><label class="form-label small fw-bold text-uppercase" for="etp_exclusion">Exclusion : motif</label>
                            <input type="text" name="etp[exclusion_motif]" id="etp_exclusion" class="form-control" maxlength="255" value="{{ old('etp.exclusion_motif', $etp?->exclusion_motif) }}"></div>
                        <div class="col-md-4"><label class="form-label small fw-bold text-uppercase" for="etp_exclusion_annee">Année de l'exclusion</label>
                            <input type="number" name="etp[exclusion_annee]" id="etp_exclusion_annee" class="form-control" min="1980" max="{{ date('Y') + 1 }}" value="{{ old('etp.exclusion_annee', $etp?->exclusion_annee) }}"></div>
                        <div class="col-md-4"><label class="form-label small fw-bold text-uppercase" for="etp_pere">Prénom du père</label>
                            <input type="text" name="etp[pere_prenom]" id="etp_pere" class="form-control" maxlength="120" value="{{ old('etp.pere_prenom', $etp?->pere_prenom ?? null) }}"></div>
                        <div class="col-md-8"><label class="form-label small fw-bold text-uppercase" for="etp_mere">Prénom et nom de la mère</label>
                            <input type="text" name="etp[mere_nom_prenom]" id="etp_mere" class="form-control" maxlength="190" value="{{ old('etp.mere_nom_prenom', $etp?->mere_nom_prenom ?? null) }}"></div>
                    @endif
                    <div class="col-md-4">
                        <label class="form-label small fw-bold text-uppercase">{{ __('eleves.label_adresse') }}</label>
                        <input type="text" name="adresse_eleve" class="form-control" value="{{ old('adresse_eleve', $eleve->adresse_eleve) }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold text-uppercase" for="photo">{{ __('eleves.photo_label') }}</label>
                        <div class="d-flex align-items-center gap-2">
                            @if ($photoUrl = \App\Support\PhotoEleve::url($eleve->image))
                                <img src="{{ $photoUrl }}" alt="" class="rounded-circle flex-shrink-0" style="width: 44px; height: 44px; object-fit: cover;">
                            @endif
                            <input type="file" name="photo" id="photo" class="form-control @error('photo') is-invalid @enderror" accept="image/jpeg,image/png,image/webp">
                        </div>
                        @error('photo')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                        <div class="form-text">{{ __('eleves.photo_help') }}</div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold text-uppercase">{{ __('eleves.label_classe') }} <span class="text-danger">*</span></label>
                        <select name="id_classe" class="form-select js-eleve-classe" required>
                            @foreach($classes as $classe)
                                <option value="{{ $classe->id_classe }}" data-subvention="{{ \App\Support\SubventionEtat::classeEligible($classe) ? '1' : '0' }}" data-lv2="{{ implode(',', $lv2ParClasse[$classe->id_classe] ?? []) }}" @selected(old('id_classe', $eleve->id_classe) == $classe->id_classe)>{{ $classe->nom_classe }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold text-uppercase">{{ __('eleves.label_annee') }} <span class="text-danger">*</span></label>
                        <select name="id_annee" class="form-select" required>
                            @foreach($annees as $annee)
                                <option value="{{ $annee->id_anneeScolaire }}" @selected(old('id_annee', $eleve->id_annee) == $annee->id_anneeScolaire)>{{ $annee->annee }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4 js-lv2-field">
                        <label class="form-label small fw-bold text-uppercase">{{ __('eleves.lv2_label') }}</label>
                        <select name="id_matiere_lv2" class="form-select">
                            <option value="">{{ __('eleves.lv2_none') }}</option>
                            @foreach($matieresLv2 as $matiereLv2)
                                <option value="{{ $matiereLv2->id_matiere }}" @selected(old('id_matiere_lv2', $eleve->id_matiere_lv2) == $matiereLv2->id_matiere)>
                                    {{ $matiereLv2->nom_matiere }}
                                </option>
                            @endforeach
                        </select>
                        <small class="text-muted d-block mt-1">{{ __('eleves.lv2_help') }}</small>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-bold text-uppercase">{{ __('eleves.label_cas_social') }}</label>
                        @php
                            // Une nature saisie (hors liste) s'affiche comme « Autre ».
                            $casSocialActuel = \App\Support\CasSocial::estAutre($eleve->cas_social) ? \App\Support\CasSocial::AUTRE : ($eleve->cas_social ?: 'normal');
                        @endphp
                        <select name="cas_social" class="form-select js-cas-social">
                            @foreach(['normal' => __('eleves.cas_social_normal'), 'Dipenser' => __('eleves.cas_social_dispense'), 'Malade' => __('eleves.cas_social_malade'), \App\Support\CasSocial::AUTRE => __('eleves.cas_social_autre')] as $value => $label)
                                <option value="{{ $value }}" @selected(old('cas_social', $casSocialActuel) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-4 d-none js-cas-social-autre">
                        <label class="form-label small fw-bold text-uppercase">{{ __('eleves.cas_social_nature') }} <span class="text-danger">*</span></label>
                        <input type="text" name="cas_social_nature" class="form-control" maxlength="255" value="{{ old('cas_social_nature', \App\Support\CasSocial::estAutre($eleve->cas_social) ? $eleve->cas_social : '') }}" placeholder="{{ __('eleves.cas_social_nature_placeholder') }}">
                    </div>
                    @if(!($ecolePublique ?? false) && ($casSocialLigne->id_planification ?? null))
                    <div class="col-md-4 d-none js-cas-social-autre js-cas-social-frais">
                        <label class="form-label small fw-bold text-uppercase">{{ __('eleves.cas_social_montant') }} <span class="text-danger">*</span></label>
                        <input type="number" name="cas_social_montant" class="form-control" min="0" step="1" value="{{ old('cas_social_montant', isset($casSocialLigne->montant_cas_social) ? (int) $casSocialLigne->montant_cas_social : '') }}">
                        <div class="form-text">{{ __('eleves.cas_social_montant_help') }}</div>
                    </div>
                    @endif
                    <input type="hidden" name="mode_paiement" value="{{ $eleve->mode_paiement }}">
                    @unless($ecolePublique ?? false)
                    {{-- Seul choix utile : normal ou subventionné (classe du secondaire d'une école privée). --}}
                    <div class="col-md-4 js-statut-field">
                        <label class="form-label small fw-bold text-uppercase">{{ __('eleves.label_statut_paiement') }}</label>
                        <select name="statut_paiement" class="form-select js-statut-paiement">
                            @foreach([
                                'normal' => __('eleves.statut_normal'),
                                'subventionne' => __('eleves.statut_subventionne'),
                            ] as $value => $label)
                                <option value="{{ $value }}" @if($value === 'subventionne') data-subvention-only="1" @else data-libelle-cl="{{ __('eleves.statut_cl') }}" data-libelle-normal="{{ $label }}" @endif @selected(old('statut_paiement', $eleve->statut_paiement ?? 'normal') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <div class="form-text">{{ __('eleves.statut_subventionne_help') }}</div>
                    </div>
                    @if(($formules ?? collect())->isNotEmpty() && !($formuleActuelle ?? null))
                    {{-- Élève sans formule (ex. qui n'est plus subventionné) : la choisir ici pour qu'il apparaisse dans les paiements. --}}
                    <div class="col-md-4 js-formule-field">
                        <label class="form-label small fw-bold text-uppercase">{{ __('eleves.label_formule') }}</label>
                        <select name="id_planification" class="form-select" data-sans-recherche data-classe="{{ $eleve->id_classe }}">
                            @if($formules->count() > 1)<option value="">— Choisir —</option>@endif
                            @foreach($formules as $fo)
                                <option value="{{ $fo->id_planification }}" @selected(old('id_planification') == $fo->id_planification)>{{ $fo->motif }} — {{ number_format((float) $fo->montant_planification, 0, ',', ' ') }} F</option>
                            @endforeach
                        </select>
                        <div class="form-text">{{ __('eleves.formule_help') }}</div>
                    </div>
                    @endif
                    @endunless
                    <div class="col-md-4">
                        <label class="form-label small fw-bold text-uppercase">{{ __('eleves.label_date_inscription') }}</label>
                        <input type="date" name="date_inscription" class="form-control" value="{{ old('date_inscription', $eleve->date_inscription) }}">
                    </div>
                    <div class="col-12 d-flex justify-content-between mt-4">
                        <a href="{{ route('eleves.index') }}" class="btn btn-light px-4">{{ __('eleves.back') }}</a>
                        <button type="submit" class="btn btn-primary px-5 fw-bold">{{ __('eleves.save') }}</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('scripts')
<script>
    // LV2 : seulement pour une classe du secondaire (pas au fondamental ni en École de Santé).
    document.addEventListener('DOMContentLoaded', function () {
        const classeSelect = document.querySelector('.js-eleve-classe');
        const bloc = document.querySelector('.js-lv2-field');
        if (!classeSelect || !bloc) return;
        function sync() {
            // Langues LV2 de la classe (vide : classe ou école sans LV2, le choix n'est pas demandé).
            const langues = (classeSelect.selectedOptions[0]?.dataset.lv2 || '').split(',').filter(Boolean);
            const choix = bloc.querySelector('select');
            bloc.classList.toggle('d-none', langues.length === 0);
            choix.querySelectorAll('option[value]:not([value=""])').forEach((o) => { const ok = langues.includes(o.value); o.hidden = !ok; o.disabled = !ok; });
            if (!langues.includes(choix.value)) choix.value = '';
        }
        classeSelect.addEventListener('change', sync);
        sync();
    });

    // Cas social « Autre » : nature + frais (pas de frais pour un élève subventionné).
    document.addEventListener('DOMContentLoaded', function () {
        const select = document.querySelector('.js-cas-social');
        const statut = document.querySelector('.js-statut-paiement');
        if (!select) return;
        function sync() {
            const autre = select.value === 'autre';
            document.querySelectorAll('.js-cas-social-autre').forEach(function (bloc) {
                const visible = autre && !(bloc.classList.contains('js-cas-social-frais') && statut?.value === 'subventionne');
                bloc.classList.toggle('d-none', !visible);
                bloc.querySelectorAll('input').forEach(function (input) { input.required = visible; });
            });
        }
        select.addEventListener('change', sync);
        statut?.addEventListener('change', sync);
        sync();
    });

    // « Subventionné » n'existe que pour une classe du secondaire d'une école privée.
    document.addEventListener('DOMContentLoaded', function () {
        const classeSelect = document.querySelector('.js-eleve-classe');
        const statutSelect = document.querySelector('.js-statut-paiement');
        if (!classeSelect || !statutSelect) return;
        const option = statutSelect.querySelector('[data-subvention-only]');

        function sync() {
            const eligible = classeSelect.selectedOptions[0]?.dataset.subvention === '1';
            option.hidden = !eligible;
            option.disabled = !eligible;
            if (!eligible && statutSelect.value === 'subventionne') statutSelect.value = 'normal';
            // Sans subvention possible, le seul statut est « normal » : rien à choisir.
            statutSelect.closest('.js-statut-field')?.classList.toggle('d-none', !eligible);
            // Secondaire d'une école privée : « CL » (la famille paie) face à « Régulier » (l'État paie).
            const normal = statutSelect.querySelector('[data-libelle-cl]');
            if (normal) normal.textContent = eligible ? normal.dataset.libelleCl : normal.dataset.libelleNormal;
            statutSelect.dispatchEvent(new Event('change'));
        }

        // Formule : seulement pour un élève payé par la famille, dans la classe dont les formules sont proposées.
        const formule = document.querySelector('.js-formule-field');
        function syncFormule() {
            if (!formule) return;
            const select = formule.querySelector('select');
            const visible = statutSelect.value !== 'subventionne' && classeSelect.value === select.dataset.classe;
            formule.classList.toggle('d-none', !visible);
            select.disabled = !visible;
        }
        statutSelect.addEventListener('change', syncFormule);
        classeSelect.addEventListener('change', syncFormule);

        classeSelect.addEventListener('change', sync);
        sync();
        syncFormule();
    });
</script>
@endpush
