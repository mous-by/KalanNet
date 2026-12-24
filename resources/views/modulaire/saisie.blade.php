@extends('layouts.app')

@php
    $fmt = fn ($n) => $n === null ? '' : rtrim(rtrim(number_format($n, 2, ',', ''), '0'), ',');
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
                                <tr>
                                    <td class="text-center text-muted">{{ $i + 1 }}</td>
                                    <td class="fw-semibold">{{ $a->nom_eleve }} {{ $a->prenom_eleve }}</td>
                                    <td class="small">{{ $a->matricule }}</td>
                                    <td class="text-center">{{ $fmt($r['session1']) }}</td>
                                    <td class="text-center">{{ $fmt($r['session2']) }}@if($r['sessions'] > 2)<sup class="text-muted" title="{{ $r['sessions'] }} sessions passées">({{ $r['sessions'] }}e)</sup>@endif</td>
                                    <td class="text-center">
                                        @if(!$convoque)
                                            <span class="text-muted small">{{ $r['acquis'] ? 'Acquis (cohorte précédente)' : 'Validé avant' }}</span>
                                        @elseif($peutEcrire)
                                            <div class="d-flex align-items-center gap-2 justify-content-center">
                                                <input type="number" name="notes[{{ $a->id_eleve }}]" class="form-control form-control-sm text-center js-note" style="max-width:5.5rem"
                                                       min="0" max="100" step="0.25" value="{{ old('notes.'.$a->id_eleve, $n && !$n->absent ? $fmt($n->note) : '') }}" @disabled($n?->absent)
                                                       inputmode="decimal" aria-label="Note de {{ $a->nom_eleve }} {{ $a->prenom_eleve }}">
                                                <div class="form-check mb-0" title="Absent : 0">
                                                    <input class="form-check-input js-absent" type="checkbox" name="absent[{{ $a->id_eleve }}]" value="1" id="abs-{{ $a->id_eleve }}" @checked($n?->absent)>
                                                    <label class="form-check-label small" for="abs-{{ $a->id_eleve }}">Abs.</label>
                                                </div>
                                            </div>
                                        @else
                                            {{ $n ? ($n->absent ? 'Absent (0)' : $fmt($n->note)) : '—' }}
                                        @endif
                                    </td>
                                    <td class="text-center">
                                        <span class="badge {{ $obs === 'valide' ? 'bg-success' : ($obs === 'session' ? 'bg-warning text-dark' : 'bg-light text-muted border') }}">{{ $libelles[$obs] }}</span>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="text-center text-muted py-4">Aucun apprenant inscrit dans cette classe.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="d-flex flex-wrap gap-2 justify-content-end">
                    @if($peutEcrire && $apprenants->isNotEmpty())
                        <button class="btn btn-primary"><i class="bi bi-save me-1"></i>Enregistrer les notes</button>
                    @endif
                </div>
            </form>

            <div class="d-flex flex-wrap gap-2 justify-content-end mt-2">
                @if($peutArreter)
                    <form method="POST" action="{{ route('modulaire.arreter', [$classe->id_classe, $module->id_module]) }}"
                          onsubmit="return confirm('Arrêter la session {{ $numero }} ? Les convoqués sans note seront notés absents (0), et les notes ne pourront plus changer sans droit spécial.');">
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
    <script>
        document.querySelectorAll('.js-absent').forEach(function (box) {
            box.addEventListener('change', function () {
                var note = box.closest('td').querySelector('.js-note');
                note.disabled = box.checked;
                if (box.checked) note.value = '';
            });
        });
        // Entrée : passe à la note suivante au lieu d'envoyer le formulaire.
        var notes = Array.from(document.querySelectorAll('.js-note'));
        notes.forEach(function (input, i) {
            input.addEventListener('keydown', function (e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    var suivante = notes.slice(i + 1).find(function (n) { return !n.disabled; });
                    if (suivante) { suivante.focus(); suivante.select(); } else { document.getElementById('form-notes').requestSubmit(); }
                }
            });
        });
    </script>
@endpush
