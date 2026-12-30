@extends('layouts.app')

@section('content')
    @include('universite._fil', ['fil' => ['Enseignants et service' => null]])
    @php
        $h = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format((float) $v, 2, ',', ' '), '0'), ',');
        $m = fn ($v) => $v === null ? '—' : number_format((float) $v, 0, ',', ' ').' F';
        $types = \App\Support\Universite\ServiceEnseignants::TYPES;
        $grades = \App\Support\Universite\ServiceEnseignants::GRADES;
    @endphp

    <div class="card theme-card shadow-sm mb-3">
        <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div>
                <h5 class="fw-bold mb-1"><i class="bi bi-person-badge me-1"></i>Enseignants et service · {{ $annee?->annee }}</h5>
                <div class="small text-muted">Heures des séances validées. Équivalent TD : 1 h CM = {{ $h($grille['equivalences']['CM']) }} h TD, 1 h TP = {{ $h($grille['equivalences']['TP']) }} h TD.
                    @if(\App\Support\Universite\Acces::peutParametrer())<a href="{{ route('configuration.universite') }}#remuneration">Grille de rémunération</a>@endif</div>
            </div>
            <div class="d-flex flex-wrap gap-2 align-items-center">
                @include('universite._annee')
                <a href="{{ route('universite.seances', ['annee' => $annee?->id_anneeScolaire]) }}" class="btn btn-sm btn-primary"><i class="bi bi-calendar-check me-1"></i>Séances de cours</a>
            </div>
        </div>
    </div>

    <form method="POST" action="{{ route('universite.enseignants.grades') }}">
        @csrf
        <div class="card theme-card shadow-sm mb-3">
            <div class="card-header theme-header"><h6 class="mb-0 fw-bold">Service de l'année</h6></div>
            <div class="card-body">
                @if($enseignants->isEmpty())
                    <p class="text-muted text-center py-3 mb-0">Aucun enseignant. Ajoutez-les dans le menu Enseignants (contrat VCT pour un vacataire, CDI ou CDD pour un permanent).</p>
                @else
                    <div class="table-responsive">
                        <table class="table table-bordered table-sm align-middle mb-0">
                            <thead class="text-center"><tr><th class="text-start">Enseignant</th><th>Contrat</th><th style="min-width:180px">Grade</th>
                                @foreach($types as $t => $l)<th>{{ $t }}</th>@endforeach
                                <th>Éq. TD</th><th>Heures dues</th><th>Complémentaires</th><th>À payer (année)</th><th>À valider</th></tr></thead>
                            <tbody>
                                @foreach($enseignants as $e)
                                    @php $b = $bilans[$e->id_enseignant] ?? null; @endphp
                                    <tr>
                                        <td>{{ $e->nom_prenom_enseignant }}</td>
                                        <td class="text-center">{{ $e->type_contrat_enseignant ?: '—' }}</td>
                                        <td><select name="grades[{{ $e->id_enseignant }}]" class="form-select form-select-sm" data-sans-recherche aria-label="Grade de {{ $e->nom_prenom_enseignant }}">
                                                <option value="">—</option>
                                                @foreach($grades as $cle => $libelle)<option value="{{ $cle }}" @selected($e->grade_universitaire === $cle)>{{ $libelle }}</option>@endforeach
                                            </select></td>
                                        @foreach($types as $t => $l)<td class="text-center">{{ $h($b['par_type'][$t] ?? 0) }}</td>@endforeach
                                        <td class="text-center fw-semibold">{{ $h($b['equivalent_td'] ?? 0) }}</td>
                                        <td class="text-center">{{ $h($b['dues'] ?? null) }}</td>
                                        <td class="text-center">{{ $h($b['complementaires'] ?? null) }}</td>
                                        <td class="text-end">{{ $m($b['a_payer'] ?? null) }}</td>
                                        <td class="text-center">@if(($b['en_attente'] ?? 0) > 0)<a href="{{ route('universite.seances', ['annee' => $annee?->id_anneeScolaire, 'enseignant' => $e->id_enseignant, 'statut' => 'a_valider']) }}" class="badge bg-warning text-dark">{{ $b['en_attente'] }}</a>@else — @endif</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="small text-muted mt-2 mb-2">Vacataire (VCT) : payé au tarif de son grade par type de cours. Permanent (CDI, CDD) : heures complémentaires au-delà des heures dues. Le paiement se fait dans Enseignants → Salaires, source « Cours de licence ».</p>
                    @if(\App\Support\Universite\Acces::peutParametrer() || $peutValider)
                        <button class="btn btn-primary btn-sm"><i class="bi bi-save me-1"></i>Enregistrer les grades</button>
                    @endif
                @endif
            </div>
        </div>
    </form>

    <div class="card theme-card shadow-sm">
        <div class="card-header theme-header"><h6 class="mb-0 fw-bold">Avancement des enseignements</h6></div>
        <div class="card-body">
            @php $avecElements = collect($elements)->filter(fn ($c) => $c['ecues'] !== []); @endphp
            @if($avecElements->isEmpty())
                <p class="text-muted mb-0">Aucune classe de licence avec une maquette.</p>
            @else
                <div class="table-responsive">
                    <table class="table table-bordered table-sm align-middle mb-0">
                        <thead class="text-center"><tr><th class="text-start">Classe</th><th class="text-start">Élément constitutif</th>@foreach($types as $t => $l)<th>{{ $t }} fait / prévu</th>@endforeach</tr></thead>
                        <tbody>
                            @foreach($avecElements as $idClasse => $c)
                                @foreach($c['ecues'] as $idEcue => $ecue)
                                    @php $f = collect($faites[$idClasse.'-'.$idEcue] ?? [])->pluck('h', 'type'); @endphp
                                    <tr>
                                        <td>{{ $c['classe']->nom_classe }}</td>
                                        <td>S{{ $ecue->ue->semestre }} · {{ $ecue->intitule }}</td>
                                        @foreach($types as $t => $l)
                                            @php $fait = (float) ($f[$t] ?? 0); $prevu = (float) ($ecue->{strtolower($t)} ?? 0); @endphp
                                            <td class="text-center {{ $prevu > 0 && $fait >= $prevu ? 'text-success fw-semibold' : '' }}">{{ $h($fait) }} / {{ $h($prevu) }}</td>
                                        @endforeach
                                    </tr>
                                @endforeach
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
@endsection
