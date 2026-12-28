{{--
    Comment payer son abonnement, étape par étape (page Abonnements et écran « Réabonnement requis »).
    Premier paiement (adhésion pas encore payée) : abonnement + frais d'adhésion ; ensuite : l'abonnement seul.
    Variables : $offres (avec montant_effectif = ce que l'école paie), $fraisAdhesion,
    $canauxDepot (canaux de dépôt actifs de l'école : libellé, type numero|marchand, valeur, code QR).
--}}
@php
    $fcfa = fn ($n) => number_format((float) $n, 0, ',', ' ') . ' F CFA';
    $numero = fn ($n) => implode(' ', str_split((string) $n, 2));
    $adhesion = (float) ($fraisAdhesion ?? 0);
    $premierPaiement = $adhesion > 0;
    // Formule de référence pour l'exemple chiffré : l'annuelle, sinon la première proposée.
    $offreExemple = $offres->firstWhere('duree_jours', 365) ?? $offres->first();
    $totalExemple = $offreExemple ? (float) ($offreExemple->montant_effectif ?? $offreExemple->montant) : null;
    $abonnementExemple = $totalExemple !== null ? $totalExemple - $adhesion : null;
    $canauxDepot = $canauxDepot ?? [];
    $premierCanal = reset($canauxDepot) ?: null;
    $etapes = ['Ce que vous payez', 'Choisir la formule', 'Faire le transfert', 'Envoyer la preuve', 'Validation'];
@endphp

<div class="card theme-card shadow-sm mb-4 etapes-paiement">
    <div class="card-header theme-header d-flex flex-wrap align-items-center justify-content-between gap-2">
        <h5 class="fw-bold mb-0"><i class="bi bi-signpost-split me-2"></i>Comment payer votre abonnement</h5>
        <span class="badge rounded-pill {{ $premierPaiement ? 'bg-warning text-dark' : 'bg-light text-dark' }}">
            {{ $premierPaiement ? 'Premier paiement : abonnement + adhésion' : 'Renouvellement : abonnement seul' }}
        </span>
    </div>

    <div class="card-body pb-2">
        {{-- Onglets des étapes : on avance à son rythme, rien ne défile tout seul. --}}
        <div class="etapes-paiement-onglets d-flex flex-wrap gap-2 mb-3" role="tablist">
            @foreach($etapes as $i => $titre)
                <button type="button" class="btn btn-sm etapes-paiement-onglet {{ $i === 0 ? 'active' : '' }}"
                        data-bs-target="#etapesPaiementCarousel" data-bs-slide-to="{{ $i }}" @if($i === 0) aria-current="true" @endif
                        aria-label="Étape {{ $i + 1 }} : {{ $titre }}">
                    <span class="etapes-paiement-numero">{{ $i + 1 }}</span>{{ $titre }}
                </button>
            @endforeach
        </div>

        <div id="etapesPaiementCarousel" class="carousel slide" data-bs-ride="false" data-bs-interval="false" data-bs-touch="true">
            <div class="carousel-inner">

                {{-- 1. Ce que vous payez --}}
                <div class="carousel-item active">
                    <div class="etapes-paiement-contenu">
                        @if($premierPaiement)
                            <h5 class="fw-bold">1. Votre premier paiement : l'abonnement + les frais d'adhésion</h5>
                            <p class="text-muted">Les frais d'adhésion ne se paient qu'une seule fois, avec votre premier abonnement. Les renouvellements suivants ne comptent que l'abonnement.</p>
                            <div class="etapes-paiement-calcul">
                                <div class="etapes-paiement-bloc">
                                    <div class="small text-muted">Frais d'adhésion (une seule fois)</div>
                                    <div class="fw-bold fs-5">{{ $fcfa($adhesion) }}</div>
                                </div>
                                <div class="etapes-paiement-signe">+</div>
                                <div class="etapes-paiement-bloc">
                                    <div class="small text-muted">{{ $offreExemple->nom ?? 'Abonnement' }}</div>
                                    <div class="fw-bold fs-5">{{ $abonnementExemple !== null ? $fcfa($abonnementExemple) : '—' }}</div>
                                </div>
                                <div class="etapes-paiement-signe">=</div>
                                <div class="etapes-paiement-bloc total">
                                    <div class="small">Total à payer</div>
                                    <div class="fw-bold fs-5">{{ $totalExemple !== null ? $fcfa($totalExemple) : '—' }}</div>
                                </div>
                            </div>
                        @else
                            <h5 class="fw-bold">1. Votre renouvellement : l'abonnement seul</h5>
                            <p class="text-muted">Vos frais d'adhésion sont déjà réglés : vous ne payez que la formule choisie.</p>
                            <div class="etapes-paiement-calcul">
                                <div class="etapes-paiement-bloc total">
                                    <div class="small">{{ $offreExemple->nom ?? 'Abonnement' }}</div>
                                    <div class="fw-bold fs-5">{{ $totalExemple !== null ? $fcfa($totalExemple) : '—' }}</div>
                                </div>
                            </div>
                        @endif
                        <p class="small text-muted mt-3 mb-0"><i class="bi bi-calendar-check me-1"></i>Payer en avance ne fait perdre aucun jour : la nouvelle période commence à la fin de la période en cours.</p>
                    </div>
                </div>

                {{-- 2. Choisir la formule --}}
                <div class="carousel-item">
                    <div class="etapes-paiement-contenu">
                        <h5 class="fw-bold">2. Choisissez votre formule</h5>
                        <p class="text-muted">Dans le formulaire de paiement ci-dessous, ouvrez la liste <strong>Formule</strong> et choisissez votre abonnement.</p>
                        <ul class="etapes-paiement-liste">
                            <li>Le montant affiché est <strong>le montant exact à transférer</strong>.</li>
                            @if($premierPaiement)
                                <li>Il comprend déjà vos frais d'adhésion : la liste l'indique par « dont adhésion {{ number_format($adhesion, 0, ',', ' ') }} ».</li>
                            @endif
                            @foreach($offres->take(3) as $offre)
                                <li class="text-muted">{{ $offre->nom }} : <strong class="text-body">{{ $fcfa($offre->montant_effectif ?? $offre->montant) }}</strong>{{ $offre->duree_jours > 0 ? ' pour ' . $offre->duree_jours . ' jours' : ' (licence sans date de fin)' }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>

                {{-- 3. Faire le transfert --}}
                <div class="carousel-item">
                    <div class="etapes-paiement-contenu">
                        <h5 class="fw-bold">3. Transférez le montant</h5>
                        @if($canauxDepot)
                            <p class="text-muted">Envoyez le montant de la formule choisie par l'un de ces moyens, puis <strong>gardez le message de confirmation</strong> reçu après le transfert.</p>
                            <div class="d-flex flex-wrap gap-3">
                                @foreach($canauxDepot as $canal)
                                    <div class="etapes-paiement-numero-depot">
                                        <div class="small text-muted">{{ $canal['libelle'] }} · {{ $canal['type'] === 'marchand' ? 'code marchand' : 'numéro' }}</div>
                                        @if($canal['valeur'] !== '')
                                            <div class="fw-bold fs-4">{{ $canal['type'] === 'marchand' ? $canal['valeur'] : $numero($canal['valeur']) }}</div>
                                        @endif
                                        @if($canal['qr'])
                                            <figure class="etapes-paiement-qr mb-0 mt-2 text-center">
                                                <button type="button" class="etapes-paiement-qr-agrandir" data-qr-agrandir data-qr-src="{{ asset($canal['qr']) }}" data-qr-libelle="{{ $canal['libelle'] }}" title="Agrandir le code QR">
                                                    <img src="{{ asset($canal['qr']) }}" alt="Code QR {{ $canal['libelle'] }} pour le transfert">
                                                </button>
                                                <div class="d-flex justify-content-center gap-2 mt-2">
                                                    <button type="button" class="btn btn-sm btn-primary" data-qr-agrandir data-qr-src="{{ asset($canal['qr']) }}" data-qr-libelle="{{ $canal['libelle'] }}"><i class="bi bi-arrows-fullscreen me-1"></i>Plein écran</button>
                                                    <a class="btn btn-sm btn-outline-secondary" href="{{ asset($canal['qr']) }}" download="code-qr-{{ \Illuminate\Support\Str::slug($canal['libelle']) }}.{{ pathinfo($canal['qr'], PATHINFO_EXTENSION) ?: 'png' }}"><i class="bi bi-download me-1"></i>Télécharger</a>
                                                </div>
                                                <figcaption class="small text-muted mt-1"><i class="bi bi-qr-code-scan me-1"></i>À scanner avec l'application {{ $canal['libelle'] }}</figcaption>
                                            </figure>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                            @if(collect($canauxDepot)->contains('type', 'marchand'))
                                <p class="small text-muted mt-3 mb-0"><i class="bi bi-shop me-1"></i>Code marchand : dans l'application ou le menu de votre opérateur, choisissez « Paiement marchand » (et non « Transfert »), puis saisissez ce code.</p>
                            @endif
                        @else
                            <div class="alert alert-warning mb-0">Aucun moyen de paiement n'est disponible pour le moment. Contactez KalanNet.</div>
                        @endif
                    </div>
                </div>

                {{-- 4. Envoyer la preuve --}}
                <div class="carousel-item">
                    <div class="etapes-paiement-contenu">
                        <h5 class="fw-bold">4. Envoyez la preuve dans le formulaire</h5>
                        <ol class="etapes-paiement-liste">
                            <li><strong>Canal de transfert</strong> : celui que vous avez utilisé{{ $canauxDepot ? ' (' . implode(', ', array_column($canauxDepot, 'libelle')) . ')' : '' }}.</li>
                            <li><strong>Référence transfert</strong> : l'ID du message de confirmation.</li>
                            <li><strong>Preuve photo</strong> : une capture d'écran du message de confirmation (obligatoire).</li>
                            <li>Cliquez sur <strong>Envoyer la demande</strong>.</li>
                        </ol>
                        <div class="etapes-paiement-exemple">
                            <div class="small text-muted mb-1"><i class="bi bi-chat-square-text me-1"></i>Exemple de message reçu : l'ID est la référence à saisir.</div>
                            <div class="fst-italic small">« Votre transfert de {{ $totalExemple !== null ? number_format($totalExemple, 0, ',', ' ') : '…' }} FCFA vers le {{ $premierCanal['valeur'] ?? '…' }} a réussi. Frais : … FCFA. <strong>ID : PP260906.2033.A62527</strong>. »</div>
                        </div>
                    </div>
                </div>

                {{-- 5. Validation --}}
                <div class="carousel-item">
                    <div class="etapes-paiement-contenu">
                        <h5 class="fw-bold">5. Attendez la validation</h5>
                        <ul class="etapes-paiement-liste">
                            <li>Votre demande apparaît dans l'historique avec le statut <strong>« En attente »</strong>.</li>
                            <li>L'équipe KalanNet vérifie le transfert et valide la demande : la date de validité de votre abonnement est prolongée automatiquement.</li>
                            @if($premierPaiement)
                                <li>Vos frais d'adhésion sont alors réglés pour de bon : les prochains renouvellements ne compteront que l'abonnement.</li>
                            @endif
                            <li>Si l'abonnement avait expiré, l'accès complet à KalanNet revient dès la validation, sans autre action de votre part.</li>
                        </ul>
                    </div>
                </div>
            </div>
        </div>

        <div class="d-flex justify-content-between align-items-center py-2">
            <button type="button" class="btn btn-light btn-sm" data-bs-target="#etapesPaiementCarousel" data-bs-slide="prev"><i class="bi bi-chevron-left"></i> Précédent</button>
            <span class="small text-muted etapes-paiement-position">Étape 1 sur {{ count($etapes) }}</span>
            <button type="button" class="btn btn-primary btn-sm" data-bs-target="#etapesPaiementCarousel" data-bs-slide="next">Suivant <i class="bi bi-chevron-right"></i></button>
        </div>
    </div>
</div>

@once
    <style>
        .etapes-paiement-onglet { border: 1px solid var(--bs-border-color, #dee2e6); background: #fff; color: #495057; display: inline-flex; align-items: center; gap: 6px; }
        .etapes-paiement-onglet.active { background: var(--theme-accent, #14532d); border-color: var(--theme-accent, #14532d); color: #fff; }
        .etapes-paiement-numero { display: inline-flex; align-items: center; justify-content: center; width: 20px; height: 20px; border-radius: 50%; background: rgba(0,0,0,.08); font-size: .75rem; font-weight: 700; }
        .etapes-paiement-onglet.active .etapes-paiement-numero { background: rgba(255,255,255,.25); }
        .etapes-paiement-contenu { min-height: 230px; padding: 4px 2px; }
        .etapes-paiement-calcul { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; }
        .etapes-paiement-bloc { border: 1px solid var(--bs-border-color, #dee2e6); border-radius: 10px; padding: 10px 16px; background: #f8f9fa; }
        .etapes-paiement-bloc.total { background: #fff3cd; border-color: #ffe08a; }
        .etapes-paiement-signe { font-size: 1.5rem; font-weight: 700; color: var(--theme-accent, #14532d); }
        .etapes-paiement-liste { padding-left: 1.2rem; margin-bottom: 0; }
        .etapes-paiement-liste li { margin-bottom: 6px; }
        .etapes-paiement-numero-depot { border: 1px solid var(--bs-border-color, #dee2e6); border-radius: 10px; padding: 10px 18px; background: #f8f9fa; }
        .etapes-paiement-qr { border: 1px solid var(--bs-border-color, #dee2e6); border-radius: 10px; padding: 10px; background: #fff; }
        .etapes-paiement-qr { max-width: 300px; }
        .etapes-paiement-qr-agrandir { border: 0; padding: 12px; background: #fff; border-radius: 8px; cursor: zoom-in; display: block; margin: 0 auto; }
        .etapes-paiement-qr-agrandir img { width: min(240px, 70vw); height: auto; aspect-ratio: 1; object-fit: contain; display: block; }
        /* Plein écran : fond blanc, code le plus grand possible, pour un scan facile depuis un autre téléphone. */
        .qr-plein-ecran { position: fixed; inset: 0; z-index: 2000; background: #fff; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 14px; padding: 16px; }
        .qr-plein-ecran img { width: min(88vw, 72vh); height: min(88vw, 72vh); object-fit: contain; image-rendering: crisp-edges; }
        .qr-plein-ecran .qr-plein-ecran-texte { font-size: 1.05rem; font-weight: 600; color: #111827; text-align: center; }
        .etapes-paiement-exemple { border: 1px dashed var(--bs-border-color, #dee2e6); border-radius: 10px; padding: 10px 14px; background: #f8f9fa; margin-top: 12px; max-width: 520px; }
    </style>
    <script>
        // Code QR de paiement en plein écran (fond blanc, très grand), fermé par le bouton, Échap ou un toucher.
        document.addEventListener('click', function (event) {
            const bouton = event.target.closest('[data-qr-agrandir]');
            if (!bouton) return;
            event.preventDefault();
            const fond = document.createElement('div');
            fond.className = 'qr-plein-ecran';
            fond.setAttribute('role', 'dialog');
            fond.setAttribute('aria-modal', 'true');
            const image = document.createElement('img');
            image.src = bouton.dataset.qrSrc;
            image.alt = 'Code QR ' + bouton.dataset.qrLibelle;
            const texte = document.createElement('div');
            texte.className = 'qr-plein-ecran-texte';
            texte.textContent = 'Scannez ce code avec l\'application ' + bouton.dataset.qrLibelle + ' de votre téléphone.';
            const fermer = document.createElement('button');
            fermer.type = 'button';
            fermer.className = 'btn btn-dark px-4';
            fermer.innerHTML = '<i class="bi bi-x-lg me-1"></i>Fermer';
            fond.append(image, texte, fermer);
            const fin = function () { fond.remove(); document.removeEventListener('keydown', echap, true); };
            const echap = function (e) { if (e.key === 'Escape') { e.stopPropagation(); fin(); } };
            fond.addEventListener('click', fin);
            document.addEventListener('keydown', echap, true);
            document.body.appendChild(fond);
            fermer.focus();
        });

        document.addEventListener('DOMContentLoaded', function () {
            const carousel = document.getElementById('etapesPaiementCarousel');
            if (!carousel) return;
            const onglets = document.querySelectorAll('.etapes-paiement-onglet');
            const position = document.querySelector('.etapes-paiement-position');
            // Onglet actif et « Étape n sur 5 » suivent l'étape affichée.
            carousel.addEventListener('slid.bs.carousel', function (event) {
                onglets.forEach(function (onglet, i) {
                    onglet.classList.toggle('active', i === event.to);
                    if (i === event.to) { onglet.setAttribute('aria-current', 'true'); } else { onglet.removeAttribute('aria-current'); }
                });
                if (position) position.textContent = 'Étape ' + (event.to + 1) + ' sur ' + onglets.length;
            });
        });
    </script>
@endonce
