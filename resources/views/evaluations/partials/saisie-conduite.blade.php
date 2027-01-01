{{--
    Saisie des notes de conduite, comme la saisie rapide des notes : classe -> année -> trimestre -> tous les élèves.
    Une note saisie l'emporte sur la note calculée d'après les contrôles ; un champ vidé rend la main au calcul.
    Mise en forme partagée avec la saisie rapide (evaluations/partials/saisie-rapide.blade.php, incluse avant).
    Voir App\Http\Controllers\SaisieConduiteController.
--}}
@php
    $anneeEnCoursConduite = \App\Models\AnneeScolaire::enCours((int) (session('idEcole') ?: auth()->user()->idEcole) ?: null)?->id_anneeScolaire;
    $classesConduite = $classes->reject(fn ($c) => \App\Support\Ordres::surDix($c->ordreEnseignement) || \App\Support\Ordres::sansNotes($c->ordreEnseignement));
@endphp
<div class="modal fade" id="saisieConduiteModal" tabindex="-1" aria-labelledby="saisieConduiteTitre" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-lg modal-dialog-scrollable modal-fullscreen-md-down">
        <div class="modal-content border-0 saisie-rapide">
            <div class="modal-header saisie-rapide-entete">
                <div>
                    <h5 class="modal-title fw-bold" id="saisieConduiteTitre"><i class="bi bi-person-check-fill me-1"></i>Saisie des notes de conduite</h5>
                    <div class="small opacity-75" data-sc-resume>Toute la classe à la suite, sur 20.</div>
                </div>
                <button type="button" class="btn-close btn-close-white" data-sc-fermer aria-label="Fermer"></button>
            </div>
            <div class="px-3 pt-3">
                <ol class="saisie-rapide-etapes" aria-label="Étapes">
                    <li data-sc-pastille="1" class="actif"><span>1</span>Classe</li>
                    <li data-sc-pastille="2"><span>2</span>Année</li>
                    <li data-sc-pastille="3"><span>3</span>Trimestre</li>
                    <li data-sc-pastille="4"><span>4</span>Notes</li>
                </ol>
            </div>
            <div class="modal-body">
                <div data-sc-etape="1">
                    <label class="form-label fw-bold" for="sc_classe">Quelle classe ?</label>
                    <select id="sc_classe" class="form-select form-select-lg" data-sans-recherche>
                        <option value="">Choisir la classe</option>
                        @foreach($classesConduite as $classe)
                            <option value="{{ $classe->id_classe }}">{{ $classe->nom_classe }}</option>
                        @endforeach
                    </select>
                    <div class="form-text">Le Fondamental I n'a pas de note de conduite (notes sur 10) : ses classes ne sont pas proposées.</div>
                </div>
                <div data-sc-etape="2" class="d-none">
                    <label class="form-label fw-bold" for="sc_annee">Année scolaire</label>
                    <select id="sc_annee" class="form-select form-select-lg" data-sans-recherche>
                        @foreach($annees as $annee)
                            <option value="{{ $annee->id_anneeScolaire }}" @selected((int) $annee->id_anneeScolaire === (int) $anneeEnCoursConduite)>{{ $annee->annee }}</option>
                        @endforeach
                    </select>
                </div>
                <div data-sc-etape="3" class="d-none">
                    <label class="form-label fw-bold d-block">Trimestre</label>
                    <div class="d-flex flex-wrap gap-2" role="radiogroup">
                        @foreach($trimestres as $t)
                            <input type="radio" class="btn-check" name="sc_trimestre" id="sc_t{{ $t->id_trimestre }}" value="{{ $t->id_trimestre }}">
                            <label class="btn btn-outline-primary btn-lg" for="sc_t{{ $t->id_trimestre }}">{{ $t->nom_trimestre }}</label>
                        @endforeach
                    </div>
                    <div class="alert alert-light border mt-3 mb-0 small">
                        <i class="bi bi-info-circle me-1"></i>Chaque champ montre la note actuelle : calculée d'après les contrôles (18 moins les pénalités) ou déjà saisie. Une note que vous saisissez l'emporte sur le calcul ; videz le champ pour revenir au calcul automatique.
                    </div>
                </div>
                <div data-sc-etape="4" class="d-none">
                    <div class="saisie-rapide-barre mb-3">
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <span class="sr-pastille" data-sc-compteur>0 note</span>
                            <span class="sr-legende sr-etat-complete"><i class="bi bi-pencil-fill"></i><b data-sc-nb="manuelle">0</b> saisie(s)</span>
                            <span class="sr-legende sr-etat-encours"><i class="bi bi-calculator"></i><b data-sc-nb="auto">0</b> calculée(s)</span>
                            <span class="sr-legende sr-etat-vide"><i class="bi bi-circle"></i><b data-sc-nb="vide">0</b> sans note</span>
                            <button type="button" class="btn btn-sm btn-outline-secondary ms-auto" data-sc-remplir title="Remplit les champs vides avec la même note">Remplir les vides avec…</button>
                        </div>
                        <div class="small text-muted mt-2"><i class="bi bi-keyboard me-1"></i>Entrée ou ↓ : élève suivant · ↑ : précédent · virgule ou point acceptés</div>
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-3 mb-2">
                        <div class="form-check form-switch small mb-0">
                            <input class="form-check-input" type="checkbox" id="sc_auto_suivant" data-auto-suivant checked>
                            <label class="form-check-label" for="sc_auto_suivant">Passer seul à l'élève suivant dès que la note est complète</label>
                        </div>
                        <span class="small text-muted ms-auto" data-sc-auto aria-live="polite"><i class="bi bi-cloud-check me-1"></i>Enregistrement automatique des notes modifiées</span>
                    </div>
                    <div data-sc-grille></div>
                </div>
            </div>
            <div class="modal-footer justify-content-between">
                <button type="button" class="btn btn-light" data-sc-precedent><i class="bi bi-arrow-left me-1"></i>Précédent</button>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-primary px-4" data-sc-suivant>Suivant<i class="bi bi-arrow-right ms-1"></i></button>
                    <button type="button" class="btn btn-success px-4 d-none" data-sc-enregistrer title="Les notes s'enregistrent seules ; ce bouton envoie les dernières et ferme la saisie"><i class="bi bi-check2-circle me-1"></i>Terminer</button>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
    .sc-source { display: inline-flex; align-items: center; gap: 4px; font-size: .74rem; font-weight: 700; border-radius: 999px; padding: 2px 9px; white-space: nowrap; }
    .sc-source.manuelle { background: #dcfce7; color: #166534; }
    .sc-source.controles, .sc-source.enregistree { background: #fef3c7; color: #92400e; }
    .sc-source.aucune { background: #f3f4f6; color: #6b7280; border: 1px dashed #9ca3af; }
    #saisieConduiteModal .saisie-rapide-note.sc-modifiee { background: #eff6ff !important; }
    #saisieConduiteModal .saisie-rapide-note.is-invalid, #saisieConduiteModal .saisie-rapide-note.is-invalid:focus { background: #fee2e2 !important; border: 2px solid #dc2626 !important; color: #b91c1c !important; }
</style>

@push('scripts')
@include('partials.saisie-suivante')
<script>
(function () {
    const modal = document.getElementById('saisieConduiteModal');
    if (!modal || typeof bootstrap === 'undefined') return;
    const fenetre = bootstrap.Modal.getOrCreateInstance(modal);
    const $ = (s) => modal.querySelector(s);
    const urlCharger = @json(route('evaluations.saisie-conduite.charger'));
    const urlEnregistrer = @json(route('evaluations.saisie-conduite.enregistrer'));
    const SUR = 20;
    let etape = 1, modifie = false, chargee = '';
    const sources = { manuelle: ['bi-pencil-fill', 'Saisie'], controles: ['bi-calculator', 'Calculée (contrôles)'], enregistree: ['bi-calculator', 'Calculée'], aucune: ['bi-circle', 'Sans note'] };

    const trimestre = () => modal.querySelector('input[name="sc_trimestre"]:checked')?.value || '';
    const choix = () => ({ id_classe: $('#sc_classe').value, id_annee_scolaire: $('#sc_annee').value, id_trimestre: trimestre() });
    const texte = (t) => { const s = document.createElement('span'); s.textContent = t ?? ''; return s.innerHTML; };
    const erreur = (m) => (typeof Swal !== 'undefined' ? Swal.fire({ icon: 'warning', text: m, confirmButtonText: 'OK' }) : alert(m));

    function afficher(n) {
        etape = n;
        modal.querySelectorAll('[data-sc-etape]').forEach((e) => e.classList.toggle('d-none', e.dataset.scEtape !== String(n)));
        modal.querySelectorAll('[data-sc-pastille]').forEach((p) => { const i = Number(p.dataset.scPastille); p.classList.toggle('actif', i === n); p.classList.toggle('fait', i < n); });
        $('[data-sc-precedent]').classList.toggle('invisible', n === 1);
        $('[data-sc-suivant]').classList.toggle('d-none', n === 4);
        $('[data-sc-enregistrer]').classList.toggle('d-none', n !== 4);
        setTimeout(() => modal.querySelector(`[data-sc-etape="${n}"] select, [data-sc-etape="${n}"] .saisie-rapide-note`)?.focus(), 150);
    }

    function valider(champ) {
        const v = champ.value.trim().replace(',', '.');
        const ok = v === '' || (/^\d{1,2}(\.\d{1,2})?$/.test(v) && Number(v) <= SUR);
        champ.classList.toggle('is-invalid', !ok);
        return ok;
    }

    // État de chaque ligne : saisie (vert), calculée (orangé), sans note (gris) ; une valeur changée devient « saisie ».
    function compter() {
        const nb = { manuelle: 0, auto: 0, vide: 0 };
        modal.querySelectorAll('[data-sc-ligne]').forEach((tr) => {
            const champ = tr.querySelector('.saisie-rapide-note');
            const change = champ.value.trim() !== champ.dataset.initiale;
            champ.classList.toggle('sc-modifiee', change);
            let source = tr.dataset.source;
            if (change) source = champ.value.trim() === '' ? (tr.dataset.calculee ? 'controles' : 'aucune') : 'manuelle';
            nb[source === 'manuelle' ? 'manuelle' : source === 'aucune' ? 'vide' : 'auto']++;
            const [icone, libelle] = sources[source];
            tr.querySelector('[data-sc-source]').className = 'sc-source ' + source;
            tr.querySelector('[data-sc-source]').innerHTML = `<i class="bi ${icone}"></i>${libelle}${change ? ' (modifiée)' : ''}`;
        });
        Object.entries(nb).forEach(([k, v]) => { modal.querySelector(`[data-sc-nb="${k}"]`).textContent = v; });
        const total = nb.manuelle + nb.auto + nb.vide;
        $('[data-sc-compteur]').textContent = `${nb.manuelle + nb.auto} / ${total} élève(s) avec une note`;
        $('[data-sc-compteur]').className = 'sr-pastille ' + (nb.vide === 0 ? 'ok' : nb.vide === total ? '' : 'partiel');
    }

    function grille(d) {
        $('[data-sc-resume]').textContent = `${d.classe} · ${d.trimestre || ''} · notes de conduite sur ${d.sur}`;
        if (!d.eleves.length) { $('[data-sc-grille]').innerHTML = '<div class="alert alert-info">Aucun élève dans cette classe pour cette année.</div>'; return; }
        $('[data-sc-grille]').innerHTML = `
            <section class="saisie-rapide-matiere">
                <table class="table table-sm table-striped">
                    <thead><tr><th style="width:48px">N°</th><th>Élève</th><th>Note actuelle</th><th class="text-center" style="width:140px">Conduite / ${d.sur}</th></tr></thead>
                    <tbody>${d.eleves.map((e, i) => `
                        <tr data-sc-ligne data-source="${e.source}" data-calculee="${texte(e.calculee)}">
                            <td class="text-muted">${i + 1}</td>
                            <td>${texte(e.nom)}${e.matricule ? ` <small class="text-muted">${texte(e.matricule)}</small>` : ''}</td>
                            <td><span data-sc-source></span>${e.penalite !== null ? `<div class="small text-muted">Pénalités : ${texte(e.penalite)} pt(s)${e.source === 'manuelle' && e.calculee ? ` · calcul : ${texte(e.calculee)}` : ''}</div>` : ''}</td>
                            <td class="text-center"><input type="text" inputmode="decimal" autocomplete="off" class="form-control form-control-sm saisie-rapide-note mx-auto" data-eleve="${e.id_eleve}" data-initiale="${texte(e.note)}" value="${texte(e.note)}" aria-label="Conduite de ${texte(e.nom)}"></td>
                        </tr>`).join('')}
                    </tbody>
                </table>
            </section>`;
        compter();
    }

    function charger() {
        const c = choix(), cle = JSON.stringify(c);
        if (cle === chargee) { afficher(4); return; }
        $('[data-sc-grille]').innerHTML = '<div class="text-center py-5 text-muted"><div class="spinner-border mb-2"></div><div>Chargement des élèves…</div></div>';
        afficher(4);
        fetch(urlCharger + '?' + new URLSearchParams(c), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(async (r) => { const d = await r.json().catch(() => ({})); if (!r.ok) throw new Error(d.message && !d.errors ? d.message : Object.values(d.errors || {})[0]?.[0] || 'Chargement impossible.'); return d; })
            .then((d) => { chargee = cle; modifie = false; grille(d); setTimeout(() => modal.querySelector('.saisie-rapide-note')?.focus(), 100); })
            .catch((e) => { afficher(3); erreur(e.message); });
    }

    $('[data-sc-suivant]').addEventListener('click', () => {
        if (etape === 1 && !$('#sc_classe').value) return erreur('Choisissez la classe.');
        if (etape === 3) {
            if (!trimestre()) return erreur('Choisissez le trimestre.');
            if (modifie && chargee !== JSON.stringify(choix())) {
                return KalanConfirm('Les notes saisies et non enregistrées seront perdues. Continuer ?', { danger: true }).then((ok) => { if (ok) charger(); });
            }
            return charger();
        }
        afficher(etape + 1);
    });
    $('[data-sc-precedent]').addEventListener('click', () => afficher(Math.max(1, etape - 1)));
    modal.querySelectorAll('#sc_classe, #sc_annee').forEach((s) => s.addEventListener('keydown', (e) => { if (e.key === 'Enter') { e.preventDefault(); $('[data-sc-suivant]').click(); } }));

    const grilleEl = $('[data-sc-grille]');
    grilleEl.addEventListener('keydown', (e) => {
        if (!e.target.classList.contains('saisie-rapide-note')) return;
        const champs = [...modal.querySelectorAll('.saisie-rapide-note')], i = champs.indexOf(e.target);
        if (e.key === 'Enter' || e.key === 'ArrowDown') { e.preventDefault(); valider(e.target); (champs[i + 1] || $('[data-sc-enregistrer]')).focus(); champs[i + 1]?.select(); }
        if (e.key === 'ArrowUp') { e.preventDefault(); champs[i - 1]?.focus(); champs[i - 1]?.select(); }
    });
    grilleEl.addEventListener('input', (e) => { if (e.target.classList.contains('saisie-rapide-note')) { modifie = true; valider(e.target); compter(); planifierAuto(); } });

    // Enregistrement automatique : peu après chaque note, les lignes modifiées et justes partent (comme le bouton).
    let minAuto = null, autoEnCours = null, autoRefaire = false;
    function etatAuto(icone, t, classe = 'text-muted') {
        const el = $('[data-sc-auto]');
        el.className = 'small ms-auto ' + classe;
        el.innerHTML = `<i class="bi ${icone} me-1"></i>`;
        el.appendChild(document.createTextNode(t));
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
        const aEnvoyer = champs.filter((c) => c.value.trim() !== c.dataset.initiale && valider(c));
        const faux = champs.filter((c) => c.classList.contains('is-invalid')).length;
        if (!aEnvoyer.length) {
            if (faux) etatAuto('bi-exclamation-triangle-fill', `${faux} note(s) à corriger (en rouge) : un nombre de 0 à ${SUR}.`, 'text-danger fw-semibold');
            return Promise.resolve();
        }
        const notes = {};
        aEnvoyer.forEach((c) => { notes[c.dataset.eleve] = c.value.trim(); });
        etatAuto('bi-arrow-repeat', 'Enregistrement…');
        autoEnCours = fetch(urlEnregistrer, {
            method: 'POST', credentials: 'same-origin', keepalive: true,
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @json(csrf_token()) },
            body: JSON.stringify({ ...JSON.parse(cle), notes }),
        })
            .then(async (r) => { const d = await r.json().catch(() => ({})); if (r.status === 419 || r.status === 401) throw new Error('votre session a expiré : rechargez la page (F5) et reconnectez-vous.'); if (!r.ok) throw new Error(d.message && !d.errors ? d.message : Object.values(d.errors || {})[0]?.[0] || 'Enregistrement impossible.'); return d; })
            .then(() => {
                // Ce qui est parti devient la nouvelle référence de chaque ligne.
                aEnvoyer.forEach((c) => { c.dataset.initiale = notes[c.dataset.eleve]; const tr = c.closest('[data-sc-ligne]'); if (tr && notes[c.dataset.eleve] !== '') tr.dataset.source = 'manuelle'; });
                if (chargee === cle && !minAuto && !autoRefaire && !faux) modifie = champs.some((c) => c.value.trim() !== c.dataset.initiale);
                compter();
                etatAuto('bi-cloud-check-fill', `Enregistré à ${KalanSaisieSuivante.heure()}` + (faux ? ` · ${faux} note(s) en rouge pas encore enregistrée(s).` : '.'), faux ? 'text-warning fw-semibold' : 'text-success');
            })
            .catch((e) => etatAuto('bi-exclamation-triangle-fill', `Non enregistré : ${e.message}`, 'text-danger fw-semibold'))
            .finally(() => { autoEnCours = null; if (autoRefaire) { autoRefaire = false; envoyerAuto(); } });
        return autoEnCours;
    }
    // Descente automatique (notes sur 20) : même ordre que la touche Entrée.
    KalanSaisieSuivante.interrupteur($('[data-auto-suivant]'));
    KalanSaisieSuivante.surveiller({
        conteneur: grilleEl, selecteur: '.saisie-rapide-note', max: () => SUR,
        suivant: (champ) => {
            const champs = [...modal.querySelectorAll('.saisie-rapide-note')];
            const n = champs[champs.indexOf(champ) + 1];
            if (n) { n.focus(); n.select(); n.scrollIntoView({ block: 'center', behavior: 'smooth' }); } else { $('[data-sc-enregistrer]').focus(); }
        },
    });
    grilleEl.addEventListener('focusin', (e) => { if (e.target.classList.contains('saisie-rapide-note')) e.target.select(); });

    // Remplir d'un coup les élèves sans note (ex. 16 pour toute la classe), puis corriger les exceptions.
    function remplirVides(v) {
        const vides = [...modal.querySelectorAll('.saisie-rapide-note')].filter((c) => c.value.trim() === '');
        vides.forEach((c) => { c.value = v; valider(c); });
        modifie = modifie || vides.length > 0; compter();
        return vides.length;
    }
    $('[data-sc-remplir]').addEventListener('click', () => {
        const nbVides = [...modal.querySelectorAll('.saisie-rapide-note')].filter((c) => c.value.trim() === '').length;
        if (!nbVides) return erreur('Tous les élèves ont déjà une note.');
        if (typeof Swal === 'undefined') {
            const v = (prompt('Note de conduite à mettre aux élèves sans note (sur 20) :', '16') || '').trim();
            if (v) remplirVides(v);
            return;
        }
        Swal.fire({
            title: 'Remplir les élèves sans note',
            text: `Note de conduite à mettre aux ${nbVides} élève(s) sans note (sur 20) :`,
            input: 'text', inputValue: '16', inputAttributes: { inputmode: 'decimal', 'aria-label': 'Note de conduite sur 20' },
            showCancelButton: true, confirmButtonText: 'Remplir', cancelButtonText: 'Annuler',
            target: modal,
            inputValidator: (v) => {
                const n = String(v || '').trim().replace(',', '.');
                return /^\d{1,2}(\.\d{1,2})?$/.test(n) && Number(n) <= SUR ? null : 'Entrez une note de 0 à 20 (ex. 16 ou 15,5).';
            },
        }).then((r) => { if (r.isConfirmed) remplirVides(String(r.value).trim()); });
    });

    $('[data-sc-enregistrer]').addEventListener('click', () => {
        if (autoEnCours) { autoEnCours.then(() => $('[data-sc-enregistrer]').click()); return; }
        clearTimeout(minAuto); minAuto = null;
        const champs = [...modal.querySelectorAll('.saisie-rapide-note')];
        const faux = champs.filter((c) => !valider(c));
        if (faux.length) { faux[0].focus(); return erreur(`${faux.length} note(s) invalide(s), en rouge : un nombre de 0 à ${SUR}.`); }
        // Seules les lignes changées partent : une note calculée laissée telle quelle reste automatique.
        const notes = {};
        champs.filter((c) => c.value.trim() !== c.dataset.initiale).forEach((c) => { notes[c.dataset.eleve] = c.value.trim(); });
        // Tout est déjà parti automatiquement : on ferme simplement.
        if (!Object.keys(notes).length) { modifie = false; chargee = ''; fenetre.hide(); return; }
        const bouton = $('[data-sc-enregistrer]');
        bouton.disabled = true;
        fetch(urlEnregistrer, {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': @json(csrf_token()) },
            body: JSON.stringify({ ...choix(), notes }),
        })
            .then(async (r) => { const d = await r.json().catch(() => ({})); if (!r.ok) throw new Error(d.message && !d.errors ? d.message : Object.values(d.errors || {})[0]?.[0] || 'Enregistrement impossible.'); return d; })
            .then((d) => {
                modifie = false; chargee = '';
                fenetre.hide();
                if (typeof Swal !== 'undefined') Swal.fire({ icon: 'success', title: 'Notes de conduite enregistrées', text: d.message, confirmButtonText: 'OK' });
                else alert(d.message);
            })
            .catch((e) => erreur(e.message))
            .finally(() => { bouton.disabled = false; });
    });

    modal.querySelectorAll('[data-sc-fermer]').forEach((b) => b.addEventListener('click', () => {
        // Un envoi automatique attend ou part : on le laisse finir avant de décider.
        if (minAuto || autoEnCours) {
            clearTimeout(minAuto);
            Promise.resolve(minAuto !== null ? envoyerAuto() : autoEnCours).then(() => { minAuto = null; b.click(); });
            minAuto = null;
            return;
        }
        if (modifie) {
            KalanConfirm('Les notes saisies ne sont pas enregistrées. Fermer quand même ?', { danger: true }).then((ok) => { if (ok) fenetre.hide(); });
            return;
        }
        fenetre.hide();
    }));
    modal.addEventListener('show.bs.modal', () => afficher(1));
})();
</script>
@endpush
