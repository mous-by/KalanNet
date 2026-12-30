@extends('layouts.app')

@section('content')
    @include('universite._fil', ['fil' => [$classe->nom_classe => route('universite.classe', ['id' => $classe->id_classe, 'annee' => $annee?->id_anneeScolaire]), $ecue->intitule => null]])
    @php
        $r = $resultats->regles;
        $f = fn ($v) => $v === null ? '' : rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
        $lien = fn ($e) => route('universite.saisie', ['id' => $classe->id_classe, 'ecue' => $e->id_ecue, 'annee' => $annee?->id_anneeScolaire]);
    @endphp

    <div class="card theme-card shadow-sm">
        <div class="card-header theme-header d-flex align-items-center justify-content-between flex-wrap gap-2">
            <div>
                <h5 class="mb-0 fw-bold">{{ $ecue->code ? $ecue->code.' – ' : '' }}{{ $ecue->intitule }}</h5>
                <div class="small text-muted">UE {{ $ecue->ue->code }} – {{ $ecue->ue->intitule }} · S{{ $ecue->ue->semestre }} · {{ $ecue->credits }} crédit(s) · {{ $annee?->annee }}</div>
            </div>
            <div class="d-flex gap-1">
                @if($precedent)<a href="{{ $lien($precedent) }}" class="btn btn-sm btn-light" title="{{ $precedent->intitule }}"><i class="bi bi-chevron-left"></i> Précédent</a>@endif
                @if($suivant)<a href="{{ $lien($suivant) }}" class="btn btn-sm btn-light" title="{{ $suivant->intitule }}">Suivant <i class="bi bi-chevron-right"></i></a>@endif
            </div>
        </div>
        <div class="card-body">
            <p class="small text-muted">Notes sur 20. Note de l'élément : <strong>{{ \App\Support\Universite\ReglesLmd::formule($r) }}</strong> ;
                rattrapage : {{ mb_strtolower(\App\Support\Universite\ReglesLmd::RATTRAPAGES[$r['rattrapage']]) }}. Videz les trois cases d'un étudiant pour retirer ses notes.</p>
            @if($dette)
                <div class="alert alert-warning py-2 small">Élément d'une UE de S{{ $ecue->ue->semestre }} : seuls les étudiants qui ont cette UE en dette sont notés ici.</div>
            @endif
            @if($resultats->estArretee())
                <div class="alert alert-info py-2 small"><i class="bi bi-lock me-1"></i>Délibération arrêtée le {{ $resultats->deliberation->arretee_at->format('d/m/Y') }} : les notes ne se modifient plus.</div>
            @endif
            @if($etudiants->isEmpty())
                <p class="text-muted text-center py-3 mb-0">{{ $dette ? 'Aucun étudiant n\'a cette UE en dette.' : 'Aucun étudiant inscrit dans cette classe pour '.$annee?->annee.'.' }}</p>
            @else
                <form method="POST" action="{{ route('universite.notes', ['id' => $classe->id_classe, 'ecue' => $ecue->id_ecue, 'annee' => $annee?->id_anneeScolaire]) }}" id="form-notes-lmd"
                      data-poids-devoir="{{ $r['poids_devoir'] }}" data-poids-examen="{{ $r['poids_examen'] }}" data-rattrapage="{{ $r['rattrapage'] }}" data-seuil="{{ $r['seuil'] }}">
                    @csrf
                    <fieldset @disabled(!$peutSaisir)>
                        <div class="table-responsive">
                            <table class="table table-bordered align-middle">
                                <thead><tr><th>N°</th><th>Étudiant</th><th class="text-center" style="width:110px">Devoir</th><th class="text-center" style="width:110px">Examen</th><th class="text-center" style="width:110px">Rattrapage</th><th class="text-center" style="width:90px">Note</th></tr></thead>
                                <tbody>
                                    @foreach($etudiants as $i => $e)
                                        @php $n = $resultats->note($e->id_eleve, $ecue->id_ecue); @endphp
                                        <tr class="ligne-note-lmd">
                                            <td>{{ $i + 1 }}</td>
                                            <td>{{ $e->nom_eleve }} {{ $e->prenom_eleve }} <span class="small text-muted">{{ $e->matricule }}</span></td>
                                            @foreach(['devoir', 'examen', 'rattrapage'] as $champ)
                                                <td><input type="number" name="notes[{{ $e->id_eleve }}][{{ $champ }}]" class="form-control form-control-sm text-center note-{{ $champ }}" min="0" max="20" step="0.25" value="{{ $f($n?->{$champ}) }}" aria-label="{{ ucfirst($champ) }} de {{ $e->nom_eleve }} {{ $e->prenom_eleve }}"></td>
                                            @endforeach
                                            <td class="text-center fw-bold note-calculee">—</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @if($peutSaisir)
                            <button class="btn btn-primary"><i class="bi bi-save me-1"></i>Enregistrer les notes</button>
                        @endif
                    </fieldset>
                </form>
            @endif
        </div>
    </div>
@endsection

@push('scripts')
<script>
    // Note de l'élément calculée en direct, avec les règles de l'école (même calcul que ResultatsLmd::noteEcue).
    (function () {
        const form = document.getElementById('form-notes-lmd');
        if (!form) return;
        const pd = parseFloat(form.dataset.poidsDevoir), pe = parseFloat(form.dataset.poidsExamen), seuil = parseFloat(form.dataset.seuil);
        const remplace = form.dataset.rattrapage === 'remplace';
        const val = (input) => input.value === '' ? null : parseFloat(input.value.replace(',', '.'));
        const calculer = (ligne) => {
            const d = val(ligne.querySelector('.note-devoir')), e = val(ligne.querySelector('.note-examen')), r = val(ligne.querySelector('.note-rattrapage'));
            const cellule = ligne.querySelector('.note-calculee');
            if (d === null && e === null && r === null) { cellule.textContent = '—'; cellule.className = 'text-center fw-bold note-calculee'; return; }
            const total = (pd + pe) || 1;
            const normale = (d === null && e === null) ? null : (pd * (d ?? 0) + pe * (e ?? 0)) / total;
            let note = normale;
            if (r !== null) note = remplace ? (pd * (d ?? 0) + pe * r) / total : Math.max(normale ?? 0, r);
            cellule.textContent = (Math.round(note * 100) / 100).toLocaleString('fr-FR');
            cellule.className = 'text-center fw-bold note-calculee ' + (note >= seuil ? 'text-success' : 'text-danger');
        };
        form.querySelectorAll('.ligne-note-lmd').forEach((ligne) => {
            calculer(ligne);
            ligne.addEventListener('input', () => calculer(ligne));
        });
    })();
</script>
@endpush
