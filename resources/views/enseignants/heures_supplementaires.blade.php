@extends('layouts.app')

@section('content')
    @php
        $h = fn ($v) => $v === null ? '–' : \App\Support\EmploiDuTempsIndividuel::format((float) $v);
        $params = array_filter(['annee' => $annee->id_anneeScolaire] + $filtres, fn ($v) => $v !== null && $v !== '' && $v !== false);
    @endphp
    <div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
        <div class="breadcrumb-title pe-3">Enseignants</div>
        <div class="ps-3"><nav aria-label="breadcrumb"><ol class="breadcrumb mb-0 p-0">
            <li class="breadcrumb-item"><a href="{{ route('dashboard') }}"><i class="bi bi-house-door"></i></a></li>
            <li class="breadcrumb-item active" aria-current="page">Heures supplémentaires</li>
        </ol></nav></div>
    </div>

    <div class="card theme-card shadow-sm mb-3">
        <div class="card-body">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-md-2">
                    <label class="form-label small fw-semibold">Année scolaire</label>
                    <select name="annee" class="form-select" data-sans-recherche>
                        @foreach($annees as $a)<option value="{{ $a->id_anneeScolaire }}" @selected($a->id_anneeScolaire === $annee->id_anneeScolaire)>{{ $a->annee }}</option>@endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Intitulé de la période</label>
                    <input name="libelle" class="form-control" maxlength="80" value="{{ $filtres['libelle'] }}" placeholder="Ex : troisième trimestre">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold">Du</label>
                    <input type="date" name="du" class="form-control" value="{{ $filtres['du'] }}">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold">Au</label>
                    <input type="date" name="au" class="form-control" value="{{ $filtres['au'] }}">
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold">Signataire</label>
                    <input name="signataire" class="form-control" maxlength="80" value="{{ $filtres['signataire'] }}">
                </div>
                <div class="col-md-6">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="tous" value="1" id="hsTous" @checked($filtres['tous'])>
                        <label class="form-check-label" for="hsTous">Montrer aussi les enseignants sans heures supplémentaires</label>
                    </div>
                </div>
                <div class="col-md-6 d-flex gap-2 justify-content-md-end">
                    <button class="btn btn-primary"><i class="bi bi-funnel me-1"></i>Afficher</button>
                    <a class="btn btn-outline-secondary" target="_blank" href="{{ route('enseignants.heures-sup.pdf', $params) }}"><i class="bi bi-file-earmark-pdf me-1"></i>Liste PDF</a>
                    <a class="btn btn-outline-secondary" target="_blank" href="{{ route('enseignants.heures-sup.pdf', $params + ['edt' => 1]) }}"><i class="bi bi-calendar-week me-1"></i>Liste et emplois du temps</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card theme-card shadow-sm">
        <div class="card-body">
            <p class="text-muted small">Volume exécuté : heures de cours par semaine dans l'emploi du temps de l'année. Volume normal : celui du grade, ou celui saisi dans la fiche carrière de l'enseignant ; un vacataire n'en a pas, toutes ses heures comptent.</p>
            <div class="table-responsive">
                <table class="table table-sm align-middle">
                    <thead><tr><th>N°</th><th>Prénom et nom</th><th>N° Mle</th><th>Corps</th><th>Statut</th><th>Spécialité</th><th class="text-end">Volume normal</th><th class="text-end">Volume exécuté</th><th class="text-end">Heures sup./sem.</th></tr></thead>
                    <tbody>
                        @forelse($lignes as $l)
                            <tr>
                                <td>{{ $loop->iteration }}</td>
                                <td><a href="{{ route('enseignants.show', $l['enseignant']->id_enseignant) }}">{{ $l['enseignant']->nom_prenom_enseignant }}</a></td>
                                <td>{{ $l['enseignant']->matricule }}</td>
                                <td>{{ $l['carriere']->corps ?? '' }}</td>
                                <td>{{ \App\Support\Modulaire\HeuresSupplementaires::statut($l['carriere'], $l['enseignant']) }}</td>
                                <td>{{ $l['enseignant']->specialite }}</td>
                                <td class="text-end">{{ $l['normal'] === null ? '' : $h($l['normal']) }}</td>
                                <td class="text-end">{{ $h($l['execute']) }}</td>
                                <td class="text-end fw-bold">
                                    @if($l['sup'] === null)
                                        <span class="badge bg-warning-subtle text-warning" title="Renseignez le grade ou le volume normal dans la fiche de l'enseignant">À compléter</span>
                                    @else
                                        {{ $h($l['sup']) }}
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="9" class="text-center text-muted py-4">Aucun enseignant avec des heures supplémentaires dans l'emploi du temps de cette année.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
