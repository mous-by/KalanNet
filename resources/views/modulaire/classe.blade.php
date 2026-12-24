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

            {{-- Documents (PDF, et Excel pour les tableaux) --}}
            @php $doc = fn ($route, $params = []) => route('modulaire.documents.'.$route, [$classe->id_classe, ...$params]); @endphp
            <div class="border rounded-3 p-3 mb-4 bg-light-subtle">
                <div class="fw-bold mb-2"><i class="bi bi-printer me-1"></i>Documents</div>
                <div class="d-flex flex-wrap gap-2 mb-3">
                    <a class="btn btn-sm btn-outline-secondary" target="_blank" href="{{ $doc('liste') }}"><i class="bi bi-people me-1"></i>Liste de la classe</a>
                    <a class="btn btn-sm btn-outline-secondary" target="_blank" href="{{ $doc('releves', ['notes']) }}"><i class="bi bi-file-earmark-text me-1"></i>Les relevés de notes</a>
                    <a class="btn btn-sm btn-outline-secondary" target="_blank" href="{{ $doc('releves', ['competences']) }}"><i class="bi bi-award me-1"></i>Les relevés de compétences</a>
                    <a class="btn btn-sm btn-outline-secondary" target="_blank" href="{{ $doc('resultats') }}"><i class="bi bi-table me-1"></i>Résultats des modules</a>
                    <a class="btn btn-sm btn-outline-success" target="_blank" href="{{ $doc('dettes', ['sans']) }}"><i class="bi bi-check2-all me-1"></i>Sans dette</a>
                    <a class="btn btn-sm btn-outline-warning" target="_blank" href="{{ $doc('dettes', ['avec']) }}"><i class="bi bi-exclamation-diamond me-1"></i>Avec dette</a>
                </div>
                @if(\App\Support\Modulaire\Acces::peutParametrer())
                    {{-- Envoi numérique à l'Académie (le papier signé fait foi) ; diplômés vers les anciens apprenants. --}}
                    <div class="d-flex flex-wrap gap-2 mb-3">
                        @foreach(['sans' => 'Transmettre « sans dette » à l\'Académie', 'avec' => 'Transmettre « avec dette » à l\'Académie'] as $sorte => $libelle)
                            <form method="POST" action="{{ route('modulaire.transmettre', $classe->id_classe) }}" onsubmit="return confirm('Transmettre cette liste à l\'Académie ?');">
                                @csrf <input type="hidden" name="sorte" value="{{ $sorte }}">
                                <button class="btn btn-sm btn-outline-primary"><i class="bi bi-send me-1"></i>{{ $libelle }}</button>
                            </form>
                        @endforeach
                        <form method="POST" action="{{ route('modulaire.anciens.inscrire', $classe->id_classe) }}" onsubmit="return confirm('Ajouter les diplômés de la cohorte aux anciens apprenants ?');">
                            @csrf <button class="btn btn-sm btn-outline-success"><i class="bi bi-briefcase me-1"></i>Ajouter les diplômés aux anciens</button>
                        </form>
                    </div>
                    @if($transmissions->isNotEmpty())
                        <div class="small text-muted mb-3">Dernières transmissions :
                            @foreach($transmissions as $t){{ $t->titre }} ({{ \Illuminate\Support\Carbon::parse($t->created_at)->format('d/m/Y') }})@if(!$loop->last) · @endif @endforeach
                        </div>
                    @endif
                @endif
                <div class="d-flex flex-wrap gap-2 small mb-3">
                    <span class="text-muted">Excel :</span>
                    <a href="{{ $doc('liste') }}?format=xlsx">liste</a> ·
                    <a href="{{ $doc('resultats') }}?format=xlsx">résultats des modules</a> ·
                    <a href="{{ $doc('dettes', ['sans']) }}?format=xlsx">sans dette</a> ·
                    <a href="{{ $doc('dettes', ['avec']) }}?format=xlsx">avec dette</a>
                </div>
                @if($cycle?->aUnPalier())
                    {{-- Le BT passe par le CAP : mêmes documents, sur les modules des années 1 à N. --}}
                    @php $palier = fn ($route, $params = []) => $doc($route, $params).'?palier=1'; @endphp
                    <div class="border-top pt-2 mb-3">
                        <div class="small fw-bold mb-2">{{ $cycle->libellePalier() }}</div>
                        <div class="d-flex flex-wrap gap-2">
                            <a class="btn btn-sm btn-outline-secondary" target="_blank" href="{{ $palier('releves', ['notes']) }}"><i class="bi bi-file-earmark-text me-1"></i>Relevés de notes {{ $cycle->palier_code }}</a>
                            <a class="btn btn-sm btn-outline-secondary" target="_blank" href="{{ $palier('releves', ['competences']) }}"><i class="bi bi-award me-1"></i>Relevés de compétences {{ $cycle->palier_code }}</a>
                            <a class="btn btn-sm btn-outline-secondary" target="_blank" href="{{ $palier('resultats') }}"><i class="bi bi-table me-1"></i>Résultats {{ $cycle->palier_code }}</a>
                            <a class="btn btn-sm btn-outline-success" target="_blank" href="{{ $palier('dettes', ['sans']) }}"><i class="bi bi-check2-all me-1"></i>Sans dette {{ $cycle->palier_code }}</a>
                            <a class="btn btn-sm btn-outline-warning" target="_blank" href="{{ $palier('dettes', ['avec']) }}"><i class="bi bi-exclamation-diamond me-1"></i>Avec dette {{ $cycle->palier_code }}</a>
                            @if(\App\Support\Modulaire\Acces::peutParametrer())
                                @foreach(['sans', 'avec'] as $sorte)
                                    <form method="POST" action="{{ route('modulaire.transmettre', $classe->id_classe) }}" onsubmit="return confirm('Transmettre cette liste à l\'Académie ?');">
                                        @csrf <input type="hidden" name="sorte" value="{{ $sorte }}"><input type="hidden" name="palier" value="1">
                                        <button class="btn btn-sm btn-outline-primary"><i class="bi bi-send me-1"></i>Transmettre « {{ $sorte }} dette » {{ $cycle->palier_code }}</button>
                                    </form>
                                @endforeach
                            @endif
                        </div>
                    </div>
                @endif
                @if($apprenants->isNotEmpty())
                    <form class="row g-2 align-items-end" onsubmit="event.preventDefault(); const e = this.eleve.value; if (e) window.open(this.dataset.base.replace('__T__', this.type.value).replace('__E__', e) + (this.palier && this.palier.checked ? '?palier=1' : ''), '_blank');"
                          data-base="{{ route('modulaire.documents.releve', [$classe->id_classe, '__T__', '__E__']) }}">
                        <div class="col-sm-6">
                            <label class="form-label small mb-1">Relevé individuel</label>
                            <select name="eleve" class="form-select form-select-sm" required>
                                <option value="">Choisir un apprenant</option>
                                @foreach($apprenants as $a)
                                    <option value="{{ $a->id_eleve }}">{{ mb_strtoupper($a->nom_eleve) }} {{ $a->prenom_eleve }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-sm-4">
                            <select name="type" class="form-select form-select-sm">
                                <option value="notes">Relevé de notes</option>
                                <option value="competences">Relevé de compétences</option>
                            </select>
                        </div>
                        <div class="col-sm-2"><button class="btn btn-sm btn-primary w-100">Ouvrir</button></div>
                        @if($cycle?->aUnPalier())
                            <div class="col-12"><div class="form-check small"><input class="form-check-input" type="checkbox" name="palier" id="releve-palier"><label class="form-check-label" for="releve-palier">Relevé du palier {{ $cycle->palier_code }} (modules des années 1 à {{ $cycle->palier_annee }})</label></div></div>
                        @endif
                    </form>
                @endif
            </div>

            @if($autresCohortes->isNotEmpty() && $apprenants->isNotEmpty())
                <details class="border rounded-3 p-3 mb-4">
                    <summary class="fw-bold"><i class="bi bi-arrow-left-right me-1"></i>Changer un apprenant de groupe ou de promotion</summary>
                    <form method="POST" action="{{ route('modulaire.changer-cohorte', $classe->id_classe) }}" class="row g-2 align-items-end mt-2"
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
                </details>
            @endif

            @if($lignes->isEmpty())
                <p class="text-muted text-center py-4 mb-0">La filière n'a pas encore de modules.</p>
            @endif

            @foreach($lignes as $annee => $groupe)
                <h6 class="fw-bold mt-3">{{ $annee ? $annee.'e année' : 'Année non précisée' }}</h6>
                <div class="table-responsive">
                    <table class="table table-bordered table-sm align-middle">
                        <thead><tr><th class="text-center" style="width:4rem">N°</th><th>Module</th><th>Formateur</th><th class="text-center">Seuil</th><th>État</th><th class="text-center">Validé</th><th class="text-center">Session</th><th></th></tr></thead>
                        <tbody>
                            @foreach($groupe as $l)
                                <tr>
                                    <td class="text-center fw-bold">{{ $l['module']->numero }}</td>
                                    <td>{{ $l['module']->intitule }}</td>
                                    <td class="small">{{ $formateurs[$l['module']->id_module] ?? '—' }}</td>
                                    <td class="text-center">{{ rtrim(rtrim(number_format($l['module']->seuil, 2, ',', ''), '0'), ',') }}</td>
                                    <td>
                                        @switch($l['etat'])
                                            @case('non_commence')<span class="badge bg-light text-muted border">Pas encore évalué</span>@break
                                            @case('en_cours')<span class="badge bg-warning-subtle text-warning-emphasis">Session {{ $l['session'] }} en cours</span>@break
                                            @default<span class="badge bg-success-subtle text-success-emphasis">Session {{ $l['session'] }} arrêtée</span>
                                        @endswitch
                                    </td>
                                    <td class="text-center">{{ $l['bilan'] ? $l['bilan']['valide'] : '—' }}</td>
                                    <td class="text-center">{{ $l['bilan'] ? $l['bilan']['session'] : '—' }}</td>
                                    <td class="text-center"><a href="{{ route('modulaire.saisie', [$classe->id_classe, $l['module']->id_module]) }}" class="btn btn-sm btn-light"><i class="bi bi-pencil-square text-primary me-1"></i>Notes</a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endforeach
        </div>
    </div>
@endsection
