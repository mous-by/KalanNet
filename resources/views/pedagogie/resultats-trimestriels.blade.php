@extends('layouts.app')

@section('title', 'Résultats trimestriels')

@section('content')
    @php
        $moisNoms = [1 => 'Janvier', 'Février', 'Mars', 'Avril', 'Mai', 'Juin', 'Juillet', 'Août', 'Septembre', 'Octobre', 'Novembre', 'Décembre'];
        $ordreMois = [10, 11, 12, 1, 2, 3, 4, 5, 6, 7, 8, 9];
        $avecMoyenne = $classesMoyenne->isNotEmpty();
        $documentParDefaut = old('document', $avecMoyenne ? 'moyenne' : 'compositions');
        $listes = ['moyenne' => $classesMoyenne, 'compositions' => $classesCompositions];
    @endphp

    <div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
        <div class="breadcrumb-title pe-3">Résultats trimestriels</div>
        <div class="ps-3">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0 p-0">
                    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}"><i class="bi bi-house-door"></i></a></li>
                    <li class="breadcrumb-item active" aria-current="page">Moyenne trimestrielle et résultats des compositions</li>
                </ol>
            </nav>
        </div>
    </div>

    @if($errors->any())
        <div class="alert alert-danger border-0 border-start border-danger border-4">{{ $errors->first() }}</div>
    @endif

    <div class="card">
        <div class="card-body">
            <form method="GET" action="{{ route('pedagogie.resultats-trimestriels.pdf') }}" target="_blank" id="form-resultats">
                <div class="row g-3 mb-3">
                    <div class="col-12">
                        <label class="form-label small fw-bold text-uppercase">Document</label>
                        <div class="d-flex flex-wrap gap-3">
                            @if($avecMoyenne)
                                <label class="form-check">
                                    <input class="form-check-input" type="radio" name="document" value="moyenne" @checked($documentParDefaut === 'moyenne')>
                                    <span class="form-check-label"><strong>Moyenne trimestrielle</strong> <span class="text-muted small">— mois 1, mois 2, test, moyenne générale et rang (Fondamental I)</span></span>
                                </label>
                            @endif
                            <label class="form-check">
                                <input class="form-check-input" type="radio" name="document" value="compositions" @checked($documentParDefaut === 'compositions')>
                                <span class="form-check-label"><strong>Résultats des compositions</strong> <span class="text-muted small">— résultats, tableau statistique et tableau d'analyse</span></span>
                            </label>
                        </div>
                    </div>
                    <div class="col-sm-4 col-md-3">
                        <label class="form-label small fw-bold text-uppercase" for="id_annee">Année scolaire</label>
                        <select name="id_annee" id="id_annee" class="form-select" data-sans-recherche>
                            @foreach($annees as $a)
                                <option value="{{ $a->id_anneeScolaire }}" @selected((int) $a->id_anneeScolaire === $annee)>{{ $a->annee }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-sm-4 col-md-3">
                        <label class="form-label small fw-bold text-uppercase" for="id_trimestre">Trimestre</label>
                        <select name="id_trimestre" id="id_trimestre" class="form-select" data-sans-recherche>
                            @foreach($trimestres as $t)
                                <option value="{{ $t->id_trimestre }}">{{ \App\Http\Controllers\ResultatsTrimestrielsController::libelleTrimestre($t->nom_trimestre) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-sm-4 col-md-2 bloc-mois">
                        <label class="form-label small fw-bold text-uppercase" for="mois1">1er mois</label>
                        <select name="mois1" id="mois1" class="form-select" data-sans-recherche>
                            @foreach($ordreMois as $m)<option value="{{ $m }}">{{ $moisNoms[$m] }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-sm-4 col-md-2 bloc-mois">
                        <label class="form-label small fw-bold text-uppercase" for="mois2">2e mois</label>
                        <select name="mois2" id="mois2" class="form-select" data-sans-recherche>
                            @foreach($ordreMois as $m)<option value="{{ $m }}">{{ $moisNoms[$m] }}</option>@endforeach
                        </select>
                    </div>
                </div>

                @foreach($listes as $document => $classes)
                    <div class="bloc-classes mb-3" data-document="{{ $document }}">
                        <div class="d-flex align-items-center gap-3 mb-2">
                            <span class="form-label small fw-bold text-uppercase mb-0">Classes</span>
                            @if($classes->isNotEmpty())
                                <label class="form-check mb-0 small"><input type="checkbox" class="form-check-input tout-cocher"> Tout cocher</label>
                            @endif
                        </div>
                        @if($classes->isEmpty())
                            <p class="text-muted mb-0">Aucune classe avec des notes.</p>
                        @else
                            <div class="row g-1">
                                @foreach($classes as $c)
                                    <div class="col-6 col-md-3 col-lg-2">
                                        <label class="form-check">
                                            <input class="form-check-input case-classe" type="checkbox" name="classes[]" value="{{ $c->id_classe }}">
                                            <span class="form-check-label">{{ $c->nom_classe }}</span>
                                        </label>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endforeach

                <p class="text-muted small mb-3" id="aide-compositions">
                    Seules les notes de <strong>composition</strong> du trimestre sont prises en compte{{ $prive ? ' (notes validées seulement)' : '' }}. Un élève a « obtenu la moyenne » s'il atteint la moitié du barème (5/10 ou 10/20).
                </p>
                <p class="text-muted small mb-3" id="aide-moyenne">
                    Les moyennes des deux mois et du test sont celles des bulletins de la classe (mêmes coefficients et mêmes règles).
                </p>

                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary"><i class="bi bi-file-earmark-pdf"></i> Ouvrir le PDF</button>
                    <button type="submit" name="telecharger" value="1" class="btn btn-outline-secondary"><i class="bi bi-download"></i> Télécharger</button>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('scripts')
<script>
    (function () {
        const form = document.getElementById('form-resultats');
        const moisParTrimestre = @json($moisParTrimestre);
        const trimestre = document.getElementById('id_trimestre');

        function documentChoisi() {
            const coche = form.querySelector('input[name="document"]:checked');
            return coche ? coche.value : 'compositions';
        }
        function appliquerDocument() {
            const doc = documentChoisi();
            form.querySelectorAll('.bloc-classes').forEach(function (bloc) {
                const actif = bloc.dataset.document === doc;
                bloc.style.display = actif ? '' : 'none';
                bloc.querySelectorAll('input').forEach(function (i) { i.disabled = !actif; });
            });
            form.querySelectorAll('.bloc-mois').forEach(function (b) {
                b.style.display = doc === 'moyenne' ? '' : 'none';
                b.querySelector('select').disabled = doc !== 'moyenne';
            });
            document.getElementById('aide-moyenne').style.display = doc === 'moyenne' ? '' : 'none';
            document.getElementById('aide-compositions').style.display = doc === 'moyenne' ? 'none' : '';
        }
        function appliquerMois() {
            const mois = moisParTrimestre[trimestre.value];
            if (!mois) return;
            document.getElementById('mois1').value = mois[0];
            document.getElementById('mois2').value = mois[1];
        }

        form.querySelectorAll('input[name="document"]').forEach(function (r) { r.addEventListener('change', appliquerDocument); });
        trimestre.addEventListener('change', appliquerMois);
        form.querySelectorAll('.tout-cocher').forEach(function (t) {
            t.addEventListener('change', function () {
                t.closest('.bloc-classes').querySelectorAll('.case-classe').forEach(function (c) { c.checked = t.checked; });
            });
        });
        form.addEventListener('submit', function (e) {
            if (!form.querySelector('.bloc-classes:not([style*="none"]) .case-classe:checked')) {
                e.preventDefault();
                alert('Cochez au moins une classe.');
            }
        });

        appliquerDocument();
        appliquerMois();
    })();
</script>
@endpush
