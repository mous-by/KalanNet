@extends('layouts.app')

@section('content')
    @include('universite._fil', ['fil' => [$classe->nom_classe => route('universite.classe', ['id' => $classe->id_classe, 'annee' => $annee?->id_anneeScolaire]), 'Résultats' => null]])
    @php
        $f = fn ($v) => $v === null ? '—' : number_format((float) $v, 2, ',', ' ');
        $couleurs = [\App\Support\Universite\ResultatsLmd::ACQUISE => 'success', \App\Support\Universite\ResultatsLmd::COMPENSEE => 'info', \App\Support\Universite\ResultatsLmd::NON_ACQUISE => 'danger'];
        $decisions = \App\Support\Universite\ResultatsLmd::DECISIONS;
        $couleursDecision = ['admis' => 'success', 'admis_dettes' => 'warning', 'ajourne' => 'danger', 'incomplet' => 'secondary'];
        $lien = fn ($v) => route('universite.resultats', ['id' => $classe->id_classe, 'annee' => $annee?->id_anneeScolaire, 'vue' => $v]);
    @endphp

    <div class="card theme-card shadow-sm">
        <div class="card-header theme-header d-flex align-items-center justify-content-between flex-wrap gap-2">
            <h5 class="mb-0 fw-bold"><i class="bi bi-bar-chart-line me-2"></i>Résultats – {{ $classe->nom_classe }} · {{ $annee?->annee }}</h5>
            <a href="{{ route('universite.deliberation', ['id' => $classe->id_classe, 'annee' => $annee?->id_anneeScolaire]) }}" class="btn btn-sm btn-light"><i class="bi bi-people me-1"></i>Délibération</a>
            <div class="btn-group btn-group-sm" role="group" aria-label="Vue">
                @foreach($resultats->semestres as $s)
                    <a href="{{ $lien($s) }}" class="btn {{ $vue === $s ? 'btn-primary' : 'btn-outline-primary' }}">Semestre {{ $s }}</a>
                @endforeach
                <a href="{{ $lien('annee') }}" class="btn {{ $vue === 'annee' ? 'btn-primary' : 'btn-outline-primary' }}">Année</a>
            </div>
        </div>
        <div class="card-body">
            <p class="small text-muted mb-3">UE acquise à {{ $f($resultats->regles['seuil']) }}/20 ·
                <span class="badge bg-success">A</span> acquise · <span class="badge bg-info">AC</span> acquise par compensation · <span class="badge bg-danger">NA</span> non acquise ·
                passage avec {{ $resultats->regles['credits_passage'] }} crédits sur {{ $resultats->creditsAnnee() }} au moins.</p>
            @if($resultats->etudiants->isEmpty())
                <p class="text-muted text-center py-3 mb-0">Aucun étudiant pour {{ $annee?->annee }}.</p>
            @elseif($vue === 'annee')
                <div class="table-responsive">
                    <table class="table table-bordered table-sm align-middle mb-0">
                        <thead class="text-center">
                            <tr><th class="text-start">Étudiant</th>
                                @foreach($resultats->semestres as $s)<th>S{{ $s }}</th><th>Crédits S{{ $s }}</th>@endforeach
                                <th>Moyenne</th><th>Crédits</th><th>Rang</th><th>Décision</th><th>Mention</th></tr>
                        </thead>
                        <tbody>
                            @foreach($resultats->etudiants as $e)
                                @php $c = $calcul[$e->id_eleve]; $a = $c['annee']; @endphp
                                <tr>
                                    <td>{{ $e->nom_eleve }} {{ $e->prenom_eleve }}</td>
                                    @foreach($resultats->semestres as $s)
                                        @php $sem = $c['semestres'][$s]; @endphp
                                        <td class="text-center">{{ $f($sem['moyenne']) }}</td>
                                        <td class="text-center">{{ $sem['credits_acquis'] }} / {{ $sem['credits'] }}</td>
                                    @endforeach
                                    <td class="text-center fw-bold">{{ $f($a['moyenne']) }}</td>
                                    <td class="text-center">{{ $a['credits_acquis'] }} / {{ $a['credits'] }}</td>
                                    <td class="text-center">{{ $a['rang'] ?? '—' }}</td>
                                    <td class="text-center"><span class="badge bg-{{ $couleursDecision[$a['decision']] }}">{{ $decisions[$a['decision']] }}</span></td>
                                    <td class="text-center">{{ $a['mention'] ?? '' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                @php $ues = $resultats->ues->get($vue, collect()); @endphp
                <div class="table-responsive">
                    <table class="table table-bordered table-sm align-middle mb-0">
                        <thead class="text-center">
                            <tr><th class="text-start">Étudiant</th>
                                @foreach($ues as $ue)<th title="{{ $ue->intitule }}">{{ $ue->code }}<div class="small fw-normal text-muted">{{ $ue->credits() }} cr.</div></th>@endforeach
                                <th>Moyenne S{{ $vue }}</th><th>Crédits</th><th>Semestre</th></tr>
                        </thead>
                        <tbody>
                            @foreach($resultats->etudiants as $e)
                                @php $sem = $calcul[$e->id_eleve]['semestres'][$vue]; @endphp
                                <tr>
                                    <td>{{ $e->nom_eleve }} {{ $e->prenom_eleve }}</td>
                                    @foreach($ues as $ue)
                                        @php $u = $sem['ues'][$ue->id_ue] ?? null; @endphp
                                        <td class="text-center">{{ $f($u['moyenne'] ?? null) }}
                                            @if($u && $u['statut'])<span class="badge bg-{{ $couleurs[$u['statut']] }} ms-1">{{ $u['statut'] }}</span>@endif
                                            @if(!empty($u['capitalisee']))<span class="small text-muted" title="Acquise une année antérieure">cap.</span>@endif</td>
                                    @endforeach
                                    <td class="text-center fw-bold">{{ $f($sem['moyenne']) }}@if($sem['points_jury'] > 0)<div class="small text-muted fw-normal">dont +{{ $f($sem['points_jury']) }} jury</div>@endif</td>
                                    <td class="text-center">{{ $sem['credits_acquis'] }} / {{ $sem['credits'] }}</td>
                                    <td class="text-center">
                                        @if($sem['valide'] === null)<span class="text-muted small">Incomplet</span>
                                        @elseif($sem['valide'])<span class="badge bg-success">Validé</span> <span class="small">{{ $sem['mention'] }}</span>
                                        @else<span class="badge bg-danger">Non validé</span>@endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
@endsection
