{{--
    Avis de satisfaction : proposé juste après une action réussie (voir App\Support\Satisfaction::aProposer),
    jamais par-dessus une autre fenêtre, jamais pendant une saisie.
--}}
@php
    use App\Support\Satisfaction;
@endphp
<div class="modal fade" id="satisfactionModal" tabindex="-1" aria-labelledby="satisfactionTitre" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content satisfaction-carte border-0">
            {{-- En-tête coloré, commun aux trois étapes --}}
            <div class="satisfaction-bandeau">
                <button type="button" class="btn-close btn-close-white satisfaction-fermer" data-satisfaction-plus-tard aria-label="{{ __('satisfaction.fermer') }}"></button>
                <div class="satisfaction-marque">
                    <img src="{{ asset('assets/images/kalannet-logo.svg') }}" alt="" width="22" height="22">
                    <span>KalanNet</span>
                </div>
                <div class="satisfaction-icone"><i class="bi bi-emoji-smile-fill" data-icone-bandeau></i></div>
                <h5 class="fw-bold mb-1" id="satisfactionTitre" dir="auto">{{ __('satisfaction.titre') }}</h5>
                <p class="mb-0 satisfaction-intro" dir="auto">{{ __('satisfaction.intro') }}</p>
                <div class="satisfaction-progression" aria-hidden="true"><span class="actif"></span><span></span><span></span></div>
            </div>

            <div class="satisfaction-corps">
                {{-- Étape 1 : la note --}}
                <div class="satisfaction-etape" data-etape="1">
                    <div class="satisfaction-consigne" dir="auto">{{ __('satisfaction.consigne') }}</div>
                    <div class="satisfaction-notes" role="radiogroup" aria-label="{{ __('satisfaction.votre_note') }}">
                        @foreach(__('satisfaction.notes') as $note => $libelle)
                            <button type="button" class="satisfaction-note" data-note="{{ $note }}" role="radio" aria-checked="false" title="{{ $libelle }}">
                                <span class="satisfaction-visage">{{ ['😞', '🙁', '😐', '🙂', '😍'][$note - 1] }}</span>
                                <span class="satisfaction-libelle" dir="auto">{{ $libelle }}</span>
                            </button>
                        @endforeach
                    </div>
                    <div class="satisfaction-rassurer" dir="auto"><i class="bi bi-stopwatch me-1"></i>{{ __('satisfaction.duree') }}</div>
                    <div class="d-flex justify-content-between mt-2 small">
                        <button type="button" class="btn btn-link btn-sm text-muted p-0" data-satisfaction-jamais>{{ __('satisfaction.ne_plus_demander') }}</button>
                        <button type="button" class="btn btn-link btn-sm text-muted p-0" data-satisfaction-plus-tard>{{ __('satisfaction.plus_tard') }}</button>
                    </div>
                </div>

                {{-- Étape 2 : détails selon la note --}}
                <div class="satisfaction-etape d-none" data-etape="2">
                    <div class="satisfaction-choisie mb-3" dir="auto"></div>
                    <h6 class="fw-bold mb-2" dir="auto" data-question-positive>{{ __('satisfaction.question_positive') }}</h6>
                    <h6 class="fw-bold mb-2 d-none" dir="auto" data-question-negative>{{ __('satisfaction.question_negative') }}</h6>
                    @php
                        $icones = ['facile' => 'hand-thumbs-up', 'temps' => 'lightning-charge', 'bulletins' => 'journal-text', 'finances' => 'cash-coin',
                            'mobile' => 'phone', 'assistance' => 'headset', 'lent' => 'hourglass-split', 'difficile' => 'question-circle',
                            'manque' => 'puzzle', 'erreurs' => 'bug', 'affichage' => 'tablet', 'assistance_lente' => 'clock-history'];
                    @endphp
                    <div class="satisfaction-points mb-3" data-points-positifs>
                        @foreach(array_keys(Satisfaction::POINTS_FORTS) as $cle)
                            <button type="button" dir="auto" class="satisfaction-point" data-point="{{ $cle }}"><i class="bi bi-{{ $icones[$cle] ?? 'check2' }}"></i>{{ __('satisfaction.points.'.$cle) }}</button>
                        @endforeach
                    </div>
                    <div class="satisfaction-points mb-3 d-none" data-points-negatifs>
                        @foreach(array_keys(Satisfaction::POINTS_FAIBLES) as $cle)
                            <button type="button" dir="auto" class="satisfaction-point" data-point="{{ $cle }}"><i class="bi bi-{{ $icones[$cle] ?? 'dot' }}"></i>{{ __('satisfaction.points.'.$cle) }}</button>
                        @endforeach
                    </div>
                    <textarea dir="auto" class="form-control satisfaction-commentaire mb-2" rows="3" maxlength="1000" data-commentaire placeholder="{{ __('satisfaction.commentaire') }}"></textarea>
                    <div class="form-check small mb-3 d-none satisfaction-accord" data-accord-bloc>
                        <input class="form-check-input" type="checkbox" id="satisfactionAccord" data-accord>
                        <label class="form-check-label" for="satisfactionAccord" dir="auto">
                            {{ __('satisfaction.accord') }}
                        </label>
                    </div>
                    <div class="d-flex justify-content-between align-items-center">
                        <button type="button" class="btn btn-link btn-sm text-muted p-0" data-retour><i class="bi bi-arrow-left-short"></i>{{ __('satisfaction.changer_note') }}</button>
                        <button type="button" class="btn satisfaction-envoyer" data-envoyer><i class="bi bi-check2-circle me-1"></i>{{ __('satisfaction.envoyer') }}</button>
                    </div>
                </div>

                {{-- Étape 3 : merci --}}
                <div class="satisfaction-etape d-none text-center" data-etape="3">
                    <div class="satisfaction-merci-icone"><i class="bi bi-check-lg"></i></div>
                    <h5 class="fw-bold mb-1" dir="auto">{{ __('satisfaction.merci_titre') }}</h5>
                    <p class="text-muted mb-1" dir="auto" data-merci>{{ __('satisfaction.merci') }}</p>
                    <p class="small text-muted mb-0" dir="auto"><i class="bi bi-people-fill me-1"></i>{{ __('satisfaction.equipe') }}</p>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
    .satisfaction-carte { border-radius: 20px; overflow: hidden; box-shadow: 0 28px 70px rgba(15, 23, 42, .32); }
    .satisfaction-bandeau { position: relative; text-align: center; color: #fff; padding: 18px 26px 16px;
        background: linear-gradient(135deg, var(--theme-accent, #831843) 0%, color-mix(in srgb, var(--theme-accent, #831843) 70%, #1e1b4b) 100%); }
    .satisfaction-bandeau::after { content: ''; position: absolute; inset: 0; pointer-events: none;
        background: radial-gradient(circle at 85% -10%, rgba(255,255,255,.22), transparent 45%), radial-gradient(circle at 0% 110%, rgba(255,255,255,.12), transparent 40%); }
    .satisfaction-fermer { position: absolute; top: 14px; inset-inline-end: 14px; z-index: 1; opacity: .85; }
    .satisfaction-marque { display: inline-flex; align-items: center; gap: 6px; font-size: .72rem; font-weight: 700; letter-spacing: .08em; text-transform: uppercase;
        background: rgba(255,255,255,.16); border-radius: 999px; padding: 3px 10px 3px 4px; margin-bottom: 10px; }
    .satisfaction-marque img { background: #fff; border-radius: 50%; padding: 2px; }
    .satisfaction-icone { width: 56px; height: 56px; margin: 0 auto 8px; border-radius: 50%; display: flex; align-items: center; justify-content: center;
        font-size: 1.6rem; color: var(--theme-accent, #831843); background: #fff; box-shadow: 0 8px 20px rgba(0,0,0,.18); }
    .satisfaction-intro { font-size: .86rem; opacity: .92; }
    .satisfaction-progression { display: flex; justify-content: center; gap: 6px; margin-top: 12px; }
    .satisfaction-progression span { width: 22px; height: 5px; border-radius: 3px; background: rgba(255,255,255,.35); transition: background .2s, width .2s; }
    .satisfaction-progression span.actif { background: #fff; width: 34px; }
    .satisfaction-corps { padding: 20px 24px 18px; background: var(--bg-card, #fff); }
    .satisfaction-etape { text-align: center; animation: satisfactionEntree .25s ease-out; }
    .satisfaction-etape[data-etape="2"] { text-align: start; }
    @keyframes satisfactionEntree { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: none; } }
    .satisfaction-consigne { font-weight: 700; margin-bottom: 12px; }
    .satisfaction-notes { display: grid; grid-template-columns: repeat(5, 1fr); gap: 8px; }
    .satisfaction-note { --humeur: #6b7280; border: 2px solid var(--border-color, #e5e7eb); background: var(--bg-card, #fff); border-radius: 14px; padding: 12px 2px 9px;
        display: flex; flex-direction: column; align-items: center; gap: 6px; transition: transform .15s, border-color .15s, background .15s, box-shadow .15s; min-height: 84px; }
    .satisfaction-note[data-note="1"] { --humeur: #dc2626; } .satisfaction-note[data-note="2"] { --humeur: #ea580c; }
    .satisfaction-note[data-note="3"] { --humeur: #ca8a04; } .satisfaction-note[data-note="4"] { --humeur: #16a34a; } .satisfaction-note[data-note="5"] { --humeur: #059669; }
    .satisfaction-note:hover, .satisfaction-note:focus-visible, .satisfaction-note[aria-checked="true"] { transform: translateY(-3px); border-color: var(--humeur); outline: none;
        background: color-mix(in srgb, var(--humeur) 9%, var(--bg-card, #fff)); box-shadow: 0 8px 18px color-mix(in srgb, var(--humeur) 22%, transparent); }
    .satisfaction-note:hover .satisfaction-visage { transform: scale(1.18); }
    .satisfaction-visage { font-size: 2rem; line-height: 1; transition: transform .15s; }
    .satisfaction-libelle { font-size: .7rem; font-weight: 700; color: var(--text-muted, #6b7280); line-height: 1.1; }
    .satisfaction-note:hover .satisfaction-libelle, .satisfaction-note[aria-checked="true"] .satisfaction-libelle { color: var(--humeur); }
    .satisfaction-rassurer { font-size: .78rem; color: var(--text-muted, #6b7280); margin-top: 14px; }
    .satisfaction-choisie { display: inline-flex; align-items: center; gap: 8px; font-weight: 700; border-radius: 999px; padding: 5px 14px 5px 6px;
        color: var(--humeur, #831843); background: color-mix(in srgb, var(--humeur, #831843) 11%, transparent); }
    .satisfaction-choisie .visage { font-size: 1.35rem; }
    .satisfaction-points { display: flex; flex-wrap: wrap; gap: 7px; }
    .satisfaction-point { display: inline-flex; align-items: center; gap: 6px; border: 1px solid var(--border-color, #d1d5db); background: var(--bg-card, #fff);
        border-radius: 999px; padding: 6px 13px; font-size: .82rem; min-height: 36px; transition: background .12s, border-color .12s, color .12s; }
    .satisfaction-point i { color: var(--theme-accent, #831843); }
    .satisfaction-point:hover { border-color: var(--theme-accent, #831843); }
    .satisfaction-point.actif { background: var(--theme-accent, #831843); color: var(--text-on-accent, #fff); border-color: var(--theme-accent, #831843); }
    .satisfaction-point.actif i { color: inherit; }
    .satisfaction-commentaire { border-radius: 12px; font-size: .9rem; }
    .satisfaction-accord { background: var(--accent-light, #fdf2f8); border-radius: 10px; padding: 8px 10px 8px 34px; }
    .satisfaction-envoyer { background: var(--theme-accent, #831843); color: var(--text-on-accent, #fff) !important; font-weight: 700; border-radius: 12px; padding: 9px 20px;
        box-shadow: 0 6px 16px color-mix(in srgb, var(--theme-accent, #831843) 35%, transparent); }
    .satisfaction-envoyer:hover { filter: brightness(1.08); }
    .satisfaction-merci-icone { width: 68px; height: 68px; margin: 4px auto 12px; border-radius: 50%; display: flex; align-items: center; justify-content: center;
        font-size: 2.2rem; color: #fff; background: #16a34a; box-shadow: 0 0 0 8px rgba(22,163,74,.15); animation: satisfactionPop .35s ease-out; }
    @keyframes satisfactionPop { from { transform: scale(.4); opacity: 0; } 70% { transform: scale(1.1); } to { transform: scale(1); opacity: 1; } }
    @media (max-width: 420px) { .satisfaction-libelle { display: none; } .satisfaction-note { min-height: 60px; } .satisfaction-corps { padding: 16px; } }
    @media (prefers-reduced-motion: reduce) { .satisfaction-etape, .satisfaction-merci-icone { animation: none; } }
</style>

<script>
    (function () {
        const el = document.getElementById('satisfactionModal');
        if (!el || typeof bootstrap === 'undefined') return;
        const modal = new bootstrap.Modal(el);
        const etat = { note: null, points: new Set(), envoye: false };
        const contexte = @json(Satisfaction::contexte());
        const libelles = @json(__('satisfaction.notes'));
        const textes = @json(__('satisfaction'));

        const etape = (n) => {
            el.querySelectorAll('.satisfaction-etape').forEach((e) => e.classList.toggle('d-none', e.dataset.etape !== String(n)));
            el.querySelectorAll('.satisfaction-progression span').forEach((p, i) => p.classList.toggle('actif', i < n));
            el.querySelector('[data-icone-bandeau]').className = 'bi ' + (n === 3 ? 'bi-heart-fill' : 'bi-emoji-smile-fill');
        };

        function envoyer(statut) {
            if (etat.envoye) return Promise.resolve();
            etat.envoye = true;
            const corps = { statut, contexte };
            if (statut === 'repondu') {
                corps.note = etat.note;
                corps.points = [...etat.points];
                corps.commentaire = el.querySelector('[data-commentaire]').value;
                corps.accord_publication = el.querySelector('[data-accord]').checked ? 1 : 0;
            }
            return fetch(@json(route('satisfaction.store')), {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @json(csrf_token()) },
                body: JSON.stringify(corps),
            }).catch(() => {});
        }

        el.querySelectorAll('.satisfaction-note').forEach((b) => b.addEventListener('click', () => {
            etat.note = Number(b.dataset.note);
            el.querySelectorAll('.satisfaction-note').forEach((x) => x.setAttribute('aria-checked', x === b ? 'true' : 'false'));
            const positif = etat.note >= 4;
            const choisie = el.querySelector('.satisfaction-choisie');
            choisie.style.setProperty('--humeur', getComputedStyle(b).getPropertyValue('--humeur'));
            choisie.innerHTML = '';
            const visage = document.createElement('span');
            visage.className = 'visage';
            visage.textContent = b.querySelector('.satisfaction-visage').textContent;
            choisie.append(visage, document.createTextNode(libelles[etat.note]));
            el.querySelector('[data-question-positive]').classList.toggle('d-none', !positif);
            el.querySelector('[data-question-negative]').classList.toggle('d-none', positif);
            el.querySelector('[data-points-positifs]').classList.toggle('d-none', !positif);
            el.querySelector('[data-points-negatifs]').classList.toggle('d-none', positif);
            el.querySelector('[data-accord-bloc]').classList.toggle('d-none', !positif);
            el.querySelector('[data-commentaire]').placeholder = positif ? textes.commentaire_positif : textes.commentaire_negatif;
            etat.points.clear();
            el.querySelectorAll('.satisfaction-point').forEach((p) => p.classList.remove('actif'));
            etape(2);
        }));
        el.querySelectorAll('.satisfaction-point').forEach((p) => p.addEventListener('click', () => {
            p.classList.toggle('actif');
            p.classList.contains('actif') ? etat.points.add(p.dataset.point) : etat.points.delete(p.dataset.point);
        }));
        el.querySelector('[data-retour]').addEventListener('click', () => etape(1));
        el.querySelector('[data-envoyer]').addEventListener('click', () => {
            envoyer('repondu');
            el.querySelector('[data-merci]').textContent = etat.note >= 4 ? textes.merci_positif : textes.merci_negatif;
            etape(3);
            setTimeout(() => modal.hide(), 2600);
        });
        el.querySelectorAll('[data-satisfaction-plus-tard]').forEach((b) => b.addEventListener('click', () => { envoyer('plus_tard'); modal.hide(); }));
        el.querySelector('[data-satisfaction-jamais]').addEventListener('click', () => { envoyer('jamais'); modal.hide(); });

        // Laisser lire le message de réussite, puis proposer — sauf si une autre fenêtre est ouverte ou qu'une saisie est en cours.
        let essais = 0;
        function proposer() {
            const occupe = document.querySelector('.modal.show') || document.querySelector('.swal2-container')
                || (document.activeElement && document.activeElement.matches('input, textarea, select, [contenteditable]'));
            if (occupe) {
                if (++essais < 10) setTimeout(proposer, 3000);
                return;
            }
            modal.show();
        }
        window.addEventListener('load', () => setTimeout(proposer, 2000));
    })();
</script>
