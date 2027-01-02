@extends('layouts.app')

@section('content')
@php
    $canPay = auth()->user()->droit === 'SupAdmin' || auth()->user()->userHasPermission('paiements_faire');
    $selectedType = $filters['type_planification'] ?? '';
    $selectedTrimestre = $filters['id_trimestre'] ?? optional($trimestres->first())->id_trimestre;
    $paymentDate = $filters['date_paiement'] ?? now()->toDateString();
@endphp

@push('styles')
<style>
    .finance-tabs .nav-link {
        color: var(--theme-accent);
        border-color: var(--border-color);
        font-weight: 600;
    }
    .finance-tabs .nav-link.active {
        background: var(--theme-primary) !important;
        color: var(--text-on-accent) !important;
        border-color: var(--theme-primary) !important;
    }
    .payment-subsidized-row,
    .payment-subsidized-row > td,
    .payment-subsidized-row > td * {
        background-color: #e8f4fa !important;
        color: #212529 !important;
    }
</style>
@endpush

<a href="javascript:history.back()" class="btn btn-primary mb-3">
    <i class="bi bi-arrow-left"></i>
</a>

<div class="page-breadcrumb d-none d-sm-flex align-items-center mb-3">
    <div class="breadcrumb-title pe-3">{{ __('finances.add_breadcrumb') }}</div>
    <div class="ps-3">
        <nav aria-label="breadcrumb">
            <ol class="breadcrumb mb-0 p-0">
                <li class="breadcrumb-item"><a href="{{ route('finances.index') }}"><i class="bi bi-house"></i></a></li>
                <li class="breadcrumb-item active" aria-current="page">{{ __('finances.breadcrumb_list_paiements') }}</li>
            </ol>
        </nav>
    </div>
</div>

@if(session('success'))
        <div class="alert alert-success">
        <div>{{ session('success') }}</div>
        @if(session('created_payment_ids'))
            @php
                $recusCrees = session('created_payment_ids');
                // Nom de l'élève sur chaque bouton plutôt que le numéro interne du paiement.
                $elevesRecus = \App\Models\Paiement::with('eleve:id_eleve,prenom_eleve,nom_eleve')
                    ->where('idEcole', session('idEcole'))
                    ->whereIn('id_paiement', $recusCrees)
                    ->get()
                    ->mapWithKeys(fn ($p) => [$p->id_paiement => trim(($p->eleve?->prenom_eleve ?? '') . ' ' . ($p->eleve?->nom_eleve ?? ''))]);
            @endphp
            @php
                $nbRecus = count($recusCrees);
                $idsRecus = implode(',', $recusCrees);
            @endphp
            {{-- Impression automatique de tous les reçus créés (un seul ou paiement global), au format choisi la dernière fois. --}}
            <div class="mt-2" id="recusCrees"
                 data-url-a4="{{ $nbRecus === 1 ? route('finances.paiements.download', ['id' => $recusCrees[0], 'imprimer' => 1]) : route('finances.paiements.recus', ['ids' => $idsRecus]) }}"
                 data-url-thermique="{{ $nbRecus === 1 ? route('finances.paiements.thermique', ['id' => $recusCrees[0], 'imprimer' => 1]) : route('finances.paiements.recus', ['ids' => $idsRecus, 'format' => 'thermique']) }}">
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-sm btn-success imprimer-lot" data-format="a4">
                        <i class="bi bi-printer me-1"></i>{{ trans_choice('finances.print_all_receipts', $nbRecus, ['n' => $nbRecus]) }}
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-success imprimer-lot" data-format="thermique">
                        <i class="bi bi-printer me-1"></i>{{ trans_choice('finances.print_all_thermal', $nbRecus, ['n' => $nbRecus]) }}
                    </button>
                </div>
                @if($nbRecus > 1)
                    <details class="mt-2">
                        <summary class="small">{{ __('finances.receipts_one_by_one') }}</summary>
                        <div class="d-flex flex-wrap gap-2 mt-2">
                            @foreach($recusCrees as $paymentId)
                                <button type="button" class="btn btn-sm btn-light border imprimer-recu" data-format="a4" data-url="{{ route('finances.paiements.download', ['id' => $paymentId, 'imprimer' => 1]) }}">
                                    <i class="bi bi-printer me-1"></i>{{ __('finances.print_receipt_hash', ['nom' => $elevesRecus[$paymentId] ?? '#' . $paymentId]) }}
                                </button>
                                <button type="button" class="btn btn-sm btn-light border imprimer-recu" data-format="thermique" data-url="{{ route('finances.paiements.thermique', ['id' => $paymentId, 'imprimer' => 1]) }}">
                                    <i class="bi bi-printer me-1"></i>{{ __('finances.print_thermal_hash', ['nom' => $elevesRecus[$paymentId] ?? '#' . $paymentId]) }}
                                </button>
                            @endforeach
                        </div>
                    </details>
                @endif
                <div class="small text-muted mt-2 d-none" id="aideImpressionRecu">{{ __('finances.receipt_print_help') }}</div>
                <div class="small mt-2 d-none" id="aideSansLecteurPdf">{{ __('finances.receipt_no_pdf_viewer') }}</div>
                <div id="apercuRecu" class="mt-2"></div>
            </div>
        @endif
    </div>
    @if(session('created_payment_ids'))
        <script>
            // Reçus imprimés sans téléchargement : le PDF est affiché dans un aperçu visible, puis la fenêtre
            // d'impression s'ouvre. Un cadre caché (0 × 0) ne charge pas toujours le lecteur PDF du navigateur :
            // rien ne s'imprimait. Navigateur sans lecteur PDF (tablettes) : le PDF s'ouvre dans un onglet.
            document.addEventListener('DOMContentLoaded', function () {
                const zone = document.getElementById('recusCrees');
                if (!zone) return;
                const sansLecteur = navigator.pdfViewerEnabled === false;
                const memoriser = function (format) { try { localStorage.setItem('kalannet_format_recu', format); } catch (e) {} };
                const imprimer = function (url, format, parClic) {
                    memoriser(format);
                    if (sansLecteur) {
                        document.getElementById('aideSansLecteurPdf').classList.remove('d-none');
                        if (parClic) window.open(url, '_blank');
                        return;
                    }
                    const apercu = document.getElementById('apercuRecu');
                    apercu.innerHTML = '';
                    const cadre = document.createElement('iframe');
                    cadre.title = 'Reçu';
                    cadre.style.cssText = 'width:100%;max-width:' + (format === 'thermique' ? '420px' : '900px') + ';height:480px;border:1px solid #dee2e6;border-radius:6px;background:#fff;';
                    cadre.onload = function () {
                        setTimeout(function () {
                            try { cadre.contentWindow.focus(); cadre.contentWindow.print(); }
                            catch (e) { if (parClic) window.open(url, '_blank'); }
                        }, 700);
                    };
                    cadre.src = url;
                    apercu.appendChild(cadre);
                    document.getElementById('aideImpressionRecu').classList.remove('d-none');
                };
                zone.querySelectorAll('.imprimer-lot').forEach(function (bouton) {
                    bouton.addEventListener('click', function () {
                        const format = bouton.dataset.format;
                        imprimer(zone.dataset[format === 'thermique' ? 'urlThermique' : 'urlA4'], format, true);
                    });
                });
                zone.querySelectorAll('.imprimer-recu').forEach(function (bouton) {
                    bouton.addEventListener('click', function () { imprimer(bouton.dataset.url, bouton.dataset.format, true); });
                });
                // Automatique : tous les reçus créés, au format choisi la dernière fois.
                let format = 'a4';
                try { format = localStorage.getItem('kalannet_format_recu') === 'thermique' ? 'thermique' : 'a4'; } catch (e) {}
                imprimer(zone.dataset[format === 'thermique' ? 'urlThermique' : 'urlA4'], format, false);
            });
        </script>
    @endif
