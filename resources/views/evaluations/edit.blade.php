@extends('layouts.app')

@section('content')
    @php
        $first = $details->first();
        $maxNote = (float) ($maxNote ?? ($first->noteType->valeur ?? 20));
        $maxNote = $maxNote > 0 ? $maxNote : 20;
        $moisOptions = [1 => 'Janvier', 2 => 'Février', 3 => 'Mars', 4 => 'Avril', 5 => 'Mai', 6 => 'Juin', 9 => 'Septembre', 10 => 'Octobre', 11 => 'Novembre', 12 => 'Décembre'];
        $validationStatus = $first->validation_status ?? 'valide';
    @endphp

    <div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
        <div class="breadcrumb-title pe-3">Évaluations</div>
        <div class="ps-3">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0 p-0">
                    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}"><i class="bi bi-house-door"></i></a></li>
                    <li class="breadcrumb-item"><a href="{{ route('evaluations.index') }}">Liste des évaluations</a></li>
                    <li class="breadcrumb-item active" aria-current="page">Saisie des notes</li>
                </ol>
            </nav>
        </div>
    </div>

    @include('partials.guide-vocal', ['guide' => 'notes_saisie'])

    @if($errors->any())
        <div class="alert alert-danger border-0 border-start border-danger border-4">{{ $errors->first() }}</div>
    @endif
    @if(session('success'))
        <div class="alert alert-success border-0 border-start border-success border-4">{{ session('success') }}</div>
    @endif
    @if($validationStatus === 'en_attente')
        <div class="alert alert-warning border-0 border-start border-warning border-4">
            Validation en attente : ces notes ne sortiront sur les bulletins qu'après validation.
        </div>
    @endif

    @if($noteClasse)
        {{-- Note de classe de la matière pour la période : moyenne des devoirs ou ce devoir seulement. --}}
        <div class="card shadow-sm mb-4 border-start border-4 border-primary">
            <div class="card-body">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
                    <div>
                        <div class="fw-bold mb-1"><i class="bi bi-calculator me-2"></i>Note de classe de {{ $first->matiere->nom_matiere ?? 'la matière' }} pour cette période</div>
                        <div class="small text-muted">
                            @if($noteClasse['mode'] === 'moyenne')
                                Actuellement : <strong>moyenne de tous les devoirs</strong> ({{ $noteClasse['nb_devoirs'] }} devoir(s) sur la période).
                            @elseif($noteClasse['ce_devoir'])
                                Actuellement : <strong>ce devoir seulement</strong>. Les autres devoirs de la période ne comptent pas.
                            @else
                                Actuellement : <strong>un seul devoir</strong> : « {{ $noteClasse['devoir_retenu'] }} ».
                            @endif
                        </div>
                    </div>
                    @if(auth()->user()->droit === 'SupAdmin' || auth()->user()->userHasPermission('evaluation_modification'))
                        <form method="POST" action="{{ route('evaluations.note-classe', $evaluation->id_evaluation) }}" class="d-flex flex-wrap gap-2">
                            @csrf
                            <button type="submit" name="mode" value="moyenne" class="btn btn-sm {{ $noteClasse['mode'] === 'moyenne' ? 'btn-primary' : 'btn-outline-primary' }}" @disabled($noteClasse['mode'] === 'moyenne')>
                                Moyenne de tous les devoirs
                            </button>
                            <button type="submit" name="mode" value="unique" class="btn btn-sm {{ $noteClasse['ce_devoir'] ? 'btn-primary' : 'btn-outline-primary' }}" @disabled($noteClasse['ce_devoir'])>
                                Ce devoir seulement
                            </button>
                        </form>
                    @endif
                </div>
            </div>
        </div>
    @endif

    @php $peutModifierNotes = auth()->user()->droit === 'SupAdmin' || auth()->user()->userHasPermission('evaluation_modification'); @endphp
    @unless($peutModifierNotes)
        <div class="alert alert-secondary py-2 small"><i class="bi bi-lock me-1"></i>Consultation seule : vous n'avez pas la permission de modifier les notes.</div>
    @endunless
    <form method="POST" action="{{ route('evaluations.update', $evaluation->id_evaluation) }}" id="form-notes-evaluation" @unless($peutModifierNotes) data-lecture-seule="1" @endunless>
        @csrf
        @method('PUT')

        <div class="card theme-card shadow-sm mb-4">
            <div class="card-header theme-header">
                <h5 class="mb-0 fw-bold">Fiche de l'évaluation</h5>
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-sm-6 col-lg-3 col-xl-2">
                        <label class="form-label">Date</label>
                        <input type="date" class="form-control" value="{{ $evaluation->date_evaluation }}" disabled>
                    </div>
                    <div class="col-sm-6 col-lg-5 col-xl-4">
                        <label class="form-label">Libellé</label>
                        <input type="text" class="form-control" value="{{ $evaluation->libeller }}" disabled>
                    </div>
                    <div class="col-sm-6 col-lg-4 col-xl-3">
                        <label class="form-label">Classe</label>
                        <input type="text" class="form-control" value="{{ $first->classe->nom_classe ?? '' }}" disabled>
                    </div>
                    <div class="col-sm-6 col-lg-4 col-xl-3">
                        <label class="form-label">Matière</label>
                        <input type="text" class="form-control" value="{{ $first->matiere->nom_matiere ?? '' }}" disabled>
                    </div>
                    <div class="col-6 col-lg-3 col-xl-2">
                        <label class="form-label">Heure début</label>
                        <input type="time" class="form-control" value="{{ $evaluation->heure_debut }}" disabled>
                    </div>
                    <div class="col-6 col-lg-3 col-xl-2">
                        <label class="form-label">Heure fin</label>
                        <input type="time" class="form-control" value="{{ $evaluation->heure_fin }}" disabled>
                    </div>
                    <div class="col-sm-6 col-lg-3 col-xl-3">
                        <label class="form-label">Type note</label>
                        <input type="text" class="form-control" value="{{ $first->noteType->typeNote ?? '' }}" disabled>
                    </div>
                    <div class="col-sm-6 col-lg-3 col-xl-3">
                        <label class="form-label">Période</label>
                        <input type="text" class="form-control" value="{{ $first->mois ? ($moisOptions[(int) $first->mois] ?? $first->mois) : ($first->trimestre->nom_trimestre ?? '') }}" disabled>
                    </div>
                </div>
            </div>
        </div>

        <div class="card theme-card shadow-sm">
            <div class="card-header theme-header">
                <h5 class="mb-0 fw-bold">Saisie des notes</h5>
            </div>
            <div class="card-body">
                <div class="form-check form-switch small mb-2">
                    <input class="form-check-input" type="checkbox" id="auto-suivant" data-auto-suivant checked>
                    <label class="form-check-label" for="auto-suivant">Passer seul à l'élève suivant dès que la note est complète ; sinon, appuyez sur Entrée.</label>
                </div>
                @if(!empty($messageVerrou))
                    <div class="alert alert-warning small"><i class="bi bi-lock-fill me-1"></i>{{ $messageVerrou }}</div>
                @endif
                <div class="table-responsive">
                    <table class="table table-bordered table-striped align-middle">
                        <thead>
                            <tr>
                                <th>N° matricule</th>
                                <th>Élève</th>
                                <th style="width: 180px;">Note / {{ number_format($maxNote, 0, ',', ' ') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($details as $index => $line)
                                <tr>
                                    <td>
                                        {{ $line->eleve->matricule ?? '' }}
                                        <input type="hidden" name="id_ligneEvaluation[]" value="{{ $line->id_ligneEvaluation }}">
                                    </td>
                                    <td class="fw-bold">{{ $line->eleve->prenom_eleve ?? '' }} {{ $line->eleve->nom_eleve ?? '' }}</td>
                                    <td>
                                        <input type="number" name="note[]" class="form-control evaluation-note-input" min="0" max="{{ $maxNote }}" step="0.01" value="{{ old('note.'.$index, $line->note ?? 0) }}" required data-max-note="{{ $maxNote }}" data-enregistree="{{ $line->note !== null ? (float) $line->note : '' }}" data-ligne="{{ $line->id_ligneEvaluation }}" @readonly(!$peutModifierNotes || in_array((int) $line->id_ligneEvaluation, $verrouillees ?? [], true)) @if(in_array((int) $line->id_ligneEvaluation, $verrouillees ?? [], true)) title="Note verrouillée" @endif>
                                        @if(in_array((int) $line->id_ligneEvaluation, $verrouillees ?? [], true))
                                            <div class="small text-muted mt-1"><i class="bi bi-lock-fill me-1"></i>Verrouillée</div>
                                        @endif
                                        <div class="invalid-feedback">La note doit être comprise entre 0 et {{ number_format($maxNote, 0, ',', ' ') }}.</div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="d-flex flex-wrap gap-2 align-items-center justify-content-between mt-4">
                    <a href="{{ route('evaluations.index') }}" class="btn btn-light px-4" data-quitter-saisie>Retour</a>
                    <span class="small text-muted" data-etat-enregistrement aria-live="polite"><i class="bi bi-cloud-check me-1"></i>Enregistrement automatique : chaque note est enregistrée dès que vous passez à la suivante.</span>
                    {{-- Tout part seul : ce bouton n'apparaît qu'après un échec, pour réessayer. --}}
                    <button type="submit" class="btn btn-warning px-4 d-none" id="save-notes-button"><i class="bi bi-arrow-repeat me-1"></i>Réessayer l'enregistrement</button>
                </div>
            </div>
        </div>
    </form>
@endsection

@push('scripts')
    @include('evaluations.partials.aide-sur-dix')
    @include('partials.saisie-suivante')
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            // Consultation seule : pas d'enregistrement automatique.
            if (document.getElementById('form-notes-evaluation')?.dataset.lectureSeule) return;
            const inputs = document.querySelectorAll('.evaluation-note-input');
            const saveButton = document.getElementById('save-notes-button');

            const validateNotes = () => {
                let hasInvalid = false;

                inputs.forEach((input) => {
                    const value = input.value === '' ? null : Number(input.value);
                    const max = Number(input.dataset.maxNote || input.max || 20);
                    const invalid = value !== null && (Number.isNaN(value) || value < 0 || value > max);

                    input.classList.toggle('is-invalid', invalid);
                    hasInvalid = hasInvalid || invalid;
                });

                if (saveButton) {
                    saveButton.disabled = hasInvalid;
                }
            };

            inputs.forEach((input) => input.addEventListener('input', validateNotes));
            validateNotes();

            // Entrée : élève suivant ; tout seul dès que la note est complète ; dernière note : bouton d'enregistrement.
            const form = document.getElementById('form-notes-evaluation');
            const liste = Array.from(inputs);
            const suivant = (input) => {
                const n = liste[liste.indexOf(input) + 1];
                if (n) { n.focus(); n.select(); n.scrollIntoView({ block: 'center', behavior: 'smooth' }); }
                else { input.blur(); saveButton?.focus(); }
            };
            liste.forEach((input) => {
                input.addEventListener('focus', () => input.select());
                input.addEventListener('keydown', (e) => {
                    if (e.key !== 'Enter') return;
                    e.preventDefault();
                    if (input.classList.contains('is-invalid')) { input.select(); return; }
                    suivant(input);
                });
            });
            KalanSaisieSuivante.interrupteur(document.querySelector('[data-auto-suivant]'));
            KalanSaisieSuivante.surveiller({
                conteneur: form, selecteur: '.evaluation-note-input',
                max: (input) => Number(input.dataset.maxNote || input.max || 20),
                suivant,
            });

            // Enregistrement automatique : chaque changement part peu après, sans recharger la page.
            const etat = document.querySelector('[data-etat-enregistrement]');
            let minuterie = null, enCours = null, aRefaire = false, sale = false;
            const afficher = (icone, texte, classe = 'text-muted') => {
                etat.className = 'small ' + classe;
                etat.innerHTML = `<i class="bi ${icone} me-1"></i>`;
                etat.appendChild(document.createTextNode(texte));
            };
            const envoyer = () => {
                minuterie = null;
                if (enCours) { aRefaire = true; return enCours; }
                validateNotes();
                const faux = liste.filter((i) => i.classList.contains('is-invalid')).length;
                if (faux) { afficher('bi-exclamation-triangle-fill', `${faux} note(s) à corriger (en rouge) : rien n'est enregistré tant qu'elles sont fausses.`, 'text-danger fw-semibold'); return Promise.resolve(); }
                // Case vide : pas d'envoi (une case vidée effacerait la note). Mettre 0 si l'élève a 0.
                const vides = liste.filter((i) => i.value.trim() === '').length;
                if (vides) { afficher('bi-info-circle', `${vides} case(s) vide(s) : saisissez une note (0 si besoin) pour que l'enregistrement reprenne.`, 'text-warning fw-semibold'); return Promise.resolve(); }
                // Seules les notes changées depuis le dernier enregistrement partent (et celles encore vides en base) :
                // une page restée ouverte ailleurs (autre onglet, téléphone) n'écrase pas ce qui a été saisi depuis.
                const changees = liste.filter((i) => i.dataset.enregistree === '' || Number(i.dataset.enregistree) !== Number(i.value));
                if (!changees.length) { sale = false; afficher('bi-cloud-check-fill', 'Tout est enregistré.', 'text-success'); return Promise.resolve(); }
                const envoi = new FormData();
                envoi.append('_token', form.querySelector('input[name="_token"]').value);
                envoi.append('_method', 'PUT');
                const envoyees = changees.map((i) => [i, i.value.trim()]);
                envoyees.forEach(([i, v]) => { envoi.append('id_ligneEvaluation[]', i.dataset.ligne); envoi.append('note[]', v); });
                afficher('bi-arrow-repeat', 'Enregistrement…');
                sale = false;
                enCours = fetch(form.action, {
                    method: 'POST', body: envoi, credentials: 'same-origin', keepalive: true,
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                })
                    .then(async (r) => { const d = await r.json().catch(() => ({})); if (!r.ok) throw new Error((r.status === 419 || r.status === 401 ? 'votre session a expiré : rechargez la page (F5) et reconnectez-vous ; les notes non enregistrées restent à ressaisir.' : null) || (d.message && !d.errors ? d.message : Object.values(d.errors || {})[0]?.[0] || 'Enregistrement impossible.')); return d; })
                    .then((d) => { envoyees.forEach(([i, v]) => { i.dataset.enregistree = String(Number(v)); }); saveButton?.classList.add('d-none'); return d; })
                    .then((d) => afficher('bi-cloud-check-fill', `Enregistré à ${d.heure}.` + (d.message.includes('attente') ? ' En attente de validation avant bulletin.' : ''), 'text-success'))
                    .catch((e) => { sale = true; saveButton?.classList.remove('d-none'); afficher('bi-exclamation-triangle-fill', `Non enregistré : ${e.message}`, 'text-danger fw-semibold'); })
                    .finally(() => { enCours = null; if (aRefaire) { aRefaire = false; envoyer(); } });
                return enCours;
            };
            const planifier = () => { sale = true; afficher('bi-pencil', 'Modifications en attente…'); clearTimeout(minuterie); minuterie = setTimeout(envoyer, 900); };
            liste.forEach((input) => input.addEventListener('input', planifier));
            form.addEventListener('submit', (e) => { e.preventDefault(); clearTimeout(minuterie); envoyer(); });
            // Quitter la page : ce qui reste part d'abord.
            document.querySelectorAll('[data-quitter-saisie]').forEach((a) => a.addEventListener('click', (e) => {
                if (!sale && !minuterie && !enCours) return;
                e.preventDefault();
                clearTimeout(minuterie);
                Promise.resolve(envoyer()).then(() => (sale ? KalanConfirm('Des notes ne sont pas enregistrées. Quitter quand même ?', { danger: true }) : true))
                    .then((ok) => { if (ok) window.location.href = a.href; });
            }));
            window.addEventListener('beforeunload', (e) => { if (sale || minuterie) { clearTimeout(minuterie); envoyer(); e.preventDefault(); e.returnValue = ''; } });

            // Trimestre de 6e (Fondamental I) : rappel « sur 10 » et coefficient si la note dépasse 10.
            const aideSurDix = @json($aideSurDix ?? null);
            if (aideSurDix && window.KalanAideSurDix) {
                inputs.forEach((input) => input.addEventListener('change', () => {
                    const valeur = Number(String(input.value).replace(',', '.'));
                    if (input.value === '' || Number.isNaN(valeur) || valeur <= 10) return;
                    window.KalanAideSurDix({ valeur, matiere: aideSurDix.matiere, coef: aideSurDix.coef, convertir: (note) => {
                        if (note !== null) input.value = note;
                        validateNotes();
                        input.focus();
                        input.select();
                    } });
                }));
            }
        });
    </script>
@endpush
