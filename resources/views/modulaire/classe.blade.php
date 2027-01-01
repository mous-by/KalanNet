@extends('layouts.app')

@section('content')
    @include('modulaire._fil', ['fil' => [$classe->nom_classe => null]])

    <div class="card theme-card shadow-sm">
        <div class="card-header theme-header d-flex align-items-center justify-content-between flex-wrap gap-2">
            <h5 class="mb-0 fw-bold"><i class="bi bi-list-check me-2"></i>{{ $classe->nom_classe }} · modules évalués</h5>
            <a href="{{ route('modulaire.formateurs', $classe->id_classe) }}" class="btn btn-sm btn-light"><i class="bi bi-person-badge me-1"></i>Formateurs des modules</a>
        </div>
        <div class="card-body">
            <div class="d-flex flex-wrap gap-3 small text-muted mb-3">
                <span>{{ $cycle?->libelle() }}</span>
                <span>{{ $filiere?->code }} – {{ $filiere?->nom_filiere }}</span>
                <span><strong>{{ $effectif }}</strong> apprenant(s)</span>
                <span><strong>{{ $nbEvalues }}</strong> module(s) évalué(s) sur {{ $lignes->flatten(1)->count() }}</span>
            </div>

            @php
                $doc = fn ($route, $params = []) => route('modulaire.documents.'.$route, [$classe->id_classe, ...$params]);
                $parametrer = \App\Support\Modulaire\Acces::peutParametrer();
                // Onglet présent dès qu'il y a des apprenants : il explique aussi le transfert, même sans autre cohorte.
                $changer = $apprenants->isNotEmpty();
                $autreCohorte = $autresCohortes->isNotEmpty();
                // Année ouverte d'emblée : celle d'une session en cours, sinon la dernière année évaluée, sinon la première.
                $anneeOuverte = $lignes->search(fn ($g) => collect($g)->contains(fn ($l) => $l['etat'] === 'en_cours'))
                    ?: ($lignes->filter(fn ($g) => collect($g)->contains(fn ($l) => $l['etat'] !== 'non_commence'))->keys()->last() ?? $lignes->keys()->first());
            @endphp

            <ul class="nav nav-tabs mb-3" role="tablist" data-onglets="cohorte">
                <li class="nav-item"><button class="nav-link active theme-pill-active" data-bs-toggle="tab" data-bs-target="#modules" type="button"><i class="bi bi-list-check me-1"></i>Modules <span class="badge theme-icon-soft ms-1">{{ $nbEvalues }}/{{ $lignes->flatten(1)->count() }}</span></button></li>
                <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#documents" type="button"><i class="bi bi-printer me-1"></i>Documents</button></li>
                @if($cycle?->aUnPalier())
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#palier" type="button"><i class="bi bi-flag me-1"></i>Palier {{ $cycle->palier_code }}</button></li>
                @endif
                @if($parametrer)
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#academie" type="button"><i class="bi bi-send me-1"></i>Académie et anciens</button></li>
                @endif
                @if($changer)
                    <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#changement" type="button"><i class="bi bi-arrow-left-right me-1"></i>{{ $autreCohorte ? 'Changer de cohorte' : 'Transfert' }} @if($filiereAPreciser)<span class="badge bg-warning text-dark ms-1">{{ $effectif }}</span>@endif</button></li>
                @endif
            </ul>

            <div class="tab-content">
                {{-- Modules : une année à la fois, filtrables par état --}}
                <div class="tab-pane fade show active" id="modules" role="tabpanel">
                    @if($lignes->isEmpty())
                        <p class="text-muted text-center py-4 mb-0">La filière n'a pas encore de modules.</p>
                    @else
                        {{-- À faire : ce qui bloque la cohorte, en un clic (filtre les modules sur toutes les années) --}}
                        @php $etatsSuivi = \App\Support\Modulaire\SuiviCohorte::ETATS; $restant = collect(['sans_formateur', 'en_saisie', 'a_arreter'])->sum(fn ($e) => $aFaire[$e] ?? 0); @endphp
                        <div class="border rounded-3 p-3 mb-3 {{ $restant ? 'bg-warning-subtle border-warning-subtle' : 'bg-success-subtle border-success-subtle' }}" data-a-faire>
                            <div class="d-flex flex-wrap align-items-center gap-2">
                                <span class="fw-bold me-1"><i class="bi {{ $restant ? 'bi-list-task' : 'bi-check2-all' }} me-1"></i>{{ $restant ? 'À faire' : 'Rien en attente' }}@if($niveau) <span class="fw-normal small text-muted">· {{ $niveau }}e année de formation</span>@endif</span>
                                @foreach(['sans_formateur', 'en_saisie', 'a_arreter', 'arrete'] as $e)
                                    @if(($aFaire[$e] ?? 0) > 0)
                                        <button type="button" class="btn btn-sm btn-{{ $etatsSuivi[$e][1] === 'light' ? 'outline-secondary' : $etatsSuivi[$e][1] }}" data-suivi-filtre="{{ $e }}">
                                            <i class="bi {{ $etatsSuivi[$e][2] }} me-1"></i>{{ $aFaire[$e] }} {{ mb_strtolower($etatsSuivi[$e][0]) }}
                                        </button>
                                    @endif
                                @endforeach
                                @if(($aFaire['sans_formateur'] ?? 0) > 0)
                                    <a href="{{ route('modulaire.formateurs', $classe->id_classe) }}" class="btn btn-sm btn-link">Affecter les formateurs</a>
                                @endif
                            </div>
                            @if(($aFaire['a_arreter'] ?? 0) > 0)
                                <div class="small mt-2 text-body-secondary">Les notes d'une session ne comptent (résultats, relevés, attestations) qu'une fois la session <strong>arrêtée</strong> : ouvrez le module et cliquez sur « Arrêter la session ».</div>
                            @endif
                        </div>

                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                            <div class="btn-group btn-group-sm flex-wrap" role="group" aria-label="Année de formation">
                                @foreach($lignes as $annee => $groupe)
                                    @php $faits = collect($groupe)->where('etat', 'arrete')->count(); @endphp
                                    <button type="button" class="btn btn-outline-secondary {{ $annee === $anneeOuverte ? 'active' : '' }}" data-annee="{{ $annee ?: 0 }}">
                                        {{ $annee ? $annee.'e année' : 'Année non précisée' }} <span class="small opacity-75">{{ $faits }}/{{ count($groupe) }}</span>
                                    </button>
                                @endforeach
                                <button type="button" class="btn btn-outline-secondary" data-annee="*">Toutes</button>
                            </div>
                            <div class="input-group input-group-sm" style="max-width: 300px;">
                                <span class="input-group-text"><i class="bi bi-search"></i></span>
                                <input type="search" class="form-control" data-filtre-module autocomplete="off" placeholder="Filtrer : n°, module ou formateur" aria-label="Filtrer les modules">
                            </div>
                            <select class="form-select form-select-sm w-auto" data-filtre-etat data-sans-recherche aria-label="État des modules">
                                <option value="">Tous les modules</option>
                                @foreach(\App\Support\Modulaire\SuiviCohorte::ETATS as $e => [$libelle])
                                    <option value="{{ $e }}">{{ $libelle }}</option>
                                @endforeach
                            </select>
                        </div>

                        @foreach($lignes as $annee => $groupe)
                            <div data-bloc-annee="{{ $annee ?: 0 }}" @if($annee !== $anneeOuverte) style="display:none" @endif>
                                <h6 class="fw-bold mt-2 d-none" data-titre-annee>{{ $annee ? $annee.'e année' : 'Année non précisée' }}</h6>
                                <div class="table-responsive">
                                    <table class="table table-bordered table-sm align-middle">
                                        <thead><tr><th class="text-center" style="width:4rem">N°</th><th>Module</th><th>Formateur</th><th class="text-center">Seuil</th><th>État</th><th class="text-center">Validé</th><th class="text-center">Session</th><th></th></tr></thead>
                                        <tbody>
                                            @foreach($groupe as $l)
                                                <tr data-etat="{{ $l['suivi'] }}">
                                                    <td class="text-center fw-bold">{{ $l['module']->numero }}</td>
                                                    <td>{{ $l['module']->intitule }}</td>
                                                    <td class="small">{{ $formateurs[$l['module']->id_module] ?? '—' }}</td>
                                                    <td class="text-center">{{ rtrim(rtrim(number_format($l['module']->seuil, 2, ',', ''), '0'), ',') }}</td>
                                                    <td>
                                                        @switch($l['suivi'])
                                                            @case('sans_formateur')<span class="badge bg-danger-subtle text-danger-emphasis border border-danger-subtle"><i class="bi bi-person-x me-1"></i>Sans formateur</span>@break
                                                            @case('a_commencer')<span class="badge bg-light text-muted border">Pas encore évalué</span>@break
                                                            @case('en_saisie')<span class="badge bg-warning text-dark" title="Notes saisies sur notes attendues">Session {{ $l['session'] }} · notes {{ $l['saisies'] }}/{{ $l['attendues'] }}</span>@break
                                                            @case('a_arreter')<span class="badge bg-primary" title="Toutes les notes sont saisies"><i class="bi bi-lock me-1"></i>Session {{ $l['session'] }} à arrêter</span>@break
                                                            @default<span class="badge bg-success">Session {{ $l['session'] }} arrêtée</span>
                                                        @endswitch
                                                    </td>
                                                    <td class="text-center">{{ $l['bilan'] ? $l['bilan']['valide'] : '—' }}</td>
                                                    <td class="text-center">{{ $l['bilan'] ? $l['bilan']['session'] : '—' }}</td>
                                                    <td class="text-center"><a href="{{ route('modulaire.saisie', [$classe->id_classe, $l['module']->id_module]) }}" class="btn btn-sm btn-light"><i class="bi bi-pencil-square text-primary me-1"></i>Notes</a></td>
                                                </tr>
                                            @endforeach
                                            <tr class="d-none" data-vide><td colspan="8" class="text-center text-muted small">Aucun module ne correspond.</td></tr>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        @endforeach
                    @endif
                </div>

                {{-- Documents de la cohorte (PDF, Excel) et relevé individuel --}}
                <div class="tab-pane fade" id="documents" role="tabpanel">
                    <div class="row g-3">
                        <div class="col-lg-7">
                            <div class="fw-bold small text-muted mb-2">Imprimer (PDF)</div>
                            <div class="list-group">
                                @foreach([['liste', [], 'bi-people', 'Liste de la classe', ''], ['releves', ['notes'], 'bi-file-earmark-text', 'Les relevés de notes', 'un par apprenant, en un seul PDF'],
                                          ['releves', ['competences'], 'bi-award', 'Les relevés de compétences', 'modules professionnels seulement'], ['resultats', [], 'bi-table', 'Résultats des modules', 'tableau apprenants × modules, moyenne, mention'],
                                          ['dettes', ['sans'], 'bi-check2-all text-success', 'Apprenants sans dette', 'avec les notes, pour signature'], ['dettes', ['avec'], 'bi-exclamation-diamond text-warning', 'Apprenants avec dette', 'modules à reprendre']] as [$r, $p, $icone, $libelle, $aide])
                                    <div class="list-group-item d-flex align-items-center justify-content-between gap-2">
                                        <a class="text-decoration-none text-reset flex-grow-1" target="_blank" href="{{ $doc($r, $p) }}"><i class="bi {{ $icone }} me-2"></i>{{ $libelle }} @if($aide)<span class="small text-muted">· {{ $aide }}</span>@endif</a>
                                        @if(in_array($r, ['liste', 'resultats', 'dettes'], true))
                                            <a class="btn btn-sm btn-light" href="{{ $doc($r, $p) }}?format=xlsx" title="Excel"><i class="bi bi-file-earmark-excel text-success"></i></a>
                                        @endif
                                    </div>
                                @endforeach
                            </div>

                            {{-- Maquette des attestations : sans dette par défaut ; la direction peut ajouter des apprenants qui ont encore
                                 des modules à valider (attestation gardée par l'établissement jusqu'à validation). --}}
                            @php
                                $docMaquette = $apprenants->isEmpty() ? null : new \App\Support\Modulaire\DocumentsModulaires($classe);
                                $maquette = $docMaquette ? new \App\Support\Modulaire\MaquetteAttestations($docMaquette) : null;
                                $avecDette = $docMaquette ? $docMaquette->dettes()['avec'] : collect();
                                $suiviAttestations = $maquette?->suivi() ?? collect();
                                $etatsAttestation = ['attente' => ['En attente', 'secondary'], 'a_remettre' => ['Reçue, à remettre', 'primary'], 'gardee' => ['Gardée', 'warning'], 'remise' => ['Remise', 'success']];
                            @endphp
                            @if($parametrer)
                            <form method="POST" action="{{ $doc('maquette') }}" class="border rounded-3 p-3 mt-3">
                                @csrf
                                <div class="fw-bold mb-1"><i class="bi bi-file-earmark-excel text-success me-1"></i>Maquette pour les attestations</div>
                                <p class="small text-muted mb-2">Fichier Excel au format demandé pour l'édition des attestations : les apprenants qui ont validé tous leurs modules de compétence.</p>
                                <div class="row g-2 mb-2">
                                    <div class="col-sm-6"><label class="form-label small mb-0" for="maquette-session">Date de la session</label>
                                        <input type="date" name="session" id="maquette-session" class="form-control form-control-sm" value="{{ now()->toDateString() }}"></div>
                                    <div class="col-sm-6"><label class="form-label small mb-0" for="maquette-centre">Centre d'examen</label>
                                        <input type="text" name="centre" id="maquette-centre" class="form-control form-control-sm" maxlength="120" placeholder="L'établissement si vide"></div>
                                </div>
                                @if($avecDette->isNotEmpty())
                                    <details class="mb-2">
                                        <summary class="small">Envoyer aussi des apprenants qui ont encore des modules à valider ({{ $avecDette->count() }})</summary>
                                        <p class="small text-muted my-1">Les attestations arrivent tard : vous pouvez les envoyer dès maintenant. Rien ne les distingue dans le fichier ; l'établissement garde leur attestation jusqu'à ce qu'ils aient tout validé (suivi ci-dessous).</p>
                                        @foreach($avecDette as $l)
                                            <div class="form-check small">
                                                <input class="form-check-input" type="checkbox" name="reserve[]" value="{{ $l['apprenant']->id_eleve }}" id="reserve-{{ $l['apprenant']->id_eleve }}">
                                                <label class="form-check-label" for="reserve-{{ $l['apprenant']->id_eleve }}">{{ \App\Support\NomEleve::complet($l['apprenant']) }} <span class="text-muted">· module(s) {{ implode(', ', $l['a_reprendre']) }} à valider</span></label>
                                            </div>
                                        @endforeach
                                    </details>
                                @endif
                                <button class="btn btn-sm btn-outline-success"><i class="bi bi-download me-1"></i>Télécharger la maquette</button>
                            </form>
                            @endif

                            @if($suiviAttestations->isNotEmpty())
                                <div class="border rounded-3 p-3 mt-3">
                                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                                        <div class="fw-bold"><i class="bi bi-award me-1"></i>Suivi des attestations</div>
                                        @if($parametrer && $suiviAttestations->contains(fn ($a) => !$a->recue_le))
                                            <form method="POST" action="{{ $doc('attestations.recues') }}" data-confirm="Noter les attestations de cette cohorte comme reçues ?">@csrf
                                                <button class="btn btn-sm btn-outline-primary"><i class="bi bi-inbox me-1"></i>Attestations reçues</button></form>
                                        @endif
                                    </div>
                                    <div class="table-responsive">
                                        <table class="table table-sm align-middle mb-0 small">
                                            <thead><tr><th>Apprenant</th><th>Envoyé le</th><th>État</th><th></th></tr></thead>
                                            <tbody>
                                                @foreach($suiviAttestations as $a)
                                                    @php [$libelleEtat, $couleurEtat] = $etatsAttestation[$a->etat]; @endphp
                                                    <tr>
                                                        <td>{{ \App\Support\NomEleve::complet($a->apprenant) }}</td>
                                                        <td>{{ \Illuminate\Support\Carbon::parse($a->envoye_le)->format('d/m/Y') }}</td>
                                                        <td><span class="badge bg-{{ $couleurEtat }}-subtle text-{{ $couleurEtat }}">{{ $libelleEtat }}</span>
                                                            @if($a->etat === 'gardee')<span class="text-muted">· module(s) {{ implode(', ', $a->a_valider) }} à valider</span>@endif
                                                            @if($a->remise_le)<span class="text-muted">· le {{ \Illuminate\Support\Carbon::parse($a->remise_le)->format('d/m/Y') }}</span>@endif</td>
                                                        <td class="text-end">
                                                            @if($parametrer && $a->etat === 'a_remettre')
                                                                <form method="POST" action="{{ $doc('attestations.remettre', [$a->id_eleve]) }}">@csrf<button class="btn btn-sm btn-light">Remettre</button></form>
                                                            @endif
                                                        </td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            @endif
                        </div>
                        <div class="col-lg-5">
                            <div class="fw-bold small text-muted mb-2">Relevé individuel</div>
                            @if($apprenants->isEmpty())
                                <p class="text-muted small">Aucun apprenant inscrit.</p>
                            @else
                                <form class="border rounded-3 p-3 d-flex flex-column gap-2" onsubmit="event.preventDefault(); const e = this.eleve.value; if (!e) return; const cf = this.type.value === 'frequentation'; window.open(cf ? this.dataset.frequentation.replace('__E__', e) : this.dataset.base.replace('__T__', this.type.value).replace('__E__', e) + (this.palier && this.palier.checked ? '?palier=1' : ''), '_blank');"
                                      data-base="{{ route('modulaire.documents.releve', [$classe->id_classe, '__T__', '__E__']) }}"
                                      data-frequentation="{{ route('modulaire.documents.frequentation', [$classe->id_classe, '__E__']) }}">
                                    <select name="eleve" class="form-select form-select-sm" required>
                                        <option value="">Choisir un apprenant</option>
                                        @foreach($apprenants as $a)
                                            <option value="{{ $a->id_eleve }}">{{ \App\Support\NomEleve::complet($a) }}</option>
                                        @endforeach
                                    </select>
                                    <select name="type" class="form-select form-select-sm" data-sans-recherche>
                                        <option value="notes">Relevé de notes</option>
                                        <option value="competences">Relevé de compétences</option>
                                        <option value="frequentation">Certificat de fréquentation</option>
                                    </select>
                                    @if($cycle?->aUnPalier())
                                        <div class="form-check small"><input class="form-check-input" type="checkbox" name="palier" id="releve-palier"><label class="form-check-label" for="releve-palier">Palier {{ $cycle->palier_code }} (modules des années 1 à {{ $cycle->palier_annee }})</label></div>
                                    @endif
                                    <button class="btn btn-sm btn-primary"><i class="bi bi-box-arrow-up-right me-1"></i>Ouvrir le document</button>
                                </form>
                            @endif
                        </div>
                    </div>
                </div>

                {{-- Palier (CAP du BT) : mêmes documents, sur les modules des années 1 à N --}}
                @if($cycle?->aUnPalier())
                    @php $palier = fn ($route, $params = []) => $doc($route, $params).'?palier=1'; @endphp
                    <div class="tab-pane fade" id="palier" role="tabpanel">
                        <p class="small text-muted">{{ $cycle->libellePalier() }}.</p>
                        <div class="list-group mb-3">
                            @foreach([['releves', ['notes'], 'bi-file-earmark-text', 'Relevés de notes'], ['releves', ['competences'], 'bi-award', 'Relevés de compétences'], ['resultats', [], 'bi-table', 'Résultats'],
                                      ['dettes', ['sans'], 'bi-check2-all text-success', 'Sans dette'], ['dettes', ['avec'], 'bi-exclamation-diamond text-warning', 'Avec dette']] as [$r, $p, $icone, $libelle])
                                <a class="list-group-item list-group-item-action" target="_blank" href="{{ $palier($r, $p) }}"><i class="bi {{ $icone }} me-2"></i>{{ $libelle }} {{ $cycle->palier_code }}</a>
                            @endforeach
                        </div>
                        @if($parametrer)
                            <div class="d-flex flex-wrap gap-2">
                                @foreach(['sans', 'avec'] as $sorte)
                                    <form method="POST" action="{{ route('modulaire.transmettre', $classe->id_classe) }}" data-confirm="Transmettre cette liste à l'Académie ?">
                                        @csrf <input type="hidden" name="sorte" value="{{ $sorte }}"><input type="hidden" name="palier" value="1">
                                        <button class="btn btn-sm btn-outline-primary"><i class="bi bi-send me-1"></i>Transmettre « {{ $sorte }} dette » {{ $cycle->palier_code }} à l'Académie</button>
                                    </form>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endif

                {{-- Envoi numérique à l'Académie (le papier signé fait foi) ; diplômés vers les anciens apprenants --}}
                @if($parametrer)
                    <div class="tab-pane fade" id="academie" role="tabpanel">
                        <div class="row g-3">
                            <div class="col-lg-6">
                                <div class="border rounded-3 p-3 h-100">
                                    <div class="fw-bold mb-1"><i class="bi bi-send me-1"></i>Listes pour l'Académie</div>
                                    <p class="small text-muted">Copie numérique des listes signées, visible par la DAE de votre académie.</p>
                                    <div class="d-flex flex-wrap gap-2">
                                        @foreach(['sans' => 'Transmettre « sans dette »', 'avec' => 'Transmettre « avec dette »'] as $sorte => $libelle)
                                            <form method="POST" action="{{ route('modulaire.transmettre', $classe->id_classe) }}" data-confirm="Transmettre cette liste à l'Académie ?">
                                                @csrf <input type="hidden" name="sorte" value="{{ $sorte }}">
                                                <button class="btn btn-sm btn-outline-primary">{{ $libelle }}</button>
                                            </form>
                                        @endforeach
                                    </div>
                                    @if($transmissions->isNotEmpty())
                                        <div class="small fw-semibold mt-3">Dernières transmissions</div>
                                        <ul class="small text-muted mb-0 ps-3">
                                            @foreach($transmissions as $t)<li>{{ $t->titre }} · {{ \Illuminate\Support\Carbon::parse($t->created_at)->format('d/m/Y') }}</li>@endforeach
                                        </ul>
                                    @endif
                                </div>
                            </div>
                            <div class="col-lg-6">
                                <div class="border rounded-3 p-3 h-100">
                                    <div class="fw-bold mb-1"><i class="bi bi-briefcase me-1"></i>Anciens apprenants</div>
                                    <p class="small text-muted">Les apprenants qui ont validé tous les modules du référentiel rejoignent la liste des anciens (suivi de l'insertion).</p>
                                    <form method="POST" action="{{ route('modulaire.anciens.inscrire', $classe->id_classe) }}" data-confirm="Ajouter les diplômés de la cohorte aux anciens apprenants ?">
                                        @csrf <button class="btn btn-sm btn-outline-success">Ajouter les diplômés aux anciens</button>
                                        <a href="{{ route('modulaire.anciens') }}" class="btn btn-sm btn-link">Voir la liste</a>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                @endif

                {{-- Changement de groupe ou de promotion : les modules validés restent acquis --}}
                @if($changer)
                    <div class="tab-pane fade" id="changement" role="tabpanel">
                        @if($filiereAPreciser)
                            <div class="alert alert-warning small py-2">
                                <i class="bi bi-exclamation-triangle me-1"></i>Cette cohorte regroupe des apprenants dont la filière n'était pas connue à la reprise de l'historique.
                                Cochez ceux d'une même filière et envoyez-les dans leur vraie cohorte ; leurs inscriptions des années passées suivent.
                            </div>
                        @endif
                        <div class="alert alert-light border small py-2 mb-3">
                            <i class="bi bi-box-arrow-right me-1"></i><b>Un apprenant a quitté l'établissement (transfert) ?</b>
                            Dans <a href="{{ route('eleves.index', ['id_classe' => $classe->id_classe]) }}">la liste des élèves</a> de cette cohorte, menu <b>⋯</b> de sa ligne, <b>Transférer</b> :
                            la fiche de transfert est éditée, il sort des notes, des résultats et des rapports, et ses notes restent gardées. S'il revient : Dossiers des élèves, statut <b>Transférés</b>, bouton <b>Réintégrer</b>.
                        </div>
                        @if($autreCohorte)
                        <h6 class="fw-bold mb-1">Changer des apprenants de cohorte</h6>
                        <p class="small text-muted mb-3">Cochez un ou plusieurs apprenants, choisissez la cohorte, validez. Les modules déjà validés restent acquis ; les autres notes sont reprises dans la nouvelle cohorte.</p>
                        <form method="POST" action="{{ route('modulaire.changer-cohorte', $classe->id_classe) }}" data-changement-groupe>
                            @csrf
                            <div class="row g-2 align-items-end mb-2">
                                <div class="col-md-6">
                                    <label class="form-label small mb-1">Nouvelle cohorte{{ $filiereAPreciser ? '' : ' (même filière)' }}</label>
                                    <select name="id_cible" class="form-select form-select-sm" required>
                                        <option value="">Choisir</option>
                                        @foreach($autresCohortes->groupBy(fn ($c) => $c->filiere ? $c->filiere->code.' – '.$c->filiere->nom_filiere : 'Sans filière') as $groupeFiliere => $cohortesFiliere)
                                            <optgroup label="{{ $groupeFiliere }}">
                                                @foreach($cohortesFiliere as $c)<option value="{{ $c->id_classe }}">{{ $c->nom_classe }}</option>@endforeach
                                            </optgroup>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small mb-1">Rechercher un apprenant</label>
                                    <input type="search" class="form-control form-control-sm" placeholder="Nom, prénom ou matricule" data-recherche-apprenant>
                                </div>
                                <div class="col-md-2"><button class="btn btn-sm btn-primary w-100"><i class="bi bi-arrow-left-right me-1"></i>Changer <span data-nb-coches>(0)</span></button></div>
                            </div>
                            <div class="table-responsive border rounded" style="max-height: 55vh;">
                                <table class="table table-sm table-hover align-middle mb-0">
                                    <thead class="sticky-top bg-body"><tr>
                                        <th style="width:2.5rem"><input type="checkbox" class="form-check-input" data-tout-cocher title="Tout cocher (apprenants affichés)"></th>
                                        <th>Apprenant</th><th>Matricule</th><th>Genre</th>
                                    </tr></thead>
                                    <tbody>
                                        @foreach($apprenants as $a)
                                            <tr data-apprenant="{{ mb_strtolower($a->nom_eleve.' '.$a->prenom_eleve.' '.$a->matricule) }}">
                                                <td><input type="checkbox" class="form-check-input" name="id_eleves[]" value="{{ $a->id_eleve }}" id="chg{{ $a->id_eleve }}"></td>
                                                <td><label for="chg{{ $a->id_eleve }}" class="mb-0">{{ \App\Support\NomEleve::complet($a) }}</label></td>
                                                <td class="small text-muted">{{ $a->matricule }}</td>
                                                <td class="small text-muted">{{ $a->genre_eleve }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </form>
                        @endif
                    </div>
                @endif
            </div>
        </div>
    </div>

    @include('modulaire._onglets')
    @push('scripts')
        <script>
            // Changement de cohorte en groupe : recherche, tout cocher (lignes affichées), compteur.
            document.addEventListener('DOMContentLoaded', function () {
                const form = document.querySelector('[data-changement-groupe]');
                if (!form) return;
                const cases = () => Array.from(form.querySelectorAll('[name="id_eleves[]"]'));
                const compter = () => { form.querySelector('[data-nb-coches]').textContent = '(' + cases().filter(c => c.checked).length + ')'; };
                form.querySelector('[data-recherche-apprenant]').addEventListener('input', function () {
                    const q = this.value.trim().toLowerCase();
                    form.querySelectorAll('tr[data-apprenant]').forEach(tr => { tr.style.display = !q || tr.dataset.apprenant.includes(q) ? '' : 'none'; });
                });
                form.querySelector('[data-tout-cocher]').addEventListener('change', function () {
                    cases().forEach(c => { if (c.closest('tr').style.display !== 'none') c.checked = this.checked; });
                    compter();
                });
                form.addEventListener('change', e => { if (e.target.name === 'id_eleves[]') compter(); });
                compter();
                // Au moins un apprenant coché, puis confirmation (fenêtre KalanNet).
                form.addEventListener('submit', function (e) {
                    if (form.dataset.confirme === '1') return;
                    e.preventDefault();
                    const n = cases().filter(c => c.checked).length;
                    if (!n) {
                        return window.Swal ? Swal.fire({ icon: 'info', text: 'Cochez au moins un apprenant.' }) : alert('Cochez au moins un apprenant.');
                    }
                    KalanConfirm(n + ' apprenant(s) vont changer de cohorte. Continuer ?').then(function (ok) {
                        if (ok) { form.dataset.confirme = '1'; form.submit(); }
                    });
                });
            });
        </script>
        <script>
            // Modules : une année à la fois (ou toutes), filtrés par état.
            document.addEventListener('DOMContentLoaded', function () {
                const volet = document.getElementById('modules');
                if (!volet) return;
                const filtre = volet.querySelector('[data-filtre-etat]');
                const recherche = volet.querySelector('[data-filtre-module]');
                const normaliser = (t) => (t || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
                let annee = (volet.querySelector('[data-annee].active') || {}).dataset?.annee ?? '*';
                const afficher = function () {
                    // Recherche tapée : elle porte sur toutes les années.
                    const mots = normaliser(recherche?.value).split(/\s+/).filter(Boolean);
                    const toutes = annee === '*' || mots.length > 0;
                    volet.querySelectorAll('[data-bloc-annee]').forEach(function (bloc) {
                        const visible = toutes || bloc.dataset.blocAnnee === annee;
                        let lignes = 0;
                        bloc.querySelectorAll('tr[data-etat]').forEach(function (tr) {
                            const texte = normaliser(tr.textContent);
                            const ok = (!filtre.value || tr.dataset.etat === filtre.value) && mots.every((m) => texte.includes(m));
                            tr.style.display = ok ? '' : 'none';
                            lignes += ok ? 1 : 0;
                        });
                        bloc.querySelector('[data-vide]').classList.toggle('d-none', lignes > 0);
                        bloc.querySelector('[data-titre-annee]').classList.toggle('d-none', !toutes);
                        bloc.style.display = visible && (lignes > 0 || !toutes) ? '' : 'none';
                    });
                };
                volet.querySelectorAll('[data-annee]').forEach(function (b) {
                    b.addEventListener('click', function () {
                        volet.querySelectorAll('[data-annee]').forEach(x => x.classList.toggle('active', x === b));
                        annee = b.dataset.annee;
                        afficher();
                    });
                });
                filtre?.addEventListener('change', afficher);
                recherche?.addEventListener('input', afficher);
                recherche?.addEventListener('keydown', function (e) {
                    if (e.key === 'Escape' && recherche.value) { e.preventDefault(); recherche.value = ''; afficher(); }
                    if (e.key === 'Enter') e.preventDefault();
                });
                volet.querySelectorAll('[data-suivi-filtre]').forEach(function (b) {
                    b.addEventListener('click', function () {
                        const meme = filtre.value === b.dataset.suiviFiltre;
                        filtre.value = meme ? '' : b.dataset.suiviFiltre;
                        volet.querySelectorAll('[data-suivi-filtre]').forEach(x => x.classList.toggle('active', !meme && x === b));
                        if (!meme) {
                            annee = '*';
                            volet.querySelectorAll('[data-annee]').forEach(x => x.classList.toggle('active', x.dataset.annee === '*'));
                        }
                        afficher();
                    });
                });
                afficher();
            });
        </script>
    @endpush
@endsection
