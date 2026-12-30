@extends('layouts.app')

@section('content')
    @include('universite._fil', ['fil' => [$classe->nom_classe => route('universite.classe', ['id' => $classe->id_classe, 'annee' => $annee?->id_anneeScolaire]), 'Délibération' => null]])
    @php
        $f = fn ($v) => $v === null ? '—' : number_format((float) $v, 2, ',', ' ');
        $v = fn ($v) => $v === null || (float) $v == 0 ? '' : rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
        $decisions = \App\Support\Universite\ResultatsLmd::DECISIONS;
        $couleursDecision = ['admis' => 'success', 'admis_dettes' => 'warning', 'ajourne' => 'danger', 'incomplet' => 'secondary'];
        $arretee = $resultats->estArretee();
        $modifiable = $peutDeliberer && !$arretee;
        $max = (float) $resultats->regles['points_jury_max'];
        $params = ['id' => $classe->id_classe, 'annee' => $annee?->id_anneeScolaire];
    @endphp

    <div class="card theme-card shadow-sm mb-3">
        <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div>
                <h5 class="fw-bold mb-1"><i class="bi bi-people me-1"></i>Délibération – {{ $classe->nom_classe }} · {{ $annee?->annee }}</h5>
                <div class="small">
                    @if($arretee)
                        <span class="badge bg-success"><i class="bi bi-lock me-1"></i>Arrêtée le {{ $deliberation->arretee_at->format('d/m/Y à H:i') }}</span>
                        <span class="text-muted">Résultats définitifs ; les notes ne se modifient plus.</span>
                    @else
                        <span class="badge bg-warning text-dark">En cours</span>
                        <span class="text-muted">Les résultats restent provisoires tant que la délibération n'est pas arrêtée.</span>
                    @endif
                </div>
            </div>
            <div class="d-flex flex-wrap gap-2 align-items-center">
                @include('universite._annee')
                <a href="{{ route('universite.pv', $params) }}" target="_blank" class="btn btn-sm btn-outline-primary"><i class="bi bi-file-earmark-pdf me-1"></i>Procès-verbal</a>
                <div class="btn-group btn-group-sm">
                    <button type="button" class="btn btn-outline-primary dropdown-toggle" data-bs-toggle="dropdown"><i class="bi bi-file-earmark-text me-1"></i>Relevés de notes</button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        @foreach($resultats->semestres as $s)
                            <li><a class="dropdown-item" target="_blank" href="{{ route('universite.releves', $params + ['type' => 'S'.$s]) }}">Semestre {{ $s }} (toute la classe)</a></li>
                        @endforeach
                        <li><a class="dropdown-item" target="_blank" href="{{ route('universite.releves', $params + ['type' => 'annee']) }}">Année (toute la classe)</a></li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    @if(!$arretee && $incomplets->isNotEmpty())
        <div class="alert alert-warning small"><i class="bi bi-exclamation-triangle me-1"></i>{{ $incomplets->count() }} étudiant(s) aux notes incomplètes :
            {{ $incomplets->take(8)->map(fn ($e) => $e->nom_eleve.' '.$e->prenom_eleve)->implode(', ') }}{{ $incomplets->count() > 8 ? '…' : '' }}.
            La délibération ne peut être arrêtée qu'une fois toutes les notes saisies.</div>
    @endif

    <form method="POST" action="{{ route('universite.deliberation.enregistrer', $params) }}">
        @csrf
        <fieldset @disabled(!$modifiable)>
            <div class="card theme-card shadow-sm mb-3">
                <div class="card-header theme-header"><h6 class="mb-0 fw-bold">Jury</h6></div>
                <div class="card-body row g-3">
                    <div class="col-md-3"><label class="form-label">Date de délibération</label><input type="date" name="date_deliberation" class="form-control" value="{{ old('date_deliberation', $deliberation?->date_deliberation?->format('Y-m-d')) }}"></div>
                    <div class="col-md-4"><label class="form-label">Président du jury</label><input type="text" name="president" class="form-control" maxlength="150" value="{{ old('president', $deliberation?->president) }}"></div>
                    <div class="col-md-5"><label class="form-label">Membres du jury</label><textarea name="membres" rows="2" class="form-control" placeholder="Un membre par ligne">{{ old('membres', $deliberation?->membres) }}</textarea></div>
                    <div class="col-12"><label class="form-label">Observations</label><textarea name="observations" rows="2" class="form-control">{{ old('observations', $deliberation?->observations) }}</textarea></div>
                </div>
            </div>

            <div class="card theme-card shadow-sm mb-3">
                <div class="card-header theme-header d-flex justify-content-between flex-wrap gap-2">
                    <h6 class="mb-0 fw-bold">Résultats et points de jury</h6>
                    <span class="small">{{ $max > 0 ? 'Jusqu\'à '.$f($max).' point(s) par semestre, avec un motif.' : 'Pas de points de jury (règle de l\'établissement).' }}</span>
                </div>
                <div class="card-body">
                    @if($resultats->etudiants->isEmpty())
                        <p class="text-muted text-center py-3 mb-0">Aucun étudiant pour {{ $annee?->annee }}.</p>
                    @else
                        <div class="table-responsive">
                            <table class="table table-bordered table-sm align-middle mb-0">
                                <thead class="text-center">
                                    <tr><th class="text-start">Étudiant</th>
                                        @foreach($resultats->semestres as $s)<th>S{{ $s }} brute</th>@if($max > 0)<th style="min-width:200px">Points de jury S{{ $s }}</th>@endif<th>S{{ $s }}</th>@endforeach
                                        <th>Moyenne</th><th>Crédits</th><th>Dettes</th><th>Décision</th><th></th></tr>
                                </thead>
                                <tbody>
                                    @foreach($resultats->etudiants as $e)
                                        @php $c = $calcul[$e->id_eleve]; $a = $c['annee']; @endphp
                                        <tr>
                                            <td>{{ $e->nom_eleve }} {{ $e->prenom_eleve }}<div class="small text-muted">{{ $e->matricule }}</div></td>
                                            @foreach($resultats->semestres as $s)
                                                @php $sem = $c['semestres'][$s]; $p = $resultats->pointsJury($e->id_eleve, $s); @endphp
                                                <td class="text-center">{{ $f($sem['moyenne_brute']) }}</td>
                                                @if($max > 0)
                                                    <td>
                                                        <div class="input-group input-group-sm">
                                                            <input type="number" name="points[{{ $e->id_eleve }}][{{ $s }}][points]" class="form-control text-center" style="max-width:70px" min="0" max="{{ $max }}" step="0.25" value="{{ old('points.'.$e->id_eleve.'.'.$s.'.points', $v($p?->points)) }}" aria-label="Points de jury S{{ $s }}">
                                                            <input type="text" name="points[{{ $e->id_eleve }}][{{ $s }}][motif]" class="form-control" maxlength="255" placeholder="Motif" value="{{ old('points.'.$e->id_eleve.'.'.$s.'.motif', $p?->motif) }}" aria-label="Motif S{{ $s }}">
                                                        </div>
                                                    </td>
                                                @endif
                                                <td class="text-center fw-semibold">{{ $f($sem['moyenne']) }}</td>
                                            @endforeach
                                            <td class="text-center fw-bold">{{ $f($a['moyenne']) }}</td>
                                            <td class="text-center">{{ $a['credits_acquis'] }} / {{ $a['credits'] }}</td>
                                            <td class="text-center small">
                                                @forelse($c['dettes'] as $d)
                                                    <span class="badge bg-{{ $d['statut'] === 'A' ? 'success' : ($d['statut'] === 'NA' ? 'danger' : 'secondary') }}" title="{{ $d['ue']->intitule }}">{{ $d['ue']->code }} {{ $d['statut'] ?? '…' }}</span>
                                                @empty
                                                    —
                                                @endforelse
                                            </td>
                                            <td class="text-center"><span class="badge bg-{{ $couleursDecision[$a['decision']] }}">{{ $decisions[$a['decision']] }}</span>
                                                @if($a['mention'])<div class="small">{{ $a['mention'] }}</div>@endif</td>
                                            <td class="text-center text-nowrap">
                                                <a href="{{ route('universite.releves', $params + ['type' => 'annee', 'eleve' => $e->id_eleve]) }}" target="_blank" class="btn btn-sm btn-light" title="Relevé annuel"><i class="bi bi-file-earmark-text"></i></a>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>

            @if($modifiable)
                <button class="btn btn-primary mb-3"><i class="bi bi-save me-1"></i>Enregistrer la délibération</button>
            @endif
        </fieldset>
    </form>

    @if($peutDeliberer && $resultats->etudiants->isNotEmpty())
        <div class="card theme-card shadow-sm">
            <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-2">
                @if($arretee)
                    <div class="small text-muted">Rouvrir retire les résultats arrêtés (capitalisation et dettes des années suivantes recalculées) et rend les notes modifiables.</div>
                    <form method="POST" action="{{ route('universite.deliberation.rouvrir', $params) }}" data-confirm-text="Rouvrir la délibération ? Les résultats ne seront plus définitifs.">
                        @csrf
                        <button class="btn btn-outline-danger"><i class="bi bi-unlock me-1"></i>Rouvrir la délibération</button>
                    </form>
                @else
                    <div class="small text-muted">Arrêter rend les résultats définitifs : les UE acquises sont capitalisées, les UE non acquises deviennent des dettes pour les étudiants qui passent. Enregistrez d'abord vos modifications.</div>
                    <form method="POST" action="{{ route('universite.deliberation.arreter', $params) }}" data-confirm-text="Arrêter la délibération ? Les notes ne pourront plus être modifiées sans la rouvrir.">
                        @csrf
                        <button class="btn btn-success" @disabled($incomplets->isNotEmpty())><i class="bi bi-lock me-1"></i>Arrêter la délibération</button>
                    </form>
                @endif
            </div>
        </div>
    @endif
@endsection
