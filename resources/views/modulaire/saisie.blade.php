@extends('layouts.app')

@php
    $fmt = fn ($n) => $n === null ? '' : rtrim(rtrim(number_format($n, 2, ',', ''), '0'), ',');
    // Dans la case (champ nombre), le navigateur n'accepte que le point : « 72,5 » y apparaîtrait vide.
    $fmtChamp = fn ($n) => $n === null ? '' : rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
    $nbConvoques = count($convoques);
    $nbSaisis = $notesSession->count();
@endphp

@section('content')
    @include('modulaire._fil', ['fil' => [$classe->nom_classe => route('modulaire.classe', $classe->id_classe), 'Module '.$module->numero => null]])

    <div class="card theme-card shadow-sm">
        <div class="card-header theme-header d-flex align-items-center justify-content-between flex-wrap gap-2">
            <h5 class="mb-0 fw-bold"><i class="bi bi-pencil-square me-2"></i>Module {{ $module->numero }} – {{ $module->intitule }}</h5>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <span class="small">Seuil <strong>{{ $fmt($module->seuil) }}</strong>/100 · {{ \App\Support\Modulaire\Rubriques::LIBELLES[$module->rubrique] ?? $module->rubrique }}</span>
                <a class="btn btn-sm btn-light" target="_blank" href="{{ route('modulaire.documents.module', [$classe->id_classe, $module->id_module]) }}"><i class="bi bi-printer me-1"></i>Résultat du module</a>
                <a class="btn btn-sm btn-light" href="{{ route('modulaire.documents.module', [$classe->id_classe, $module->id_module]) }}?format=xlsx"><i class="bi bi-file-earmark-excel text-success"></i></a>
            </div>
        </div>
        <div class="card-body">
            {{-- Passer d'un module à l'autre sans revenir à la cohorte --}}
            @if($modulesCohorte->count() > 1)
                <div class="d-flex flex-wrap align-items-center gap-2 mb-3 p-2 rounded-3 bg-light-subtle border saisie-navigation">
                    @if($modulePrecedent)
                        <a class="btn btn-sm btn-outline-secondary" href="{{ route('modulaire.saisie', [$classe->id_classe, $modulePrecedent->id_module]) }}" data-quitter-saisie title="{{ $modulePrecedent->intitule }}">
                            <i class="bi bi-chevron-left"></i> Module {{ $modulePrecedent->numero }}
                        </a>
                    @endif
                    <select class="form-select form-select-sm flex-grow-1" style="max-width: 460px;" data-aller-module aria-label="Aller à un autre module">
                        @foreach($modulesCohorte->groupBy(fn ($m) => $m->annee_formation ?? 0) as $anneeMod => $liste)
                            <optgroup label="{{ $anneeMod ? $anneeMod.'e année' : 'Année non précisée' }}">
                                @foreach($liste as $m)
                                    <option value="{{ route('modulaire.saisie', [$classe->id_classe, $m->id_module]) }}" @selected((int) $m->id_module === (int) $module->id_module)>Module {{ $m->numero }} – {{ $m->intitule }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                    @if($moduleSuivant)
                        <a class="btn btn-sm btn-primary" href="{{ route('modulaire.saisie', [$classe->id_classe, $moduleSuivant->id_module]) }}" data-quitter-saisie title="{{ $moduleSuivant->intitule }}">
                            Module {{ $moduleSuivant->numero }} <i class="bi bi-chevron-right"></i>
                        </a>
                    @endif
                </div>
            @endif
            {{-- Sessions --}}
            <ul class="nav nav-pills gap-1 mb-3">
                @forelse($sessions as $s)
                    <li class="nav-item">
                        <a class="nav-link py-1 {{ $s->numero === $numero ? 'active' : 'border' }}" href="{{ route('modulaire.saisie', [$classe->id_classe, $module->id_module, 'session' => $s->numero]) }}">
                            Session {{ $s->numero }} @if($s->estArretee())<i class="bi bi-lock-fill ms-1" title="Arrêtée"></i>@endif
                        </a>
                    </li>
                @empty
                    <li class="nav-item"><span class="nav-link py-1 active">Session 1</span></li>
                @endforelse
            </ul>

            <div class="d-flex flex-wrap gap-3 small text-muted mb-3">
                <span>{{ $nbConvoques }} apprenant(s) convoqué(s) à la session {{ $numero }}</span>
                <span>{{ $nbSaisis }} note(s) saisie(s)</span>
                @if($arretee)
                    <span class="text-success"><i class="bi bi-lock-fill me-1"></i>Session arrêtée le {{ $session->arretee_le->format('d/m/Y à H:i') }}</span>
                @endif
                @if($numero > 1)
                    <span>Au-delà de la 2e session, la note de la dernière session remplace celle de la colonne Session 2.</span>
                @endif
            </div>

            <form method="POST" action="{{ route('modulaire.notes', [$classe->id_classe, $module->id_module]) }}" id="form-notes">
                @csrf
                <input type="hidden" name="session" value="{{ $numero }}">

                @if($peutEcrire)
                    <div class="row g-2 mb-3">
                        <div class="col-sm-4">
                            <label class="form-label small mb-1">Date de la session</label>
                            <input type="date" name="date_session" class="form-control form-control-sm" value="{{ $session?->date_session?->toDateString() ?? now()->toDateString() }}">
                        </div>
                        <div class="col-sm-8">
                            <label class="form-label small mb-1">Correcteur</label>
                            <select name="id_enseignant" class="form-select form-select-sm">
                                <option value="">—</option>
                                @foreach($enseignants as $e)
                                    <option value="{{ $e->id_enseignant }}" @selected((int) $session?->id_enseignant === (int) $e->id_enseignant)>{{ $e->nom_prenom_enseignant }}</option>
                                @endforeach
                            </select>
                        </div>
                        @if($arretee)
                            <div class="col-12">
                                <label class="form-label small mb-1">Motif de la modification <span class="text-danger">*</span></label>
                                <input name="motif" class="form-control form-control-sm" maxlength="255" placeholder="Ex. erreur de report constatée sur la copie" value="{{ old('motif') }}">
                                <div class="form-text">Session arrêtée : chaque note modifiée est tracée (qui, quand, ancienne et nouvelle note, motif).</div>
                            </div>
                        @endif
                    </div>
                @elseif($session?->enseignant)
                    <p class="small text-muted">Correcteur : {{ $session->enseignant->nom_prenom_enseignant }}</p>
                @endif

                @if($apprenants->count() > 5)
                    @include('partials.filtre-liste', ['cible' => '.ligne-apprenant', 'placeholder' => 'Filtrer : nom, prénom ou matricule'])
                @endif
                @if($peutEcrire && $apprenants->isNotEmpty())
                    <div class="form-check form-switch small mb-2">
                        <input class="form-check-input" type="checkbox" id="auto-suivant" data-auto-suivant checked>
                        <label class="form-check-label" for="auto-suivant">Passer seul à l'apprenant suivant dès que la note est complète (ex. 65, 100, 72.5) ; pour une note d'un chiffre (5) ou 10, appuyez sur Entrée.</label>
                    </div>
                @endif
                <div class="table-responsive">
                    <table class="table table-bordered table-sm align-middle">
                        <thead class="table-light">
                            <tr>
                                <th class="text-center" style="width:3rem">#</th>
                                <th>Apprenant</th>
                                <th>Matricule</th>
                                <th class="text-center">Session 1</th>
                                <th class="text-center">Session 2</th>
                                <th class="text-center" style="width:12rem">Note session {{ $numero }} /100</th>
                                <th class="text-center">Observation</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($apprenants as $i => $a)
                                @php
                                    $r = $resultats->resultat($a->id_eleve, $module->id_module);
                                    $n = $notesSession->get($a->id_eleve);
                                    $convoque = isset($convoques[$a->id_eleve]) || $n;
                                    $obs = $r['observation'];
                                @endphp
                                <tr class="ligne-apprenant" data-eleve="{{ $a->id_eleve }}" data-filtre-texte="{{ $a->prenom_eleve }} {{ $a->nom_eleve }} {{ $a->matricule }}">
                                    <td class="text-center text-muted">{{ $i + 1 }}</td>
                                    <td class="fw-semibold">{{ \App\Support\NomEleve::complet($a) }}</td>
                                    <td class="small">{{ $a->matricule }}</td>
                                    <td class="text-center" data-col="session1">{{ $fmt($r['session1']) }}</td>
                                    <td class="text-center" data-col="session2">{{ $fmt($r['session2']) }}@if($r['sessions'] > 2)<sup class="text-muted" title="{{ $r['sessions'] }} sessions passées">({{ $r['sessions'] }}e)</sup>@endif</td>
                                    <td class="text-center">
                                        @if(!$convoque)
                                            <span class="text-muted small">{{ $r['acquis'] ? 'Acquis (cohorte précédente)' : 'Validé avant' }}</span>
                                        @elseif($peutEcrire)
                                            <div class="d-flex align-items-center gap-2 justify-content-center">
                                                <input type="number" name="notes[{{ $a->id_eleve }}]" class="form-control form-control-sm text-center js-note" style="max-width:5.5rem"
                                                       min="0" max="100" step="0.25" value="{{ old('notes.'.$a->id_eleve, $n && !$n->absent ? $fmtChamp($n->note) : '') }}" @disabled($n?->absent)
                                                       data-eleve="{{ $a->id_eleve }}" data-avait="{{ $n ? 1 : 0 }}" inputmode="decimal" aria-label="Note de {{ \App\Support\NomEleve::complet($a) }}">
                                                <div class="form-check mb-0" title="Absent : 0">
                                                    <input class="form-check-input js-absent" type="checkbox" name="absent[{{ $a->id_eleve }}]" value="1" id="abs-{{ $a->id_eleve }}" @checked($n?->absent)>
                                                    <label class="form-check-label small" for="abs-{{ $a->id_eleve }}">Abs.</label>
                                                </div>
                                            </div>
                                        @else
                                            {{ $n ? ($n->absent ? 'Absent (0)' : $fmt($n->note)) : '—' }}
                                        @endif
                                    </td>
                                    <td class="text-center" data-col="observation">
                                        <span class="badge {{ $obs === 'valide' ? 'bg-success' : ($obs === 'session' ? 'bg-warning text-dark' : 'bg-light text-muted border') }}">{{ $libelles[$obs] }}</span>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="text-center text-muted py-4">Aucun apprenant inscrit dans cette classe.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="d-flex flex-wrap gap-2 justify-content-end align-items-center">
                    @if($peutEcrire && $apprenants->isNotEmpty())
                        @unless($arretee)
                            <span class="small text-muted me-auto" data-etat-enregistrement aria-live="polite"><i class="bi bi-cloud-check me-1"></i>Enregistrement automatique : chaque note est enregistrée dès que vous passez à la suivante.</span>
                        @endunless
                        {{-- Session arrêtée : enregistrement manuel (motif). Sinon tout part seul : le bouton n'apparaît qu'après un échec, pour réessayer. --}}
                        <button class="btn {{ $arretee ? 'btn-primary' : 'btn-warning d-none' }}" data-bouton-enregistrer><i class="bi {{ $arretee ? 'bi-save' : 'bi-arrow-repeat' }} me-1"></i>{{ $arretee ? 'Enregistrer les notes' : 'Réessayer l\'enregistrement' }}</button>
                        @if($moduleSuivant)
                            <a class="btn btn-success" href="{{ route('modulaire.saisie', [$classe->id_classe, $moduleSuivant->id_module]) }}" data-quitter-saisie>
                                Module suivant : {{ $moduleSuivant->numero }} <i class="bi bi-arrow-right ms-1"></i>
                            </a>
                        @endif
                    @endif
                </div>
            </form>

            <div class="d-flex flex-wrap gap-2 justify-content-end mt-2">
                @if($peutArreter)
                    <form method="POST" action="{{ route('modulaire.arreter', [$classe->id_classe, $module->id_module]) }}"
                          data-confirm="Arrêter la session {{ $numero }} ? Les convoqués sans note seront notés absents (0), et les notes ne pourront plus changer sans droit spécial.">
                        @csrf
                        <button class="btn btn-outline-success"><i class="bi bi-lock me-1"></i>Arrêter la session {{ $numero }}</button>
                    </form>
                @endif
                @if($peutOuvrirSuivante)
                    <form method="POST" action="{{ route('modulaire.session-suivante', [$classe->id_classe, $module->id_module]) }}">
                        @csrf
                        <button class="btn btn-outline-primary"><i class="bi bi-arrow-repeat me-1"></i>Ouvrir la session {{ $numero + 1 }} (rattrapage)</button>
                    </form>
                @endif
            </div>
        </div>
    </div>

@endsection

@push('scripts')
    @include('partials.saisie-suivante')
    <script>
        // Note retirée : la case avait une note (ou « Abs. ») et la personne l'a vidée ou a décoché « Abs. ».
        // Un champ caché « effacer » le dit au serveur ; une case simplement vide ne retire rien.
        function marquerRetrait(note) {
            var td = note.closest('td');
            var box = td.querySelector('.js-absent');
            var retire = note.dataset.avait === '1' && note.value.trim() === '' && !(box && box.checked) && !(note.validity && note.validity.badInput);
            var cache = td.querySelector('input[name^="effacer["]');
            if (retire && !cache) {
                cache = document.createElement('input');
                cache.type = 'hidden'; cache.name = 'effacer[' + note.dataset.eleve + ']'; cache.value = '1';
                td.appendChild(cache);
            } else if (!retire && cache) {
                cache.remove();
            }
        }
        document.querySelectorAll('.js-absent').forEach(function (box) {
            box.addEventListener('change', function () {
                var note = box.closest('td').querySelector('.js-note');
                note.disabled = box.checked;
                if (box.checked) note.value = '';
                marquerRetrait(note);
            });
        });
        document.querySelectorAll('.js-note').forEach(function (note) { note.addEventListener('input', function () { marquerRetrait(note); }); });
        // Enregistrement automatique (session non arrêtée) : chaque changement est envoyé peu après, sans recharger la page.
        // Session arrêtée : chaque modification demande un motif, l'enregistrement reste manuel.
        (function () {
            var form = document.getElementById('form-notes');
            var etat = document.querySelector('[data-etat-enregistrement]');
            var bouton = etat ? document.querySelector('[data-bouton-enregistrer]') : null;
            var auto = !!etat;
            var minuterie = null, enCours = null, aRefaire = false, sale = false;
            var libelleObs = { valide: 'bg-success', session: 'bg-warning text-dark' };

            function afficher(icone, texte, classe) {
                if (!etat) return;
                etat.className = 'small me-auto ' + (classe || 'text-muted');
                etat.innerHTML = '<i class="bi ' + icone + ' me-1"></i>';
                etat.appendChild(document.createTextNode(texte));
            }
            function fmt(n) { return n === null || n === undefined ? '' : String(Math.round(n * 100) / 100).replace('.', ','); }

            // Note hors de 0 à 100 : expliquée sous la case, rien n'est envoyé tant qu'elle n'est pas corrigée.
            function verifier(champ) {
                var v = champ.value.trim().replace(',', '.');
                var texte = '';
                if ((champ.validity && champ.validity.badInput) || (v !== '' && (isNaN(Number(v)) || Number(v) < 0))) texte = 'Une note de 0 à 100, par exemple 65 ou 72,5.';
                else if (v !== '' && Number(v) > 100) texte = 'Trop grand : les notes sont sur 100.' + (/^\d{3,4}$/.test(v) && Number(v) / 10 <= 100 ? ' Vouliez-vous ' + fmt(Number(v) / 10) + ' ?' : '');
                champ.classList.toggle('is-invalid', texte !== '');
                var aide = champ.closest('td').querySelector('.aide-note');
                if (!texte) { if (aide) aide.remove(); return true; }
                if (!aide) { aide = document.createElement('div'); aide.className = 'aide-note small text-danger fw-semibold mt-1'; champ.closest('td').appendChild(aide); }
                aide.textContent = texte;
                return false;
            }

            function maj(resultats) {
                Object.keys(resultats || {}).forEach(function (id) {
                    var tr = form.querySelector('tr[data-eleve="' + id + '"]');
                    if (!tr) return;
                    var r = resultats[id];
                    var s1 = tr.querySelector('[data-col="session1"]'), s2 = tr.querySelector('[data-col="session2"]'), obs = tr.querySelector('[data-col="observation"] .badge');
                    if (s1) s1.textContent = fmt(r.session1);
                    if (s2 && !s2.querySelector('sup')) s2.textContent = fmt(r.session2);
                    if (obs) { obs.className = 'badge ' + (libelleObs[r.observation] || 'bg-light text-muted border'); obs.textContent = r.libelle; }
                });
            }

            function envoyer() {
                minuterie = null;
                if (enCours) { aRefaire = true; return enCours; }
                var faux = Array.from(form.querySelectorAll('.js-note')).filter(function (c) { return !c.disabled && !verifier(c); });
                // Les notes fausses restent de côté (en rouge) ; les autres partent.
                var corps = new FormData(form);
                faux.forEach(function (c) { corps.delete(c.name); });
                afficher('bi-arrow-repeat', 'Enregistrement…');
                sale = faux.length > 0;
                enCours = fetch(form.action, {
                    method: 'POST', body: corps, credentials: 'same-origin', keepalive: true,
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                }).then(function (r) {
                    return r.json().catch(function () { return {}; }).then(function (d) {
                        if (r.status === 419 || r.status === 401) throw new Error('votre session a expiré : rechargez la page (F5) et reconnectez-vous ; les notes non enregistrées restent à ressaisir.');
                        if (!r.ok) throw new Error(d.message && !d.errors ? d.message : (Object.values(d.errors || {})[0] || [])[0] || 'Enregistrement impossible.');
                        return d;
                    });
                }).then(function (d) {
                    maj(d.resultats);
                    // Ce qui est parti est maintenant la référence : note présente ou non pour chaque apprenant.
                    form.querySelectorAll('.js-note').forEach(function (c) {
                        if (faux.indexOf(c) !== -1) return;
                        var id = c.dataset.eleve;
                        var envoye = (corps.get('notes[' + id + ']') || '') !== '' || corps.get('absent[' + id + ']') !== null;
                        if (envoye || corps.get('effacer[' + id + ']') !== null) c.dataset.avait = envoye ? '1' : '0';
                        marquerRetrait(c);
                    });
                    if (bouton) bouton.classList.add('d-none');
                    if (faux.length) afficher('bi-exclamation-triangle-fill', 'Enregistré à ' + d.heure + ' · ' + faux.length + ' note(s) en rouge pas encore enregistrée(s) : corrigez-les.', 'text-warning fw-semibold');
                    else afficher('bi-cloud-check-fill', 'Enregistré à ' + d.heure + '.', 'text-success');
                }).catch(function (e) {
                    sale = true;
                    afficher('bi-exclamation-triangle-fill', 'Non enregistré : ' + e.message, 'text-danger fw-semibold');
                    if (bouton) bouton.classList.remove('d-none');
                }).finally(function () {
                    enCours = null;
                    if (aRefaire) { aRefaire = false; envoyer(); }
                });
                return enCours;
            }
            function planifier() {
                sale = true;
                afficher('bi-pencil', 'Modifications en attente…');
                clearTimeout(minuterie);
                minuterie = setTimeout(envoyer, 900);
            }

            form.querySelectorAll('.js-note').forEach(function (c) {
                c.addEventListener('input', function () { verifier(c); if (auto) planifier(); });
            });
            form.querySelectorAll('.js-absent').forEach(function (c) { c.addEventListener('change', function () { if (auto) planifier(); }); });
            form.querySelectorAll('[name="date_session"], [name="id_enseignant"]').forEach(function (c) { c.addEventListener('change', function () { if (auto) planifier(); }); });
            if (auto) {
                // Bouton : enregistrer tout de suite, sans recharger la page.
                form.addEventListener('submit', function (e) { e.preventDefault(); clearTimeout(minuterie); envoyer(); });
            }

            // Changer de module : ce qui reste à enregistrer part d'abord.
            function partir(url) {
                if (!auto || (!sale && !minuterie && !enCours)) { window.location.href = url; return; }
                clearTimeout(minuterie);
                Promise.resolve(envoyer()).then(function () {
                    if (sale) { KalanConfirm('Des notes ne sont pas enregistrées. Changer de module quand même ?', { danger: true }).then(function (ok) { if (ok) window.location.href = url; }); }
                    else window.location.href = url;
                });
            }
            document.querySelectorAll('[data-quitter-saisie]').forEach(function (a) {
                a.addEventListener('click', function (e) { e.preventDefault(); partir(a.href); });
            });
            var aller = document.querySelector('[data-aller-module]');
            if (aller) aller.addEventListener('change', function () { partir(aller.value); });
            window.addEventListener('beforeunload', function (e) {
                if (auto && (sale || minuterie)) { clearTimeout(minuterie); envoyer(); e.preventDefault(); e.returnValue = ''; }
            });
        })();

        // Passage à l'apprenant suivant : Entrée, ou tout seul dès que la note est complète (voir saisie-suivante.js).
        (function () {
            var notes = Array.from(document.querySelectorAll('.js-note'));
            var interrupteur = document.querySelector('[data-auto-suivant]');
            KalanSaisieSuivante.interrupteur(interrupteur);

            function visible(n) { return !n.disabled && !n.closest('.filtre-liste-masque') && n.offsetParent !== null; }
            function suivant(input) {
                var i = notes.indexOf(input);
                var n = notes.slice(i + 1).find(visible);
                if (n) {
                    n.focus(); n.select();
                    n.scrollIntoView({ block: 'center', behavior: 'smooth' });
                    return true;
                }
                return false;
            }
            function fin(input) {
                var bouton = document.querySelector('.btn-success[data-quitter-saisie]');
                if (bouton) { input.blur(); bouton.focus(); return true; }
                return false;
            }
            notes.forEach(function (input) {
                input.addEventListener('keydown', function (e) {
                    if (e.key !== 'Enter') return;
                    e.preventDefault();
                    if (!suivant(input) && !fin(input)) document.getElementById('form-notes').requestSubmit();
                });
            });
            var form = document.getElementById('form-notes');
            if (form) KalanSaisieSuivante.surveiller({
                conteneur: form, selecteur: '.js-note',
                max: function (input) { return Number(input.max) || 100; },
                suivant: function (input) { if (!suivant(input)) fin(input); },
            });
            // Absent coché : on passe aussi au suivant.
            document.querySelectorAll('.js-absent').forEach(function (box) {
                box.addEventListener('change', function () {
                    var note = box.closest('td').querySelector('.js-note');
                    if (box.checked && note && KalanSaisieSuivante.actif()) setTimeout(function () { suivant(note); }, 50);
                });
            });
        })();
    </script>
@endpush
