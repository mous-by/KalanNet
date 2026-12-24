@extends('layouts.app')

@section('content')
    @include('modulaire._fil', ['fil' => [$classe->nom_classe => null]])

    <div class="card theme-card shadow-sm">
        <div class="card-header theme-header d-flex align-items-center justify-content-between flex-wrap gap-2">
            <h5 class="mb-0 fw-bold"><i class="bi bi-list-check me-2"></i>{{ $classe->nom_classe }} · modules évalués</h5>
            <a href="{{ route('modulaire.formateurs', $classe->id_classe) }}" class="btn btn-sm btn-light"><i class="bi bi-person-badge me-1"></i>Formateurs des modules</a>
        </div>
        <div class="card-body">
            <div class="d-flex flex-wrap gap-3 small text-muted mb-3">
                <span>{{ $cycle?->libelle() }}</span>
                <span>{{ $filiere?->code }} – {{ $filiere?->nom_filiere }}</span>
                <span><strong>{{ $effectif }}</strong> apprenant(s)</span>
                <span><strong>{{ $nbEvalues }}</strong> module(s) évalué(s) sur {{ $lignes->flatten(1)->count() }}</span>
            </div>

            @php
                $doc = fn ($route, $params = []) => route('modulaire.documents.'.$route, [$classe->id_classe, ...$params]);
                $parametrer = \App\Support\Modulaire\Acces::peutParametrer();
                $changer = $autresCohortes->isNotEmpty() && $apprenants->isNotEmpty();
                // Année ouverte d'emblée : celle d'une session en cours, sinon la dernière année évaluée, sinon la première.
                $anneeOuverte = $lignes->search(fn ($g) => collect($g)->contains(fn ($l) => $l['etat'] === 'en_cours'))
                    ?: ($lignes->filter(fn ($g) => collect($g)->contains(fn ($l) => $l['etat'] !== 'non_commence'))->keys()->last() ?? $lignes->keys()->first());
            @endphp

            <ul class="nav nav-tabs mb-3" role="tablist" data-onglets="cohorte">
                <li class="nav-item"><button class="nav-link active theme-pill-active" data-bs-toggle="tab" data-bs-target="#modules" type="button"><i class="bi bi-list-check me-1"></i>Modules <span class="badge theme-icon-soft ms-1">{{ $nbEvalues }}/{{ $lignes->flatten(1)->count() }}</span></button></li>
                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#documents" type="button"><i class="bi bi-printer me-1"></i>Documents</button></li>
                @if($cycle?->aUnPalier())
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#palier" type="button"><i class="bi bi-flag me-1"></i>Palier {{ $cycle->palier_code }}</button></li>
                @endif
                @if($parametrer)
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#academie" type="button"><i class="bi bi-send me-1"></i>Académie et anciens</button></li>
                @endif
                @if($changer)
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#changement" type="button"><i class="bi bi-arrow-left-right me-1"></i>Changer de cohorte</button></li>
                @endif
            </ul>

            <div class="tab-content">
                {{-- Modules : une année à la fois, filtrables par état --}}
                <div class="tab-pane fade show active" id="modules" role="tabpanel">
                    @if($lignes->isEmpty())
                        <p class="text-muted text-center py-4 mb-0">La filière n'a pas encore de modules.</p>
                    @else
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                            <div class="btn-group btn-group-sm flex-wrap" role="group" aria-label="Année de formation">
                                @foreach($lignes as $annee => $groupe)
                                    @php $faits = collect($groupe)->where('etat', 'arrete')->count(); @endphp
                                    <button type="button" class="btn btn-outline-secondary {{ $annee === $anneeOuverte ? 'active' : '' }}" data-annee="{{ $annee ?: 0 }}">
                                        {{ $annee ? $annee.'e année' : 'Année non précisée' }} <span class="small opacity-75">{{ $faits }}/{{ count($groupe) }}</span>
                                    </button>
                                @endforeach
                                <button type="button" class="btn btn-outline-secondary" data-annee="*">Toutes</button>
                            </div>
                            <select class="form-select form-select-sm w-auto" data-filtre-etat data-sans-recherche aria-label="État des modules">
                                <option value="">Tous les modules</option>
                                <option value="en_cours">Session en cours</option>
                                <option value="arrete">Session arrêtée</option>
                                <option value="non_commence">Pas encore évalués</option>
                            </select>
                        </div>

                        @foreach($lignes as $annee => $groupe)
                            <div data-bloc-annee="{{ $annee ?: 0 }}" @if($annee !== $anneeOuverte) style="display:none" @endif>
                                <h6 class="fw-bold mt-2 d-none" data-titre-annee>{{ $annee ? $annee.'e année' : 'Année non précisée' }}</h6>
                                <div class="table-responsive">
                                    <table class="table table-bordered table-sm align-middle">
                                        <thead><tr><th class="text-center" style="width:4rem">N°</th><th>Module</th><th>Formateur</th><th class="text-center">Seuil</th><th>État</th><th class="text-center">Validé</th><th class="text-center">Session</th><th></th></tr></thead>
                                        <tbody>
                                            @foreach($groupe as $l)
                                                <tr data-etat="{{ $l['etat'] }}">
                                                    <td class="text-center fw-bold">{{ $l['module']->numero }}</td>
                                                    <td>{{ $l['module']->intitule }}</td>
                                                    <td class="small">{{ $formateurs[$l['module']->id_module] ?? '—' }}</td>
                                                    <td class="text-center">{{ rtrim(rtrim(number_format($l['module']->seuil, 2, ',', ''), '0'), ',') }}</td>
                                                    <td>
                                                        @switch($l['etat'])
                                                            @case('non_commence')<span class="badge bg-light text-muted border">Pas encore évalué</span>@break
                                                            @case('en_cours')<span class="badge bg-warning text-dark">Session {{ $l['session'] }} en cours</span>@break
                                                            @default<span class="badge bg-success">Session {{ $l['session'] }} arrêtée</span>
                                                        @endswitch
                                                    </td>
                                                    <td class="text-center">{{ $l['bilan'] ? $l['bilan']['valide'] : '—' }}</td>
                                                    <td class="text-center">{{ $l['bilan'] ? $l['bilan']['session'] : '—' }}</td>
                                                    <td class="text-center"><a href="{{ route('modulaire.saisie', [$classe->id_classe, $l['module']->id_module]) }}" class="btn btn-sm btn-light"><i class="bi bi-pencil-square text-primary me-1"></i>Notes</a></td>
                                                </tr>
                                            @endforeach
                                            <tr class="d-none" data-vide><td colspan="8" class="text-center text-muted small">Aucun module dans cet état.</td></tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        @endforeach
                    @endif
                </div>

                {{-- Documents de la cohorte (PDF, Excel) et relevé individuel --}}
                <div class="tab-pane fade" id="documents" role="tabpanel">
                    <div class="row g-3">
                        <div class="col-lg-7">
                            <div class="fw-bold small text-muted mb-2">Imprimer (PDF)</div>
                            <div class="list-group">
                                @foreach([['liste', [], 'bi-people', 'Liste de la classe', ''], ['releves', ['notes'], 'bi-file-earmark-text', 'Les relevés de notes', 'un par apprenant, en un seul PDF'],
                                          ['releves', ['competences'], 'bi-award', 'Les relevés de compétences', 'modules professionnels seulement'], ['resultats', [], 'bi-table', 'Résultats des modules', 'tableau apprenants × modules, moyenne, mention'],
                                          ['dettes', ['sans'], 'bi-check2-all text-success', 'Apprenants sans dette', 'avec les notes, pour signature'], ['dettes', ['avec'], 'bi-exclamation-diamond text-warning', 'Apprenants avec dette', 'modules à reprendre']] as [$r, $p, $icone, $libelle, $aide])
                                    <div class="list-group-item d-flex align-items-center justify-content-between gap-2">
                                        <a class="text-decoration-none text-reset flex-grow-1" target="_blank" href="{{ $doc($r, $p) }}"><i class="bi {{ $icone }} me-2"></i>{{ $libelle }} @if($aide)<span class="small text-muted">· {{ $aide }}</span>@endif</a>
                                        @if(in_array($r, ['liste', 'resultats', 'dettes'], true))
                                            <a class="btn btn-sm btn-light" href="{{ $doc($r, $p) }}?format=xlsx" title="Excel"><i class="bi bi-file-earmark-excel text-success"></i></a>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        </div>
                        <div class="col-lg-5">
                            <div class="fw-bold small text-muted mb-2">Relevé individuel</div>
                            @if($apprenants->isEmpty())
                                <p class="text-muted small">Aucun apprenant inscrit.</p>
                            @else
                                <form class="border rounded-3 p-3 d-flex flex-column gap-2" onsubmit="event.preventDefault(); const e = this.eleve.value; if (e) window.open(this.dataset.base.replace('__T__', this.type.value).replace('__E__', e) + (this.palier && this.palier.checked ? '?palier=1' : ''), '_blank');"
                                      data-base="{{ route('modulaire.documents.releve', [$classe->id_classe, '__T__', '__E__']) }}">
                                    <select name="eleve" class="form-select form-select-sm" required>
                                        <option value="">Choisir un apprenant</option>
                                        @foreach($apprenants as $a)
                                            <option value="{{ $a->id_eleve }}">{{ mb_strtoupper($a->nom_eleve) }} {{ $a->prenom_eleve }}</option>
                                        @endforeach
                                    </select>
                                    <select name="type" class="form-select form-select-sm" data-sans-recherche>
                                        <option value="notes">Relevé de notes</option>
                                        <option value="competences">Relevé de compétences</option>
                                    </select>
                                    @if($cycle?->aUnPalier())
                                        <div class="form-check small"><input class="form-check-input" type="checkbox" name="palier" id="releve-palier"><label class="form-check-label" for="releve-palier">Palier {{ $cycle->palier_code }} (modules des années 1 à {{ $cycle->palier_annee }})</label></div>
                                    @endif
                                    <button class="btn btn-sm btn-primary"><i class="bi bi-box-arrow-up-right me-1"></i>Ouvrir le relevé</button>
                                </form>
                            @endif
                        </div>
                    </div>
                </div>

                {{-- Palier (CAP du BT) : mêmes documents, sur les modules des années 1 à N --}}
                @if($cycle?->aUnPalier())
                    @php $palier = fn ($route, $params = []) => $doc($route, $params).'?palier=1'; @endphp
                    <div class="tab-pane fade" id="palier" role="tabpanel">
                        <p class="small text-muted">{{ $cycle->libellePalier() }}.</p>
                        <div class="list-group mb-3">
                            @foreach([['releves', ['notes'], 'bi-file-earmark-text', 'Relevés de notes'], ['releves', ['competences'], 'bi-award', 'Relevés de compétences'], ['resultats', [], 'bi-table', 'Résultats'],
                                      ['dettes', ['sans'], 'bi-check2-all text-success', 'Sans dette'], ['dettes', ['avec'], 'bi-exclamation-diamond text-warning', 'Avec dette']] as [$r, $p, $icone, $libelle])
                                <a class="list-group-item list-group-item-action" target="_blank" href="{{ $palier($r, $p) }}"><i class="bi {{ $icone }} me-2"></i>{{ $libelle }} {{ $cycle->palier_code }}</a>
                            @endforeach
                        </div>
                        @if($parametrer)
                            <div class="d-flex flex-wrap gap-2">
                                @foreach(['sans', 'avec'] as $sorte)
                                    <form method="POST" action="{{ route('modulaire.transmettre', $classe->id_classe) }}" onsubmit="return confirm('Transmettre cette liste à l\'Académie ?');">
                                        @csrf <input type="hidden" name="sorte" value="{{ $sorte }}"><input type="hidden" name="palier" value="1">
                                        <button class="btn btn-sm btn-outline-primary"><i class="bi bi-send me-1"></i>Transmettre « {{ $sorte }} dette » {{ $cycle->palier_code }} à l'Académie</button>
                                    </form>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endif

                {{-- Envoi numérique à l'Académie (le papier signé fait foi) ; diplômés vers les anciens apprenants --}}
                @if($parametrer)
                    <div class="tab-pane fade" id="academie" role="tabpanel">
                        <div class="row g-3">
                            <div class="col-lg-6">
                                <div class="border rounded-3 p-3 h-100">
                                    <div class="fw-bold mb-1"><i class="bi bi-send me-1"></i>Listes pour l'Académie</div>
                                    <p class="small text-muted">Copie numérique des listes signées, visible par la DAE de votre académie.</p>
                                    <div class="d-flex flex-wrap gap-2">
                                        @foreach(['sans' => 'Transmettre « sans dette »', 'avec' => 'Transmettre « avec dette »'] as $sorte => $libelle)
                                            <form method="POST" action="{{ route('modulaire.transmettre', $classe->id_classe) }}" onsubmit="return confirm('Transmettre cette liste à l\'Académie ?');">
                                                @csrf <input type="hidden" name="sorte" value="{{ $sorte }}">
                                                <button class="btn btn-sm btn-outline-primary">{{ $libelle }}</button>
                                            </form>
                                        @endforeach
                                    </div>
                                    @if($transmissions->isNotEmpty())
                                        <div class="small fw-semibold mt-3">Dernières transmissions</div>
                                        <ul class="small text-muted mb-0 ps-3">
                                            @foreach($transmissions as $t)<li>{{ $t->titre }} · {{ \Illuminate\Support\Carbon::parse($t->created_at)->format('d/m/Y') }}</li>@endforeach
                                        </ul>
                                    @endif
                                </div>
                            </div>
                            <div class="col-lg-6">
                                <div class="border rounded-3 p-3 h-100">
                                    <div class="fw-bold mb-1"><i class="bi bi-briefcase me-1"></i>Anciens apprenants</div>
                                    <p class="small text-muted">Les apprenants qui ont validé tous les modules du référentiel rejoignent la liste des anciens (suivi de l'insertion).</p>
                                    <form method="POST" action="{{ route('modulaire.anciens.inscrire', $classe->id_classe) }}" onsubmit="return confirm('Ajouter les diplômés de la cohorte aux anciens apprenants ?');">
                                        @csrf <button class="btn btn-sm btn-outline-success">Ajouter les diplômés aux anciens</button>
                                        <a href="{{ route('modulaire.anciens') }}" class="btn btn-sm btn-link">Voir la liste</a>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                @endif

                {{-- Changement de groupe ou de promotion : les modules validés restent acquis --}}
                @if($changer)
                    <div class="tab-pane fade" id="changement" role="tabpanel">
                        <h6 class="fw-bold mb-1">Changer un apprenant de groupe ou de promotion</h6>
                        <p class="small text-muted mb-3">Les modules déjà validés le suivent dans sa nouvelle cohorte (acquis antérieurs).</p>
                        <form method="POST" action="{{ route('modulaire.changer-cohorte', $classe->id_classe) }}" class="row g-2 align-items-end"
                              onsubmit="return confirm('Changer cet apprenant de cohorte ?');">
                            @csrf
                            <div class="col-sm-5">
                                <label class="form-label small mb-1">Apprenant</label>
                                <select name="id_eleve" class="form-select form-select-sm" required>
                                    <option value="">Choisir</option>
                                    @foreach($apprenants as $a)<option value="{{ $a->id_eleve }}">{{ mb_strtoupper($a->nom_eleve) }} {{ $a->prenom_eleve }}</option>@endforeach
                                </select>
                            </div>
                            <div class="col-sm-5">
                                <label class="form-label small mb-1">Nouvelle cohorte (même filière)</label>
                                <select name="id_cible" class="form-select form-select-sm" required>
                                    <option value="">Choisir</option>
                                    @foreach($autresCohortes as $c)<option value="{{ $c->id_classe }}">{{ $c->nom_classe }}</option>@endforeach
                                </select>
                            </div>
                            <div class="col-sm-2"><button class="btn btn-sm btn-primary w-100">Changer</button></div>
                            <div class="col-12 form-text">Les modules déjà validés restent acquis ; les autres notes sont reprises dans la nouvelle cohorte.</div>
                        </form>
                    </div>
                @endif
            </div>
        </div>
    </div>

    @include('modulaire._onglets')
    @push('scripts')
        <script>
            // Modules : une année à la fois (ou toutes), filtrés par état.
            document.addEventListener('DOMContentLoaded', function () {
                const volet = document.getElementById('modules');
                if (!volet) return;
                const filtre = volet.querySelector('[data-filtre-etat]');
                let annee = (volet.querySelector('[data-annee].active') || {}).dataset?.annee ?? '*';
                const afficher = function () {
                    volet.querySelectorAll('[data-bloc-annee]').forEach(function (bloc) {
                        const visible = annee === '*' || bloc.dataset.blocAnnee === annee;
                        let lignes = 0;
                        bloc.querySelectorAll('tr[data-etat]').forEach(function (tr) {
                            const ok = !filtre.value || tr.dataset.etat === filtre.value;
                            tr.style.display = ok ? '' : 'none';
                            lignes += ok ? 1 : 0;
                        });
                        bloc.querySelector('[data-vide]').classList.toggle('d-none', lignes > 0);
                        bloc.querySelector('[data-titre-annee]').classList.toggle('d-none', annee !== '*');
                        bloc.style.display = visible && (lignes > 0 || annee !== '*') ? '' : 'none';
                    });
                };
                volet.querySelectorAll('[data-annee]').forEach(function (b) {
                    b.addEventListener('click', function () {
                        volet.querySelectorAll('[data-annee]').forEach(x => x.classList.toggle('active', x === b));
                        annee = b.dataset.annee;
                        afficher();
                    });
                });
                filtre?.addEventListener('change', afficher);
                afficher();
            });
        </script>
    @endpush
@endsection
