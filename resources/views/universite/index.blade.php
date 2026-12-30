@extends('layouts.app')

@section('content')
    @include('universite._fil')

    <div class="card theme-card shadow-sm">
        <div class="card-header theme-header d-flex align-items-center justify-content-between flex-wrap gap-2">
            <h5 class="mb-0 fw-bold"><i class="bi bi-bank me-2"></i>Classes de licence</h5>
            <div class="d-flex gap-2 flex-wrap align-items-center">
                @include('universite._annee')
                @if(\App\Support\Universite\Acces::peutParametrer())
                    <a href="{{ route('configuration.universite') }}" class="btn btn-sm btn-light"><i class="bi bi-gear me-1"></i>Offre de formation</a>
                @endif
            </div>
        </div>
        <div class="card-body">
            @if($classes->isEmpty())
                <p class="text-muted text-center py-3 mb-0">Aucune classe de licence. Créez-les dans Configuration › Offre de formation › Classes.</p>
            @else
                <div class="table-responsive">
                    <table class="table table-bordered align-middle mb-0">
                        <thead><tr><th>Classe</th><th>Parcours</th><th class="text-center">Étudiants</th><th class="text-center">Action</th></tr></thead>
                        <tbody>
                            @foreach($classes as $classe)
                                @php $p = $parcours[$classe->id_lmd_parcours] ?? null; @endphp
                                <tr>
                                    <td class="fw-bold">{{ $classe->nom_classe }}</td>
                                    <td>{{ $p ? $p->code.' – '.$p->nom : '—' }}</td>
                                    <td class="text-center">{{ (int) ($effectifs[$classe->id_classe] ?? 0) }}</td>
                                    <td class="text-center text-nowrap">
                                        <a href="{{ route('universite.classe', ['id' => $classe->id_classe, 'annee' => $annee?->id_anneeScolaire]) }}" class="btn btn-sm btn-light"><i class="bi bi-pencil-square text-primary me-1"></i>Notes</a>
                                        <a href="{{ route('universite.resultats', ['id' => $classe->id_classe, 'annee' => $annee?->id_anneeScolaire]) }}" class="btn btn-sm btn-light"><i class="bi bi-bar-chart-line text-success me-1"></i>Résultats</a>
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
