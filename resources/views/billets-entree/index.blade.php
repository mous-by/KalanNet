@extends('layouts.app')

@section('title', "Billet d'entrée (retards)")

@section('content')
    <div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
        <div class="breadcrumb-title pe-3">Billet d'entrée (retards)</div>
        <div class="ps-3">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0 p-0">
                    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}"><i class="bi bi-house-door"></i></a></li>
                    <li class="breadcrumb-item active" aria-current="page">Secondaire général</li>
                </ol>
            </nav>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success border-0 border-start border-success border-4">{{ session('success') }}</div>
    @endif
    @if($errors->any())
        <div class="alert alert-danger border-0 border-start border-danger border-4">{{ $errors->first() }}</div>
    @endif

    @if(session('billet_a_imprimer'))
        @php $urlBillet = route('billets-entree.billet', session('billet_a_imprimer')); @endphp
        <div class="card shadow-sm mb-3">
            <div class="card-body py-2 d-flex flex-wrap align-items-center gap-2">
                <i class="bi bi-printer"></i> Billet d'entrée
                <a href="{{ $urlBillet }}" target="_blank" class="btn btn-sm btn-outline-secondary">Ouvrir (A6)</a>
                <a href="{{ route('billets-entree.billet', [session('billet_a_imprimer'), 'format' => 'thermique']) }}" target="_blank" class="btn btn-sm btn-outline-secondary">Ticket thermique</a>
            </div>
            <iframe id="billet-pdf" src="{{ $urlBillet }}" style="width:100%;height:360px;border:0"></iframe>
        </div>
        @push('scripts')
        <script>
            (function () {
                const cadre = document.getElementById('billet-pdf');
                if (navigator.pdfViewerEnabled === false) { window.open(cadre.src, '_blank'); return; }
                cadre.addEventListener('load', function () {
                    try { setTimeout(function () { cadre.contentWindow.focus(); cadre.contentWindow.print(); }, 600); } catch (e) {}
                });
            })();
        </script>
        @endpush
    @endif

    <div class="row g-4">
        <div class="col-lg-5">
            <div class="card theme-card shadow-sm">
                <div class="card-header theme-header"><h6 class="mb-0 fw-bold"><i class="bi bi-door-open me-1"></i>Élève arrivé en retard</h6></div>
                <div class="card-body">
                    @if($eleves->isEmpty())
                        <p class="text-muted mb-0">Aucun élève du secondaire général pour l'année en cours.</p>
                    @else
                    <form method="POST" action="{{ route('billets-entree.store') }}">
                        @csrf
                        <div class="mb-3">
                            <label class="form-label small fw-bold text-uppercase" for="id_eleve">Élève</label>
                            <select name="id_eleve" id="id_eleve" class="form-select" required>
                                <option value="">— Tapez le nom de l'élève —</option>
                                @foreach($eleves as $e)
                                    <option value="{{ $e->id_eleve }}" @selected(old('id_eleve') == $e->id_eleve)>{{ $e->prenom_eleve }} {{ $e->nom_eleve }} — {{ $e->nom_classe }}{{ $e->matricule ? ' ('.$e->matricule.')' : '' }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-5">
                                <label class="form-label small fw-bold text-uppercase" for="heure">Heure d'arrivée</label>
                                <input type="time" name="heure" id="heure" class="form-control" required value="{{ old('heure', $maintenant) }}">
                            </div>
                            <div class="col-7">
                                <label class="form-label small fw-bold text-uppercase" for="motif">Motif <span class="text-muted fw-normal">(facultatif)</span></label>
                                <input type="text" name="motif" id="motif" class="form-control" maxlength="150" value="{{ old('motif') }}" placeholder="ex. transport, maladie…">
                            </div>
                        </div>
                        <button class="btn btn-primary w-100"><i class="bi bi-printer me-1"></i>Enregistrer et imprimer le billet</button>
                        <div class="form-text mt-2">Le retard est noté dans le dossier de l'élève (note de conduite, parents avertis si l'école l'a prévu pour les retards).</div>
                    </form>
                    @endif
                </div>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="card theme-card shadow-sm">
                <div class="card-header theme-header"><h6 class="mb-0 fw-bold"><i class="bi bi-clock-history me-1"></i>Billets d'aujourd'hui ({{ $billets->count() }})</h6></div>
                <div class="card-body">
                    @if($billets->isEmpty())
                        <p class="text-muted mb-0">Aucun retard aujourd'hui.</p>
                    @else
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead><tr><th>Heure</th><th>Élève</th><th>Classe</th><th></th></tr></thead>
                            <tbody>
                            @foreach($billets as $b)
                                <tr>
                                    <td>{{ substr((string) $b->heure_debut, 0, 5) }}</td>
                                    <td>{{ $b->prenom_eleve }} {{ $b->nom_eleve }}</td>
                                    <td>{{ $b->nom_classe }}</td>
                                    <td class="text-end text-nowrap">
                                        <a href="{{ route('billets-entree.billet', $b->id_controle_eleve) }}" target="_blank" class="btn btn-sm btn-outline-secondary" title="Réimprimer"><i class="bi bi-printer"></i></a>
                                        <form method="POST" action="{{ route('billets-entree.destroy', $b->id_controle_eleve) }}" class="d-inline">
                                            @csrf @method('DELETE')
                                            <button class="btn btn-sm btn-outline-danger" title="Supprimer (billet fait par erreur)" data-confirm="Supprimer ce billet ?" data-confirm-text="Le retard sera retiré des contrôles de l'élève."><i class="bi bi-trash"></i></button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection
