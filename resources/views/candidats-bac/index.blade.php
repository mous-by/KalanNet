@extends('layouts.app')

@section('title', 'Candidats au BAC')

@section('content')
    @php
        $D = \App\Support\CandidatsBacDonnees::class;
        $parametres = $classe ? ['classe' => $classe->id_classe, 'annee' => $annee->id_anneeScolaire] : [];
        $propose = fn (array $l, string $c) => (string) ($l['propose'][$c] ?? '') !== (string) ($l[$c] ?? '');
        $serie = old('serie', $entete['serie'] ?? null);
    @endphp

    <div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
        <div class="breadcrumb-title pe-3">Liste des candidats au BAC</div>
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

    <form method="GET" action="{{ route('candidats-bac.index') }}" class="row g-2 align-items-end mb-3">
        <div class="col-sm-4 col-md-3">
            <label class="form-label small fw-bold text-uppercase" for="annee">Année scolaire</label>
            <select name="annee" id="annee" class="form-select" onchange="this.form.submit()">
                @foreach($annees as $a)
                    <option value="{{ $a->id_anneeScolaire }}" @selected($a->id_anneeScolaire === $annee->id_anneeScolaire)>{{ $a->annee }}</option>
                @endforeach
            </select>
        </div>
        <div class="col-sm-5 col-md-4">
            <label class="form-label small fw-bold text-uppercase" for="classe-choix">Classe de Terminale</label>
            <select name="classe" id="classe-choix" class="form-select" onchange="this.form.submit()">
                <option value="">— Choisir une classe —</option>
                @foreach($classes as $c)
                    <option value="{{ $c->id_classe }}" @selected($classe?->id_classe === $c->id_classe)>{{ $c->nom_classe }} ({{ $D::serie($c) }})</option>
                @endforeach
            </select>
        </div>
    </form>

    @if(!$classe)
        <div class="card theme-card shadow-sm"><div class="card-body text-muted">Choisissez une classe de Terminale : la liste de ses élèves se prépare avec ce que KalanNet sait déjà, au format de la maquette de saisie des candidats.</div></div>
    @else
        <div class="alert alert-info border-0 border-start border-4 small">
            <i class="bi bi-info-circle me-1"></i>
            Prénoms, nom, sexe, date et lieu de naissance viennent de la fiche de chaque élève : corrigez-les dans la fiche de l'élève.
            Le reste est proposé par KalanNet (matricule, parents enregistrés, année du DEF, LV2 de la fiche) : vérifiez, complétez, enregistrez,
            puis téléchargez l'<strong>Excel de la maquette</strong> à remettre à l'académie. <span class="badge bg-warning text-dark">modifié</span> signale une valeur changée par rapport à la proposition.
        </div>

        <form method="POST" action="{{ route('candidats-bac.store', $parametres) }}" id="candidats-form">
            @csrf
            <input type="hidden" name="lignes_json" id="lignes_json">

            <div class="card theme-card shadow-sm mb-3">
                <div class="card-header theme-header d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <h6 class="mb-0 fw-bold">{{ $classe->nom_classe }} : {{ count($lignes) }} candidat(s) — BAC {{ $entete['session'] }}</h6>
                    <div class="d-flex flex-wrap gap-2">
                        <a href="{{ route('candidats-bac.index', $parametres + ['recalculer' => 1]) }}" class="btn btn-sm btn-light" data-confirm="Reprendre les propositions de KalanNet ?" data-confirm-text="Les valeurs affichées seront remplacées (rien n'est perdu tant que vous n'enregistrez pas)."><i class="bi bi-arrow-repeat me-1"></i>Reprendre les propositions de KalanNet</a>
                        <a href="{{ route('candidats-bac.fichier', $parametres + ['format' => 'excel']) }}" class="btn btn-sm btn-light"><i class="bi bi-file-earmark-excel me-1"></i>Excel (maquette)</a>
                        <a href="{{ route('candidats-bac.fichier', $parametres + ['voir' => 1]) }}" target="_blank" class="btn btn-sm btn-light"><i class="bi bi-eye me-1"></i>Liste provisoire (PDF)</a>
                    </div>
                </div>
                <div class="card-body">
                    <div class="row g-3 mb-3">
                        <div class="col-md-2">
                            <label class="form-label small fw-bold" for="serie">Série</label>
                            <select name="serie" id="serie" class="form-select" required data-sans-recherche>
                                <option value="">—</option>
                                @foreach($D::SERIES as $s)
                                    <option value="{{ $s }}" @selected($serie === $s)>{{ $s }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small fw-bold" for="sigle">Sigle de l'établissement</label>
                            <input type="text" name="sigle" id="sigle" class="form-control text-uppercase" maxlength="40" value="{{ old('sigle', $entete['sigle']) }}" placeholder="Ex. LPEX">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small fw-bold" for="statut_etab">Statut</label>
                            <select name="statut_etab" id="statut_etab" class="form-select" data-sans-recherche>
                                @foreach($D::STATUTS_ETAB as $code => $libelle)
                                    <option value="{{ $code }}" @selected(old('statut_etab', $entete['statut_etab']) === $code)>{{ $code }} — {{ $libelle }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small fw-bold" for="telephone">Téléphone</label>
                            <input type="text" name="telephone" id="telephone" class="form-control" maxlength="40" value="{{ old('telephone', $entete['telephone']) }}">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small fw-bold" for="email">E-mail</label>
                            <input type="email" name="email" id="email" class="form-control" maxlength="150" value="{{ old('email', $entete['email']) }}">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label small fw-bold" for="mois_session">Session de</label>
                            <select name="mois_session" id="mois_session" class="form-select" data-sans-recherche>
                                @foreach($D::MOIS as $m)
                                    <option value="{{ $m }}" @selected(old('mois_session', $entete['mois_session']) === $m)>{{ ucfirst(mb_strtolower($m)) }} {{ $entete['session'] }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    @if(!$entete['serie'])
                        <div class="alert alert-warning small py-2">KalanNet n'a pas reconnu la série de cette classe : choisissez-la, enregistrez, puis complétez les LV2.</div>
                    @endif

                    @if($lignes === [])
                        <p class="text-muted mb-0">Aucun élève actif dans cette classe pour {{ $annee->annee }}.</p>
                    @else
                        <datalist id="bac-jours"><option value="VERS">@for($j = 1; $j <= 31; $j++)<option value="{{ $j }}">@endfor</datalist>
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered align-middle small mb-0" style="min-width: 2600px;">
                                <thead class="text-center">
                                    <tr>
                                        <th rowspan="2">N°</th>
                                        <th rowspan="2">Prénoms</th>
                                        <th rowspan="2">Nom</th>
                                        <th rowspan="2">Sexe</th>
                                        <th colspan="4">Naissance</th>
                                        <th rowspan="2">N° matricule</th>
                                        <th colspan="2">Père</th>
                                        <th colspan="2">Mère</th>
                                        <th rowspan="2">Nationalité</th>
                                        <th rowspan="2">Année du DEF</th>
                                        <th colspan="2">Ajournement de scolarité</th>
                                        <th rowspan="2">LV1</th>
                                        <th rowspan="2">LV2 / option Arts</th>
                                        <th rowspan="2">Statut élève</th>
                                        <th rowspan="2">Option</th>
                                    </tr>
                                    <tr>
                                        <th>Jour</th><th>Mois</th><th>Année</th><th>Lieu</th>
                                        <th>Prénoms</th><th>Nom</th><th>Prénoms</th><th>Nom</th><th>Oui / Non</th><th>N° décision</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach(array_values($lignes) as $i => $l)
                                        @php $qui = $l['prenom'].' '.$l['nom']; @endphp
                                        <tr data-ligne="{{ $l['id_eleve'] }}">
                                            <td class="text-center">{{ $i + 1 }}</td>
                                            @foreach(['prenom' => 140, 'nom' => 110] as $champ => $largeur)
                                                <td style="min-width: {{ $largeur }}px;">
                                                    <input type="text" class="form-control form-control-sm {{ $champ === 'nom' ? 'text-uppercase' : '' }}" data-c="{{ $champ }}" maxlength="100" value="{{ $l[$champ] }}" aria-label="{{ $champ === 'nom' ? 'Nom' : 'Prénoms' }} de {{ $qui }}">
                                                    @if($propose($l, $champ))<span class="badge bg-warning text-dark">modifié</span>@endif
                                                </td>
                                            @endforeach
                                            <td style="min-width: 60px;">
                                                <select class="form-select form-select-sm" data-c="sexe" data-sans-recherche aria-label="Sexe de {{ $qui }}">
                                                    @foreach(['M', 'F'] as $o)<option value="{{ $o }}" @selected($l['sexe'] === $o)>{{ $o }}</option>@endforeach
                                                </select>
                                            </td>
                                            <td style="min-width: 70px;">
                                                <input type="text" class="form-control form-control-sm text-uppercase" data-c="jour" maxlength="4" value="{{ $l['jour'] }}" placeholder="1-31" list="bac-jours" aria-label="Jour de naissance de {{ $qui }}">
                                                @if($propose($l, 'jour'))<span class="badge bg-warning text-dark">modifié</span>@endif
                                            </td>
                                            <td style="min-width: 120px;">
                                                <select class="form-select form-select-sm" data-c="mois" data-sans-recherche aria-label="Mois de naissance de {{ $qui }}">
                                                    <option value="">—</option>
                                                    @foreach(array_merge($D::MOIS, ['VERS']) as $o)<option value="{{ $o }}" @selected($l['mois'] === $o)>{{ $o }}</option>@endforeach
                                                </select>
                                                @if($propose($l, 'mois'))<span class="badge bg-warning text-dark">modifié</span>@endif
                                            </td>
                                            <td style="min-width: 80px;">
                                                <input type="number" class="form-control form-control-sm" data-c="annee" min="1950" max="{{ date('Y') }}" value="{{ $l['annee'] }}" aria-label="Année de naissance de {{ $qui }}">
                                                @if($propose($l, 'annee'))<span class="badge bg-warning text-dark">modifié</span>@endif
                                            </td>
                                            <td style="min-width: 130px;">
                                                <input type="text" class="form-control form-control-sm" data-c="lieu" maxlength="100" value="{{ $l['lieu'] }}" placeholder="À compléter" aria-label="Lieu de naissance de {{ $qui }}">
                                                @if($propose($l, 'lieu'))<span class="badge bg-warning text-dark">modifié</span>@endif
                                            </td>
                                            @foreach(['matricule' => 150, 'prenom_pere' => 130, 'nom_pere' => 110, 'prenom_mere' => 130, 'nom_mere' => 110, 'nationalite' => 110] as $champ => $largeur)
                                                <td style="min-width: {{ $largeur }}px;">
                                                    <input type="text" class="form-control form-control-sm" data-c="{{ $champ }}" maxlength="{{ $champ === 'matricule' ? 50 : 100 }}" value="{{ $l[$champ] }}" aria-label="{{ $champ }} de {{ $qui }}">
                                                    @if($propose($l, $champ))<span class="badge bg-warning text-dark">modifié</span>@endif
                                                </td>
                                            @endforeach
                                            <td style="min-width: 85px;">
                                                <input type="number" class="form-control form-control-sm" data-c="annee_def" min="1980" max="{{ date('Y') + 1 }}" value="{{ $l['annee_def'] }}" aria-label="Année du DEF de {{ $qui }}">
                                                @if($propose($l, 'annee_def'))<span class="badge bg-warning text-dark">modifié</span>@endif
                                            </td>
                                            <td>
                                                <select class="form-select form-select-sm" data-c="ajournement" data-sans-recherche aria-label="Ajournement de {{ $qui }}">
                                                    @foreach(['Non', 'Oui'] as $o)
                                                        <option value="{{ $o }}" @selected($l['ajournement'] === $o)>{{ $o }}</option>
                                                    @endforeach
                                                </select>
                                            </td>
                                            <td style="min-width: 110px;"><input type="text" class="form-control form-control-sm" data-c="ref_ajournement" maxlength="100" value="{{ $l['ref_ajournement'] }}" aria-label="N° de décision d'ajournement de {{ $qui }}"></td>
                                            <td>
                                                <select class="form-select form-select-sm" data-c="lv1" data-sans-recherche aria-label="LV1 de {{ $qui }}">
                                                    @foreach($D::LV1 as $o)
                                                        <option value="{{ $o }}" @selected($l['lv1'] === $o)>{{ $o }}</option>
                                                    @endforeach
                                                </select>
                                            </td>
                                            <td style="min-width: 130px;">
                                                <select class="form-select form-select-sm" data-c="lv2" data-sans-recherche aria-label="LV2 ou option Arts de {{ $qui }}">
                                                    <option value="">—</option>
                                                    @foreach($D::LV2_PAR_SERIE[$serie] ?? ['NC'] as $o)
                                                        <option value="{{ $o }}" @selected($l['lv2'] === $o)>{{ $o }}</option>
                                                    @endforeach
                                                </select>
                                            </td>
                                            <td>
                                                <select class="form-select form-select-sm" data-c="statut_eleve" data-sans-recherche aria-label="Statut de {{ $qui }}">
                                                    @foreach($D::STATUTS_ELEVE as $code => $libelle)
                                                        <option value="{{ $code }}" @selected($l['statut_eleve'] === $code)>{{ $code }} — {{ $libelle }}</option>
                                                    @endforeach
                                                </select>
                                            </td>
                                            <td>
                                                <select class="form-select form-select-sm" data-c="option" data-sans-recherche aria-label="Option de {{ $qui }}">
                                                    @foreach($D::OPTIONS as $o)
                                                        <option value="{{ $o }}" @selected($l['option'] === $o)>{{ $o }}</option>
                                                    @endforeach
                                                </select>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <p class="small text-muted mt-2 mb-0">
                            LV2 : en TLL, la deuxième langue ; en TAL, l'option Arts ; « NC » (non concerné) pour les autres séries.
                            Tout est pré-rempli d'après les fiches des élèves : vérifiez et complétez les cases vides (par exemple le lieu de naissance).
                            Date connue seulement à l'année près : mettez VERS dans le jour et le mois.
                            Statut : REG (régulier) ou CL (candidat libre). Ajournement de scolarité : année suspendue par décision, avec son numéro.
                        </p>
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
                ligne.querySelectorAll('[data-c]').forEach((champ) => {
                    const v = champ.value.trim();
                    valeurs[champ.dataset.c] = v === '' ? null : (champ.dataset.c === 'jour' ? v.toUpperCase() : v);
                });
                lignes[ligne.dataset.ligne] = valeurs;
            });
            document.getElementById('lignes_json').value = JSON.stringify(lignes);
        });

        // Série changée : les choix de LV2 / option Arts de chaque élève suivent la nouvelle série.
        (function () {
            const choix = @json($D::LV2_PAR_SERIE);
            const serie = document.getElementById('serie');
            serie?.addEventListener('change', function () {
                const options = choix[this.value] || ['NC'];
                document.querySelectorAll('[data-c="lv2"]').forEach((select) => {
                    const avant = select.value;
                    select.innerHTML = '<option value="">—</option>' + options.map((o) => `<option value="${o}">${o}</option>`).join('');
                    select.value = options.length === 1 ? options[0] : (options.includes(avant) ? avant : '');
                });
            });
        })();
    </script>
@endpush
