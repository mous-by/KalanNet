@extends('layouts.app')

@php $f = fn ($n) => number_format((float) $n, 0, ',', ' '); @endphp

@section('content')
    @include('modulaire._fil', ['fil' => ['Frais de correction' => null]])

    <div class="card theme-card shadow-sm">
        <div class="card-header theme-header d-flex align-items-center justify-content-between flex-wrap gap-2">
            <h5 class="mb-0 fw-bold"><i class="bi bi-cash-coin me-2"></i>Frais de correction · {{ $libellesMois[$mois] }} {{ $annee }}</h5>
            <a class="btn btn-sm btn-light" target="_blank" href="{{ route('modulaire.frais.pdf', array_filter(['annee' => $annee, 'mois' => $mois, 'enseignant' => $enseignantChoisi])) }}"><i class="bi bi-printer me-1"></i>{{ $enseignantChoisi ? 'Fiche en PDF' : 'État en PDF' }}</a>
        </div>
        <div class="card-body">
            <form method="GET" class="row g-2 align-items-end mb-3">
                <div class="col-auto">
                    <select name="mois" class="form-select form-select-sm">
                        @foreach($libellesMois as $n => $libelle)<option value="{{ $n }}" @selected($n === $mois)>{{ $libelle }}</option>@endforeach
                    </select>
                </div>
                <div class="col-auto"><input type="number" name="annee" class="form-control form-control-sm" style="width:6rem" value="{{ $annee }}" min="2000" max="2100"></div>
                @if($choixEnseignants->count() > 1 || $enseignantChoisi)
                    <div class="col-auto">
                        <select name="enseignant" class="form-select form-select-sm" aria-label="Enseignant" onchange="this.form.submit()">
                            <option value="">Tous les enseignants</option>
                            @foreach($choixEnseignants->sortBy('nom_prenom_enseignant') as $ens)
                                <option value="{{ $ens->id_enseignant }}" @selected((int) $enseignantChoisi === (int) $ens->id_enseignant)>{{ $ens->nom_prenom_enseignant }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif
                <div class="col-auto"><button class="btn btn-sm btn-primary">Afficher</button></div>
            </form>

            <p class="small text-muted mb-3">
                Réglage de l'école : <strong>{{ $modes[$reglage['mode']] }}</strong>@if($reglage['mode'] !== 'aucun') à <strong>{{ $f($reglage['montant']) }} F CFA</strong>@endif
                @if($reglage['par_defaut'])(valeur par défaut)@endif.
                Les frais sont comptés à l'arrêt de chaque session (copies présentes, sans les absents), au tarif de ce jour-là, et payés à part du salaire.
                @if(\App\Support\Modulaire\Acces::peutParametrer())
                    <a href="{{ route('configuration.modulaire') }}#frais-correction" class="ms-1"><i class="bi bi-pencil-square me-1"></i>Modifier le tarif</a>
                @endif
            </p>

            @if($etat['sans_correcteur']->isNotEmpty())
                @php $sansCorrecteur = $etat['sans_correcteur']->groupBy('classe'); @endphp
                <div class="alert alert-warning py-2 small">
                    <div><i class="bi bi-exclamation-triangle me-1"></i><b>{{ $etat['sans_correcteur']->count() }} session(s) arrêtée(s) ce mois-ci sans correcteur</b> : leurs frais ne vont à personne.
                        Cliquez sur un module pour ouvrir sa saisie et choisir le <b>Correcteur</b> (il est enregistré tout seul).</div>
                    <details class="mt-1" @if($etat['sans_correcteur']->count() <= 8) open @endif>
                        <summary class="fw-semibold">Voir les sessions ({{ $sansCorrecteur->count() }} cohorte(s))</summary>
                        <ul class="mb-0 mt-1 ps-3">
                            @foreach($sansCorrecteur as $nomClasse => $liste)
                                <li><b>{{ $nomClasse }}</b> :
                                    @foreach($liste as $l)
                                        @if($l['module'])
                                            <a href="{{ route('modulaire.saisie', [$l['session']->id_classe, $l['module']->id_module, 'session' => $l['session']->numero]) }}" class="text-nowrap">module {{ $l['module']->numero }} (session {{ $l['session']->numero }})</a>@if(!$loop->last), @endif
                                        @endif
                                    @endforeach
                                </li>
                            @endforeach
                        </ul>
                    </details>
                </div>
            @endif

            @if(count($etat['enseignants']) > 1)
                @include('partials.filtre-liste', ['cible' => '.bloc-frais-enseignant', 'placeholder' => 'Filtrer : enseignant, classe ou module'])
            @endif
            @forelse($etat['enseignants'] as $e)
                <div class="border rounded-3 mb-3 bloc-frais-enseignant">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 p-2 bg-light-subtle">
                        <div class="fw-bold">{{ $e['enseignant']->nom_prenom_enseignant }} <span class="text-muted small fw-normal">{{ $e['enseignant']->type_contrat_enseignant }}</span></div>
                        <div class="d-flex flex-wrap align-items-center gap-3 small">
                            <span>{{ $e['copies'] }} copie(s)</span>
                            <span>Dû : <strong>{{ $f($e['du']) }}</strong></span>
                            <span>Payé : {{ $f($e['paye']) }}</span>
                            <span class="{{ $e['reste'] > 0 ? 'text-danger' : 'text-success' }}">Reste : <strong>{{ $f($e['reste']) }}</strong> F CFA</span>
                            <a class="btn btn-sm btn-outline-secondary" target="_blank" href="{{ route('modulaire.frais.pdf', ['annee' => $annee, 'mois' => $mois, 'enseignant' => $e['enseignant']->id_enseignant]) }}"><i class="bi bi-file-earmark-pdf me-1"></i>Fiche PDF</a>
                            @if($peutPayer && $e['reste'] > 0)
                                <button type="button" class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#payer-{{ $e['enseignant']->id_enseignant }}"><i class="bi bi-cash me-1"></i>Payer</button>
                            @endif
                        </div>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm mb-0 align-middle">
                            <thead><tr><th>Classe</th><th>Module</th><th class="text-center">Session</th><th class="text-center">Date</th><th class="text-center">Copies</th><th class="text-end">Montant</th></tr></thead>
                            <tbody>
                                @foreach($e['lignes'] as $l)
                                    <tr>
                                        <td>{{ $l['classe'] }}</td>
                                        <td>{{ $l['module']?->numero }} – {{ $l['module']?->intitule }}</td>
                                        <td class="text-center">{{ $l['session']->numero }}</td>
                                        <td class="text-center">{{ $l['date']?->format('d/m/Y') }}</td>
                                        <td class="text-center">{{ $l['session']->copies }}</td>
                                        <td class="text-end">{{ $f($l['session']->frais_correction) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                @if($peutPayer && $e['reste'] > 0)
                    <div class="modal fade" id="payer-{{ $e['enseignant']->id_enseignant }}" tabindex="-1" aria-hidden="true">
                        <div class="modal-dialog">
                            <form method="POST" action="{{ route('modulaire.frais.payer') }}" class="modal-content card theme-card">
                                @csrf
                                <input type="hidden" name="id_enseignant" value="{{ $e['enseignant']->id_enseignant }}">
                                <input type="hidden" name="annee" value="{{ $annee }}">
                                <input type="hidden" name="mois" value="{{ $mois }}">
                                <div class="modal-header"><h5 class="modal-title">Payer {{ $e['enseignant']->nom_prenom_enseignant }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button></div>
                                <div class="modal-body row g-3">
                                    <div class="col-6"><label class="form-label">Montant (F CFA)</label><input type="number" name="montant" class="form-control" min="1" max="{{ $e['reste'] }}" value="{{ $e['reste'] }}" required></div>
                                    <div class="col-6"><label class="form-label">Date</label><input type="date" name="date_paiement" class="form-control" value="{{ now()->toDateString() }}" required></div>
                                    <div class="col-12 small text-muted">Le montant est décaissé de la caisse de l'école, comme un salaire.</div>
                                </div>
                                <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Annuler</button><button class="btn btn-success">Enregistrer le paiement</button></div>
                            </form>
                        </div>
                    </div>
                @endif
            @empty
                <p class="text-muted text-center py-4 mb-0">Aucune session corrigée et arrêtée en {{ $libellesMois[$mois] }} {{ $annee }}.</p>
            @endforelse

            @if($etat['enseignants']->isNotEmpty())
                <div class="text-end fw-bold">Total du mois : {{ $f($etat['total']) }} F CFA · payé {{ $f($etat['paye']) }} · reste {{ $f($etat['total'] - $etat['paye']) }}</div>
            @endif
        </div>
    </div>
@endsection
