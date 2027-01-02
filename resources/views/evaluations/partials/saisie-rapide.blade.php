{{--
    Saisie rapide des notes : après les fiches de notes remplies au bic, toutes les matières d'une classe se saisissent
    à la suite (élèves dans l'ordre de la fiche). Étapes : classe -> année -> devoir ou composition et période -> notes.
    Voir App\Http\Controllers\SaisieRapideNotesController.
--}}
@php
    $anneeEnCours = \App\Models\AnneeScolaire::enCours((int) (session('idEcole') ?: auth()->user()->idEcole) ?: null)?->id_anneeScolaire;
    // Devoir d'abord, puis composition, puis les autres types de l'école.
    $typesNote = $notes->unique(fn ($n) => strtolower((string) $n->typeNote))
        ->sortBy(fn ($n) => [array_search(strtolower((string) $n->typeNote), ['devoir', 'composition'], true) === false ? 9 : array_search(strtolower((string) $n->typeNote), ['devoir', 'composition'], true), (string) $n->typeNote])->values();
@endphp
<div class="modal fade" id="saisieRapideModal" tabindex="-1" aria-labelledby="saisieRapideTitre" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-xl modal-dialog-scrollable modal-fullscreen-lg-down">
        <div class="modal-content border-0 saisie-rapide">
            <div class="modal-header saisie-rapide-entete">
                <div>
                    <h5 class="modal-title fw-bold" id="saisieRapideTitre"><i class="bi bi-lightning-charge-fill me-1"></i>Saisie rapide des notes</h5>
                    <div class="small opacity-75" data-sr-resume>Recopiez les fiches de notes remplies : toutes les matières à la suite.</div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-sr-fermer aria-label="Fermer"></button>
            </div>
            <div class="px-3 pt-3">
                <ol class="saisie-rapide-etapes" aria-label="Étapes">
                    <li data-sr-pastille="1" class="actif"><span>1</span>Classe</li>
                    <li data-sr-pastille="2"><span>2</span>Année</li>
                    <li data-sr-pastille="3"><span>3</span>Devoir ou composition</li>
                    <li data-sr-pastille="4"><span>4</span>Notes</li>
                </ol>
            </div>
            {{-- Étape 4 : bandeau d'avancement, hors de la zone qui défile pour rester toujours visible. --}}
            <div class="saisie-rapide-barre px-3 pt-2 d-none" data-sr-bandeau>
                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                    <span class="sr-pastille" data-sr-compteur>0 note</span>
                    <span class="sr-legende sr-etat-complete"><i class="bi bi-check-circle-fill"></i><b data-sr-nb="complete">0</b> complète(s)</span>
                    <span class="sr-legende sr-etat-encours"><i class="bi bi-hourglass-split"></i><b data-sr-nb="encours">0</b> en cours</span>
                    <span class="sr-legende sr-etat-vide"><i class="bi bi-circle"></i><b data-sr-nb="vide">0</b> à saisir</span>
                    <span class="sr-legende sr-etat-erreur d-none" data-sr-nb-erreurs-bloc><i class="bi bi-exclamation-triangle-fill"></i><b data-sr-nb="erreurs">0</b> à corriger</span>
                    <button type="button" class="btn btn-sm btn-primary ms-auto" data-sr-suite><i class="bi bi-skip-forward-fill me-1"></i>Matière suivante à saisir</button>
                </div>
                <div class="sr-progression sr-progression-generale mb-2" role="progressbar" aria-label="Notes saisies" aria-valuemin="0" aria-valuemax="100" data-sr-generale-aria><div data-sr-generale></div></div>
                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                    <div class="input-group input-group-sm sr-filtre">
                        <span class="input-group-text"><i class="bi bi-search"></i></span>
                        <input type="search" class="form-control" data-sr-filtre placeholder="Filtrer : matière, élève ou enseignant" aria-label="Filtrer les matières et les élèves" autocomplete="off">
                    </div>
                    <select class="form-select form-select-sm sr-filtre-etat" data-sr-filtre-etat aria-label="Afficher">
                        <option value="">Toutes les matières</option>
                        <option value="a-faire">À saisir ou en cours</option>
                        <option value="erreurs">Avec des notes à corriger</option>
                    </select>
                    <span class="small text-muted d-none" data-sr-filtre-resultat></span>
                </div>
                <div class="d-flex flex-wrap gap-1" data-sr-sommaire></div>
                <div class="d-flex flex-wrap align-items-center gap-3 mt-2">
                    <span class="small text-muted"><i class="bi bi-keyboard me-1"></i>Entrée ou ↓ : élève suivant · ↑ : précédent · virgule ou point acceptés</span>
                    <div class="form-check form-switch small mb-0">
                        <input class="form-check-input" type="checkbox" id="sr_auto_suivant" data-auto-suivant checked>
                        <label class="form-check-label" for="sr_auto_suivant">Passer seul à l'élève suivant dès que la note est complète</label>
                    </div>
                    <span class="small text-muted ms-auto" data-sr-auto aria-live="polite"><i class="bi bi-cloud-check me-1"></i>Enregistrement automatique des notes</span>
                </div>
            </div>
            <div class="modal-body">
                {{-- Étape 1 : classe --}}
                <div data-sr-etape="1">
                    <label class="form-label fw-bold" for="sr_classe">Quelle classe voulez-vous saisir ?</label>
                    <select id="sr_classe" class="form-select form-select-lg" data-sans-recherche>
                        <option value="">Choisir la classe</option>
                        @foreach($classes as $classe)
                            <option value="{{ $classe->id_classe }}" data-ordre="{{ $classe->ordreEnseignement }}" data-trimestre-f1="{{ \App\Support\TrimestreFondamental1::concerne($classe) ? 1 : 0 }}">{{ $classe->nom_classe }}</option>
                        @endforeach
                    </select>
                </div>

                {{-- Étape 2 : année --}}
                <div data-sr-etape="2" class="d-none">
                    <label class="form-label fw-bold" for="sr_annee">Année scolaire</label>
                    <select id="sr_annee" class="form-select form-select-lg" data-sans-recherche>
                        @foreach($annees as $annee)
                            <option value="{{ $annee->id_anneeScolaire }}" @selected((int) $annee->id_anneeScolaire === (int) $anneeEnCours)>{{ $annee->annee }}</option>
                        @endforeach
                    </select>
                </div>

                {{-- Étape 3 : devoir ou composition, période --}}
                <div data-sr-etape="3" class="d-none">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-bold d-block">Que saisissez-vous ?</label>
                            <div class="d-flex flex-wrap gap-2" role="radiogroup">
                                @foreach($typesNote as $type)
                                    <input type="radio" class="btn-check" name="sr_type" id="sr_type_{{ $type->id_note }}" value="{{ $type->id_note }}" data-devoir="{{ strtolower((string) $type->typeNote) === 'devoir' || in_array(strtolower((string) $type->codeNote), ['dv', 'devoir'], true) ? '1' : '0' }}" @checked($loop->first)>
                                    <label class="btn btn-outline-primary btn-lg" for="sr_type_{{ $type->id_note }}">{{ ucfirst(strtolower((string) $type->typeNote)) }} <small class="opacity-75">/ {{ rtrim(rtrim(number_format((float) ($type->valeur ?: 20), 2, ',', ''), '0'), ',') }}</small></label>
                                @endforeach
                            </div>
                        </div>
                        <div class="col-md-3" data-sr-bloc-rang>
                            <label class="form-label fw-bold" for="sr_rang">Quel devoir ?</label>
                            <select id="sr_rang" class="form-select" data-sans-recherche>
                                @foreach([1, 2, 3, 4, 5] as $r)
                                    <option value="{{ $r }}">Devoir {{ $r }}</option>
                                @endforeach
                            </select>
                            <div class="form-text">Comme les colonnes de la fiche.</div>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-bold" for="sr_periode">Période</label>
                            <select id="sr_periode" class="form-select" data-sans-recherche>
                                <option value="">Choisir</option>
                                @foreach($trimestres as $t)
                                    <option value="t{{ $t->id_trimestre }}" data-genre="t">{{ $t->nom_trimestre }}</option>
                                @endforeach
                                @foreach($moisOptions as $num => $libelle)
                                    <option value="m{{ $num }}" data-genre="m">{{ $libelle }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-bold" for="sr_date">Date (si l'évaluation est créée)</label>
                            <input type="date" id="sr_date" class="form-control" value="{{ now()->toDateString() }}">
                        </div>
                    </div>
                    <div class="alert alert-light border mt-3 mb-0 small">
                        <i class="bi bi-info-circle me-1"></i>Si ce devoir (ou cette composition) existe déjà pour une matière, ses notes s'affichent et peuvent être complétées ou corrigées. Sinon, l'évaluation est créée à l'enregistrement. Une matière laissée vide n'est pas touchée.
                    </div>
                </div>

                {{-- Étape 4 : notes de toutes les matières, à la suite --}}
                <div data-sr-etape="4" class="d-none">
                    <div data-sr-grille></div>
                </div>
            </div>
            <div class="modal-footer justify-content-between">
                <button type="button" class="btn btn-light" data-sr-precedent><i class="bi bi-arrow-left me-1"></i>Précédent</button>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-primary px-4" data-sr-suivant>Suivant<i class="bi bi-arrow-right ms-1"></i></button>
                    <button type="button" class="btn btn-success px-4 d-none" data-sr-enregistrer title="Les notes s'enregistrent seules ; ce bouton envoie les dernières et ferme la saisie"><i class="bi bi-check2-circle me-1"></i>Terminer</button>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
    .saisie-rapide-entete { background: var(--theme-accent, #146c43); color: var(--text-on-accent, #fff); }
    .saisie-rapide-etapes { display: flex; gap: 6px; list-style: none; padding: 0; margin: 0; flex-wrap: wrap; }
    .saisie-rapide-etapes li { flex: 1 1 140px; display: flex; align-items: center; gap: 8px; padding: 8px 10px; border-radius: 10px; background: var(--bs-tertiary-bg, #f3f4f6); font-size: .85rem; font-weight: 600; color: var(--text-muted, #6b7280); }
    .saisie-rapide-etapes li span { width: 24px; height: 24px; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; background: #fff; border: 1px solid currentColor; font-size: .78rem; }
    .saisie-rapide-etapes li.actif { background: var(--theme-accent, #146c43); color: var(--text-on-accent, #fff); }
    .saisie-rapide-etapes li.actif span { color: var(--theme-accent, #146c43); border-color: #fff; }
    .saisie-rapide-etapes li.fait span { background: var(--theme-accent, #146c43); color: #fff; }
    .sr-pastille { display: inline-flex; align-items: center; gap: 4px; border-radius: 999px; padding: 3px 10px; font-size: .76rem; font-weight: 700; border: 1px solid #d1d5db; background: #fff; color: #374151; }
    .sr-pastille.ok { background: #dcfce7; border-color: #86efac; color: #166534; }
    .sr-pastille.partiel { background: #fef9c3; border-color: #fde047; color: #854d0e; }
    .sr-pastille.info { background: #e0f2fe; border-color: #7dd3fc; color: #075985; }
    .saisie-rapide-etapes li.fait { color: var(--theme-accent, #146c43); }
    .saisie-rapide-matiere { border: 1px solid var(--border-color, #e5e7eb); border-inline-start-width: 6px; border-radius: 12px; margin-bottom: 18px; overflow: hidden; transition: border-color .2s; }
    /* Trois états bien distincts : complète (vert plein), en cours (orangé), rien de saisi (gris, pointillés). */
    .sr-etat-complete { --sr-fond: #16a34a; --sr-texte: #fff; --sr-clair: #dcfce7; --sr-bord: #16a34a; }
    .sr-etat-encours { --sr-fond: #f59e0b; --sr-texte: #1f2937; --sr-clair: #fef3c7; --sr-bord: #f59e0b; }
    .sr-etat-vide { --sr-fond: #fff; --sr-texte: #4b5563; --sr-clair: #f9fafb; --sr-bord: #9ca3af; }
    .saisie-rapide-matiere.sr-etat-complete, .saisie-rapide-matiere.sr-etat-encours, .saisie-rapide-matiere.sr-etat-vide { border-color: var(--sr-bord); }
    .saisie-rapide-matiere.sr-etat-vide { border-style: dashed; }
    .saisie-rapide-matiere[class*="sr-etat"] > header { background: var(--sr-clair); }
    .sr-etat-libelle { display: inline-flex; align-items: center; gap: 5px; border-radius: 999px; padding: 3px 11px; font-size: .78rem; font-weight: 800; background: var(--sr-fond); color: var(--sr-texte); border: 1px solid var(--sr-bord); }
    .sr-etat-vide .sr-etat-libelle { border-style: dashed; }
    .sr-progression { height: 4px; background: #e5e7eb; }
    .sr-progression > div { height: 100%; width: 0; background: var(--sr-bord, #16a34a); transition: width .2s; }
    .sr-matiere-lien { display: inline-flex; align-items: center; gap: 5px; border-radius: 8px; padding: 4px 10px; font-size: .8rem; font-weight: 700; text-decoration: none; background: var(--sr-fond); color: var(--sr-texte) !important; border: 1.5px solid var(--sr-bord); }
    .sr-matiere-lien.sr-etat-vide { border-style: dashed; }
    .sr-matiere-lien small { font-weight: 600; opacity: .85; }
    .sr-matiere-lien:hover { filter: brightness(.95); }
    .sr-legende { display: inline-flex; align-items: center; gap: 4px; font-size: .8rem; font-weight: 600; color: #374151; }
    .sr-legende i { color: var(--sr-bord); }
    .sr-legende.sr-etat-vide i { color: #9ca3af; }
    .saisie-rapide-matiere > header { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; padding: 10px 14px; background: var(--bs-tertiary-bg, #f8fafc); border-bottom: 1px solid var(--border-color, #e5e7eb); }
    .saisie-rapide-matiere table { margin: 0; }
    .saisie-rapide-matiere td, .saisie-rapide-matiere th { padding: 4px 10px; vertical-align: middle; }
    .saisie-rapide-note { width: 110px; text-align: center; font-weight: 700; font-size: 1.05rem; }
    #saisieRapideModal .saisie-rapide-note.is-invalid, #saisieRapideModal .saisie-rapide-note.is-invalid:focus { background: #fee2e2 !important; border: 2px solid #dc2626 !important; color: #b91c1c !important; }
    .saisie-rapide-note:focus { box-shadow: 0 0 0 .2rem rgba(37, 99, 235, .25); }
    tr:has(.saisie-rapide-note:focus) { background: rgba(37, 99, 235, .06); }
    .saisie-rapide-barre { background: var(--bg-card, #fff); border-bottom: 1px solid var(--border-color, #e5e7eb); padding-bottom: 8px; }
    .sr-progression-generale { height: 8px; border-radius: 999px; overflow: hidden; }
    .sr-progression-generale > div { background: #16a34a; }
    .sr-legende.sr-etat-erreur { color: #b91c1c; }
    .sr-legende.sr-etat-erreur i { color: #dc2626; }
    .sr-filtre { max-width: 320px; }
    .sr-filtre-etat { max-width: 230px; }
    .sr-cache { display: none !important; }
    .sr-aide-note { display: block; margin-top: 3px; font-size: .78rem; font-weight: 600; color: #b91c1c; line-height: 1.25; text-align: start; }
    .sr-aide-note button { font-size: .78rem; padding: 0 6px; }
</style>

@push('scripts')
@include('evaluations.partials.aide-sur-dix')
@include('partials.saisie-suivante')
<script>
(function () {
    const modal = document.getElementById('saisieRapideModal');
    if (!modal || typeof bootstrap === 'undefined') return;
    const fenetre = bootstrap.Modal.getOrCreateInstance(modal);
    const $ = (s) => modal.querySelector(s);
    const urlCharger = @json(route('evaluations.saisie-rapide.charger'));
    const urlEnregistrer = @json(route('evaluations.saisie-rapide.enregistrer'));
    let etape = 1, sur = 20, modifie = false, chargee = '';

    // Saisie gardée sur cet ordinateur (« Fermer et garder ma saisie ») : par compte, par classe, devoir et période,
    // reprise à la réouverture même après un rechargement de la page, effacée à l'enregistrement. 14 jours au plus.
    const CLE_BROUILLONS = 'kalannet_saisie_rapide_' + @json((int) auth()->id());
    const DUREE_BROUILLON = 14 * 24 * 3600 * 1000;
    function brouillons() {
        try {
            const tous = JSON.parse(localStorage.getItem(CLE_BROUILLONS) || '{}');
            Object.keys(tous).forEach((k) => { if (!tous[k]?.date || Date.now() - tous[k].date > DUREE_BROUILLON) delete tous[k]; });
            return tous;
        } catch { return {}; }
    }
    function ecrireBrouillons(tous) {
        try {
            if (Object.keys(tous).length) localStorage.setItem(CLE_BROUILLONS, JSON.stringify(tous));
            else localStorage.removeItem(CLE_BROUILLONS);
        } catch { /* stockage plein ou interdit : la saisie reste seulement dans la page */ }
    }
    function garderBrouillon() {
        if (!chargee) return;
        const valeurs = {};
        modal.querySelectorAll('.saisie-rapide-note').forEach((c) => { if (c.value.trim() !== '') (valeurs[c.dataset.matiere] ??= {})[c.dataset.eleve] = c.value.trim(); });
        const tous = brouillons();
        tous[chargee] = { date: Date.now(), valeurs };
        ecrireBrouillons(tous);
    }
    function oublierBrouillon(cle) {
        const tous = brouillons();
        delete tous[cle || chargee];
        ecrireBrouillons(tous);
    }
    // Remet dans la grille les notes gardées : elles remplacent celles du serveur, comme avant la fermeture.
    function reprendreBrouillon(cle) {
        const b = brouillons()[cle];
        if (!b) return;
        let n = 0;
        modal.querySelectorAll('.saisie-rapide-note').forEach((c) => {
            const v = b.valeurs?.[c.dataset.matiere]?.[c.dataset.eleve];
            if (v !== undefined && v !== c.value && !c.readOnly) { c.value = v; n++; }
        });
        if (!n) return;
        modifie = true;
        const quand = new Date(b.date).toLocaleString('fr-FR', { dateStyle: 'short', timeStyle: 'short' });
        const bandeau = document.createElement('div');
        bandeau.className = 'alert alert-info d-flex flex-wrap align-items-center gap-2 small';
        bandeau.innerHTML = `<i class="bi bi-clock-history"></i><span>Saisie reprise : ${n} note(s) gardée(s) le ${quand}, pas encore enregistrée(s).</span>`;
        $('[data-sr-grille]').prepend(bandeau);
    }

    const typeChoisi = () => modal.querySelector('input[name="sr_type"]:checked');
    const choix = () => ({
        id_classe: $('#sr_classe').value,
        id_annee_scolaire: $('#sr_annee').value,
        id_note: typeChoisi()?.value || '',
        periode: $('#sr_periode').value,
        rang: typeChoisi()?.dataset.devoir === '1' ? $('#sr_rang').value : '',
    });

    // Périodes possibles selon la classe : mois au Fondamental I, trimestre ou mois au Fondamental II, trimestre ailleurs.
    function periodes() {
        const option = $('#sr_classe').selectedOptions[0];
        const ordre = option?.dataset.ordre || '';
        // Fondamental I : trimestre aussi en 6e année.
        const mois = ordre === 'fondamentale1' || ordre === 'fondamentale2', trimestre = ordre !== 'fondamentale1' || option?.dataset.trimestreF1 === '1';
        $('#sr_periode').querySelectorAll('option[data-genre]').forEach((o) => {
            const ok = o.dataset.genre === 'm' ? mois : trimestre;
            o.hidden = !ok; o.disabled = !ok;
            if (!ok && o.selected) $('#sr_periode').value = '';
        });
    }
    function rang() { $('[data-sr-bloc-rang]').classList.toggle('d-none', typeChoisi()?.dataset.devoir !== '1'); }

    function afficher(n) {
        etape = n;
        modal.querySelectorAll('[data-sr-etape]').forEach((e) => e.classList.toggle('d-none', e.dataset.srEtape !== String(n)));
        modal.querySelectorAll('[data-sr-pastille]').forEach((p) => {
            const i = Number(p.dataset.srPastille);
            p.classList.toggle('actif', i === n); p.classList.toggle('fait', i < n);
        });
        $('[data-sr-precedent]').classList.toggle('invisible', n === 1);
        $('[data-sr-suivant]').classList.toggle('d-none', n === 4);
        $('[data-sr-enregistrer]').classList.toggle('d-none', n !== 4);
        $('[data-sr-bandeau]').classList.toggle('d-none', n !== 4);
        const premier = modal.querySelector(`[data-sr-etape="${n}"] select, [data-sr-etape="${n}"] .saisie-rapide-note`);
        setTimeout(() => premier?.focus(), 150);
    }

    // Question oui / non en SweetAlert (repli sur confirm si SweetAlert n'est pas chargé).
    function confirmer(titre, texte, oui) {
        if (typeof Swal === 'undefined') return Promise.resolve(confirm(titre + '\n' + texte));
        return Swal.fire({
            target: modal, // dans la fenêtre de saisie : le clavier y reste utilisable
            icon: 'warning', title: titre, text: texte, showCancelButton: true, reverseButtons: true, focusCancel: true,
            confirmButtonText: oui, cancelButtonText: 'Continuer la saisie', confirmButtonColor: '#dc2626',
        }).then((r) => r.isConfirmed);
    }

    function erreur(texte) {
        if (typeof Swal !== 'undefined') Swal.fire({ icon: 'warning', text: texte, confirmButtonText: 'OK' });
        else alert(texte);
    }

    function compter() {
        const champs = [...modal.querySelectorAll('.saisie-rapide-note')];
        const remplis = champs.filter((c) => c.value.trim() !== '').length;
        $('[data-sr-compteur]').textContent = `${remplis} / ${champs.length} note(s) saisie(s)`;
        $('[data-sr-compteur]').className = 'sr-pastille ' + (remplis === 0 ? '' : remplis === champs.length ? 'ok' : 'partiel');
        const pourcent = champs.length ? Math.round(100 * remplis / champs.length) : 0;
        $('[data-sr-generale]').style.width = pourcent + '%';
        $('[data-sr-generale-aria]').setAttribute('aria-valuenow', pourcent);
        const erreurs = champs.filter((c) => c.classList.contains('is-invalid')).length;
        $('[data-sr-nb="erreurs"]').textContent = erreurs;
        $('[data-sr-nb-erreurs-bloc]').classList.toggle('d-none', erreurs === 0);
        const nb = { complete: 0, encours: 0, vide: 0 };
        const icones = { complete: 'bi-check-circle-fill', encours: 'bi-hourglass-split', vide: 'bi-circle' };
        const libelles = { complete: 'Complète', encours: 'En cours', vide: 'À saisir' };
        modal.querySelectorAll('[data-sr-matiere]').forEach((bloc) => {
            const c = [...bloc.querySelectorAll('.saisie-rapide-note')];
            const n = c.filter((x) => x.value.trim() !== '').length;
            const etat = n === 0 ? 'vide' : n === c.length ? 'complete' : 'encours';
            nb[etat]++;
            bloc.dataset.srEtat = etat;
            bloc.classList.remove('sr-etat-complete', 'sr-etat-encours', 'sr-etat-vide');
            bloc.classList.add('sr-etat-' + etat);
            bloc.querySelector('[data-sr-avancement]').innerHTML = `<span class="sr-etat-libelle"><i class="bi ${icones[etat]}"></i>${libelles[etat]} · ${n} / ${c.length}</span>`;
            bloc.querySelector('[data-sr-barre]').style.width = (c.length ? Math.round(100 * n / c.length) : 0) + '%';
            const lien = modal.querySelector(`[data-sr-lien="${bloc.dataset.srMatiere}"]`);
            if (lien) {
                lien.className = 'sr-matiere-lien sr-etat-' + etat;
                lien.querySelector('i').className = 'bi ' + icones[etat];
                lien.querySelector('small').textContent = etat === 'complete' ? '' : `${n}/${c.length}`;
                lien.title = `${libelles[etat]} : ${n} note(s) sur ${c.length}`;
            }
        });
        Object.entries(nb).forEach(([k, v]) => { const el = modal.querySelector(`[data-sr-nb="${k}"]`); if (el) el.textContent = v; });
        const suite = $('[data-sr-suite]');
        if (suite) suite.disabled = nb.encours + nb.vide === 0;
        if ($('[data-sr-filtre-etat]').value) filtrer();
    }

    const nombre = (n) => String(n).replace('.', ',');

    // Ce qui ne va pas dans la note tapée, et ce qu'il faut taper : affiché tout de suite sous la case.
    // Renvoie null si la note est bonne (ou vide), sinon { texte, proposition } (proposition = note probable).
    function probleme(brut) {
        const v = brut.trim().replace(/,/g, '.');
        if (v === '') return null;
        if (/^\d{1,3}(\.\d{1,2})?$/.test(v)) {
            const n = Number(v);
            if (n <= sur) return null;
            // 125 au lieu de 12,5, ou 155 au lieu de 15,5 : virgule oubliée.
            const sansVirgule = /^\d{3}$/.test(v) && n / 10 <= sur ? n / 10 : null;
            return {
                texte: `Trop grand : ${nombre(n)} dépasse ${nombre(sur)}. Tapez une note de 0 à ${nombre(sur)}.`,
                proposition: sansVirgule,
            };
        }
        if (/^-/.test(v)) return { texte: `Pas de note négative : tapez une note de 0 à ${nombre(sur)}.` };
        if (/^\d+\.\d{3,}$/.test(v)) return { texte: 'Deux chiffres au plus après la virgule, par exemple 12,25.' };
        if ((v.match(/\./g) || []).length > 1) return { texte: 'Une seule virgule, par exemple 12,5.' };
        return { texte: `Seulement des chiffres, par exemple 12 ou 12,5 (de 0 à ${nombre(sur)}).` };
    }

    const sansAccent = (t) => (t || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();

    // Filtre immédiat : à chaque lettre tapée, on ne garde que les matières (ou les élèves) qui correspondent.
    function filtrer() {
        const q = sansAccent($('[data-sr-filtre]').value.trim());
        const etatVoulu = $('[data-sr-filtre-etat]').value;
        let matieres = 0, eleves = 0;
        modal.querySelectorAll('[data-sr-matiere]').forEach((bloc) => {
            const entete = sansAccent(bloc.querySelector('header').textContent);
            const lignes = [...bloc.querySelectorAll('tbody tr')];
            const parEntete = !q || entete.includes(q);
            let visibles = 0;
            lignes.forEach((tr) => {
                const ok = parEntete || sansAccent(tr.cells[1]?.textContent).includes(q);
                tr.classList.toggle('sr-cache', !ok);
                if (ok) visibles++;
            });
            const etat = bloc.dataset.srEtat;
            const okEtat = !etatVoulu
                || (etatVoulu === 'a-faire' && etat !== 'complete')
                || (etatVoulu === 'erreurs' && bloc.querySelector('.saisie-rapide-note.is-invalid'));
            const montre = visibles > 0 && okEtat;
            bloc.classList.toggle('sr-cache', !montre);
            modal.querySelector(`[data-sr-lien="${bloc.dataset.srMatiere}"]`)?.classList.toggle('sr-cache', !montre);
            if (montre) { matieres++; eleves += visibles; }
        });
        const resultat = $('[data-sr-filtre-resultat]');
        const actif = q || etatVoulu;
        resultat.classList.toggle('d-none', !actif);
        resultat.textContent = matieres ? `${matieres} matière(s), ${eleves} ligne(s)` : 'Aucun résultat';
    }

    function valider(champ) {
        const p = probleme(champ.value);
        champ.classList.toggle('is-invalid', !!p);
        champ.title = p ? p.texte : '';
        let aide = champ.parentElement.querySelector('.sr-aide-note');
        if (!p) { aide?.remove(); return true; }
        if (!aide) {
            aide = document.createElement('span');
            aide.className = 'sr-aide-note';
            aide.setAttribute('role', 'alert');
            champ.after(aide);
        }
        aide.textContent = p.texte;
        if (p.proposition !== null && p.proposition !== undefined) {
            const b = document.createElement('button');
            b.type = 'button';
            b.className = 'btn btn-sm btn-outline-danger ms-1';
            b.textContent = `Vouliez-vous ${nombre(p.proposition)} ?`;
            b.addEventListener('click', () => {
                champ.value = nombre(p.proposition);
                modifie = true; valider(champ); compter();
                champ.focus(); champ.select();
            });
            aide.append(' ', b);
        }
        return false;
    }

    function texte(t) { const s = document.createElement('span'); s.textContent = t ?? ''; return s.innerHTML; }

    function grille(donnees) {
        sur = Number(donnees.sur) || 20;
        const type = typeChoisi()?.nextElementSibling?.childNodes[0]?.textContent?.trim() || '';
        $('[data-sr-resume]').textContent = `${donnees.classe} · ${type}${choix().rang ? ' ' + choix().rang : ''} · ${$('#sr_periode').selectedOptions[0]?.textContent || ''} · notes sur ${sur}`;
        if (!donnees.matieres.length) {
            $('[data-sr-grille]').innerHTML = '<div class="alert alert-info">Aucune matière avec des élèves dans cette classe pour cette année.</div>';
            $('[data-sr-sommaire]').innerHTML = '';
            return;
        }
        $('[data-sr-sommaire]').innerHTML = donnees.matieres.map((m) => `<a href="#sr_m_${m.id_matiere}" class="sr-matiere-lien sr-etat-vide" data-sr-lien="${m.id_matiere}"><i class="bi bi-circle"></i>${texte(m.nom)} <small></small></a>`).join('');
        $('[data-sr-grille]').innerHTML = (donnees.message_verrou ? `<div class="alert alert-secondary small"><i class="bi bi-lock-fill me-1"></i>${texte(donnees.message_verrou)}</div>` : '')
            + (donnees.a_valider ? '<div class="alert alert-warning small"><i class="bi bi-hourglass-split me-1"></i>Les notes seront en attente de validation avant le bulletin.</div>' : '')
            + donnees.matieres.map((m) => `
            <section class="saisie-rapide-matiere" id="sr_m_${m.id_matiere}" data-sr-matiere="${m.id_matiere}">
                <header>
                    <strong class="fs-6">${texte(m.nom)}</strong>
                    ${m.enseignant ? `<span class="small text-muted" title="Enseignant attribué à cette matière dans la classe"><i class="bi bi-person-video3 me-1"></i>Enseignant : ${texte(m.enseignant)}</span>` : ''}
                    ${m.id_evaluation ? '<span class="sr-pastille info"><i class="bi bi-pencil"></i>Évaluation existante : à compléter ou corriger</span>' : '<span class="sr-pastille"><i class="bi bi-plus"></i>Nouvelle évaluation</span>'}
                    <span class="ms-auto" data-sr-avancement></span>
                </header>
                <div class="sr-progression" aria-hidden="true"><div data-sr-barre></div></div>
                <table class="table table-sm table-striped">
                    <thead><tr><th style="width:48px">N°</th><th>Élève</th><th class="text-center" style="width:140px">Note / ${sur}</th></tr></thead>
                    <tbody>${m.eleves.map((e, i) => `
                        <tr><td class="text-muted">${i + 1}</td><td>${texte(e.nom)}${e.matricule ? ` <small class="text-muted">${texte(e.matricule)}</small>` : ''}</td>
                        <td class="text-center"><input type="text" inputmode="decimal" autocomplete="off" class="form-control form-control-sm saisie-rapide-note mx-auto" data-matiere="${m.id_matiere}" data-eleve="${e.id_eleve}" ${m.coef_trimestre !== null && m.coef_trimestre !== undefined ? `data-coef="${m.coef_trimestre}" data-nom-matiere="${texte(m.nom)}"` : ''} value="${texte(e.note)}" ${e.verrouillee ? 'readonly data-verrouillee="1" title="Note verrouillée : validée ou bulletin publié"' : ''} aria-label="Note de ${texte(e.nom)} en ${texte(m.nom)}">${e.verrouillee ? '<small class="text-muted d-block"><i class="bi bi-lock-fill"></i> Verrouillée</small>' : ''}</td></tr>`).join('')}
                    </tbody>
                </table>
            </section>`).join('');
        compter();
        filtrer();
    }

    function charger() {
        const c = choix();
        const cle = JSON.stringify(c);
        if (cle === chargee) { afficher(4); return; }
        $('[data-sr-grille]').innerHTML = '<div class="text-center py-5 text-muted"><div class="spinner-border mb-2"></div><div>Chargement des matières et des élèves…</div></div>';
        afficher(4);
        fetch(urlCharger + '?' + new URLSearchParams(c), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(async (r) => { const d = await r.json().catch(() => ({})); if (!r.ok) throw new Error(d.message || Object.values(d.errors || {})[0]?.[0] || 'Chargement impossible.'); return d; })
            .then((d) => { chargee = cle; modifie = false; grille(d); reprendreBrouillon(cle); modal.querySelectorAll('.saisie-rapide-note').forEach(valider); compter(); filtrer(); setTimeout(() => modal.querySelector('.saisie-rapide-note')?.focus(), 100); })
            .catch((e) => { afficher(3); erreur(e.message); });
    }

    $('[data-sr-suivant]').addEventListener('click', () => {
        if (etape === 1 && !$('#sr_classe').value) return erreur('Choisissez la classe.');
        if (etape === 2 && !$('#sr_annee').value) return erreur("Choisissez l'année scolaire.");
        if (etape === 3) {
            if (!typeChoisi()) return erreur('Choisissez devoir ou composition.');
            if (!$('#sr_periode').value) return erreur('Choisissez la période.');
            if (modifie && chargee !== JSON.stringify(choix())) {
                return confirmer('Notes non enregistrées', 'Les notes saisies et non enregistrées seront perdues si vous changez de classe, de devoir ou de période.', 'Oui, changer')
                    .then((ok) => { if (ok) charger(); });
            }
            return charger();
        }
        afficher(etape + 1);
    });
    $('[data-sr-filtre]').addEventListener('input', filtrer);
    $('[data-sr-filtre-etat]').addEventListener('change', filtrer);
    $('[data-sr-filtre]').addEventListener('keydown', (e) => {
        // Entrée dans le filtre : aller à la première case visible.
        if (e.key !== 'Enter') return;
        e.preventDefault();
        const champ = [...modal.querySelectorAll('.saisie-rapide-note')].find((c) => !c.closest('.sr-cache'));
        champ?.scrollIntoView({ block: 'center' }); champ?.focus(); champ?.select();
    });
    $('[data-sr-precedent]').addEventListener('click', () => afficher(Math.max(1, etape - 1)));
    $('#sr_classe').addEventListener('change', periodes);
    modal.querySelectorAll('input[name="sr_type"]').forEach((r) => r.addEventListener('change', rang));
    modal.querySelectorAll('#sr_classe, #sr_annee').forEach((s) => s.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); $('[data-sr-suivant]').click(); } }));

    // Saisie au clavier : Entrée ou flèche bas = élève suivant (puis matière suivante), flèche haut = précédent.
    $('[data-sr-grille]').addEventListener('keydown', (e) => {
        if (!e.target.classList.contains('saisie-rapide-note')) return;
        const champs = [...modal.querySelectorAll('.saisie-rapide-note')].filter((c) => !c.closest('.sr-cache'));
        const i = champs.indexOf(e.target);
        if (e.key === 'Enter' || e.key === 'ArrowDown') {
            e.preventDefault();
            // Note fausse : on reste sur la case, l'explication est dessous (corriger tout de suite, pas à l'enregistrement).
            if (!valider(e.target)) { compter(); e.target.select(); return; }
            (champs[i + 1] || $('[data-sr-enregistrer]')).focus(); champs[i + 1]?.select();
        }
        if (e.key === 'ArrowUp') { e.preventDefault(); champs[i - 1]?.focus(); champs[i - 1]?.select(); }
    });
    $('[data-sr-grille]').addEventListener('input', (e) => {
        if (!e.target.classList.contains('saisie-rapide-note')) return;
        modifie = true; valider(e.target); compter(); planifierAuto();
    });

    // Enregistrement automatique : peu après chaque note, les notes justes partent (les fausses attendent d'être corrigées).
    let minAuto = null, autoEnCours = null, autoRefaire = false, sauveAuto = false;
    function etatAuto(icone, texte, classe = 'text-muted') {
        const el = $('[data-sr-auto]');
        el.className = 'small ms-auto ' + classe;
        el.innerHTML = `<i class="bi ${icone} me-1"></i>`;
        el.appendChild(document.createTextNode(texte));
    }
    function planifierAuto() {
        if (!chargee) return;
        etatAuto('bi-pencil', 'Modifications en attente…');
        clearTimeout(minAuto);
        minAuto = setTimeout(envoyerAuto, 1200);
    }
    function envoyerAuto() {
        minAuto = null;
        if (!chargee) return Promise.resolve();
        if (autoEnCours) { autoRefaire = true; return autoEnCours; }
        const cle = chargee;
        const champs = [...modal.querySelectorAll('.saisie-rapide-note')];
        const notes = {};
        let n = 0;
        champs.forEach((c) => { if (c.value.trim() !== '' && valider(c)) { (notes[c.dataset.matiere] ??= {})[c.dataset.eleve] = c.value.trim(); n++; } });
        const faux = champs.filter((c) => c.classList.contains('is-invalid')).length;
        compter();
        if (!n) { etatAuto('bi-info-circle', faux ? `${faux} note(s) à corriger (en rouge) avant l'enregistrement.` : 'Aucune note à enregistrer.', faux ? 'text-danger fw-semibold' : 'text-muted'); return Promise.resolve(); }
        etatAuto('bi-arrow-repeat', 'Enregistrement…');
        // Le choix envoyé est celui de la grille affichée, même si l'étape 3 a été modifiée entre-temps.
        autoEnCours = fetch(urlEnregistrer, {
            method: 'POST', credentials: 'same-origin', keepalive: true,
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @json(csrf_token()) },
            body: JSON.stringify({ ...JSON.parse(cle), date_evaluation: $('#sr_date').value, notes }),
        })
            .then(async (r) => { const d = await r.json().catch(() => ({})); if (!r.ok) throw new Error((r.status === 419 || r.status === 401 ? 'votre session a expiré : rechargez la page (F5) et reconnectez-vous ; « Fermer et garder ma saisie » garde vos notes sur cet ordinateur.' : null) || (d.message && !d.errors ? d.message : Object.values(d.errors || {})[0]?.[0] || 'Enregistrement impossible.')); return d; })
            .then(() => {
                sauveAuto = true;
                if (chargee === cle && !minAuto && !autoRefaire && !faux) { modifie = false; oublierBrouillon(cle); }
                etatAuto('bi-cloud-check-fill', `Enregistré à ${KalanSaisieSuivante.heure()}` + (faux ? ` · ${faux} note(s) en rouge pas encore enregistrée(s).` : '.'), faux ? 'text-warning fw-semibold' : 'text-success');
            })
            .catch((e) => etatAuto('bi-exclamation-triangle-fill', `Non enregistré : ${e.message}`, 'text-danger fw-semibold'))
            .finally(() => { autoEnCours = null; if (autoRefaire) { autoRefaire = false; envoyerAuto(); } });
        return autoEnCours;
    }
    // Descente automatique : même ordre que la touche Entrée.
    KalanSaisieSuivante.interrupteur($('[data-auto-suivant]'));
    KalanSaisieSuivante.surveiller({
        conteneur: $('[data-sr-grille]'), selecteur: '.saisie-rapide-note',
        max: () => sur,
        suivant: (champ) => {
            const champs = [...modal.querySelectorAll('.saisie-rapide-note')].filter((c) => !c.closest('.sr-cache'));
            const n = champs[champs.indexOf(champ) + 1];
            if (n) { n.focus(); n.select(); n.scrollIntoView({ block: 'center', behavior: 'smooth' }); } else { $('[data-sr-enregistrer]').focus(); }
        },
    });
    // Trimestre de 6e (Fondamental I) : rappel « sur 10 » et coefficient de la matière si la note dépasse 10.
    $('[data-sr-grille]').addEventListener('change', (e) => {
        const champ = e.target;
        if (!champ.classList.contains('saisie-rapide-note') || champ.dataset.coef === undefined || !window.KalanAideSurDix) return;
        const valeur = Number(champ.value.trim().replace(',', '.'));
        if (champ.value.trim() === '' || Number.isNaN(valeur) || valeur <= 10) return;
        window.KalanAideSurDix({ valeur, matiere: champ.dataset.nomMatiere, coef: champ.dataset.coef, cible: modal, convertir: (note) => {
            if (note !== null) { champ.value = String(note).replace('.', ','); modifie = true; planifierAuto(); }
            valider(champ); compter();
            champ.focus(); champ.select();
        } });
    });
    function allerA(bloc) {
        if (!bloc) return;
        bloc.scrollIntoView({ behavior: 'smooth', block: 'start' });
        const champ = [...bloc.querySelectorAll('.saisie-rapide-note')].find((c) => c.value.trim() === '') || bloc.querySelector('.saisie-rapide-note');
        setTimeout(() => { champ?.focus({ preventScroll: true }); champ?.select(); }, 350);
    }
    $('[data-sr-sommaire]').addEventListener('click', (e) => {
        const lien = e.target.closest('[data-sr-lien]');
        if (!lien) return;
        e.preventDefault();
        allerA(modal.querySelector(`[data-sr-matiere="${lien.dataset.srLien}"]`));
    });
    // Matière suivante à saisir : la prochaine (après celle où l'on est) qui n'est pas complète.
    $('[data-sr-suite]').addEventListener('click', () => {
        const blocs = [...modal.querySelectorAll('[data-sr-matiere]')];
        const actuel = document.activeElement?.closest?.('[data-sr-matiere]');
        const depart = actuel ? blocs.indexOf(actuel) + 1 : 0;
        const ordre = [...blocs.slice(depart), ...blocs.slice(0, depart)];
        allerA(ordre.find((b) => b.dataset.srEtat !== 'complete'));
    });
    $('[data-sr-grille]').addEventListener('focusin', (e) => { if (e.target.classList.contains('saisie-rapide-note')) e.target.select(); });

    $('[data-sr-enregistrer]').addEventListener('click', () => {
        if (autoEnCours) { autoEnCours.then(() => $('[data-sr-enregistrer]').click()); return; }
        clearTimeout(minAuto); minAuto = null;
        const champs = [...modal.querySelectorAll('.saisie-rapide-note')];
        const faux = champs.filter((c) => !valider(c));
        if (faux.length) {
            compter();
            faux[0].scrollIntoView({ block: 'center' });
            faux[0].focus();
            return erreur(`${faux.length} note(s) à corriger, en rouge. L'explication est sous chaque case : une note de 0 à ${nombre(sur)}.`);
        }
        const notes = {};
        champs.forEach((c) => { (notes[c.dataset.matiere] ??= {})[c.dataset.eleve] = c.value.trim(); });
        const bouton = $('[data-sr-enregistrer]');
        bouton.disabled = true;
        fetch(urlEnregistrer, {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @json(csrf_token()) },
            body: JSON.stringify({ ...choix(), date_evaluation: $('#sr_date').value, notes }),
        })
            .then(async (r) => { const d = await r.json().catch(() => ({})); if (!r.ok) throw new Error(d.message && !d.errors ? d.message : Object.values(d.errors || {})[0]?.[0] || 'Enregistrement impossible.'); return d; })
            .then((d) => {
                oublierBrouillon();
                modifie = false; chargee = ''; sauveAuto = false; // le message ci-dessous recharge la page lui-même
                fenetre.hide();
                if (typeof Swal !== 'undefined') Swal.fire({ icon: 'success', title: 'Notes enregistrées', text: d.message, confirmButtonText: 'OK' }).then(() => location.reload());
                else { alert(d.message); location.reload(); }
            })
            .catch((e) => erreur(e.message))
            .finally(() => { bouton.disabled = false; });
    });

    // Fermer avec des notes non enregistrées : trois choix. La croix ou Échap de la question = revenir à la saisie.
    function demanderFermeture() {
        // Un enregistrement automatique attend ou part : on le laisse finir avant de décider.
        if (minAuto || autoEnCours) {
            clearTimeout(minAuto);
            Promise.resolve(minAuto !== null ? envoyerAuto() : autoEnCours).then(() => { minAuto = null; demanderFermeture(); });
            minAuto = null;
            return;
        }
        if (!modifie || !chargee) { fenetre.hide(); return; }
        if (typeof Swal === 'undefined') {
            if (confirm('Les notes saisies ne sont pas enregistrées. Fermer quand même ?')) { modifie = false; fenetre.hide(); }
            return;
        }
        Swal.fire({
            target: modal,
            icon: 'question',
            title: 'Notes non enregistrées',
            text: sauveAuto ? 'Les notes justes sont déjà enregistrées. Que faire de celles qui ne le sont pas encore ?' : 'Que voulez-vous faire des notes que vous venez de saisir ?',
            showDenyButton: true, showCancelButton: true, showCloseButton: true,
            confirmButtonText: '<i class="bi bi-check2-circle me-1"></i>Enregistrer et fermer',
            denyButtonText: '<i class="bi bi-bookmark-check me-1"></i>Fermer et garder ma saisie',
            cancelButtonText: '<i class="bi bi-trash me-1"></i>Fermer sans enregistrer',
            confirmButtonColor: '#16a34a', denyButtonColor: '#2563eb', cancelButtonColor: '#dc2626',
            footer: '<span class="small">« Garder ma saisie » : les notes restent sur cet ordinateur et reviennent quand vous rouvrez la même classe, le même devoir et la même période.</span>',
        }).then((r) => {
            if (r.isConfirmed) { $('[data-sr-enregistrer]').click(); return; }
            if (r.isDenied) { garderBrouillon(); fenetre.hide(); return; }
            if (r.dismiss === Swal.DismissReason.cancel) { oublierBrouillon(); modifie = false; chargee = ''; fenetre.hide(); }
            // croix, Échap ou clic à côté : on reste dans la saisie
        });
    }
    modal.querySelectorAll('[data-sr-fermer]').forEach((b) => b.addEventListener('click', demanderFermeture));
    modal.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && !document.querySelector('.swal2-container')) { e.preventDefault(); demanderFermeture(); }
    });
    // Saisie gardée en mémoire dans la page (fermée sans enregistrer ni effacer) : on la rouvre directement sur les notes.
    // Des notes sont parties automatiquement : la liste des évaluations est rafraîchie à la fermeture.
    modal.addEventListener('hidden.bs.modal', () => { if (sauveAuto) { sauveAuto = false; location.reload(); } });
    modal.addEventListener('show.bs.modal', () => { periodes(); rang(); afficher(modifie && chargee ? 4 : 1); });
})();
</script>
@endpush
