@extends('layouts.app')

@section('content')
    <div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
        <div class="breadcrumb-title pe-3">Académie</div>
        <div class="ps-3"><nav aria-label="breadcrumb"><ol class="breadcrumb mb-0 p-0">
            <li class="breadcrumb-item"><a href="{{ route('dashboard') }}"><i class="bi bi-house-door"></i></a></li>
            <li class="breadcrumb-item active" aria-current="page">Listes de la formation modulaire</li>
        </ol></nav></div>
    </div>
    <p class="text-muted">Listes finales transmises par les établissements de la formation modulaire (ETP) de votre académie : apprenants ayant validé tous les modules et apprenants avec dette. Le document papier signé fait foi.</p>
    <div class="card theme-card shadow-sm"><div class="card-body"><div class="table-responsive">
        <table class="table align-middle mb-0">
            <thead><tr><th>Reçue le</th><th>Établissement</th><th>Classe</th><th>Liste</th><th class="text-end">Apprenants</th><th></th></tr></thead>
            <tbody>
                @forelse($transmissions as $t)
                    <tr>
                        <td class="text-nowrap">{{ \Illuminate\Support\Carbon::parse($t->created_at)->format('d/m/Y H:i') }}</td>
                        <td>{{ $t->nomEcole }}</td>
                        <td>{{ $t->classe }}</td>
                        <td>{{ $t->titre }}</td>
                        <td class="text-end">{{ $t->effectif }}</td>
                        <td class="text-end"><a class="btn btn-sm btn-outline-primary" target="_blank" href="{{ route('territoire.listes-modulaires.pdf', $t->id_transmission) }}"><i class="bi bi-file-earmark-pdf"></i></a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-4">Aucune liste reçue pour l'instant.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div></div></div>
@endsection
