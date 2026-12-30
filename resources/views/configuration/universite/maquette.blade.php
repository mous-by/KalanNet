@extends('layouts.app')

@section('content')
    @php
        $attendus = \App\Http\Controllers\UniversiteController::CREDITS_SEMESTRE;
        $natures = \App\Models\LmdUe::NATURES;
        $toutesUe = $parcours->ues;
    @endphp
    <div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
        <div class="breadcrumb-title pe-3">{{ __('configuration.title') }}</div>
        <div class="ps-3">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0 p-0">
                    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}"><i class="bi bi-house-door"></i></a></li>
                    <li class="breadcrumb-item"><a href="{{ route('configuration.universite') }}#parcours">Offre de formation</a></li>
                    <li class="breadcrumb-item active" aria-current="page">{{ $parcours->code }}</li>
                </ol>
            </nav>
        </div>
    </div>

    @include('configuration.partials.flash')

    <div class="card theme-card shadow-sm mb-3">
        <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-2">
            <div>
                <h5 class="fw-bold mb-1">Maquette – {{ $parcours->code }} · {{ $parcours->nom }}</h5>
                <div class="small text-muted">{{ collect([$parcours->domaine, $parcours->mention])->filter()->implode(' / ') ?: 'Domaine et mention à préciser' }} · Licence, 6 semestres de {{ $attendus }} crédits</div>
                <div class="d-flex flex-wrap gap-2 mt-2">
                    <a href="{{ route('configuration.universite.maquette.excel', $parcours->id_parcours) }}" class="btn btn-sm btn-outline-success"><i class="bi bi-file-earmark-excel me-1"></i>Télécharger en Excel</a>
                    @if($peutParametrer)
                        <form method="POST" action="{{ route('configuration.universite.maquette.import', $parcours->id_parcours) }}" enctype="multipart/form-data" class="d-flex gap-1 align-items-center">
                            @csrf
                            <input type="file" name="fichier" accept=".xlsx,.xls" class="form-control form-control-sm" required aria-label="Fichier Excel de la maquette">
                            <button class="btn btn-sm btn-outline-primary text-nowrap"><i class="bi bi-upload me-1"></i>Importer</button>
                        </form>
                    @endif
                </div>
                <div class="form-text">Le fichier se télécharge rempli avec la maquette actuelle : complétez-le, puis importez-le. Les UE et éléments existants sont mis à jour, rien n'est supprimé.</div>
            </div>
            <div class="d-flex flex-wrap gap-1" role="navigation" aria-label="Semestres">
                @foreach(range(1, 6) as $s)
                    @php $c = (int) ($parSemestre[$s] ?? collect())->sum(fn ($ue) => $ue->credits()); @endphp
                    <a href="#s{{ $s }}" class="btn btn-sm {{ $c === $attendus ? 'btn-outline-success' : 'btn-outline-secondary' }}">S{{ $s }} <span class="small">{{ $c }} cr.</span></a>
                @endforeach
            </div>
        </div>
    </div>

    @foreach(range(1, 6) as $s)
        @php $ues = $parSemestre[$s] ?? collect(); $credits = (int) $ues->sum(fn ($ue) => $ue->credits()); @endphp
        <div class="card theme-card shadow-sm mb-3" id="s{{ $s }}">
            <div class="card-header theme-header d-flex align-items-center justify-content-between flex-wrap gap-2">
                <h6 class="mb-0 fw-bold">Semestre {{ $s }} <span class="text-muted fw-normal">· L{{ intdiv($s + 1, 2) }}</span>
                    <span class="badge {{ $credits === $attendus ? 'bg-success' : 'bg-warning text-dark' }} ms-2">{{ $credits }} / {{ $attendus }} crédits</span></h6>
                @if($peutParametrer)
                    <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#ueModal-new-{{ $s }}"><i class="bi bi-plus-lg"></i> UE</button>
                @endif
            </div>
            <div class="card-body">
                @forelse($ues as $ue)
                    <div class="border rounded mb-3">
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 px-3 py-2 bg-light-subtle border-bottom">
                            <div>
                                <span class="fw-bold">{{ $ue->code }}</span> – {{ $ue->intitule }}
                                <span class="badge bg-light text-dark border ms-1">{{ $natures[$ue->nature] ?? $ue->nature }}</span>
                                @if($ue->non_compensable)<span class="badge bg-danger-subtle text-danger-emphasis ms-1" title="À acquérir pour elle-même">Non compensable</span>@endif
                                <span class="badge theme-icon-soft ms-1">{{ $ue->credits() }} crédits</span>
                            </div>
                            @if($peutParametrer)
                                <div class="text-nowrap">
                                    <button type="button" class="btn btn-sm btn-light" data-bs-toggle="modal" data-bs-target="#ueModal-{{ $ue->id_ue }}" title="Modifier l'UE"><i class="bi bi-pencil text-warning"></i></button>
                                    <form method="POST" action="{{ route('configuration.universite.ue.destroy', $ue->id_ue) }}" class="d-inline" onsubmit="return confirm('Supprimer l\'UE {{ $ue->code }} et ses éléments constitutifs ?');">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-sm btn-light" title="Supprimer l'UE"><i class="bi bi-trash text-danger"></i></button>
                                    </form>
                                </div>
                            @endif
                        </div>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0">
                                <thead><tr><th>Code</th><th>Élément constitutif</th><th class="text-center">Crédits</th><th class="text-center">Coef.</th><th class="text-center">CM</th><th class="text-center">TD</th><th class="text-center">TP</th><th class="text-center" title="Travail personnel de l'étudiant">TPE</th>@if($peutParametrer)<th></th>@endif</tr></thead>
                                <tbody>
                                    @foreach($ue->ecues as $ecue)
                                        <tr>
                                            <td class="small">{{ $ecue->code ?? '—' }}</td>
                                            <td>{{ $ecue->intitule }}</td>
                                            <td class="text-center fw-semibold">{{ $ecue->credits }}</td>
                                            <td class="text-center">{{ $ecue->coefficient !== null ? rtrim(rtrim(number_format($ecue->coefficient, 2, ',', ''), '0'), ',') : '=' }}</td>
                                            <td class="text-center">{{ $ecue->cm ?: '' }}</td>
                                            <td class="text-center">{{ $ecue->td ?: '' }}</td>
                                            <td class="text-center">{{ $ecue->tp ?: '' }}</td>
                                            <td class="text-center">{{ $ecue->tpe ?: '' }}</td>
                                            @if($peutParametrer)
                                                <td class="text-end text-nowrap">
                                                    <button type="button" class="btn btn-sm btn-light" data-bs-toggle="modal" data-bs-target="#ecueModal-{{ $ecue->id_ecue }}" title="Modifier"><i class="bi bi-pencil text-warning"></i></button>
                                                    <form method="POST" action="{{ route('configuration.universite.ecue.destroy', $ecue->id_ecue) }}" class="d-inline" onsubmit="return confirm('Supprimer « {{ addslashes($ecue->intitule) }} » ?');">
                                                        @csrf @method('DELETE')
                                                        <button class="btn btn-sm btn-light" title="Supprimer"><i class="bi bi-trash text-danger"></i></button>
                                                    </form>
                                                </td>
                                            @endif
                                        </tr>
                                    @endforeach
                                    @if($peutParametrer)
                                        <tr class="table-light">
                                            <td colspan="9">
                                                <form method="POST" action="{{ route('configuration.universite.ecue.store', $ue->id_ue) }}" class="row g-1 align-items-end">
                                                    @csrf
                                                    <div class="col-6 col-md-1"><input name="code" class="form-control form-control-sm" maxlength="20" placeholder="Code" aria-label="Code"></div>
                                                    <div class="col-6 col-md-4"><input name="intitule" class="form-control form-control-sm" maxlength="255" required placeholder="Nouvel élément constitutif" aria-label="Intitulé"></div>
                                                    <div class="col-3 col-md-1"><input type="number" name="credits" class="form-control form-control-sm" min="1" max="30" required placeholder="Crédits" aria-label="Crédits"></div>
                                                    <div class="col-3 col-md-1"><input type="number" name="coefficient" class="form-control form-control-sm" min="0.5" max="30" step="0.5" placeholder="Coef." aria-label="Coefficient" title="Vide : le coefficient vaut les crédits"></div>
                                                    <div class="col-2 col-md-1"><input type="number" name="cm" class="form-control form-control-sm" min="0" max="500" placeholder="CM" aria-label="Heures de CM"></div>
                                                    <div class="col-2 col-md-1"><input type="number" name="td" class="form-control form-control-sm" min="0" max="500" placeholder="TD" aria-label="Heures de TD"></div>
                                                    <div class="col-2 col-md-1"><input type="number" name="tp" class="form-control form-control-sm" min="0" max="500" placeholder="TP" aria-label="Heures de TP"></div>
                                                    <div class="col-2 col-md-1"><input type="number" name="tpe" class="form-control form-control-sm" min="0" max="1000" placeholder="TPE" aria-label="Heures de travail personnel"></div>
                                                    <div class="col-4 col-md-1"><button class="btn btn-sm btn-primary w-100" title="Ajouter l'élément"><i class="bi bi-plus-lg"></i></button></div>
                                                </form>
                                            </td>
                                        </tr>
                                    @endif
                                </tbody>
                            </table>
                        </div>
                    </div>
                @empty
                    <p class="text-muted text-center py-2 mb-0">Aucune UE au semestre {{ $s }}.</p>
                @endforelse
            </div>
        </div>
    @endforeach

    @if($peutParametrer)
        @php
            $formulairesUe = collect(range(1, 6))->map(fn ($s) => ['ue' => null, 'semestre' => $s, 'id' => 'new-'.$s])
                ->concat($toutesUe->map(fn ($ue) => ['ue' => $ue, 'semestre' => $ue->semestre, 'id' => $ue->id_ue]));
        @endphp
        @foreach($formulairesUe as $f)
            @php $ue = $f['ue']; @endphp
            <div class="modal fade" id="ueModal-{{ $f['id'] }}" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog">
                    <form method="POST" action="{{ $ue ? route('configuration.universite.ue.update', $ue->id_ue) : route('configuration.universite.ue.store', $parcours->id_parcours) }}" class="modal-content card theme-card">
                        @csrf @if($ue) @method('PUT') @endif
                        <div class="modal-header"><h5 class="modal-title">{{ $ue ? 'Modifier l\'UE '.$ue->code : 'Nouvelle UE – semestre '.$f['semestre'] }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('configuration.fermer') }}"></button></div>
                        <div class="modal-body row g-3">
                            <div class="col-4">
                                <label class="form-label">Semestre *</label>
                                <select name="semestre" class="form-select" required data-sans-recherche>
                                    @foreach(range(1, 6) as $s)
                                        <option value="{{ $s }}" @selected($f['semestre'] === $s)>S{{ $s }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-8"><label class="form-label">Code *</label><input name="code" class="form-control" maxlength="20" required value="{{ $ue?->code }}" placeholder="UEF{{ $f['semestre'] }}.1"></div>
                            <div class="col-12"><label class="form-label">Intitulé *</label><input name="intitule" class="form-control" maxlength="255" required value="{{ $ue?->intitule }}" placeholder="Algorithmique et programmation"></div>
                            <div class="col-12">
                                <label class="form-label">Nature *</label>
                                <select name="nature" class="form-select" required data-sans-recherche>
                                    @foreach($natures as $valeur => $libelle)
                                        <option value="{{ $valeur }}" @selected(($ue?->nature ?? 'fondamentale') === $valeur)>{{ $libelle }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12">
                                <div class="form-check">
                                    <input type="hidden" name="non_compensable" value="0">
                                    <input class="form-check-input" type="checkbox" name="non_compensable" value="1" id="nc_{{ $f['id'] }}" @checked($ue?->non_compensable)>
                                    <label class="form-check-label" for="nc_{{ $f['id'] }}">Non compensable : à acquérir pour elle-même (projet tutoré, stage)</label>
                                </div>
                            </div>
                            <div class="col-12 small text-muted">Les crédits de l'UE sont la somme de ceux de ses éléments constitutifs.</div>
                        </div>
                        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ __('configuration.annuler') }}</button><button class="btn btn-primary">Enregistrer</button></div>
                    </form>
                </div>
            </div>
        @endforeach

        @foreach($toutesUe->flatMap->ecues as $ecue)
            <div class="modal fade" id="ecueModal-{{ $ecue->id_ecue }}" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog">
                    <form method="POST" action="{{ route('configuration.universite.ecue.update', $ecue->id_ecue) }}" class="modal-content card theme-card">
                        @csrf @method('PUT')
                        <div class="modal-header"><h5 class="modal-title">Modifier l'élément constitutif</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('configuration.fermer') }}"></button></div>
                        <div class="modal-body row g-3">
                            <div class="col-4"><label class="form-label">Code</label><input name="code" class="form-control" maxlength="20" value="{{ $ecue->code }}"></div>
                            <div class="col-8"><label class="form-label">Intitulé *</label><input name="intitule" class="form-control" maxlength="255" required value="{{ $ecue->intitule }}"></div>
                            <div class="col-6"><label class="form-label">Crédits *</label><input type="number" name="credits" class="form-control" min="1" max="30" required value="{{ $ecue->credits }}"></div>
                            <div class="col-6"><label class="form-label">Coefficient</label><input type="number" name="coefficient" class="form-control" min="0.5" max="30" step="0.5" value="{{ $ecue->coefficient }}"><div class="form-text">Vide : il vaut les crédits.</div></div>
                            @foreach(['cm' => 'CM (h)', 'td' => 'TD (h)', 'tp' => 'TP (h)', 'tpe' => 'TPE (h)'] as $champ => $libelle)
                                <div class="col-3"><label class="form-label">{{ $libelle }}</label><input type="number" name="{{ $champ }}" class="form-control" min="0" max="1000" value="{{ $ecue->{$champ} }}"></div>
                            @endforeach
                        </div>
                        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">{{ __('configuration.annuler') }}</button><button class="btn btn-primary">Enregistrer</button></div>
                    </form>
                </div>
            </div>
        @endforeach
    @endif
@endsection
