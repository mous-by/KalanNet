@extends('layouts.app')

@section('title', 'Vérifier l\'import des emplois du temps')

@section('content')
@php $jours = \App\Support\GrilleEmploiDuTemps::JOURS; @endphp
<div class="mb-3"><a href="{{ route('pedagogie.timetable.import') }}" class="small"><i class="bi bi-arrow-left"></i> Choisir d'autres fichiers</a></div>
@if($errors->any())
    <div class="alert alert-danger border-0 shadow-sm">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
@endif
@foreach($erreurs as $e)
    <div class="alert alert-warning border-0 shadow-sm py-2 small">{{ $e }}</div>
@endforeach

<form method="POST" action="{{ route('pedagogie.timetable.import.enregistrer') }}" id="form-import-edt">
    @csrf
    <div class="card theme-card shadow-sm mb-4">
        <div class="card-header theme-header"><h5 class="mb-0 fw-bold"><i class="bi bi-list-check me-2"></i>{{ $tableaux->count() }} emploi(s) du temps lu(s) — année {{ $annee?->annee }}</h5></div>
        <div class="card-body">
            <h6 class="fw-bold">1. Matière de chaque libellé</h6>
            <p class="small text-muted">Valable pour tous les tableaux. Un libellé sans matière laisse ses cases vides. Une matière que la classe n'a pas est aussi laissée de côté (ajoutez-la à la classe d'abord).</p>
            <div class="row g-2">
                @foreach($correspondances as $libelle => $idMatiere)
                    <div class="col-md-6 col-xl-4">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text text-truncate {{ $idMatiere ? '' : 'bg-warning-subtle' }}" style="max-width:45%" title="{{ $libelle }}">{{ $libelle }}</span>
                            <select name="matieres[{{ base64_encode($libelle) }}]" class="form-select">
                                <option value="">— laisser vide —</option>
                                @foreach($matieres as $id => $nom)<option value="{{ $id }}" @selected($idMatiere == $id)>{{ $nom }}</option>@endforeach
                            </select>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <h6 class="fw-bold">2. Classe de chaque emploi du temps</h6>
    <p class="small text-muted">Un même emploi du temps peut aller à plusieurs classes (7e A, 7e B…) : chacune garde ses enseignants.</p>
    @foreach($tableaux as $i => $t)
        <div class="card shadow-sm mb-3">
            <div class="card-header bg-light">
                <div class="fw-semibold"><i class="bi bi-file-earmark-text me-1"></i>{{ $t['fichier'] }}</div>
                @if($t['titre'])<div class="small text-muted text-truncate">{{ $t['titre'] }}</div>@endif
            </div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-lg-3">
                        <div class="small fw-semibold mb-1">Classe(s)</div>
                        <div class="border rounded p-2" style="max-height:260px;overflow:auto">
                            @foreach($classes->sortByDesc(fn ($c) => in_array($c->id_classe, $t['devinees'])) as $c)
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="classes[{{ $i }}][]" value="{{ $c->id_classe }}" id="c{{ $i }}-{{ $c->id_classe }}" @checked(in_array($c->id_classe, $t['devinees']))>
                                    <label class="form-check-label small" for="c{{ $i }}-{{ $c->id_classe }}">
                                        {{ $c->nom_classe }}
                                        @if($existants[$c->id_classe] ?? 0)<span class="badge bg-warning text-dark" title="Emploi du temps existant">{{ $existants[$c->id_classe] }} cours</span>@endif
                                    </label>
                                </div>
                            @endforeach
                        </div>
                        @unless($t['devinees'])<div class="small text-danger mt-1">Classe non reconnue : cochez-la.</div>@endunless
                    </div>
                    <div class="col-lg-9">
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered small mb-0 text-center align-middle">
                                <thead class="table-light"><tr><th>Heures</th>@foreach($jours as $j)@if(isset($t['cases'][$j]) || $j !== 'Samedi')<th>{{ $j }}</th>@endif @endforeach</tr></thead>
                                <tbody>
                                @foreach($t['creneaux'] as $n => $c)
                                    <tr>
                                        <td class="text-nowrap">{{ $c['debut'] }} – {{ $c['fin'] }}</td>
                                        @foreach($jours as $j)
                                            @if(isset($t['cases'][$j]) || $j !== 'Samedi')
                                                @php $l = $t['cases'][$j][$n] ?? null; @endphp
                                                <td class="{{ $l && !$correspondances[$l] ? 'bg-warning-subtle' : '' }}">
                                                    @if($l){{ $correspondances[$l] ? $matieres[$correspondances[$l]] : $l }}@endif
                                                </td>
                                            @endif
                                        @endforeach
                                    </tr>
                                    @if($c['recre'])
                                        <tr class="table-secondary"><td colspan="7" class="py-0 small">{{ $c['recre'] >= 60 ? 'Pause' : 'Récréation' }} ({{ $c['recre'] }} min)</td></tr>
                                    @endif
                                @endforeach
                                </tbody>
                            </table>
                        </div>
                        <div class="small text-muted mt-1">Aperçu avec les matières trouvées ; en jaune, les libellés sans matière.</div>
                    </div>
                </div>
            </div>
        </div>
    @endforeach

    <div class="card shadow-sm mb-4">
        <div class="card-body d-flex flex-wrap align-items-center gap-3">
            <div class="form-check">
                <input class="form-check-input" type="checkbox" name="remplacer" value="1" id="remplacer">
                <label class="form-check-label" for="remplacer">Remplacer l'emploi du temps des classes qui en ont déjà un</label>
            </div>
            <button class="btn btn-success ms-auto" data-confirm="Enregistrer ces emplois du temps ?" data-confirm-text="Les classes cochées recevront l'emploi du temps de leur tableau.">
                <i class="bi bi-check2-circle me-1"></i>Enregistrer les emplois du temps
            </button>
        </div>
    </div>
</form>
@endsection
