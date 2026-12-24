/*
 * Année scolaire de la barre du haut : un clic sur une année l'enregistre, puis recharge le contenu de la page
 * (sans recharger toute la page) avec les données de cette année.
 *
 * Le contenu (<main>), les styles et les scripts propres à la page sont remplacés par ceux de la page recalculée ;
 * les scripts de la page sont rejoués. Les écouteurs posés par la page précédente sur document / window (et ses
 * minuteries) sont retirés avant, pour ne pas s'additionner : KalanPage (dans la mise en page) les a notés.
 * En cas de souci (page d'erreur, redirection, contenu introuvable), la page est rechargée normalement.
 */
(function () {
    'use strict';

    var barre = document.querySelector('[data-annee-barre]');
    if (!barre) {
        return;
    }
    var enCours = barre.getAttribute('data-en-cours');
    var occupe = false;
    var PARAMS_ANNEE = ['annee', 'id_annee', 'id_annee_scolaire'];

    function jeton() {
        var champ = document.querySelector('input[name="_token"]');
        return barre.getAttribute('data-csrf') || (champ ? champ.value : '');
    }

    function voile(actif) {
        var v = document.getElementById('annee-affichee-voile');
        if (!v) {
            v = document.createElement('div');
            v.id = 'annee-affichee-voile';
            v.setAttribute('role', 'status');
            v.style.cssText = 'position:fixed;inset:0;z-index:2000;display:none;align-items:center;justify-content:center;background:rgba(255,255,255,.55);backdrop-filter:blur(1px)';
            v.innerHTML = '<div class="d-flex align-items-center gap-2 px-3 py-2 rounded-pill shadow bg-body"><span class="spinner-border spinner-border-sm text-primary"></span><span></span></div>';
            v.querySelector('span:last-child').textContent = barre.getAttribute('data-chargement') || '';
            document.body.appendChild(v);
        }
        v.style.display = actif ? 'flex' : 'none';
    }

    function marquer(id, libelle) {
        barre.querySelectorAll('[data-annee-choix]').forEach(function (a) {
            a.classList.toggle('active', a.getAttribute('data-annee-choix') === String(id));
        });
        var l = barre.querySelector('[data-annee-libelle]');
        if (l && libelle) {
            l.textContent = libelle;
        }
        var b = barre.querySelector('[data-annee-bouton]');
        if (b) {
            b.classList.toggle('btn-warning', String(id) !== String(enCours));
        }
    }

    /** Nœuds entre deux commentaires repères (<!--debut-x--> … <!--fin-x-->). */
    function entreReperes(racine, nom) {
        var debut = null;
        var fin = null;
        var it = document.createNodeIterator(racine, NodeFilter.SHOW_COMMENT);
        var n;
        while ((n = it.nextNode())) {
            if (n.nodeValue.trim() === 'debut-' + nom) {
                debut = n;
            } else if (n.nodeValue.trim() === 'fin-' + nom) {
                fin = n;
            }
        }
        if (!debut || !fin) {
            return null;
        }
        var noeuds = [];
        for (var x = debut.nextSibling; x && x !== fin; x = x.nextSibling) {
            noeuds.push(x);
        }
        return { debut: debut, fin: fin, noeuds: noeuds };
    }

    /** Recrée un <script> pour qu'il s'exécute ; attend le chargement d'un script externe. */
    function executer(ancien) {
        return new Promise(function (resolve) {
            var s = document.createElement('script');
            Array.prototype.forEach.call(ancien.attributes, function (a) {
                s.setAttribute(a.name, a.value);
            });
            if (ancien.src) {
                s.onload = s.onerror = function () { resolve(); };
                ancien.parentNode.replaceChild(s, ancien);
            } else {
                var texte = ancien.textContent;
                var type = (ancien.getAttribute('type') || '').toLowerCase();
                // Rejoué dans un bloc : ses const / let repartent à neuf (le premier chargement les a déjà déclarés),
                // ses fonctions restent globales (onclick="…" des pages).
                if ((type === '' || type.indexOf('javascript') !== -1) && !/^\s*['"]use strict['"]/.test(texte)) {
                    texte = '{\n' + texte + '\n}';
                }
                s.textContent = texte;
                ancien.parentNode.replaceChild(s, ancien);
                resolve();
            }
        });
    }

    function remplacerZone(nom, nouvelle) {
        var ici = entreReperes(document, nom);
        if (!ici) {
            return [];
        }
        ici.noeuds.forEach(function (x) { x.parentNode.removeChild(x); });
        var ajoutes = [];
        (nouvelle ? nouvelle.noeuds : []).forEach(function (x) {
            var copie = document.importNode(x, true);
            ici.fin.parentNode.insertBefore(copie, ici.fin);
            ajoutes.push(copie);
        });
        return ajoutes;
    }

    function scriptsDe(noeuds) {
        var liste = [];
        noeuds.forEach(function (x) {
            if (x.nodeType !== 1) {
                return;
            }
            if (x.tagName === 'SCRIPT') {
                liste.push(x);
            } else {
                Array.prototype.push.apply(liste, x.querySelectorAll('script'));
            }
        });
        return liste;
    }

    function rechargerContenu(url) {
        return fetch(url, { credentials: 'same-origin', headers: { Accept: 'text/html' } }).then(function (r) {
            if (!r.ok || new URL(r.url).pathname !== url.pathname) {
                var err = new Error('page');
                err.statut = r.status;
                throw err;
            }
            return r.text();
        }).then(function (html) {
            var doc = new DOMParser().parseFromString(html, 'text/html');
            var nouveau = doc.querySelector('main.page-content');
            var actuel = document.querySelector('main.page-content');
            if (!nouveau || !actuel || !window.KalanPage) {
                throw new Error('contenu');
            }

            // Fenêtres de la page précédente encore ouvertes : fermées (leur fond resterait sinon).
            document.querySelectorAll('.modal.show').forEach(function (m) {
                var inst = window.bootstrap && window.bootstrap.Modal.getInstance(m);
                if (inst) { inst.hide(); }
            });
            document.querySelectorAll('.modal-backdrop').forEach(function (b) { b.remove(); });
            document.body.classList.remove('modal-open');
            document.body.style.removeProperty('overflow');
            document.body.style.removeProperty('padding-right');

            window.KalanPage.nettoyer();
            remplacerZone('styles-page', entreReperes(doc, 'styles-page'));
            document.title = doc.title;
            actuel.innerHTML = nouveau.innerHTML;
            var scripts = scriptsDe([actuel]).concat(scriptsDe(remplacerZone('scripts-page', entreReperes(doc, 'scripts-page'))));

            window.KalanPage.debut(true);
            return scripts.reduce(function (p, s) {
                return p.then(function () { return executer(s); });
            }, Promise.resolve()).then(function () {
                window.KalanPage.terminerRejeu();
                window.KalanPage.fin();
                history.replaceState(history.state, '', url.toString());
                if (typeof window.initAutoFilters === 'function') {
                    window.initAutoFilters();
                }
                if (window.jQuery && window.jQuery.fn.tooltip) {
                    window.jQuery('[data-bs-toggle="tooltip"]').tooltip();
                }
                document.dispatchEvent(new CustomEvent('kalannet:annee-changee'));
            });
        });
    }

    barre.addEventListener('click', function (e) {
        var choix = e.target.closest('[data-annee-choix]');
        if (!choix || occupe) {
            return;
        }
        e.preventDefault();
        var id = choix.getAttribute('data-annee-choix');
        var libelle = choix.querySelector('span') ? choix.querySelector('span').textContent.trim() : '';
        occupe = true;
        voile(true);

        var corps = new FormData();
        corps.append('annee', id);
        corps.append('_token', jeton());
        fetch(barre.getAttribute('data-url'), {
            method: 'POST',
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': jeton() },
            body: corps
        }).then(function (r) {
            if (!r.ok) {
                throw new Error('choix');
            }
            return r.json();
        }).then(function (donnees) {
            marquer(id, donnees.annee || libelle);
            // L'année choisie dans la page (paramètre d'adresse) laisse la place à celle de la barre.
            var url = new URL(window.location.href);
            PARAMS_ANNEE.forEach(function (k) { url.searchParams.delete(k); });
            return rechargerContenu(url).catch(function (err) {
                // Page obtenue par un filtre envoyé (POST) : on revient à la liste elle-même.
                if (err && err.statut === 405) {
                    url.pathname = url.pathname.replace(/\/(filter|filtrer|filtre)$/, '') || '/';
                }
                window.location.href = url.toString();
            });
        }).catch(function () {
            window.location.reload();
        }).finally(function () {
            occupe = false;
            voile(false);
        });
    });
})();
