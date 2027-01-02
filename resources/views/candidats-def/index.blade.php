@extends('layouts.app')

@section('title', 'Candidats au DEF')

@section('content')
    @php
        $D = \App\Support\CandidatsDefDonnees::class;
        $examen = $entete['examen'] ?? 'DEF';
        $parametres = $classe ? ['classe' => $classe->id_classe, 'annee' => $annee->id_anneeScolaire] : [];
        $propose = fn (array $l, string $c) => (string) ($l['propose'][$c] ?? '') !== (string) ($l[$c] ?? '');
    @endphp

    <div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
        <div class="breadcrumb-title pe-3">Liste des candidats au {{ $examen }}</div>
        <div class="ps-3">
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-0 p-0">
                    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}"><i class="bi bi-house-door"></i></a></li>
                    <li class="breadcrumb-item active" aria-current="page">{{ $annee->annee }}</li>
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

    <form method="GET" action="{{ route('candidats-def.index') }}" class="row g-2 align-items-end mb-3">
        <div class="col-sm-4 col-md-3">
            <label class="form-label small fw-bold text-uppercase" for="annee">Année scolaire</label>
            <select name="annee" id="annee" class="form-select" onchange="this.form.submit()">
                @foreach($annees as $a)
                    <option value="{{ $a->id_anneeScolaire }}" @selected($a->id_anneeScolaire === $annee->id_anneeScolaire)>{{ $a->annee }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-sm-5 col-md-4">
            <label class="form-label small fw-bold text-uppercase" for="classe-choix">Classe</label>
            <select name="classe" id="classe-choix" class="form-select" onchange="this.form.submit()">
                <option value="">— Choisir une classe —</option>
                @foreach($classes as $c)
                    <option value="{{ $c->id_classe }}" @selected($classe?->id_classe === $c->id_classe)>{{ $c->nom_classe }}</option>
                @endforeach
            </select>
        </div>
    </form>

    @if(!$classe)
        <div class="card theme-card shadow-sm"><div class="card-body text-muted">Choisissez une classe d'examen : la liste de ses élèves se prépare avec ce que KalanNet sait déjà.</div></div>
    @else
        <div class="alert alert-info border-0 border-start border-4 small">
            <i class="bi bi-info-circle me-1"></i>
            Nom, prénoms, sexe, date et lieu de naissance viennent de la fiche de chaque élève : corrigez-les dans la fiche de l'élève.
            Le reste est proposé par KalanNet (pays de l'école, parents enregistrés, années tirées des redoublements) :
            vérifiez, complétez, puis enregistrez. <span class="badge bg-warning text-dark">modifié</span> signale une valeur changée par rapport à la proposition.
        </div>

        <form method="POST" action="{{ route('candidats-def.store', $parametres) }}" id="candidats-form">
            @csrf
            <input type="hidden" name="lignes_json" id="lignes_json">

            <div class="card theme-card shadow-sm mb-3">
                <div class="card-header theme-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <h6 class="mb-0 fw-bold">{{ $classe->nom_classe }} : {{ count($lignes) }} candidat(s) — {{ $examen }} {{ $entete['session'] }}</h6>
                    <div class="d-flex flex-wrap gap-2">
                        <a href="{{ route('candidats-def.index', $parametres + ['recalculer' => 1]) }}" class="btn btn-sm btn-light" data-confirm-recalcul data-confirm="Reprendre les propositions de KalanNet ?" data-confirm-text="Les valeurs affichées seront remplacées (rien n'est perdu tant que vous n'enregistrez pas)."><i class="bi bi-arrow-repeat me-1"></i>Reprendre les propositions de KalanNet</a>
                        <a href="{{ route('candidats-def.fichier', $parametres + ['voir' => 1]) }}" target="_blank" class="btn btn-sm btn-light"><i class="bi bi-eye me-1"></i>Voir le PDF</a>
                        <a href="{{ route('candidats-def.fichier', $parametres) }}" class="btn btn-sm btn-light"><i class="bi bi-file-earmark-pdf me-1"></i>PDF</a>
                        <a href="{{ route('candidats-def.fichier', $parametres + ['format' => 'excel']) }}" class="btn btn-sm btn-light"><i class="bi bi-file-earmark-excel me-1"></i>Excel</a>
                    </div>
                </div>
                <div class="card-body">
                    <div class="row g-3 mb-3">
                        <div class="col-md-3">
                            <label class="form-label small fw-bold" for="directeur">Prénoms et nom du directeur d'école</label>
                            <input type="text" name="directeur" id="directeur" class="form-control" maxlength="150" value="{{ $directeur }}">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold" for="statut_ecole">Statut de l'école</label>
                            <select name="statut_ecole" id="statut_ecole" class="form-select">
                                @foreach($D::STATUTS_ECOLE as $s)
                                    <option value="{{ $s }}" @selected(old('statut_ecole', $entete['statut_ecole']) === $s)>{{ $s }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label small fw-bold" for="date_limite">À remettre au CAP avant le</label>
                            <input type="date" name="date_limite" id="date_limite" class="form-control" value="{{ old('date_limite', $fiche?->date_limite) }}">
                        </div>
                        <div class="col-md-3 small text-muted d-flex align-items-end">
                            CAP : {{ $entete['cap'] ?: '—' }}<br>École : {{ $entete['ecole'] }}
                        </div>
                    </div>

                    @if($lignes === [])
                        <p class="text-muted mb-0">Aucun élève actif dans cette classe pour {{ $annee->annee }}.</p>
                    @else
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered align-middle small mb-0" style="min-width: 2400px;">
                                <thead class="text-center">
                                    <tr>
                                        <th rowspan="2">N°</th>
                                        <th rowspan="2">Prénoms</th>
                                        <th rowspan="2">Nom</th>
                                        <th rowspan="2">Sexe</th>
                                        <th colspan="4">Naissance</th>
                                        <th rowspan="2">Nationalité</th>
                                        <th colspan="2">Père</th>
                                        <th colspan="2">Mère</th>
                                        <th rowspan="2">Option</th>
                                        <th rowspan="2">Année de recrutement</th>
                                        <th rowspan="2">Année 7è</th>
                                        <th colspan="2">Ajournement</th>
                                        <th rowspan="2">SCO 2C</th>
                                        <th rowspan="2">SC9è</th>
                                        <th rowspan="2">Statut élève</th>
                                    </tr>
                                    <tr>
                                        <th>Jour</th><th>Mois</th><th>Année</th><th>Lieu</th>
                                        <th>Prénom</th><th>Nom</th><th>Prénom</th><th>Nom</th><th>Oui / Non</th><th>Réf.</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach(array_values($lignes) as $i => $l)
                                        <tr data-ligne="{{ $l['id_eleve'] }}">
                                            <td class="text-center">{{ $i + 1 }}</td>
                                            @foreach(['prenom' => 140, 'nom' => 110] as $champ => $largeur)
                                                <td style="min-width: {{ $largeur }}px;">
                                                    <input type="text" class="form-control form-control-sm {{ $champ === 'nom' ? 'text-uppercase' : '' }}" data-c="{{ $champ }}" maxlength="100" value="{{ $l[$champ] }}" aria-label="{{ $champ === 'nom' ? 'Nom' : 'Prénoms' }} de l'élève {{ $i + 1 }}">
                                                    @if($propose($l, $champ))<span class="badge bg-warning text-dark">modifié</span>@endif
                                                </td>
                                            @endforeach
                                            <td style="min-width: 60px;">
                                                <select class="form-select form-select-sm" data-c="sexe" aria-label="Sexe de l'élève {{ $i + 1 }}">
                                                    @foreach(['M', 'F'] as $o)<option value="{{ $o }}" @selected($l['sexe'] === $o)>{{ $o }}</option>@endforeach
                                                </select>
                                            </td>
                                            @foreach(['jour' => 31, 'mois' => 12] as $champ => $max)
                                                <td style="min-width: 65px;">
                                                    <input type="number" class="form-control form-control-sm" data-c="{{ $champ }}" min="1" max="{{ $max }}" value="{{ $l[$champ] }}" aria-label="{{ $champ === 'jour' ? 'Jour' : 'Mois' }} de naissance de l'élève {{ $i + 1 }}">
                                                    @if($propose($l, $champ))<span class="badge bg-warning text-dark">modifié</span>@endif
                                                </td>
                                            @endforeach
                                            <td style="min-width: 80px;">
                                                <input type="number" class="form-control form-control-sm" data-c="annee" min="1950" max="{{ date('Y') }}" value="{{ $l['annee'] }}" aria-label="Année de naissance de l'élève {{ $i + 1 }}">
                                                @if($propose($l, 'annee'))<span class="badge bg-warning text-dark">modifié</span>@endif
                                            </td>
                                            <td style="min-width: 130px;">
                                                <input type="text" class="form-control form-control-sm" data-c="lieu" maxlength="100" value="{{ $l['lieu'] }}" placeholder="À compléter" aria-label="Lieu de naissance de l'élève {{ $i + 1 }}">
                                                @if($propose($l, 'lieu'))<span class="badge bg-warning text-dark">modifié</span>@endif
                                            </td>
                                            @foreach(['nationalite' => 110, 'prenom_pere' => 130, 'nom_pere' => 110, 'prenom_mere' => 130, 'nom_mere' => 110] as $champ => $largeur)
                                                <td style="min-width: {{ $largeur }}px;">
                                                    <input type="text" class="form-control form-control-sm" data-c="{{ $champ }}" maxlength="100" value="{{ $l[$champ] }}" aria-label="{{ $champ }} de {{ $l['prenom'] }} {{ $l['nom'] }}">
                                                    @if($propose($l, $champ))<span class="badge bg-warning text-dark">modifié</span>@endif
                                                </td>
                                            @endforeach
                                            <td>
                                                <select class="form-select form-select-sm" data-c="option" aria-label="Option de {{ $l['prenom'] }} {{ $l['nom'] }}">
                                                    @foreach($D::OPTIONS as $o)
                                                        <option value="{{ $o }}" @selected($l['option'] === $o)>{{ $o }}</option>
                                                    @endforeach
                                                </select>
                                            </td>
                                            @foreach(['annee_recrutement' => 1980, 'annee_7e' => 1980] as $champ => $min)
                                                <td style="min-width: 85px;">
                                                    <input type="number" class="form-control form-control-sm" data-c="{{ $champ }}" min="{{ $min }}" max="{{ date('Y') + 1 }}" value="{{ $l[$champ] }}" aria-label="{{ $champ }} de {{ $l['prenom'] }} {{ $l['nom'] }}">
                                                    @if($propose($l, $champ))<span class="badge bg-warning text-dark">modifié</span>@endif
                                                </td>
                                            @endforeach
                                            <td>
                                                <select class="form-select form-select-sm" data-c="ajournement" aria-label="Ajournement de {{ $l['prenom'] }} {{ $l['nom'] }}">
                                                    @foreach(['Non', 'Oui'] as $o)
                                                        <option value="{{ $o }}" @selected($l['ajournement'] === $o)>{{ $o }}</option>
                                                    @endforeach
                                                </select>
                                            </td>
                                            <td style="min-width: 110px;"><input type="text" class="form-control form-control-sm" data-c="ref_ajournement" maxlength="100" value="{{ $l['ref_ajournement'] }}" placeholder="N° et année" aria-label="Référence de l'ajournement de {{ $l['prenom'] }} {{ $l['nom'] }}"></td>
                                            @foreach(['sco_2c', 'sc_9e'] as $champ)
                                                <td style="min-width: 65px;">
                                                    <input type="number" class="form-control form-control-sm" data-c="{{ $champ }}" min="1" max="9" value="{{ $l[$champ] }}" aria-label="{{ $champ }} de {{ $l['prenom'] }} {{ $l['nom'] }}">
                                                    @if($propose($l, $champ))<span class="badge bg-warning text-dark">modifié</span>@endif
                                                </td>
                                            @endforeach
                                            <td>
                                                <select class="form-select form-select-sm" data-c="statut_eleve" aria-label="Statut de {{ $l['prenom'] }} {{ $l['nom'] }}">
                                                    @foreach($D::STATUTS_ELEVE as $o)
                                                        <option value="{{ $o }}" @selected($l['statut_eleve'] === $o)>{{ $o }}</option>
                                                    @endforeach
                                                </select>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <p class="small text-muted mt-2 mb-0">Tout est pré-rempli d'après les fiches des élèves : vérifiez et complétez les cases vides (par exemple le lieu de naissance). SCO 2C : années passées au second cycle (7e à 9e). SC9è : années passées en 9e. Ajournement : l'élève a déjà échoué au {{ $examen }}.</p>
                    @endif
                </div>
                <div class="card-footer text-end">
                    <button type="submit" class="btn btn-primary px-4"><i class="bi bi-check2 me-1"></i>Enregistrer</button>
                </div>
            </div>
        </form>
    @endif
@endsection

@push('scripts')
    <script>
        // Toute la liste part dans un seul champ : une grande classe ne dépasse pas la limite de champs de PHP.
        document.getElementById('candidats-form')?.addEventListener('submit', function () {
            const lignes = {};
            this.querySelectorAll('[data-ligne]').forEach((ligne) => {
                const valeurs = {};
                ligne.querySelectorAll('[data-c]').forEach((champ) => { valeurs[champ.dataset.c] = champ.value === '' ? null : champ.value; });
                lignes[ligne.dataset.ligne] = valeurs;
            });
            document.getElementById('lignes_json').value = JSON.stringify(lignes);
        });
        // « Reprendre les propositions » : confirmation par data-confirm (fenêtre KalanNet).
    </script>
@endpush