@endif
@if(session('error'))
    <div class="alert alert-danger">{{ session('error') }}</div>
@endif
@if(session('payment_errors'))
    <div class="alert alert-warning">
        <strong>{{ __('finances.ignored_lines') }}</strong>
        <ul class="mb-0">
            @foreach(session('payment_errors') as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif
@if($errors->any())
    <div class="alert alert-danger">
        <ul class="mb-0">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
    </div>
@endif

<div class="row g-0">
    <div class="col-12 col-xl-3 mb-3 mb-xl-0">
        @include('finances.partials.menu', ['active' => 'paiements'])
    </div>

    <div class="col-12 col-xl-9 p-xl-3">
        <div class="card theme-card w-100">
            <div class="card-header theme-header">
                <i class="bi bi-cash-coin me-1"></i>
                {{ $isPublicSchool ? __('finances.title_public') : __('finances.title_private') }}
            </div>
            <div class="card-body">
                <form method="POST" action="{{ route('finances.paiements.filter') }}" class="row g-3" id="paymentFilterForm" data-auto-filter="true">
                    @csrf
                    <div class="col-12">
                        <p class="mb-1">{{ __('finances.filtered_by') }}</p>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="id_classe">{{ __('finances.label_classe') }}<span class="text-danger fs-6">*</span></label>
                        <select class="single-select form-select auto-submit-payment" id="id_classe" name="id_classe" required>
                            <option value="">{{ __('finances.select_classe') }}</option>
                            @foreach($classes as $classe)
                                <option value="{{ $classe->id_classe }}" @selected(($filters['id_classe'] ?? '') == $classe->id_classe)>{{ $classe->nom_classe }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="id_annee">{{ __('finances.label_annee') }} <span class="text-danger fs-6">*</span></label>
                        <select class="single-select form-select auto-submit-payment" id="id_annee" name="id_annee" required>
                            <option value="">{{ __('finances.select_annee') }}</option>
                            @foreach($annees as $annee)
                                <option value="{{ $annee->id_anneeScolaire }}" @selected(($filters['id_annee'] ?? '') == $annee->id_anneeScolaire)>{{ $annee->annee }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="id_trimestre">{{ __('finances.label_periode') }}<span class="text-danger fs-6">*</span></label>
                        <select class="single-select form-select auto-submit-payment" id="id_trimestre" name="id_trimestre" required>
                            <option value="">{{ __('finances.select_periode') }}</option>
                            @foreach($trimestres as $trimestre)
                                <option value="{{ $trimestre->id_trimestre }}" @selected($selectedTrimestre == $trimestre->id_trimestre)>{{ $trimestre->nom_trimestre }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label" for="date_paiement">{{ __('finances.label_date') }}<span class="text-danger fs-6">*</span></label>
                        <input class="form-control" type="date" required name="date_paiement" id="date_paiement" value="{{ $paymentDate }}" readonly>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label" for="reference">{{ __('finances.label_reference') }} <span class="text-danger fs-6">*</span></label>
                        <input type="text" class="form-control" id="reference" value="{{ $newRef }}" readonly>
                    </div>
                    <div class="col-md-8 d-flex align-items-end justify-content-end">
                        <input type="hidden" name="type_planification" value="{{ $selectedType }}">
                        <button type="submit" class="btn btn-primary d-none">
                            <i class="bi bi-search me-1"></i>{{ __('finances.show_button') }}
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

@if($isPublicSchool && !empty($filters['id_classe']) && !$cooperativeConfigured)
    <div class="alert alert-warning mt-3">{{ __('finances.cooperative_not_configured') }}</div>
@endif

<form method="POST" action="{{ route('finances.paiements.groupes.store') }}" id="formValidationExamples" novalidate>
    @csrf
    <input type="hidden" name="id_classe" value="{{ $filters['id_classe'] ?? '' }}">
    <input type="hidden" name="id_annee" value="{{ $filters['id_annee'] ?? '' }}">
    <input type="hidden" name="id_trimestre" value="{{ $selectedTrimestre }}">
    <input type="hidden" name="date_paiement" value="{{ $paymentDate }}">
    <input type="hidden" name="type_planification" value="{{ $selectedType }}">
    {{-- Clé unique de cet envoi : un double clic ou une page rechargée n'enregistre pas deux fois. --}}
    <input type="hidden" name="cle_operation" value="{{ (string) \Illuminate\Support\Str::uuid() }}">

    <div class="card theme-card w-100 mt-4">
        <div class="card-body">
            @if(!empty($elevesSansFormule))
                {{-- Élèves sans formule de cette classe et plusieurs formules possibles : à choisir dans leur fiche. --}}
                <div class="alert alert-warning py-2">
                    <i class="bi bi-exclamation-triangle me-1"></i>{{ trans_choice('finances.eleves_sans_formule', count($elevesSansFormule), ['n' => count($elevesSansFormule)]) }}
                    <span class="fw-semibold">{{ implode(', ', array_slice($elevesSansFormule, 0, 15)) }}{{ count($elevesSansFormule) > 15 ? '…' : '' }}</span>
                </div>
            @endif
            <ul class="nav nav-tabs finance-tabs mb-3" id="userTabs" role="tablist">
                <li class="nav-item" role="presentation">
                        <a class="nav-link @if($selectedType === '') active @endif" href="#" data-filter-type="">{{ __('finances.tab_tous') }}</a>
                    </li>
                    @if($isPublicSchool)
                    <li class="nav-item" role="presentation">
                        <a class="nav-link @if($selectedType === 'cooperative') active @endif" href="#" data-filter-type="cooperative">{{ __('finances.tab_cooperative') }}</a>
                    </li>
                    @else
                    <li class="nav-item" role="presentation">
                        <a class="nav-link @if($selectedType === 'trimestriel') active @endif" href="#" data-filter-type="trimestriel">{{ __('finances.tab_trimestriel') }}</a>
                    </li>
                    <li class="nav-item" role="presentation">
                        <a class="nav-link @if($selectedType === 'mensuel') active @endif" href="#" data-filter-type="mensuel">{{ __('finances.tab_mensuel') }}</a>
                    </li>
                    <li class="nav-item" role="presentation">
                        <a class="nav-link @if($selectedType === 'annuel') active @endif" href="#" data-filter-type="annuel">{{ __('finances.tab_annuel') }}</a>
                    </li>
                    <li class="nav-item" role="presentation">
                        <a class="nav-link @if($selectedType === 'tranche') active @endif" href="#" data-filter-type="tranche">{{ __('finances.tab_tranche') }}</a>
                    </li>
                    @endif
            </ul>

            @if(!$caisse)
                <div class="alert alert-danger">{{ __('finances.need_active_caisse') }}</div>
            @endif

            @if($paymentRows->isNotEmpty())
                <div class="alert alert-info py-2 small mb-3"><i class="bi bi-info-circle me-1"></i>{{ __('finances.aide_paiement') }}</div>
                <div class="row g-2 mb-3 align-items-end">
                    <div class="col-md-7">
                        <label class="form-label" for="rechercheEleve"><i class="bi bi-search me-1"></i>{{ __('finances.search_student') }}</label>
                        <input type="search" id="rechercheEleve" class="form-control form-control-lg" autocomplete="off" placeholder="{{ __('finances.search_student') }}">
                    </div>
                    <div class="col-md-5">
                        <label class="form-label" for="mode_reglement">{{ __('finances.mode_reglement_label') }}</label>
                        <select name="mode_reglement" id="mode_reglement" class="form-select form-select-lg">
                            @foreach(\App\Support\ModeReglement::MODES as $mode)
                                <option value="{{ $mode }}" @selected($mode === 'especes')>{{ __('finances.mode_' . $mode) }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            @endif

            <div class="table-responsive">
                <table class="table table-striped table-bordered w-100 mb-0">
                    <thead>
                        <tr>
                            <th class="text-center" style="width: 5%; font-size: 14px;">
                                <div class="form-check form-check-primary d-flex justify-content-center">
                                    <input type="checkbox" id="checkAll" class="form-check-input">
                                </div>
                            </th>
                            <th>{{ __('finances.th_num') }}</th>
                            <th>{{ __('finances.th_eleve') }}</th>
                            <th>{{ $isPublicSchool ? __('finances.th_cooperative') : __('finances.th_motif') }}</th>
                            <th>{{ __('finances.th_parent') }}</th>
                            <th>{{ __('finances.th_telephone') }}</th>
                            <th>{{ __('finances.th_montant_total') }}</th>
                            <th>{{ __('finances.th_montant_reste') }}</th>
                            <th>{{ __('finances.th_montant_a_payer') }}</th>
                        </tr>
                    </thead>
                    <tbody id="resultat_periode_tableau">
                        @forelse($paymentRows as $index => $row)
                            @if($row->pris_en_charge_etat)
                            {{-- Frais payés par l'État : aucun champ, pour ne pas décaler les tableaux id_eleve[]/montant_recu[] des autres lignes. --}}
                            <tr class="payment-subsidized-row">
                                <td class="text-center"><i class="bi bi-bank"></i></td>
                                <td>{{ $index + 1 }}</td>
                                <td>{{ $row->eleve->prenom_eleve }} {{ $row->eleve->nom_eleve }}</td>
                                <td colspan="3"><span class="badge bg-info text-dark">{{ __('finances.pris_en_charge_etat') }}</span></td>
                                <td>@devise($row->montant_total)</td>
                                <td>@devise($row->reste_a_payer)</td>
                                <td>—</td>
                            </tr>
                            @else
                            <tr class="{{ $row->row_class }} ligne-paiement" data-nom="{{ \Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii($row->eleve->prenom_eleve . ' ' . $row->eleve->nom_eleve)) }}" data-libelle="{{ $row->eleve->prenom_eleve }} {{ $row->eleve->nom_eleve }}">
                                <td class="text-center">
                                    <input type="checkbox" name="alert[]" value="{{ $row->eleve->id_eleve }}" class="form-check-input row-check checkItem" style="width:1.4em;height:1.4em;">
                                </td>
                                <td>{{ $index + 1 }}</td>
                                <td>
                                    <input type="hidden" name="id_eleve[]" value="{{ $row->eleve->id_eleve }}">
                                    <input type="hidden" name="id_planification[]" value="{{ $row->planification->id_planification }}">
                                    {{ $row->eleve->prenom_eleve }} {{ $row->eleve->nom_eleve }}
                                </td>
                                <td>
                                    <input type="text" name="motif[]" value="{{ $isPublicSchool ? __('finances.th_cooperative') : $row->planification->motif }}" class="form-control form-control-sm">
                                    @if($row->formule_deduite ?? false)
                                        <div class="small mt-1 text-muted"><i class="bi bi-info-circle"></i> {{ __('finances.formule_deduite') }}</div>
                                    @endif
                                    @if($row->cas_social)
                                        <div class="small mt-1"><span class="badge bg-warning text-dark">{{ __('eleves.cas_social_badge', ['nature' => $row->cas_social]) }}</span></div>
                                    @endif
                                    @if($row->tranche)
                                        @php
                                            $courante = $row->tranche['courante'];
                                            $tranchesSoldeesText = __('finances.tranches_soldees', ['soldees' => $row->tranche['soldees'], 'total' => $row->tranche['total']]);
                                            if ($courante) {
                                                $trancheMontant = number_format($courante['reste'], 0, ',', ' ');
                                                $trancheDate = \Illuminate\Support\Carbon::parse($courante['date_limite'])->format('d/m/Y');
                                                $trancheAvantLeText = __('finances.tranche_avant_le', ['libelle' => $courante['libelle'], 'montant' => $trancheMontant, 'date' => $trancheDate]);
                                            }
                                        @endphp
                                        <div class="small mt-1 {{ $row->tranche['en_retard'] ? 'text-danger fw-semibold' : 'text-muted' }}">
                                            {{ $tranchesSoldeesText }}
                                            @if($courante)
                                                <br>{{ $trancheAvantLeText }}@if($courante['en_retard']) {{ __('finances.tranche_en_retard') }}@endif
                                            @endif
                                        </div>
                                    @endif
                                </td>
                                <td style="min-width: 220px;">
                                    <select name="parent_id[]" class="form-select form-select-sm payer-select">
                                        <option value="">{{ __('finances.choose_generic') }}</option>
                                        @foreach($row->parents as $parent)
                                            <option value="{{ $parent->id_parent }}" data-phone="{{ $parent->telephone_parent }}" @selected($row->parents->count() === 1)>
                                                {{ $parent->nom_prenom_parent }}
                                            </option>
                                        @endforeach
                                        <option value="autre">{{ __('finances.autre_personne') }}</option>
                                    </select>
                                    <input type="text" name="autre_personne_nom[]" class="form-control form-control-sm mt-2 other-name d-none" placeholder="{{ __('finances.payer_name_placeholder') }}">
                                </td>
                                <td style="min-width: 170px;">
                                    <input type="text" class="form-control form-control-sm payer-phone" readonly value="{{ $row->parents->count() === 1 ? $row->parents->first()->telephone_parent : '' }}">
                                    <input type="text" name="autre_personne_telephone[]" class="form-control form-control-sm mt-2 other-phone d-none autre-tel" placeholder="{{ __('finances.payer_phone_placeholder') }}">
                                </td>
                                <td>@devise($row->montant_total)</td>
                                <td class="reste-cell" data-original-reste="{{ $row->reste_a_payer }}">
                                    <span class="current-reste">@devise($row->reste_a_payer)</span>
                                </td>
                                <td>
                                    <input type="number" name="montant_recu[]" class="form-control montant_recu" min="1" step="any" inputmode="numeric" max="{{ $row->reste_a_payer }}" value="{{ $row->a_payer_maintenant }}" style="min-width:110px;">
                                </td>
                            </tr>
                            @endif
                        @empty
                            <tr>
                                <td colspan="9" class="text-center text-muted py-4">{{ $isPublicSchool ? __('finances.empty_coop_students') : __('finances.empty_type_students') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-2 d-flex justify-content-between flex-wrap gap-2">
                <button type="button" id="btnPrintPaiements" class="btn btn-primary">
                    <i class="bi bi-printer me-1"></i>{{ __('finances.print_payment_list') }}
                </button>
                <button type="submit" id="btn-valider-paiement" name="envoie_re" class="btn btn-success btn-lg" @disabled(!$canPay || !$caisse || $paymentRows->isEmpty())>
                    <i class="bi bi-check2-circle me-1"></i>{{ __('finances.validate_payments') }}
                </button>
            </div>
            <div class="alert alert-danger mt-3 d-none" id="erreursPaiement" role="alert"></div>
        </div>
    </div>

    {{-- Récapitulatif à confirmer : rien n'est enregistré avant « Oui, enregistrer ». --}}
    <div class="modal fade" id="confirmationPaiement" tabindex="-1" aria-hidden="true" aria-labelledby="confirmationPaiementTitre">
        <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="confirmationPaiementTitre"><i class="bi bi-shield-check me-1"></i>{{ __('finances.confirm_title') }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('finances.confirm_back') }}"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-2">{{ __('finances.confirm_intro') }}</p>
                    {{-- Mois payés : choisis ici, pour chaque élève (ou pour tous d'un clic), imprimés sur le reçu. --}}
                    <div id="recapMoisTous" class="border border-primary-subtle rounded p-2 mb-2 d-none">
                        <div class="small fw-semibold mb-1">{{ __('finances.mois_payes_tous') }}</div>
                        <div class="d-flex flex-wrap gap-1" id="recapMoisTousBoutons"></div>
                    </div>
                    <div id="recapMoisErreur" class="alert alert-danger py-2 small d-none"></div>
                    <table class="table table-sm table-bordered align-middle mb-2">
                        <thead><tr><th>{{ __('finances.th_eleve') }}</th><th>{{ __('finances.th_payeur_court') }}</th><th class="text-end">{{ __('finances.th_montant_court') }}</th><th class="text-end" title="{{ __('finances.reliquat_aide') }}">{{ __('finances.th_reliquat') }}</th></tr></thead>
                        <tbody id="recapPaiementLignes"></tbody>
                    </table>
                    <div class="d-flex justify-content-between fs-5 fw-bold border-top pt-2">
                        <span>{{ __('finances.confirm_total') }} — <span id="recapPaiementMode"></span></span>
                        <span id="recapPaiementTotal"></span>
                    </div>
                </div>
                <div class="modal-footer justify-content-between">
                    <button type="button" class="btn btn-outline-secondary btn-lg" data-bs-dismiss="modal"><i class="bi bi-pencil me-1"></i>{{ __('finances.confirm_back') }}</button>
                    <button type="button" class="btn btn-success btn-lg" id="confirmerPaiement"><i class="bi bi-check2-circle me-1"></i>{{ __('finances.confirm_button') }}</button>
                </div>
            </div>
        </div>
    </div>
</form>

@push('scripts')
<script src="{{ asset('assets/mon_js/html2pdf.bundle.min.js') }}"></script>
@php
    $paiementsI18n = [
        'choose' => __('finances.choose_generic'),
        'printSheetTitle' => __('finances.print_sheet_title'),
        'printSheetMeta' => __('finances.print_sheet_meta'),
        'deviseSymbole' => \App\Support\Devise::symbole(),
        'deviseDecimales' => \App\Support\Devise::decimales(),
        'noneSelected' => __('finances.none_selected'),
        'amountInvalid' => __('finances.amount_invalid'),
        'amountTooHigh' => __('finances.amount_too_high'),
        'payerMissing' => __('finances.payer_missing'),
        'moisMissing' => __('finances.mois_payes_manquant'),
        'moisLabel' => __('finances.th_mois_payes'),
        'moisOptions' => $moisOptions ?? [],
        'saving' => __('finances.saving'),
    ];
@endphp
<script>
document.addEventListener('DOMContentLoaded', function () {
    const i18n = @json($paiementsI18n);
    const checkAll = document.getElementById('checkAll');
    if (checkAll) {
        checkAll.addEventListener('change', function () {
            document.querySelectorAll('.row-check').forEach(function (checkbox) {
                checkbox.checked = checkAll.checked;
            });
        });
    }

    document.querySelectorAll('.payer-select').forEach(function (select) {
        select.addEventListener('change', function () {
            const row = select.closest('tr');
            const selected = select.options[select.selectedIndex];
            const isOther = select.value === 'autre';
            row.querySelector('.payer-phone').value = isOther ? '' : (selected.dataset.phone || '');
            row.querySelector('.other-name').classList.toggle('d-none', !isOther);
            row.querySelector('.other-phone').classList.toggle('d-none', !isOther);
        });
    });

    const printButton = document.getElementById('btnPrintPaiements');
    if (printButton) {
        printButton.addEventListener('click', function () {
            const tableDiv = document.querySelector('.table-responsive');
            if (!tableDiv) return;

            const clone = tableDiv.cloneNode(true);
            
            // Remove checkboxes column and actions
            clone.querySelectorAll('th:first-child, td:first-child').forEach(el => el.remove());
            
            // Replace selects with text of selected option
            clone.querySelectorAll('select').forEach(select => {
                const text = select.options[select.selectedIndex] ? select.options[select.selectedIndex].text : '';
                const span = document.createElement('span');
                span.innerText = text === i18n.choose ? '' : text;
                select.parentNode.replaceChild(span, select);
            });
            
            // Replace input values with spans
            clone.querySelectorAll('input').forEach(input => {
                const span = document.createElement('span');
                span.innerText = input.value;
                input.parentNode.replaceChild(span, input);
            });

            // Create custom container with professional header
            const container = document.createElement('div');
            container.className = 'p-4';
            
            const classSelect = document.getElementById('id_classe');
            const className = classSelect ? classSelect.options[classSelect.selectedIndex]?.text || '' : '';
            const anneeSelect = document.getElementById('id_annee');
            const anneeName = anneeSelect ? anneeSelect.options[anneeSelect.selectedIndex]?.text || '' : '';
            const trimSelect = document.getElementById('id_trimestre');
            const trimName = trimSelect ? trimSelect.options[trimSelect.selectedIndex]?.text || '' : '';

            const metaLine = i18n.printSheetMeta
                .replace(':classe', className)
                .replace(':annee', anneeName)
                .replace(':trimestre', trimName);
            container.innerHTML = `
                <div class="text-center mb-4">
                    <h3 class="fw-bold text-uppercase mb-1" style="color: #333;">${i18n.printSheetTitle}</h3>
                    <div class="fs-6 text-muted mb-2">${metaLine}</div>
                    <div style="border-bottom: 2px solid #0d6efd; width: 80px; margin: 0 auto;"></div>
                </div>
            `;
            container.appendChild(clone);

            html2pdf()
                .set({
                    margin: [10, 10, 15, 10],
                    filename: 'liste_paiements_' + className.replace(/\s+/g, '_') + '.pdf',
                    html2canvas: { scale: 2 },
                    jsPDF: { unit: 'mm', format: 'a4', orientation: 'landscape' }
                })
                .from(container)
                .save();
        });
    }

    // Dynamic remaining recalculation
    document.querySelectorAll('.montant_recu').forEach(function (input) {
        // Initial recalculation in case input value is different
        const recalculate = function() {
            const row = input.closest('tr');
            const resteCell = row.querySelector('.reste-cell');
            if (!resteCell) return;
            
            const originalReste = parseFloat(resteCell.dataset.originalReste) || 0;
            const typedAmount = parseFloat(input.value) || 0;
            const newReste = Math.max(0, originalReste - typedAmount);
            
            const formatted = new Intl.NumberFormat('fr-FR', { minimumFractionDigits: i18n.deviseDecimales, maximumFractionDigits: i18n.deviseDecimales }).format(newReste) + ' ' + i18n.deviseSymbole;
            const span = resteCell.querySelector('.current-reste');
            if (span) {
                span.innerText = formatted;
                if (newReste === 0) {
                    span.className = 'current-reste badge bg-success text-white px-2 py-1';
                } else {
                    span.className = 'current-reste';
                }
            }
        };

        input.addEventListener('input', recalculate);
        // Taper un montant coche l'élève ; l'effacer le décoche.
        input.addEventListener('input', function () {
            const check = input.closest('tr').querySelector('.row-check');
            if (check) check.checked = (parseFloat(input.value) || 0) > 0;
        });
    });

    const formatMontant = function (valeur) {
        return new Intl.NumberFormat('fr-FR', { minimumFractionDigits: i18n.deviseDecimales, maximumFractionDigits: i18n.deviseDecimales }).format(valeur) + ' ' + i18n.deviseSymbole;
    };

    // Recherche d'un élève par son nom (sans tenir compte des accents ni des majuscules).
    const recherche = document.getElementById('rechercheEleve');
    if (recherche) {
        const sansAccent = (texte) => texte.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
        recherche.addEventListener('input', function () {
            const terme = sansAccent(recherche.value);
            document.querySelectorAll('tr.ligne-paiement').forEach(function (ligne) {
                ligne.classList.toggle('d-none', terme !== '' && !(ligne.dataset.nom || '').includes(terme));
            });
        });
    }

    // Avant d'envoyer : vérification de chaque ligne cochée, puis récapitulatif à confirmer.
    const formulaire = document.getElementById('formValidationExamples');
    const zoneErreurs = document.getElementById('erreursPaiement');
    const modalEl = document.getElementById('confirmationPaiement');
    const boutonValider = document.getElementById('btn-valider-paiement');
    let confirme = false;
    // Mois cochés par élève, gardés si l'on revient corriger puis rouvre le récapitulatif.
    const moisChoisis = {};
    if (formulaire && modalEl) {
        formulaire.addEventListener('submit', function (event) {
            if (confirme) {
                // Un seul envoi : le bouton est bloqué pendant l'enregistrement.
                if (formulaire.dataset.envoye === '1') { event.preventDefault(); return; }
                formulaire.dataset.envoye = '1';
                return;
            }
            event.preventDefault();
            const erreurs = [];
            const lignes = [];
            let total = 0;
            document.querySelectorAll('tr.ligne-paiement').forEach(function (ligne) {
                const check = ligne.querySelector('.row-check');
                if (!check || !check.checked) return;
                const nom = ligne.dataset.libelle || '';
                const montant = parseFloat(ligne.querySelector('.montant_recu')?.value) || 0;
                const reste = parseFloat(ligne.querySelector('.reste-cell')?.dataset.originalReste) || 0;
                const choix = ligne.querySelector('.payer-select');
                const autreNom = ligne.querySelector('.other-name')?.value.trim() || '';
                const autreTel = ligne.querySelector('.other-phone')?.value.trim() || '';
                let payeur = '';
                if (choix && choix.value && choix.value !== 'autre') {
                    payeur = choix.options[choix.selectedIndex].text.trim();
                } else if (autreNom && autreTel) {
                    payeur = autreNom + ' (' + autreTel + ')';
                }
                if (montant <= 0) erreurs.push(i18n.amountInvalid.replace(':nom', nom));
                else if (montant > reste + 0.001) erreurs.push(i18n.amountTooHigh.replace(':nom', nom).replace(':reste', formatMontant(reste)));
                if (!payeur) erreurs.push(i18n.payerMissing.replace(':nom', nom));
                ligne.classList.toggle('table-danger', montant <= 0 || montant > reste + 0.001 || !payeur);
                total += montant;
                lignes.push({ id: check.value, nom, payeur, montant, reliquat: Math.max(0, reste - montant) });
            });
            if (!lignes.length) erreurs.push(i18n.noneSelected);
            if (erreurs.length) {
                zoneErreurs.innerHTML = '';
                const liste = document.createElement('ul');
                liste.className = 'mb-0';
                erreurs.forEach(function (texte) { const li = document.createElement('li'); li.textContent = texte; liste.appendChild(li); });
                zoneErreurs.appendChild(liste);
                zoneErreurs.classList.remove('d-none');
                zoneErreurs.scrollIntoView({ behavior: 'smooth', block: 'center' });
                return;
            }
            zoneErreurs.classList.add('d-none');
            const corps = document.getElementById('recapPaiementLignes');
            corps.innerHTML = '';
            document.getElementById('recapMoisErreur').classList.add('d-none');
            const mois = Object.entries(i18n.moisOptions || {});
            lignes.forEach(function (l) {
                const tr = document.createElement('tr');
                [l.nom, l.payeur, formatMontant(l.montant), formatMontant(l.reliquat)].forEach(function (texte, i) {
                    const td = document.createElement('td');
                    td.textContent = texte;
                    if (i === 2) td.className = 'text-end fw-semibold';
                    if (i === 3) td.className = 'text-end ' + (l.reliquat > 0 ? 'text-danger' : 'text-success');
                    tr.appendChild(td);
                });
                corps.appendChild(tr);
                if (!mois.length) return;
                // Ligne des mois de l'élève : cases envoyées avec le formulaire (la fenêtre est dans le formulaire).
                const trMois = document.createElement('tr');
                trMois.className = 'ligne-mois';
                trMois.dataset.nom = l.nom;
                const td = document.createElement('td');
                td.colSpan = 4;
                td.className = 'pt-0 border-top-0';
                const titre = document.createElement('span');
                titre.className = 'small text-muted me-2';
                titre.textContent = i18n.moisLabel + ' :';
                td.appendChild(titre);
                const choisis = moisChoisis[l.id] || new Set();
                mois.forEach(function ([cle, libelle]) {
                    const id = 'mois-' + l.id + '-' + cle;
                    const caseMois = document.createElement('input');
                    caseMois.type = 'checkbox';
                    caseMois.className = 'btn-check case-mois';
                    caseMois.id = id;
                    caseMois.name = 'mois_payes[' + l.id + '][]';
                    caseMois.value = cle;
                    caseMois.autocomplete = 'off';
                    caseMois.checked = choisis.has(cle);
                    caseMois.addEventListener('change', function () {
                        const ens = moisChoisis[l.id] = moisChoisis[l.id] || new Set();
                        caseMois.checked ? ens.add(cle) : ens.delete(cle);
                        trMois.classList.remove('table-danger');
                    });
                    const etiquette = document.createElement('label');
                    etiquette.className = 'btn btn-sm btn-outline-primary me-1 mb-1 py-0 px-2';
                    etiquette.htmlFor = id;
                    etiquette.textContent = libelle;
                    td.appendChild(caseMois);
                    td.appendChild(etiquette);
                });
                trMois.appendChild(td);
                corps.appendChild(trMois);
            });
            // Plusieurs élèves : un clic sur un mois le coche (ou le décoche) pour tous.
            const blocTous = document.getElementById('recapMoisTous');
            const boutonsTous = document.getElementById('recapMoisTousBoutons');
            boutonsTous.innerHTML = '';
            blocTous.classList.toggle('d-none', !(mois.length && lignes.length > 1));
            mois.forEach(function ([cle, libelle]) {
                const bouton = document.createElement('button');
                bouton.type = 'button';
                bouton.className = 'btn btn-sm btn-outline-primary py-0 px-2';
                bouton.textContent = libelle;
                bouton.addEventListener('click', function () {
                    const cases = corps.querySelectorAll('.case-mois[value="' + cle + '"]');
                    const tousCoches = Array.from(cases).every(function (c) { return c.checked; });
                    cases.forEach(function (c) {
                        if (c.checked === tousCoches) { c.checked = !tousCoches; c.dispatchEvent(new Event('change')); }
                    });
                });
                boutonsTous.appendChild(bouton);
            });
            document.getElementById('recapPaiementTotal').textContent = formatMontant(total);
            const mode = document.getElementById('mode_reglement');
            document.getElementById('recapPaiementMode').textContent = mode ? mode.options[mode.selectedIndex].text : '';
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        });
        document.getElementById('confirmerPaiement').addEventListener('click', function () {
            // Chaque élève doit avoir au moins un mois payé : il figure sur le reçu.
            const manquants = [];
            document.querySelectorAll('#recapPaiementLignes tr.ligne-mois').forEach(function (tr) {
                const ok = !!tr.querySelector('.case-mois:checked');
                tr.classList.toggle('table-danger', !ok);
                if (!ok) manquants.push(i18n.moisMissing.replace(':nom', tr.dataset.nom || ''));
            });
            const zoneMois = document.getElementById('recapMoisErreur');
            if (manquants.length) {
                zoneMois.innerHTML = '';
                manquants.forEach(function (texte) { const d = document.createElement('div'); d.textContent = texte; zoneMois.appendChild(d); });
                zoneMois.classList.remove('d-none');
                zoneMois.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                return;
            }
            confirme = true;
            this.disabled = true;
            this.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>' + i18n.saving;
            if (boutonValider) boutonValider.disabled = true;
            // Le bouton désactivé n'est plus envoyé : on garde son nom pour le serveur.
            const marque = document.createElement('input');
            marque.type = 'hidden'; marque.name = 'envoie_re'; marque.value = '1';
            formulaire.appendChild(marque);
            formulaire.requestSubmit ? formulaire.requestSubmit() : formulaire.submit();
        });
    }

    const filterForm = document.getElementById('paymentFilterForm');
    if (filterForm) {
        document.querySelectorAll('.auto-submit-payment').forEach(function (field) {
            field.addEventListener('change', function () {
                const classe = document.getElementById('id_classe')?.value;
                const annee = document.getElementById('id_annee')?.value;
                if (classe && annee) {
                    filterForm.submit();
                }
            });
        });

        document.querySelectorAll('[data-filter-type]').forEach(function (tabLink) {
            tabLink.addEventListener('click', function (event) {
                event.preventDefault();
                const type = this.dataset.filterType || '';
                const typeInput = filterForm.querySelector('input[name="type_planification"]');

                if (typeInput) {
                    typeInput.value = type;
                }
                filterForm.submit();
            });
        });
    }
});
</script>
@endpush
@endsection
