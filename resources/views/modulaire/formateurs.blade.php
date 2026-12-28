@extends('layouts.app')

@section('content')
    @include('modulaire._fil', ['fil' => [$classe->nom_classe => route('modulaire.classe', $classe->id_classe), 'Formateurs' => null]])

    <div class="card theme-card shadow-sm">
        <div class="card-header theme-header">
            <h5 class="mb-0 fw-bold"><i class="bi bi-person-badge me-2"></i>{{ $classe->nom_classe }} · formateurs des modules</h5>
        </div>
        <form method="POST" action="{{ route('modulaire.formateurs.enregistrer', $classe->id_classe) }}" class="card-body">
            @csrf
            <p class="text-muted small">Le formateur d'un module corrige ses sessions : il est proposé comme correcteur, et seul lui (avec la direction) peut en saisir les notes. Ses copies corrigées comptent dans ses frais de correction.</p>
            @if($modules->count() > 5)
                @include('partials.filtre-liste', ['cible' => '.ligne-module-formateur', 'placeholder' => 'Filtrer : n°, module ou formateur'])
            @endif
            <div class="table-responsive">
                <table class="table table-bordered table-sm align-middle">
                    <thead class="table-light"><tr><th class="text-center" style="width:4rem">N°</th><th>Module</th><th class="text-center" style="width:6rem">Année</th><th style="width:22rem">Formateur</th></tr></thead>
                    <tbody>
                        @forelse($modules as $m)
                            <tr class="ligne-module-formateur" data-filtre-texte="{{ $m->numero }} {{ $m->intitule }} {{ $enseignants->firstWhere('id_enseignant', $affectations[$m->id_module] ?? 0)?->nom_prenom_enseignant }}">
                                <td class="text-center fw-bold">{{ $m->numero }}</td>
                                <td>{{ $m->intitule }}</td>
                                <td class="text-center">{{ $m->annee_formation ? $m->annee_formation.'e' : '—' }}</td>
                                <td>
                                    @if($peutModifier)
                                        <select name="formateurs[{{ $m->id_module }}]" class="form-select form-select-sm">
                                            <option value="">—</option>
                                            @foreach($enseignants as $e)
                                                <option value="{{ $e->id_enseignant }}" @selected((int) ($affectations[$m->id_module] ?? 0) === (int) $e->id_enseignant)>{{ $e->nom_prenom_enseignant }}</option>
                                            @endforeach
                                        </select>
                                    @else
                                        {{ $enseignants->firstWhere('id_enseignant', $affectations[$m->id_module] ?? 0)?->nom_prenom_enseignant ?? '—' }}
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-center text-muted py-4">La filière n'a pas encore de modules.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($peutModifier && $modules->isNotEmpty())
                <div class="text-end"><button class="btn btn-primary"><i class="bi bi-save me-1"></i>Enregistrer</button></div>
            @endif
        </form>
    </div>
@endsection
