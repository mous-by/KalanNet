@extends('layouts.app')

@section('content')
    @php
        $jours = ['Lundi', 'Mardi', 'Mercredi', 'Jeudi', 'Vendredi', 'Samedi'];
        // Lignes de la grille (10 au moins, plus si des cours l'exigent) : TimetableController / GrilleEmploiDuTemps::disposer().
        $heures = $lignesGrille ?? ['08:00', '09:00', '10:00', '11:00', '12:00', '13:00', '14:00', '15:00', '16:00', '17:00'];
        // Horaires des lignes enregistrés en base (TimetableController / GrilleEmploiDuTemps).
        $storedHourRows = $storedHourRows ?? [];
    @endphp

    <div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
        <div class="breadcrumb-title pe-3">Emploi du Temps</div>
        <div class="ps-3">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0 p-0">
                    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}"><i class="bi bi-house-door"></i></a></li>
                    <li class="breadcrumb-item active" aria-current="page">Emploi du Temps</li>
                </ol>
            </nav>
        </div>
    </div>

    @include('partials.guide-vocal', ['guide' => 'emploi_du_temps'])

    @if(session('error'))
        <div class="alert alert-danger border-0 border-start border-danger border-4">{{ session('error') }}</div>
    @endif
    @if(session('success'))
        <div class="alert alert-success border-0 border-start border-success border-4">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger border-0 border-start border-danger border-4">{{ $errors->first() }}</div>
    @endif

    <div class="col-12">
        <div class="card theme-card shadow-sm">
            <div class="card-body p-4">
                <p class="mb-2 fw-bold text-muted">Filtrer par</p>
                <form action="{{ route('pedagogie.timetable.filter') }}" method="POST" class="row g-3" data-auto-filter="true">
                    @csrf
                    <div class="col-md-5">
                        <label class="form-label" for="id_classe">Classe</label>
                        <select name="id_classe" id="id_classe" class="form-select">
                            <option value="">Sélectionner une classe</option>
                            @foreach($classes as $classe)
                                <option value="{{ $classe->id_classe }}" @selected(session('timetable_id_classe') == $classe->id_classe)>
                                    {{ $classe->nom_classe }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-5">
                        <label class="form-label" for="id_annee">Année scolaire</label>
                        <select name="id_annee" id="id_annee" class="form-select">
                            <option value="">Sélectionner une année</option>
                            @foreach($annees as $annee)
                                <option value="{{ $annee->id_anneeScolaire }}" @selected(session('timetable_id_annee') == $annee->id_anneeScolaire)>
                                    {{ $annee->annee }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2 d-flex align-items-end">
                        <a href="{{ route('pedagogie.timetable', ['reset' => 1]) }}" class="btn btn-light w-100">Réinitialiser</a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    @include('pedagogie._resultats-edt')
    @if($canEditTimetable)
        {{-- Aller plus vite : emplois du temps déjà faits sous Word, ou copie d'une classe vers d'autres. --}}
        <div class="d-flex flex-wrap gap-2 mb-3 no-print">
            <a href="{{ route('pedagogie.timetable.import') }}" class="btn btn-outline-primary btn-sm"><i class="bi bi-file-earmark-arrow-up me-1"></i>Importer (Word ou PDF)</a>
            @if($selectedClasse && $selectedAnnee && $coursesList->isNotEmpty() && !$selectedClasse->estModulaire())
                <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#copierEdtModal"><i class="bi bi-copy me-1"></i>Copier vers d'autres classes</button>
            @endif
            @if(!empty($matieresEdt))
                @php $sansEnseignant = $coursesList->whereNull('id_enseignant')->count(); @endphp
                <button type="button" class="btn btn-sm {{ $sansEnseignant ? 'btn-warning' : 'btn-outline-primary' }}" data-bs-toggle="modal" data-bs-target="#enseignantsEdtModal">
                    <i class="bi bi-person-video3 me-1"></i>Enseignants par matière
                    @if($sansEnseignant)<span class="badge bg-dark ms-1">{{ $sansEnseignant }} cours sans enseignant</span>@endif
                </button>
            @endif
        </div>
        @if(!empty($matieresEdt))
            <div class="modal fade" id="enseignantsEdtModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-lg modal-dialog-scrollable">
                    <form method="POST" action="{{ route('pedagogie.timetable.enseignants') }}" class="modal-content">
                        @csrf
                        <input type="hidden" name="id_classe" value="{{ $selectedClasse->id_classe }}">
                        <input type="hidden" name="id_annee" value="{{ is_object($selectedAnnee) ? $selectedAnnee->id_anneeScolaire : $selectedAnnee }}">
                        <div class="modal-header">
                            <h5 class="modal-title">Enseignants de {{ $selectedClasse->nom_classe }}, par matière</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
                        </div>
                        <div class="modal-body">
                            <p class="small text-muted">L'enseignant choisi est mis sur tous les cours de la matière dans cet emploi du temps. Une matière laissée sur « — inchangé — » garde ses enseignants actuels.</p>
                            <table class="table table-sm align-middle mb-2">
                                <thead><tr><th>Matière</th><th class="text-center">Cours</th><th style="width: 55%">Enseignant</th></tr></thead>
                                <tbody>
                                    @foreach($matieresEdt as $m)
                                        <tr>
                                            <td class="fw-semibold">{{ $m['nom'] }}</td>
                                            <td class="text-center">{{ $m['cours'] }}</td>
                                            <td>
                                                <select name="enseignants[{{ $m['id_matiere'] }}]" class="form-select form-select-sm">
                                                    <option value="">— inchangé —</option>
                                                    @foreach($enseignants as $e)
                                                        <option value="{{ $e->id_enseignant }}" @selected((int) $m['id_enseignant'] === (int) $e->id_enseignant)>{{ $e->nom_prenom_enseignant }}</option>
                                                    @endforeach
                                                </select>
                                                @if($m['plusieurs'])<div class="small text-muted">Plusieurs enseignants actuellement.</div>@endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="dans_la_classe" value="1" id="ens-dans-classe">
                                <label class="form-check-label" for="ens-dans-classe">Mettre aussi ces enseignants dans les matières de la classe (pour les prochaines copies et imports)</label>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Annuler</button>
                            <button class="btn btn-primary"><i class="bi bi-check2 me-1"></i>Enregistrer</button>
                        </div>
                    </form>
                </div>
            </div>
        @endif
        @if($selectedClasse && $selectedAnnee && $coursesList->isNotEmpty() && !$selectedClasse->estModulaire())
            <div class="modal fade" id="copierEdtModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-scrollable">
                    <form method="POST" action="{{ route('pedagogie.timetable.copier') }}" class="modal-content">
                        @csrf
                        <input type="hidden" name="id_classe" value="{{ $selectedClasse->id_classe }}">
                        <input type="hidden" name="id_annee" value="{{ is_object($selectedAnnee) ? $selectedAnnee->id_anneeScolaire : $selectedAnnee }}">
                        <div class="modal-header">
                            <h5 class="modal-title">Copier l'emploi du temps de {{ $selectedClasse->nom_classe }}</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
                        </div>
                        <div class="modal-body">
                            <p class="small text-muted">Horaires et cours sont copiés ; chaque classe prend son propre enseignant pour chaque matière. Une matière que la classe n'a pas est laissée de côté.</p>
                            @foreach($classes->where('id_classe', '!=', $selectedClasse->id_classe)->reject(fn ($c) => $c->estModulaire()) as $c)
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="cibles[]" value="{{ $c->id_classe }}" id="copie-{{ $c->id_classe }}">
                                    <label class="form-check-label" for="copie-{{ $c->id_classe }}">{{ $c->nom_classe }}</label>
                                </div>
                            @endforeach
                            <hr>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="remplacer" value="1" id="copie-remplacer">
                                <label class="form-check-label" for="copie-remplacer">Remplacer l'emploi du temps des classes qui en ont déjà un</label>
                            </div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Annuler</button>
                            <button class="btn btn-primary" data-confirm="Copier l'emploi du temps vers les classes cochées ?"><i class="bi bi-copy me-1"></i>Copier</button>
                        </div>
                    </form>
                </div>
            </div>
        @endif
    @endif

    {{-- Emploi du temps individuel : tous les cours d'un enseignant, toutes classes, et son nombre d'heures. --}}
    @php $anneeIndividuel = session('timetable_id_annee') ?: \App\Support\AnneeAffichee::id(); @endphp
    @if($edtIndividuel && $anneeIndividuel && ($isTeacher ? auth()->user()->id_enseignant : $enseignants->isNotEmpty()))
        <div class="card theme-card shadow-sm mb-3">
            <div class="card-body py-2">
                @if($isTeacher)
                    <a class="btn btn-outline-primary btn-sm" target="_blank" href="{{ route('pedagogie.timetable.individuel', ['id' => auth()->user()->id_enseignant, 'annee' => $anneeIndividuel, 'affichage' => 1]) }}"><i class="bi bi-person-badge me-1"></i>Mon emploi du temps individuel</a>
                @else
                    <form class="row g-2 align-items-end" method="GET" target="_blank" onsubmit="this.action = this.dataset.base.replace('__ID__', this.querySelector('select').value);" data-base="{{ route('pedagogie.timetable.individuel', ['id' => '__ID__']) }}">
                        <input type="hidden" name="annee" value="{{ $anneeIndividuel }}">
                        <input type="hidden" name="affichage" value="1">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold mb-1">Emploi du temps individuel d'un enseignant</label>
                            <select class="form-select form-select-sm" required>
                                @foreach($enseignants as $e)<option value="{{ $e->id_enseignant }}">{{ $e->nom_prenom_enseignant }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-md-3"><button class="btn btn-outline-primary btn-sm w-100"><i class="bi bi-person-badge me-1"></i>Afficher le PDF</button></div>
                    </form>
                @endif
            </div>
        </div>
    @endif

    {{-- Impressions groupées : calculées à partir des grilles des classes, rien à saisir en plus. --}}
    @if(!$isTeacher && $anneeIndividuel && ($edtIndividuel || $filieresEdt->isNotEmpty()))
        <div class="card theme-card shadow-sm mb-3">
            <div class="card-body py-2">
                <div class="small fw-semibold mb-2"><i class="bi bi-printer me-1"></i>Impressions groupées <span class="text-muted fw-normal">— à partir des emplois du temps déjà saisis</span></div>
                <form class="row g-2 align-items-end" method="GET" target="_blank" data-impression-groupee>
                    <input type="hidden" name="annee" value="{{ $anneeIndividuel }}">
                    <input type="hidden" name="affichage" value="1">
                    @if($filieresEdt->isNotEmpty())
                        <div class="col-md-4">
                            <label class="form-label small mb-1">Filière (emploi du temps annuel)</label>
                            <select name="filiere" class="form-select form-select-sm" data-sans-recherche>
                                <option value="toutes">Toutes les filières</option>
                                @foreach($filieresEdt as $f)<option value="{{ $f->id_filiere }}">{{ $f->nom_filiere }}</option>@endforeach
                            </select>
                        </div>
                    @endif
                    <div class="col-md-2"><label class="form-label small mb-1">Période du</label><input type="date" name="du" class="form-control form-control-sm"></div>
                    <div class="col-md-2"><label class="form-label small mb-1">au</label><input type="date" name="au" class="form-control form-control-sm"></div>
                    <div class="col-md-4"><label class="form-label small mb-1">Signataire</label><input type="text" name="signataire" maxlength="80" value="Le Directeur des Études" class="form-control form-control-sm"></div>
                    <div class="col-12 d-flex gap-2 justify-content-end">
                        @if($filieresEdt->isNotEmpty())
                            <button class="btn btn-outline-primary btn-sm" formaction="{{ route('pedagogie.timetable.filiere') }}"><i class="bi bi-grid-3x3 me-1"></i>EDT annuel de la filière</button>
                        @endif
                        @if($edtIndividuel)
                            <button class="btn btn-outline-primary btn-sm" formaction="{{ route('pedagogie.timetable.individuels') }}"><i class="bi bi-people me-1"></i>Tous les EDT individuels</button>
                        @endif
                    </div>
                </form>
            </div>
        </div>
    @endif

    <div class="row align-items-center mb-3">
        <div class="col-md-12 pt-2">
            @if($selectedClasse && $selectedAnnee)
                <button type="button" class="btn btn-primary w-100 py-2.5 fw-bold shadow-sm" style="font-size: 14px; border-radius: 8px;" data-bs-toggle="modal" data-bs-target="#modelesEdtModal">
                    <i class="bi bi-file-earmark-pdf-fill me-2 fs-5"></i>Imprimer / télécharger l'emploi du temps (choisir un modèle)
                </button>

                {{-- Choix du modèle : les 6 modèles pour toutes les écoles ; celui de la classe est proposé d'office. --}}
                @php $modeleEdtConseille = \App\Support\ModelesEdt::parDefaut($selectedClasse->ordreEnseignement); @endphp
                <div class="modal fade" id="modelesEdtModal" tabindex="-1" aria-labelledby="modelesEdtTitre" aria-hidden="true">
                    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title fw-bold" id="modelesEdtTitre"><i class="bi bi-palette me-2"></i>Modèle de l'emploi du temps · {{ $selectedClasse->nom_classe }}</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
                            </div>
                            <div class="modal-body">
                                <div class="form-check form-switch mb-3">
                                    <input class="form-check-input" type="checkbox" role="switch" id="edtCouleur">
                                    <label class="form-check-label" for="edtCouleur">
                                        <strong>Imprimer en couleur</strong>
                                        <span class="text-muted small d-block">Laissez décoché pour une imprimante noir et blanc : le document reste net et lisible, avec peu d'encre.</span>
                                    </label>
                                </div>
                                @php $signataireEdtParDefaut = \App\Support\PresentationBulletin::signataire(\App\Models\Ecole::withoutGlobalScopes()->find(session('idEcole')) ?? (object) [], $selectedClasse->ordreEnseignement); @endphp
                                <div class="row g-2 align-items-end mb-3">
                                    <div class="col-md-6">
                                        <label class="form-label fw-semibold" for="edtSignataire">Signataire</label>
                                        <input type="text" class="form-control" id="edtSignataire" maxlength="80" value="{{ $signataireEdtParDefaut }}" data-defaut="{{ $signataireEdtParDefaut }}" placeholder="{{ $signataireEdtParDefaut }}">
                                        <div class="form-text">Ex. : Le Directeur, Le Proviseur, Le Censeur, Le Directeur des Études…</div>
                                    </div>
                                    @if($selectedClasse->estModulaire())
                                        <div class="col-md-3">
                                            <label class="form-label fw-semibold" for="edtDu">Période du</label>
                                            <input type="date" class="form-control" id="edtDu">
                                        </div>
                                        <div class="col-md-3">
                                            <label class="form-label fw-semibold" for="edtAu">au</label>
                                            <input type="date" class="form-control" id="edtAu">
                                        </div>
                                    @endif
                                </div>
                                <div class="row g-3" id="modelesEdtListe">
                                    @foreach(\App\Support\ModelesEdt::MODELES as $code => $infos)
                                        <div class="col-sm-6 col-lg-4">
                                            <label class="modele-edt d-flex flex-column h-100">
                                                <img src="{{ asset('assets/images/edt/'.$code.'.png') }}" data-nb="{{ asset('assets/images/edt/'.$code.'.png') }}" data-couleur="{{ asset('assets/images/edt/'.$code.'-couleur.png') }}" alt="" class="modele-edt-vignette mb-2" loading="lazy">
                                                <span>
                                                    <input type="radio" name="modele_edt" value="{{ $code }}" class="form-check-input me-2" @checked($code === $modeleEdtConseille)>
                                                    <span class="fw-bold">{{ $infos['nom'] }}</span>
                                                    @if($code === $modeleEdtConseille)<span class="badge bg-success-subtle text-success ms-1">Conseillé</span>@endif
                                                </span>
                                                <small class="text-muted mt-1 mb-2">{{ $infos['description'] }}</small>
                                                <span class="d-flex mt-auto">
                                                    <button type="button" class="btn btn-sm btn-outline-secondary ms-auto edt-apercu" data-modele="{{ $code }}"><i class="bi bi-eye me-1"></i>Aperçu</button>
                                                </span>
                                            </label>
                                        </div>
                                    @endforeach
                                </div>
                                <div class="mt-3 d-none" id="edtApercuZone">
                                    <iframe name="edtApercuCadre" id="edtApercuCadre" title="Aperçu de l'emploi du temps" style="width:100%; height:70vh; border:1px solid var(--bs-border-color); border-radius:8px;"></iframe>
                                </div>
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Fermer</button>
                                <button type="button" class="btn btn-outline-primary" id="edtTelecharger"><i class="bi bi-download me-1"></i>Télécharger le PDF</button>
                                <button type="button" class="btn btn-primary" id="edtImprimer"><i class="bi bi-printer me-1"></i>Imprimer</button>
                            </div>
                        </div>
                    </div>
                </div>
                <iframe name="edtImpressionCadre" id="edtImpressionCadre" title="Impression" style="position:fixed; right:0; bottom:0; width:0; height:0; border:0;"></iframe>
                <style>
                    .modele-edt { border: 1px solid var(--bs-border-color); border-radius: 10px; padding: 10px 12px; cursor: pointer; background: var(--bs-body-bg); }
                    .modele-edt:has(input:checked) { border-color: var(--theme-accent); box-shadow: 0 0 0 3px color-mix(in srgb, var(--theme-accent) 18%, transparent); }
                    .modele-edt-vignette { width: 100%; height: auto; border-radius: 6px; box-shadow: 0 1px 4px rgba(15, 23, 42, .18); }
                </style>
                <script>
                    document.addEventListener('DOMContentLoaded', function () {
                        const base = @json(route('pedagogie.timetable.download_pdf'));
                        const cle = 'kalannet_modele_edt_{{ session('idEcole') }}';
                        const choisi = () => document.querySelector('input[name="modele_edt"]:checked')?.value || @json($modeleEdtConseille);
                        const caseCouleur = document.getElementById('edtCouleur');
                        const champSignataire = document.getElementById('edtSignataire');
                        const signataire = () => champSignataire.value.trim();
                        const adresse = (modele, affichage) => base + '?modele=' + encodeURIComponent(modele) + (caseCouleur.checked ? '&couleur=1' : '')
                            + (signataire() && signataire() !== champSignataire.dataset.defaut ? '&signataire=' + encodeURIComponent(signataire()) : '')
                            + (document.getElementById('edtDu')?.value ? '&du=' + document.getElementById('edtDu').value : '')
                            + (document.getElementById('edtAu')?.value ? '&au=' + document.getElementById('edtAu').value : '')
                            + (affichage ? '&affichage=1' : '');
                        // Signataire retenu par l'école (sur cet appareil).
                        try { const memoSignataire = localStorage.getItem(cle + '_signataire'); if (memoSignataire) champSignataire.value = memoSignataire; } catch (e) {}
                        champSignataire.addEventListener('change', function () {
                            try {
                                if (signataire() && signataire() !== champSignataire.dataset.defaut) localStorage.setItem(cle + '_signataire', signataire());
                                else localStorage.removeItem(cle + '_signataire');
                            } catch (e) {}
                            if (!document.getElementById('edtApercuZone').classList.contains('d-none')) document.getElementById('edtApercuCadre').src = adresse(choisi(), true);
                        });
                        // Noir et blanc par défaut ; la case « couleur » est retenue et change les vignettes.
                        const vignettes = () => document.querySelectorAll('.modele-edt-vignette').forEach((img) => { img.src = caseCouleur.checked ? img.dataset.couleur : img.dataset.nb; });
                        try { caseCouleur.checked = localStorage.getItem(cle + '_couleur') === '1'; } catch (e) {}
                        vignettes();
                        caseCouleur.addEventListener('change', function () {
                            try { localStorage.setItem(cle + '_couleur', caseCouleur.checked ? '1' : '0'); } catch (e) {}
                            vignettes();
                            const cadreApercu = document.getElementById('edtApercuCadre');
                            if (!document.getElementById('edtApercuZone').classList.contains('d-none')) cadreApercu.src = adresse(choisi(), true);
                        });
                        // Dernier modèle choisi par l'école (sur cet appareil).
                        try {
                            const memo = localStorage.getItem(cle);
                            const radio = memo && document.querySelector('input[name="modele_edt"][value="' + memo + '"]');
                            if (radio) radio.checked = true;
                        } catch (e) {}
                        const memoriser = () => { try { localStorage.setItem(cle, choisi()); } catch (e) {} };

                        document.querySelectorAll('.edt-apercu').forEach(function (bouton) {
                            bouton.addEventListener('click', function (event) {
                                event.preventDefault();
                                const radio = document.querySelector('input[name="modele_edt"][value="' + bouton.dataset.modele + '"]');
                                if (radio) radio.checked = true;
                                document.getElementById('edtApercuZone').classList.remove('d-none');
                                document.getElementById('edtApercuCadre').src = adresse(bouton.dataset.modele, true);
                                document.getElementById('edtApercuZone').scrollIntoView({ behavior: 'smooth', block: 'start' });
                            });
                        });
                        document.getElementById('edtTelecharger').addEventListener('click', function () {
                            memoriser();
                            window.location.href = adresse(choisi(), false);
                        });
                        const cadre = document.getElementById('edtImpressionCadre');
                        let impression = false;
                        document.getElementById('edtImprimer').addEventListener('click', function () {
                            memoriser();
                            impression = true;
                            this.disabled = true;
                            this.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Préparation…';
                            cadre.src = adresse(choisi(), true);
                        });
                        cadre.addEventListener('load', function () {
                            if (!impression) return;
                            impression = false;
                            const bouton = document.getElementById('edtImprimer');
                            bouton.disabled = false;
                            bouton.innerHTML = '<i class="bi bi-printer me-1"></i>Imprimer';
                            setTimeout(function () {
                                try { cadre.contentWindow.focus(); cadre.contentWindow.print(); }
                                catch (e) { window.open(adresse(choisi(), true), '_blank'); }
                            }, 300);
                        });
                        document.getElementById('modelesEdtModal').addEventListener('hidden.bs.modal', function () {
                            document.getElementById('edtApercuCadre').src = 'about:blank';
                            document.getElementById('edtApercuZone').classList.add('d-none');
                        });
                    });
                </script>
            @else
                <button type="button" class="btn btn-primary w-100 py-2.5 fw-bold shadow-sm" disabled style="font-size: 14px; border-radius: 8px;">
                    <i class="bi bi-file-earmark-pdf-fill me-2 fs-5"></i>Imprimer l'Emploi du Temps (Sélectionnez une classe)
                </button>
            @endif
        </div>
    </div>

    <div class="card theme-card shadow-sm mt-3">
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-center flex-wrap mb-3 gap-3 no-print">
                <ul class="nav nav-pills" role="tablist">
                    <li class="nav-item">
                        <button type="button" class="nav-link active px-4 py-2 theme-pill-active">
                            <i class="bi bi-calendar-week me-2"></i>Planning hebdomadaire
                        </button>
                    </li>
                </ul>
                
                @if($selectedClasse && $selectedAnnee && $canEditTimetable && $matieresForGrid->isEmpty())
                    <div class="alert alert-warning w-100 mb-0 no-print">
                        <i class="bi bi-exclamation-triangle me-1"></i>
                        Aucune matière n'est attribuée à la classe {{ $selectedClasse->nom_classe }}{{ $isTeacher ? ' pour vous' : '' }} : l'emploi du temps ne propose que les matières de la classe.
                        @unless($isTeacher)
                            <a href="{{ route('classes.edit', $selectedClasse->id_classe) }}" class="alert-link">Ajouter les matières de la classe</a>
                        @endunless
                    </div>
                @endif
                @if($selectedClasse && $selectedAnnee && $canEditTimetable)
                    <div class="d-flex align-items-center gap-3">
                        {{-- Mode Toggle --}}
                        <div class="btn-group shadow-sm mode-grille" role="group" aria-label="Mode affichage">
                            <input type="radio" class="btn-check" name="grid_mode" id="mode_lecture" autocomplete="off" checked onclick="setGridMode('lecture')">
                            <label class="btn px-3 py-2 fw-semibold" for="mode_lecture" style="font-size: 13px;">
                                <i class="bi bi-eye me-1"></i> Voir / Imprimer
                            </label>
                            
                            <input type="radio" class="btn-check" name="grid_mode" id="mode_edition" autocomplete="off" onclick="setGridMode('edition')">
                            <label class="btn px-3 py-2 fw-semibold" for="mode_edition" style="font-size: 13px;">
                                <i class="bi bi-pencil-square me-1"></i> Modifier l’emploi du temps
                            </label>
                        </div>
                        
                        <button type="submit" form="timetableGridForm" class="btn btn-success px-4 py-2 fw-bold shadow-sm d-none btn-enregistre-top">
                            <i class="bi bi-check2-circle me-2"></i>Enregistrer
                        </button>
                    </div>
                @endif
            </div>

            @if($selectedClasse && $selectedAnnee)
                <form action="{{ route('pedagogie.timetable.save_grid') }}" method="POST" id="timetableGridForm">
                    @csrf
                    <input type="hidden" name="inserer_apres" id="inserer_apres" value="">
                    <input type="hidden" name="inserer_position" id="inserer_position" value="">
                    @foreach($heures as $hr)
                        @php
                            $recessValue = isset($recesses[$hr]) && (int) $recesses[$hr] > 0 ? (int) $recesses[$hr] : 0;
                        @endphp
                        <input type="hidden" name="recesses[{{ $hr }}]" id="recess_after_{{ str_replace(':', '_', $hr) }}" value="{{ $recessValue }}">
                        <input type="hidden" name="recesses_jours[{{ $hr }}]" id="recess_jours_{{ str_replace(':', '_', $hr) }}" value="{{ implode(',', ($recessesJours ?? [])[$hr] ?? []) }}">
                    @endforeach

                    <div id="emploi" class="p-3 bg-white">
                        {{-- School header layout --}}
                        <div id="header_ecole" class="mb-4">
                            <table style="width: 100%; border-collapse: collapse;">
                                <tr>
                                    @if($ecole && $ecole->logoEcole)
                                        <td style="width: 75px; vertical-align: middle; text-align: left; padding-right: 15px;">
                                            <img src="{{ asset('images_ecoles/' . basename($ecole->logoEcole)) }}" width="65" height="65" style="border-radius: 50%; object-fit: cover; border: 2px solid #e2e8f0;">
                                        </td>
                                    @endif
                                    <td style="vertical-align: middle; text-align: center;">
                                        <h4 style="font-weight: bold; text-decoration: underline; text-transform: uppercase; margin: 0; color: #1e293b; font-size: 19px;">
                                            {{ $ecole->nomEcole ?? config('app.name', 'KalanNet') }}
                                        </h4>
                                        <div style="font-weight: bold; text-transform: uppercase; font-size: 13px; margin-top: 5px; color: #475569; letter-spacing: 0.5px;">
                                            {{ $isTeacher ? 'EMPLOI DU TEMPS ENSEIGNANT' : 'EMPLOI DU TEMPS DE CLASSE' }}
                                        </div>
                                        <div class="small fw-semibold text-muted mt-1">
                                            @if($isTeacher)
                                                Enseignant : {{ auth()->user()->enseignant->nom_prenom_enseignant ?? auth()->user()->nomPrenom }} -
                                            @endif
                                            Classe : {{ $selectedClasse->nom_classe }} - Année scolaire : {{ $selectedAnnee->annee }}
                                        </div>
                                    </td>
                                </tr>
                            </table>
                            <hr style="border-top: 2px double #cbd5e1; margin-top: 15px; margin-bottom: 20px;">
                        </div>

                        <div class="table-responsive">
                            <table class="table table-bordered table-hover align-middle text-center" style="width:100%;">
                                <thead id="emploi_du_temps_thead" class="table-light fw-bold">
                                    <tr>
                                        <th class="text-center bg-light" style="width: 12%; font-size: 13px;">Heure / Jour</th>
                                        @foreach($jours as $jour)
                                            <th class="text-center bg-light" style="font-size: 13px;">{{ $jour }}</th>
                                        @endforeach
                                    </tr>
                                </thead>
                                <tbody>
                                    @php
                                        $loopIndex = 0;
                                    @endphp
                                    @foreach($heures as $heure)
                                        @php
                                            $loopIndex++;
                                            $recessDuration = isset($recesses[$heure]) && (int)$recesses[$heure] > 0 ? (int)$recesses[$heure] : 0;
                                            $hasRecessAfter = $recessDuration > 0;
                                            
                                            $storedHour = $storedHourRows[$heure] ?? [];
                                            $heureDebutLigne = $storedHour['debut'] ?? $heure;
                                            $heureFinLigne = $storedHour['fin'] ?? null;
                                            if (!$heureFinLigne) {
                                                $heureParts = explode(':', $heureDebutLigne);
                                                $startHour = (int) $heureParts[0];
                                                $endHour = ($startHour + 1) % 24;
                                                $heureFinLigne = str_pad($endHour, 2, '0', STR_PAD_LEFT) . ':' . ($heureParts[1] ?? '00');
                                            }
                                        @endphp
                                        <tr data-hour="{{ $heure }}">
                                            <td class="text-center fw-bold bg-white align-middle text-primary" style="white-space: nowrap; font-size: 13px; padding: 12px 6px;">
                                                <span class="hour-range">{{ $heureDebutLigne }} - {{ $heureFinLigne }}</span>
                                                    @if($canEditTimetable)
                                                        {{-- Édition : horaires de la ligne, appliqués en direct à toutes ses cases. --}}
                                                        <div class="timetable-edit-block d-none no-print mt-1 d-flex flex-column gap-1 align-items-center">
                                                            <input type="hidden" name="lignes[{{ $heure }}][garder]" class="ligne-garder" value="{{ !empty($storedHourRows[$heure]) ? 1 : 0 }}">
                                                            <input type="time" name="lignes[{{ $heure }}][debut]" class="form-control form-control-sm ligne-debut" style="font-size: 11px; width: 92px;" value="{{ $heureDebutLigne }}" aria-label="Début" @if(!empty($storedHourRows[$heure])) data-manual-time="1" @endif onfocus="this.dataset.avant = this.value" oninput="changerHeureLigne(this)" onchange="changerHeureLigne(this)">
                                                            <input type="time" name="lignes[{{ $heure }}][fin]" class="form-control form-control-sm ligne-fin" style="font-size: 11px; width: 92px;" value="{{ $heureFinLigne }}" aria-label="Fin" @if(!empty($storedHourRows[$heure])) data-manual-time="1" @endif onfocus="this.dataset.avant = this.value" oninput="changerHeureLigne(this)" onchange="changerHeureLigne(this)">
                                                        </div>
                                                    @endif
                                                    @if($canEditTimetable)
                                                        <button type="button" class="btn btn-outline-warning btn-sm mt-2 px-2 py-1 no-print timetable-edit-block d-none" style="font-size: 10px; border-radius: 6px;" onclick="openRecessProposal('{{ $heure }}')">
                                                            <i class="bi bi-clock me-1"></i>Pause
                                                        </button>
                                                        {{-- Ajouter une heure juste après cette ligne (ex. une heure supprimée par erreur), ou retirer une ligne vide. --}}
                                                        <div class="timetable-edit-block d-none no-print mt-1 d-flex gap-1 justify-content-center">
                                                            <button type="button" class="btn btn-outline-success btn-sm px-2 py-1" style="font-size: 10px; border-radius: 6px;" title="Ajouter une heure après cette ligne" onclick="ajouterLigneApres('{{ $heure }}')">
                                                                <i class="bi bi-plus-lg"></i> Heure
                                                            </button>
                                                            <button type="button" class="btn btn-outline-danger btn-sm px-2 py-1" style="font-size: 10px; border-radius: 6px;" title="Retirer cette ligne" onclick="retirerLigne('{{ $heure }}')">
                                                                <i class="bi bi-dash-lg"></i>
                                                            </button>
                                                        </div>
                                                    @endif
                                            </td>
                                            @foreach($jours as $jour)
                                                <td class="p-2 align-middle text-center position-relative" style="min-width: 165px; height: 110px;">
                                                    @php
                                                        // Case du cours, calculée une fois pour toute la grille : chaque cours a la sienne.
                                                        $course = ($placement ?? [])[$jour][$heure] ?? null;
                                                        $courseId = $course ? $course->id : '';
                                                        $matiereId = $course ? $course->cours_cle : '';
                                                        $enseignantId = $course ? $course->id_enseignant : '';
                                                        $heureDebutVal = $course ? substr($course->heure_debut, 0, 5) : $heureDebutLigne;
                                                        $heureFinVal = $course ? substr($course->heure_fin, 0, 5) : $heureFinLigne;
                                                        // Cours décalé ce jour-là (récréation de certains jours seulement) : ses heures sont affichées.
                                                        $coursDecale = $course && $heureDebutVal !== $heureDebutLigne;
                                                    @endphp
                                                    
                                                    {{-- Clean view mode (dynamic empty-cell styling) --}}
                                                    <div class="timetable-view-block py-2">
                                                        @if($course)
                                                            <div class="fw-bold text-primary mb-1" style="font-size: 13px;">{{ $course->libelle_cours ?: 'Matière' }}</div>
                                                            <div class="text-muted small mb-1" style="font-size: 11px;">{{ $course->enseignant->nom_prenom_enseignant ?? 'Pas d\'enseignant' }}</div>
                                                            @if($coursDecale)
                                                                <div class="small fw-semibold text-warning-emphasis" style="font-size: 11px;">{{ $heureDebutVal }} – {{ $heureFinVal }}</div>
                                                            @endif
                                                        @else
                                                            <div class="d-flex align-items-center justify-content-center" style="height: 30px;">
                                                                <span class="croix-case"></span>
                                                            </div>
                                                        @endif
                                                    </div>
                                                    
                                                    {{-- Edit Mode Container (Hidden by default, not printable) --}}
                                                    @if($canEditTimetable)
                                                    <div class="timetable-edit-block d-none no-print quick-add-cell-container p-2 border rounded shadow-xs bg-white text-start" style="border: 1px solid #cbd5e1; transition: all 0.2s;">
                                                        <input type="hidden" name="slots[{{ $jour }}][{{ $heure }}][id]" value="{{ $courseId }}">
                                                        
                                                        {{-- Clear Cross Button --}}
                                                        <button type="button" class="btn btn-link text-danger position-absolute p-0 btn-clear-slot {{ $courseId ? '' : 'd-none' }}" style="top: 2px; right: 2px; z-index: 10; line-height: 1; background: white; border-radius: 50%;" title="Supprimer ce cours" onclick="clearSlot(this)">
                                                            <i class="bi bi-x-circle-fill fs-5"></i>
                                                        </button>
                                                        
                                                        {{-- Matière Select (Large and Prominent) --}}
                                                        <div class="mb-2">
                                                            <select name="slots[{{ $jour }}][{{ $heure }}][id_matiere]" class="form-select quick-select-matiere border-primary-subtle fw-semibold" style="font-size: 12px; font-weight: 600; padding: 6px 10px; border-radius: 6px; border: 2px solid var(--theme-accent) !important;" onchange="onMatiereChange(this)">
                                                                <option value="" class="fw-bold">+ Cours (Libre)</option>
                                                                @foreach($matieresForGrid as $matiere)
                                                                    <option value="{{ $matiere->id_matiere }}" data-preferred-teacher="{{ $teacherSuggestionMap[(string) $matiere->id_matiere] ?? '' }}" @selected((string) $matiereId === (string) $matiere->id_matiere)>
                                                                        {{ $matiere->nom_matiere }}
                                                                    </option>
                                                                @endforeach
                                                            </select>
                                                        </div>
                                                        
                                                        {{-- Enseignant Select --}}
                                                        <div class="mb-2 quick-enseignant-wrapper {{ $matiereId ? '' : 'd-none' }}">
                                                            <select name="slots[{{ $jour }}][{{ $heure }}][id_enseignant]" class="form-select form-select-sm quick-select-enseignant border-light-subtle" style="font-size: 11px; padding: 4px 8px; border-radius: 5px;">
                                                                <option value="">Pas d'enseignant</option>
                                                                @foreach($enseignants as $enseignant)
                                                                    <option value="{{ $enseignant->id_enseignant }}" @selected($enseignantId == $enseignant->id_enseignant)>
                                                                        {{ $enseignant->nom_prenom_enseignant }}
                                                                    </option>
                                                                @endforeach
                                                            </select>
                                                        </div>
                                                        
                                                        {{-- Time Picker (For defining recess / custom durations) --}}
                                                        <div class="row g-1 mt-1 quick-time-wrapper {{ $matiereId ? '' : 'd-none' }}">
                                                            <div class="col-6">
                                                                <label style="font-size: 9px;" class="text-muted mb-0 d-block">Début</label>
                                                                <input type="time" name="slots[{{ $jour }}][{{ $heure }}][heure_debut]" class="form-control form-control-sm quick-input-debut" style="font-size: 10px; padding: 2px 4px; height: 23px;" value="{{ $heureDebutVal }}" @if(!empty($storedHourRows[$heure])) data-manual-time="1" @endif @if($coursDecale) data-decale="1" @endif onfocus="this.dataset.avant = this.value" oninput="changerHeureLigne(this)" onchange="changerHeureLigne(this)">
                                                            </div>
                                                            <div class="col-6">
                                                                <label style="font-size: 9px;" class="text-muted mb-0 d-block">Fin</label>
                                                                <input type="time" name="slots[{{ $jour }}][{{ $heure }}][heure_fin]" class="form-control form-control-sm quick-input-fin" style="font-size: 10px; padding: 2px 4px; height: 23px;" value="{{ $heureFinVal }}" @if(!empty($storedHourRows[$heure])) data-manual-time="1" @endif @if($coursDecale) data-decale="1" @endif onfocus="this.dataset.avant = this.value" oninput="changerHeureLigne(this)" onchange="changerHeureLigne(this)">
                                                            </div>
                                                        </div>
                                                    </div>
                                                    @endif
                                                </td>
                                            @endforeach
                                        </tr>

                                        {{-- Recess Row --}}
                                        @php $pauseSoir = \App\Support\GrilleEmploiDuTemps::estPauseSoir($recessDuration); @endphp
                                        <tr class="recess-row {{ $hasRecessAfter ? '' : 'd-none' }} {{ $pauseSoir ? 'pause-soir' : '' }}" id="recess_row_{{ str_replace(':', '_', $heure) }}" data-after-hour="{{ $heure }}">
                                            <td class="text-center fw-bold text-warning align-middle" style="white-space: nowrap; font-size: 12px; padding: 15px 6px; border: 1px solid #fde68a;">
                                                <span class="d-block text-warning-emphasis pause-libelle" style="font-size: 12px; font-weight: 700;" id="recess_label_{{ str_replace(':', '_', $heure) }}"><i class="bi bi-clock-fill"></i> {{ $pauseSoir ? 'Pause' : 'Récréation' }}</span>
                                                <span class="text-muted small recess-time-display fw-bold" id="recess_time_display_{{ str_replace(':', '_', $heure) }}">--:--</span>
                                            </td>
                                            <td colspan="6" class="align-middle text-center" style="border: 1px solid #fde68a; padding: 15px 0;">
                                                <div class="d-flex justify-content-between align-items-center px-4">
                                                    {{-- Duration Dropdown inside Recess Row (Only in Edit Mode) --}}
                                                    @if($canEditTimetable)
                                                    <div class="d-flex align-items-center gap-2 timetable-edit-block d-none" id="recess_duration_container_{{ str_replace(':', '_', $heure) }}">
                                                        <span class="fw-semibold text-dark small" style="font-size: 11px;">Durée :</span>
                                                        <select class="form-select form-select-sm border-warning-subtle fw-bold text-warning-emphasis" style="width: 105px; font-size: 12px; height: 30px; padding: 2px 8px;" onchange="updateRecessDuration('{{ $heure }}', this.value)">
                                                            <option value="10" @selected($recessDuration == 10)>10 Min</option>
                                                            <option value="15" @selected($recessDuration == 15 || $recessDuration == 0)>15 Min</option>
                                                            <option value="20" @selected($recessDuration == 20)>20 Min</option>
                                                            <option value="30" @selected($recessDuration == 30)>30 Min</option>
                                                            @foreach([60 => '1 h', 90 => '1 h 30', 120 => '2 h', 150 => '2 h 30', 180 => '3 h'] as $minutes => $libelle)
                                                                <option value="{{ $minutes }}" @selected($recessDuration == $minutes)>{{ $libelle }} · soir</option>
                                                            @endforeach
                                                            @if($recessDuration > 0 && !in_array($recessDuration, [10, 15, 20, 30, 60, 90, 120, 150, 180], true))
                                                                <option value="{{ $recessDuration }}" selected>{{ $recessDuration }} Min</option>
                                                            @endif
                                                        </select>
                                                    </div>
                                                    @endif

                                                    <div class="flex-grow-1 text-center">
                                                        <h5 class="m-0 fw-extrabold text-warning-emphasis text-uppercase tracking-wider pause-titre" id="recess_title_{{ str_replace(':', '_', $heure) }}" style="font-size: 14px; font-weight: 800; letter-spacing: 3px;">
                                                            {{ $pauseSoir ? 'PAUSE' : 'RÉCRÉATION' }}
                                                        </h5>
                                                        @php $joursPause = ($recessesJours ?? [])[$heure] ?? []; @endphp
                                                        <span class="small fw-semibold text-warning-emphasis pause-jours {{ $joursPause ? '' : 'd-none' }}" id="recess_jours_label_{{ str_replace(':', '_', $heure) }}">{{ $joursPause ? implode(', ', $joursPause).' seulement' : '' }}</span>
                                                    </div>
                                                    
                                                    @if($canEditTimetable)
                                                    <div class="no-print timetable-edit-block d-none" id="recess_delete_btn_{{ str_replace(':', '_', $heure) }}">
                                                        <button type="button" class="btn btn-outline-danger btn-sm rounded-pill fw-bold" onclick="removeMagicRecess('{{ $heure }}')" style="padding: 2px 10px; font-size: 11px;">
                                                            <i class="bi bi-trash3 me-1"></i> Supprimer
                                                        </button>
                                                    </div>
                                                    @endif
                                                </div>
                                            </td>
                                        </tr>

                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>

                    @if($canEditTimetable)
                    <div class="d-flex justify-content-end mt-4 no-print d-none btn-enregistre-bottom">
                        <button type="submit" class="btn btn-success px-5 py-2.5 fw-bold shadow-sm">
                            <i class="bi bi-check2-circle me-2"></i>Enregistrer l'Emploi du Temps
                        </button>
                    </div>
                    @endif
                </form>

                {{-- Intelligent recess proposer --}}
                @if($canEditTimetable)
                <div id="magic_recess_proposer_card" class="d-none no-print">
                    <div class="d-flex align-items-start gap-3">
                        <div class="bg-warning-subtle text-warning p-2.5 rounded-circle d-flex align-items-center justify-content-center animate-pulse" style="width: 42px; height: 42px; background-color: #fffbeb; border: 2px solid #fbbf24;">
                            <i class="bi bi-clock-fill fs-4 text-warning-emphasis"></i>
                        </div>
                        <div class="flex-grow-1 text-start">
                            <h6 class="m-0 fw-bold text-dark" style="font-size: 13px; font-weight: 700;">Proposition de pause</h6>
                            <p class="text-muted my-1" style="font-size: 11px; line-height: 1.3;">
                                Voulez-vous planifier une récréation (moins d'1 h) ou la pause avant le soir (1 h et plus) après le cours de <strong class="text-primary" id="proposal_hour_display">--:--</strong> ?
                            </p>
                            <div class="d-flex align-items-center gap-2 mt-2">
                                <span class="small text-muted" style="font-size: 10px;">Durée :</span>
                                <select id="proposal_recess_duration" class="form-select form-select-sm border-warning-subtle py-0 px-1" style="width: 130px; font-size: 11px; height: 24px;" data-sans-recherche onchange="majPorteePause()">
                                    <option value="10">10 Min</option>
                                    <option value="15" selected>15 Min</option>
                                    <option value="20">20 Min</option>
                                    <option value="30">30 Min</option>
                                    <option value="60">1 h · soir</option>
                                    <option value="90">1 h 30 · soir</option>
                                    <option value="120">2 h · soir</option>
                                    <option value="150">2 h 30 · soir</option>
                                    <option value="180">3 h · soir</option>
                                </select>
                            </div>
                            {{-- Récréation de tous les jours, ou de certains jours seulement (ex. le mercredi). --}}
                            <div class="mt-2" id="proposal_jours_bloc">
                                <div class="d-flex gap-3" style="font-size: 11px;">
                                    <label class="d-flex align-items-center gap-1 m-0"><input type="radio" name="proposal_portee" value="tous" checked onchange="majPorteePause()"> Tous les jours</label>
                                    <label class="d-flex align-items-center gap-1 m-0"><input type="radio" name="proposal_portee" value="certains" onchange="majPorteePause()"> Certains jours</label>
                                </div>
                                <div class="d-none flex-wrap gap-2 mt-1" id="proposal_jours" style="font-size: 11px;">
                                    @foreach($jours as $jourPause)
                                        <label class="d-flex align-items-center gap-1 m-0"><input type="checkbox" class="proposal-jour" value="{{ $jourPause }}"> {{ $jourPause }}</label>
                                    @endforeach
                                </div>
                                <div class="text-muted d-none" id="proposal_jours_aide" style="font-size: 10px;">Seuls les cours de ces jours-là, après la récréation, sont décalés.</div>
                            </div>
                            <div class="d-flex justify-content-end gap-2 mt-3">
                                <button type="button" class="btn btn-light btn-sm fw-bold py-1 px-2.5" style="font-size: 11px; border-radius: 6px;" onclick="closeRecessProposal()">Non</button>
                                <button type="button" class="btn btn-warning btn-sm text-warning-emphasis fw-bold py-1 px-3" style="font-size: 11px; border-radius: 6px;" onclick="acceptRecessProposal()">Insérer</button>
                            </div>
                        </div>
                    </div>
                </div>
                @endif

                <script>
                    window.selectedClasseId = {{ $selectedClasse->id_classe ?? 'null' }};
                    window.selectedAnneeId = {{ $selectedAnnee->id_anneeScolaire ?? 'null' }};
                    window.teacherSuggestionMap = @json($teacherSuggestionMap ?? []);
                </script>
            @else
                <div class="text-center py-5 text-muted">
                    <i class="bi bi-calendar-week fs-1 d-block mb-3"></i>
                    Sélectionnez une classe et une année scolaire pour afficher l'emploi du temps.
                </div>
            @endif
        </div>
    </div>

    <style>
        .print-visible { display: block !important; }
        @media print { .no-print, .sidebar-wrapper, .top-header { display: none !important; } }

        /* Empty-cell cross styling */
        .croix-case {
            display: inline-block;
            width: 20px;
            height: 20px;
            position: relative;
            vertical-align: middle;
            opacity: 0.35;
        }
        .croix-case::before, .croix-case::after {
            content: '';
            position: absolute;
            background: #475569;
            width: 100%;
            height: 2px;
            top: 50%;
            left: 0;
            margin-top: -1px;
            border-radius: 1px;
        }
        .croix-case::before { transform: rotate(45deg); }
        .croix-case::after { transform: rotate(-45deg); }

        /* Premium Magic Proposer Card Styling */
        #magic_recess_proposer_card {
            position: fixed;
            z-index: 2000;
            width: 330px;
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(10px);
            border: 2px solid #fbbf24;
            border-radius: 16px;
            box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.15), 0 10px 10px -5px rgba(0, 0, 0, 0.1);
            padding: 16px;
            transition: all 0.5s cubic-bezier(0.175, 0.885, 0.32, 1.275);
        }
        .recess-slide-left {
            left: 20px;
            bottom: 20px;
            animation: recessSlideLeft 0.6s cubic-bezier(0.175, 0.885, 0.32, 1.275) forwards;
        }
        .recess-slide-right {
            right: 20px;
            bottom: 20px;
            animation: recessSlideRight 0.6s cubic-bezier(0.175, 0.885, 0.32, 1.275) forwards;
        }
        .recess-slide-top {
            left: 50%;
            margin-left: -165px;
            top: 20px;
            animation: recessSlideTop 0.6s cubic-bezier(0.175, 0.885, 0.32, 1.275) forwards;
        }
        .recess-slide-bottom {
            left: 50%;
            margin-left: -165px;
            bottom: 20px;
            animation: recessSlideBottom 0.6s cubic-bezier(0.175, 0.885, 0.32, 1.275) forwards;
        }

        @keyframes recessSlideLeft {
            from { transform: translateX(-150%); opacity: 0; }
            to { transform: translateX(0); opacity: 1; }
        }
        @keyframes recessSlideRight {
            from { transform: translateX(150%); opacity: 0; }
            to { transform: translateX(0); opacity: 1; }
        }
        @keyframes recessSlideTop {
            from { transform: translateY(-150%); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }
        @keyframes recessSlideBottom {
            from { transform: translateY(150%); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
        }

        /* Boutons Lecture / Édition : couleur du thème de l'utilisateur (mode actif rempli). */
        .mode-grille .btn {
            color: var(--theme-accent, #0d6efd);
            background-color: transparent;
            border: 2px solid var(--theme-accent, #0d6efd);
            transition: background-color 0.2s ease, color 0.2s ease, box-shadow 0.2s ease;
        }
        .mode-grille .btn:hover {
            color: var(--theme-accent, #0d6efd);
            background-color: color-mix(in srgb, var(--theme-accent, #0d6efd) 12%, transparent);
        }
        .mode-grille .btn-check:checked + .btn,
        .mode-grille .btn-check:checked + .btn:hover {
            color: var(--text-on-accent, #fff);
            background-color: var(--theme-accent, #0d6efd);
            border-color: var(--theme-accent, #0d6efd);
            box-shadow: 0 2px 6px color-mix(in srgb, var(--theme-accent, #0d6efd) 35%, transparent);
        }
        .mode-grille .btn-check:focus-visible + .btn {
            outline: 2px solid var(--theme-accent, #0d6efd);
            outline-offset: 2px;
        }

        /* Premium Magic Button Styling */
        .btn-magic-recess {
            background: linear-gradient(135deg, var(--theme-accent) 0%, #4f46e5 100%) !important;
            color: white !important;
            border: 2px solid white !important;
            font-size: 11px !important;
            padding: 5px 15px !important;
            box-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06) !important;
            transition: all 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275) !important;
        }
        .btn-magic-recess:hover {
            transform: scale(1.1) translateY(-1px) !important;
            box-shadow: 0 10px 15px -3px rgba(79, 70, 229, 0.3) !important;
            filter: brightness(1.1);
        }
        .recess-row {
            transition: all 0.3s ease;
            background: linear-gradient(90deg, #fef3c7 0%, #fffbeb 50%, #fef3c7 100%);
        }
        /* Grande pause de la mi-journée (1 h et plus) : le soir reprend après. */
        tr.ligne-ajoutee > td { background-color: #dcfce7 !important; transition: background-color 0.6s; }
        .recess-row.pause-soir { background: linear-gradient(90deg, #dbeafe 0%, #eff6ff 50%, #dbeafe 100%); }
        .recess-row.pause-soir td { border-color: #bfdbfe !important; }
        .recess-row.pause-soir .pause-libelle, .recess-row.pause-soir .pause-titre, .recess-row.pause-soir .text-warning { color: #1e40af !important; }

        @keyframes slideUp {
            from {
                transform: translateY(100%) scale(0.9);
                opacity: 0;
            }
            to {
                transform: translateY(0) scale(1);
                opacity: 1;
            }
        }
        @keyframes fadeOut {
            from {
                opacity: 1;
            }
            to {
                opacity: 0;
            }
        }
    </style>
@endsection

@push('scripts')
    <script src="{{ asset('assets/mon_js/html2pdf.bundle.min.js') }}"></script>
    <script src="{{ asset('assets/mon_js/Emploi_du_temps.js') }}"></script>
    <script>
    function setGridMode(mode) {
        const viewBlocks = document.querySelectorAll('.timetable-view-block');
        const editBlocks = document.querySelectorAll('.timetable-edit-block');
        const saveTopBtn = document.querySelector('.btn-enregistre-top');
        const saveBottomBtn = document.querySelector('.btn-enregistre-bottom');

        if (mode === 'edition') {
            viewBlocks.forEach(b => b.classList.add('d-none'));
            editBlocks.forEach(b => b.classList.remove('d-none'));
            if (saveTopBtn) saveTopBtn.classList.remove('d-none');
            if (saveBottomBtn) saveBottomBtn.classList.remove('d-none');
            
            // Re-evaluate recess visibility in edit mode
            const hours = @json($heures);
            hours.forEach(hr => {
                const key = hr.replace(':', '_');
                const recessInput = document.getElementById('recess_after_' + key);
                const recessVal = recessInput ? parseInt(recessInput.value, 10) : 0;
                const hasRecess = recessVal > 0;
                
                const deleteBtn = document.getElementById('recess_delete_btn_' + key);
                const durationContainer = document.getElementById('recess_duration_container_' + key);
                
                if (hasRecess) {
                    if (deleteBtn) deleteBtn.classList.remove('d-none');
                    if (durationContainer) durationContainer.classList.remove('d-none');
                }
            });
        } else {
            viewBlocks.forEach(b => b.classList.remove('d-none'));
            editBlocks.forEach(b => b.classList.add('d-none'));
            if (saveTopBtn) saveTopBtn.classList.add('d-none');
            if (saveBottomBtn) saveBottomBtn.classList.add('d-none');
            closeRecessProposal();
        }
    }

    function customImprimer(nomFichier) {
        // Remember active mode
        const modeEditionRadio = document.getElementById('mode_edition');
        const isEditMode = modeEditionRadio ? modeEditionRadio.checked : false;
        
        // Force lecture mode for perfect printing representation
        if (isEditMode) {
            setGridMode('lecture');
        }
        
        // Call the original imprimer function
        imprimer(nomFichier);
        
        // Restore edit mode if it was active
        if (isEditMode) {
            setTimeout(() => {
                setGridMode('edition');
            }, 1200); // Small delay to allow html2canvas to capture the DOM state
        }
    }

    function onMatiereChange(select) {
        const container = select.closest('.quick-add-cell-container');
        const enseignantWrapper = container.querySelector('.quick-enseignant-wrapper');
        const timeWrapper = container.querySelector('.quick-time-wrapper');
        const btnClear = container.querySelector('.btn-clear-slot');
        const selectEnseignant = container.querySelector('.quick-select-enseignant');

        if (select.value) {
            enseignantWrapper.classList.remove('d-none');
            timeWrapper.classList.remove('d-none');
            btnClear.classList.remove('d-none');
            
            const preferredTeacher = select.selectedOptions[0]?.dataset?.preferredTeacher || window.teacherSuggestionMap?.[select.value] || "";
            if (preferredTeacher && !selectEnseignant.value) {
                selectEnseignant.value = preferredTeacher;
            }

            // Deux heures de cours d'affilée : proposer une récréation après cette ligne.
            const tr = select.closest('tr');
            const hr = tr ? tr.getAttribute('data-hour') : null;
            if (hr) {
                setTimeout(() => {
                    recalculateAllTimes();
                    proposerRecreationSiBesoin(hr);
                }, 500);
            }
        } else {
            enseignantWrapper.classList.add('d-none');
            timeWrapper.classList.add('d-none');
            btnClear.classList.add('d-none');
            selectEnseignant.value = "";
        }
    }

    /**
     * Ajoute une heure après la ligne : la grille est enregistrée et la page
     * revient en modification, sur la nouvelle heure. Si une pause suit la
     * ligne, on demande si l'heure va avant ou après la pause.
     */
    function ajouterLigneApres(heure) {
        const envoyer = (position) => {
            const ligne = document.querySelector(`tr[data-hour="${heure}"]`);
            const garder = ligne?.querySelector('.ligne-garder');
            if (garder) garder.value = '1';
            document.getElementById('inserer_apres').value = heure;
            document.getElementById('inserer_position').value = position;
            document.getElementById('timetableGridForm').requestSubmit();
        };
        if (!recreationApres(heure) || typeof Swal === 'undefined') {
            envoyer('');
            return;
        }
        Swal.fire({
            title: 'Où ajouter l\'heure ?',
            text: 'Une pause suit cette ligne.',
            showDenyButton: true,
            showCancelButton: true,
            confirmButtonText: 'Avant la pause',
            denyButtonText: 'Après la pause',
            cancelButtonText: 'Annuler',
            confirmButtonColor: 'var(--theme-accent, #7a1f1f)',
            denyButtonColor: '#198754',
        }).then((choix) => {
            if (choix.isConfirmed) envoyer('avant_pause');
            else if (choix.isDenied) envoyer('');
        });
    }

    /** Retire une ligne vide de la grille (enregistré avec le bouton Enregistrer). */
    function retirerLigne(heure) {
        if (ligneOccupee(heure)) {
            Swal.fire({ icon: 'warning', title: 'Ligne occupée', text: 'Retirez d\'abord les cours de cette ligne (croix rouge), puis retirez la ligne.', confirmButtonColor: 'var(--theme-accent, #7a1f1f)' });
            return;
        }
        const ligne = document.querySelector(`tr[data-hour="${heure}"]`);
        if (!ligne) return;
        const garder = ligne.querySelector('.ligne-garder');
        if (garder) garder.value = '0';
        ligne.querySelectorAll('.ligne-debut, .ligne-fin').forEach((champ) => { champ.disabled = true; });
        ligne.classList.add('d-none');
        const recre = document.getElementById('recess_after_' + heure.replace(':', '_'));
        if (recre) recre.value = 0;
        document.getElementById('recess_row_' + heure.replace(':', '_'))?.classList.add('d-none');
        showToast('Ligne retirée : cliquez sur « Enregistrer » pour valider.', 'success');
    }

    function clearSlot(btn) {
        const container = btn.closest('.quick-add-cell-container');
        const selectMatiere = container.querySelector('.quick-select-matiere');
        const selectEnseignant = container.querySelector('.quick-select-enseignant');
        const enseignantWrapper = container.querySelector('.quick-enseignant-wrapper');
        const timeWrapper = container.querySelector('.quick-time-wrapper');

        selectMatiere.value = "";
        selectEnseignant.value = "";
        enseignantWrapper.classList.add('d-none');
        timeWrapper.classList.add('d-none');
        btn.classList.add('d-none');
        
        // Add a nice visual subtle indication that it was deleted
        container.style.backgroundColor = '#fff5f5';
        container.style.borderColor = '#feb2b2';
        setTimeout(() => {
            container.style.backgroundColor = '';
            container.style.borderColor = '';
        }, 1000);
    }

    /* Récréation proposée après deux heures de cours d'affilée (horaires réels des lignes). */
    const DUREE_AVANT_RECREATION = 120;

    function minutesDe(heure) {
        const [h, m] = String(heure).split(':').map(Number);
        return (h || 0) * 60 + (m || 0);
    }

    function plageDeLigne(heure) {
        const texte = document.querySelector(`tr[data-hour="${heure}"] .hour-range`)?.textContent || '';
        const trouve = texte.match(/(\d{2}:\d{2})\s*-\s*(\d{2}:\d{2})/);
        return trouve ? [trouve[1], trouve[2]] : null;
    }

    function ligneOccupee(heure) {
        return @json($jours).some((jour) => document.querySelector(`select[name="slots[${jour}][${heure}][id_matiere]"]`)?.value);
    }

    function recreationApres(heure) {
        const champ = document.getElementById('recess_after_' + heure.replace(':', '_'));
        return champ && parseInt(champ.value, 10) > 0;
    }

    function proposerRecreationSiBesoin(heure) {
        const lignes = @json($heures);
        const index = lignes.indexOf(heure);
        if (!heure || index === -1 || index === lignes.length - 1 || recreationApres(heure)) return;

        // Minutes de cours depuis la dernière récréation (ou ligne vide) jusqu'à cette ligne incluse.
        let cumul = 0;
        for (let i = 0; i <= index; i++) {
            const ligne = lignes[i];
            if (!ligneOccupee(ligne)) { cumul = 0; continue; }
            const plage = plageDeLigne(ligne);
            if (plage) cumul += Math.max(0, minutesDe(plage[1]) - minutesDe(plage[0]));
            if (i < index && recreationApres(ligne)) cumul = 0;
        }
        if (cumul >= DUREE_AVANT_RECREATION) {
            triggerRecessProposal(heure);
        }
    }

    /* Intelligent sliding Recess proposal */
    let currentProposalHour = '';
    const proposedRecessHours = new Set();
    
    function openRecessProposal(heure) {
        triggerRecessProposal(heure, true);
    }

    function triggerRecessProposal(heure, manual = false) {
        const key = heure.replace(':', '_');
        const card = document.getElementById('magic_recess_proposer_card');
        if (!card || (!card.classList.contains('d-none') && currentProposalHour)) {
            return;
        }

        if (!manual && proposedRecessHours.has(heure)) {
            return;
        }
        
        const recessInput = document.getElementById('recess_after_' + key);
        if (recessInput && parseInt(recessInput.value, 10) > 0) {
            showToast("Une récréation existe déjà après cet horaire.", "info");
            return;
        }
        
        currentProposalHour = heure;
        
        const hourDisplay = document.getElementById('proposal_hour_display');
        if (!hourDisplay) return;
        
        hourDisplay.textContent = heure;
        proposedRecessHours.add(heure);
        document.querySelector('input[name="proposal_portee"][value="tous"]').checked = true;
        document.querySelectorAll('.proposal-jour').forEach((c) => { c.checked = false; });
        majPorteePause();
        
        // Reset classes
        card.className = 'no-print';
        card.classList.remove('d-none');
        
        card.classList.add('recess-slide-right');
    }
    
    function closeRecessProposal() {
        const card = document.getElementById('magic_recess_proposer_card');
        if (card) {
            card.classList.add('d-none');
            card.className = 'd-none no-print';
        }
    }
    
    function acceptRecessProposal() {
        if (!currentProposalHour) return;
        
        const durationSelect = document.getElementById('proposal_recess_duration');
        const duration = durationSelect ? durationSelect.value : '15';
        
        const key = currentProposalHour.replace(':', '_');
        
        // Certains jours seulement : au moins un jour coché, récréation de moins d'1 h.
        const jours = joursChoisisPause();
        if (jours === null) {
            showToast('Cochez au moins un jour, ou choisissez « Tous les jours ».', 'error');
            return;
        }

        // Set the hidden input to selected duration
        const input = document.getElementById('recess_after_' + key);
        if (input) {
            input.value = duration;
        }
        definirJoursPause(currentProposalHour, jours);
        if (jours.length) {
            decalerJours(currentProposalHour, jours, parseInt(duration, 10));
        }
        
        // Show recess row
        const recessRow = document.getElementById('recess_row_' + key);
        if (recessRow) {
            recessRow.classList.remove('d-none');
        }
        
        // Show delete button
        const deleteBtn = document.getElementById('recess_delete_btn_' + key);
        if (deleteBtn) {
            deleteBtn.classList.remove('d-none');
        }
        
        // Show duration container and select value
        const durationContainer = document.getElementById('recess_duration_container_' + key);
        if (durationContainer) {
            durationContainer.classList.remove('d-none');
            const sel = durationContainer.querySelector('select');
            if (sel) sel.value = duration;
        }
        
        // Recalculate
        recalculateAllTimes();
        
        showToast(jours.length ? `Récréation de ${duration} minutes insérée (${jours.join(', ')} seulement) : les cours suivants de ces jours sont décalés.` : `Récréation de ${duration} minutes insérée.`, "success");
        
        closeRecessProposal();
    }

    /* Récréation de certains jours seulement (ex. le mercredi). */
    function joursDePause(heure) {
        const champ = document.getElementById('recess_jours_' + heure.replace(':', '_'));
        return champ && champ.value ? champ.value.split(',').filter(Boolean) : [];
    }

    function definirJoursPause(heure, jours) {
        const key = heure.replace(':', '_');
        const champ = document.getElementById('recess_jours_' + key);
        if (champ) champ.value = jours.join(',');
        const libelle = document.getElementById('recess_jours_label_' + key);
        if (libelle) {
            libelle.textContent = jours.length ? jours.join(', ') + ' seulement' : '';
            libelle.classList.toggle('d-none', !jours.length);
        }
    }

    /** Jours cochés dans la proposition : [] = tous les jours ; null = « certains jours » sans jour coché. */
    function joursChoisisPause() {
        const certains = document.querySelector('input[name="proposal_portee"]:checked')?.value === 'certains';
        if (!certains) return [];
        const jours = [...document.querySelectorAll('.proposal-jour:checked')].map((c) => c.value);
        return jours.length ? jours : null;
    }

    function majPorteePause() {
        const duree = parseInt(document.getElementById('proposal_recess_duration')?.value || '15', 10);
        const certainsRadio = document.querySelector('input[name="proposal_portee"][value="certains"]');
        // Une pause d'1 h ou plus (la pause de midi) vaut pour tous les jours.
        if (certainsRadio) {
            certainsRadio.disabled = duree >= PAUSE_SOIR_MINUTES;
            if (certainsRadio.disabled) document.querySelector('input[name="proposal_portee"][value="tous"]').checked = true;
        }
        const certains = document.querySelector('input[name="proposal_portee"]:checked')?.value === 'certains';
        document.getElementById('proposal_jours')?.classList.toggle('d-none', !certains);
        document.getElementById('proposal_jours')?.classList.toggle('d-flex', certains);
        document.getElementById('proposal_jours_aide')?.classList.toggle('d-none', !certains);
    }

    /** Décale de $minutes les cours de ces jours placés après la ligne $heure (récréation de ces jours-là). */
    function decalerJours(heure, jours, minutes) {
        if (!minutes) return;
        const lignes = @json($heures);
        const debut = lignes.indexOf(heure);
        lignes.slice(debut + 1).forEach((ligne) => {
            if (document.querySelector(`tr[data-hour="${ligne}"]`)?.classList.contains('d-none')) return;
            jours.forEach((jour) => {
                ['heure_debut', 'heure_fin'].forEach((champ) => {
                    const input = document.querySelector(`input[name="slots[${jour}][${ligne}][${champ}]"]`);
                    if (!input || !input.value) return;
                    input.value = addMinutesToTime(input.value, minutes);
                    input.dataset.manualTime = '1';
                    // Revenu à l'heure de la ligne (pause retirée) : la case n'est plus décalée.
                    const heureLigne = document.querySelector(`tr[data-hour="${ligne}"] .${champ === 'heure_debut' ? 'ligne-debut' : 'ligne-fin'}`)?.value;
                    if (heureLigne && heureLigne === input.value) delete input.dataset.decale;
                    else input.dataset.decale = '1';
                });
            });
        });
    }

    function removeMagicRecess(heure) {
        const key = heure.replace(':', '_');
        
        // Set the hidden input to 0 (inactive)
        const input = document.getElementById('recess_after_' + key);
        const joursAvant = joursDePause(heure);
        if (joursAvant.length && input) {
            decalerJours(heure, joursAvant, -parseInt(input.value || '0', 10));
        }
        definirJoursPause(heure, []);
        if (input) {
            input.value = "0";
        }
        
        // Hide the recess row
        const recessRow = document.getElementById('recess_row_' + key);
        if (recessRow) {
            recessRow.classList.add('d-none');
        }
        
        // Recalculate and shift all times back!
        recalculateAllTimes();
        
        showToast("Récréation supprimée. Les horaires ont été réalignés.", "info");
    }

    function updateRecessDuration(heure, duration) {
        const key = heure.replace(':', '_');
        
        // Update hidden input
        const input = document.getElementById('recess_after_' + key);
        const joursPause = joursDePause(heure);
        if (joursPause.length && parseInt(duration, 10) >= PAUSE_SOIR_MINUTES) {
            // Une pause d'1 h ou plus vaut pour tous les jours : les cours décalés reviennent à l'heure de la ligne.
            decalerJours(heure, joursPause, -parseInt(input?.value || '0', 10));
            definirJoursPause(heure, []);
        } else if (joursPause.length && input) {
            decalerJours(heure, joursPause, parseInt(duration, 10) - parseInt(input.value || '0', 10));
        }
        if (input) {
            input.value = duration;
        }
        
        // Recalculate times
        recalculateAllTimes();
        
        showToast(`Durée de la pause mise à jour (${duration} minutes). Les horaires suivants ont été recalculés.`, "success");
    }

    function markManualTime(input) {
        input.dataset.manualTime = '1';
    }

    /**
     * Une ligne de la grille a une seule plage horaire : l'heure saisie dans une
     * case s'applique à toutes les cases de la ligne. Changer le début décale la
     * fin d'autant (la durée du cours est gardée).
     */
    function changerHeureLigne(input) {
        const ligne = input.closest('tr');
        if (!ligne || !input.value) return;
        const estDebut = input.classList.contains('quick-input-debut') || input.classList.contains('ligne-debut');
        const debuts = ligne.querySelectorAll('.quick-input-debut, .ligne-debut');
        const fins = ligne.querySelectorAll('.quick-input-fin, .ligne-fin');

        if (estDebut) {
            const finActuelle = ligne.querySelector('.ligne-fin')?.value || input.closest('.quick-time-wrapper')?.querySelector('.quick-input-fin')?.value;
            const avant = input.dataset.avant || '';
            let duree = (avant && finActuelle) ? minutesDe(finActuelle) - minutesDe(avant) : 60;
            if (!(duree > 0)) duree = 60;
            const nouvelleFin = addMinutesToTime(input.value, duree);
            // Les cases décalées (récréation d'un jour) gardent leur décalage.
            debuts.forEach((champ) => { if (champ === input || champ.dataset.decale !== '1') { champ.value = input.value; champ.dataset.manualTime = '1'; } });
            fins.forEach((champ) => { if (champ.dataset.decale !== '1' || champ.closest('.quick-time-wrapper') === input.closest('.quick-time-wrapper')) { champ.value = nouvelleFin; champ.dataset.manualTime = '1'; } });
        } else {
            fins.forEach((champ) => { if (champ === input || champ.dataset.decale !== '1') { champ.value = input.value; champ.dataset.manualTime = '1'; } });
        }
        input.dataset.avant = input.value;

        recalculateAllTimes();
        proposerRecreationSiBesoin(ligne.dataset.hour);
    }

    function recalculateAllTimes() {
        const hours = @json($heures);
        const jours = @json($jours);
        if (!hours || hours.length === 0) return;
        
        // Find the start time of the first row
        const firstHour = hours[0];
        let firstStartVal = "08:00";
        
        // Check if user edited the start time in the first row
        for (let j of jours) {
            const input = document.querySelector(`input[name="slots[${j}][${firstHour}][heure_debut]"]`);
            if (input && input.value && input.closest('.quick-add-cell-container').querySelector('.quick-select-matiere').value) {
                firstStartVal = input.value;
                break;
            }
        }
        
        let currentEndTime = firstStartVal;
        
        for (let i = 0; i < hours.length; i++) {
            const hr = hours[i];
            if (document.querySelector(`tr[data-hour="${hr}"]`)?.classList.contains('d-none')) continue; // ligne retirée
            const rowTimeInputs = [];
            for (let j of jours) {
                const startInput = document.querySelector(`input[name="slots[${j}][${hr}][heure_debut]"]`);
                const endInput = document.querySelector(`input[name="slots[${j}][${hr}][heure_fin]"]`);
                const matiereSelect = document.querySelector(`select[name="slots[${j}][${hr}][id_matiere]"]`);
                if (startInput && endInput && matiereSelect && matiereSelect.value) {
                    rowTimeInputs.push({ startInput, endInput });
                }
            }
            
            const ligneDebut = document.querySelector(`tr[data-hour="${hr}"] .ligne-debut`);
            const ligneFin = document.querySelector(`tr[data-hour="${hr}"] .ligne-fin`);
            const manualStart = rowTimeInputs.find((item) => item.startInput.dataset.manualTime === '1' && item.startInput.dataset.decale !== '1' && item.startInput.value)?.startInput.value
                || (ligneDebut && ligneDebut.dataset.manualTime === '1' && ligneDebut.value ? ligneDebut.value : undefined);
            const manualEnd = rowTimeInputs.find((item) => item.endInput.dataset.manualTime === '1' && item.endInput.dataset.decale !== '1' && item.endInput.value)?.endInput.value
                || (ligneFin && ligneFin.dataset.manualTime === '1' && ligneFin.value ? ligneFin.value : undefined);
            const rowStartTime = manualStart || currentEndTime;
            
            // Calculate row end time by adding 1 hour unless the row was explicitly adjusted.
            const rowEndTime = manualEnd || addMinutesToTime(rowStartTime, 60);
            
            // Update all cells in this row, while respecting manual overrides.
            for (let j of jours) {
                const startInput = document.querySelector(`input[name="slots[${j}][${hr}][heure_debut]"]`);
                const endInput = document.querySelector(`input[name="slots[${j}][${hr}][heure_fin]"]`);
                if (startInput && startInput.dataset.manualTime !== '1') startInput.value = rowStartTime;
                if (endInput && endInput.dataset.manualTime !== '1') endInput.value = rowEndTime;
            }
            
            // Update the hour column (first column) display in this row!
            const hourTd = document.querySelector(`tr[data-hour="${hr}"] td:first-child`);
            if (hourTd) {
                const hourRange = hourTd.querySelector('.hour-range');
                if (hourRange) {
                    hourRange.textContent = `${rowStartTime} - ${rowEndTime}`;
                }
                // Champs de la colonne Horaire (édition) : suivent la ligne, sauf celui en cours de saisie.
                if (ligneDebut && document.activeElement !== ligneDebut) ligneDebut.value = rowStartTime;
                if (ligneFin && document.activeElement !== ligneFin) ligneFin.value = rowEndTime;
            }
            
            // Update currentEndTime to rowEndTime
            currentEndTime = rowEndTime;
            
            // Now check if a recess is active after this row
            const recessInput = document.getElementById('recess_after_' + hr.replace(':', '_'));
            const recessDuration = recessInput ? parseInt(recessInput.value, 10) : 0;
            
            if (recessDuration > 0) {
                const recessStartTime = currentEndTime;
                const recessEndTime = addMinutesToTime(recessStartTime, recessDuration);
                
                // Update the display of the recess row
                const recessDisplay = document.getElementById('recess_time_display_' + hr.replace(':', '_'));
                if (recessDisplay) {
                    recessDisplay.textContent = `${recessStartTime} - ${recessEndTime}`;
                }
                majLibellePause(hr, recessDuration, recessEndTime);
                
                // The next row starts after the recess — sauf récréation de certains jours
                // seulement : ces jours-là, ce sont leurs cours qui sont décalés.
                if (!joursDePause(hr).length) {
                    currentEndTime = recessEndTime;
                }
            }
        }
    }

    /** Pause d'1 h ou plus : la grande pause de la mi-journée, après laquelle vient le soir. */
    const PAUSE_SOIR_MINUTES = {{ \App\Support\GrilleEmploiDuTemps::PAUSE_SOIR_MINUTES }};
    function majLibellePause(heure, duree, reprise) {
        const key = heure.replace(':', '_');
        const soir = duree >= PAUSE_SOIR_MINUTES;
        document.getElementById('recess_row_' + key)?.classList.toggle('pause-soir', soir);
        const libelle = document.getElementById('recess_label_' + key);
        if (libelle) libelle.innerHTML = '<i class="bi bi-clock-fill"></i> ' + (soir ? 'Pause' : 'Récréation');
        const titre = document.getElementById('recess_title_' + key);
        if (titre) titre.textContent = soir ? `PAUSE · LE SOIR REPREND À ${reprise}` : 'RÉCRÉATION';
    }

    // Helper to add minutes to time string (HH:MM)
    function addMinutesToTime(timeStr, minsToAdd) {
        const parts = timeStr.split(':');
        let hrs = parseInt(parts[0], 10);
        let mins = parseInt(parts[1], 10);
        
        // Fonctionne aussi pour retirer des minutes (récréation supprimée) : jamais de minutes négatives.
        const total = ((hrs * 60 + mins + minsToAdd) % 1440 + 1440) % 1440;
        hrs = Math.floor(total / 60);
        mins = total % 60;
        
        return strPadZero(hrs) + ':' + strPadZero(mins);
    }

    function strPadZero(num) {
        return num.toString().padStart(2, '0');
    }

    function showToast(message, type = 'success') {
        const alertDiv = document.createElement('div');
        alertDiv.className = `alert alert-${type === 'error' ? 'danger' : type} position-fixed shadow-lg border-2 rounded-3 text-start px-4 py-3`;
        alertDiv.style.cssText = 'bottom: 20px; right: 20px; z-index: 1060; min-width: 300px; animation: slideUp 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275);';
        
        let icon = 'bi-check-circle-fill text-success';
        if (type === 'info') icon = 'bi-info-circle-fill text-info';
        if (type === 'danger' || type === 'error') icon = 'bi-exclamation-triangle-fill text-danger';
        
        alertDiv.innerHTML = `
            <div class="d-flex align-items-center gap-3">
                <i class="bi ${icon} fs-4"></i>
                <div class="fw-semibold text-dark" style="font-size: 13px;">${message}</div>
            </div>
        `;
        document.body.appendChild(alertDiv);
        
        setTimeout(() => {
            alertDiv.style.animation = 'fadeOut 0.5s ease forwards';
            setTimeout(() => alertDiv.remove(), 500);
        }, 3500);
    }

    // Run dynamic calculations on load to align everything perfectly
    document.addEventListener('DOMContentLoaded', function() {
        recalculateAllTimes();
        @if(session('edt_edition'))
            // Heure ajoutée : retour direct en modification, sur la nouvelle ligne.
            const radioEdition = document.getElementById('mode_edition');
            if (radioEdition) radioEdition.checked = true;
            setGridMode('edition');
            const nouvelle = @json(session('edt_edition'));
            const ligne = [...document.querySelectorAll('tr[data-hour]')]
                .find((tr) => (tr.querySelector('.hour-range')?.textContent || '').trim().startsWith(nouvelle.debut));
            if (ligne) {
                ligne.classList.add('ligne-ajoutee');
                ligne.scrollIntoView({ behavior: 'smooth', block: 'center' });
                setTimeout(() => ligne.classList.remove('ligne-ajoutee'), 4000);
            }
            showToast(`Heure ${nouvelle.debut} - ${nouvelle.fin} ajoutée : choisissez les cours.`, 'success');
        @endif
    });
    </script>
@endpush
