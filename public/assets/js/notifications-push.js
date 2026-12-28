/*
 * Notifications sur cet appareil (site installé ou navigateur), même KalanNet fermé.
 * - Permission pas encore demandée : un bandeau propose « Activer » (reproposé une semaine après « Plus tard »),
 *   et la cloche garde un lien « Recevoir les notifications sur cet appareil ».
 * - Permission accordée : l'abonnement est (re)confié au serveur pour le compte connecté.
 * - Permission refusée ou navigateur sans notifications (iPhone hors écran d'accueil…) : rien.
 */
(function () {
    'use strict';
    var meta = document.querySelector('meta[name="kalannet-push"]');
    if (!meta || !meta.content) return;
    if (!('serviceWorker' in navigator) || !('PushManager' in window) || !('Notification' in window)) return;

    var cle = meta.content;
    var csrf = meta.dataset.csrf;
    var urlAbonner = meta.dataset.url;
    var texte = {
        question: meta.dataset.question,
        activer: meta.dataset.activer,
        plusTard: meta.dataset.plusTard,
        ok: meta.dataset.ok,
        refuse: meta.dataset.refuse
    };

    function cleBinaire(base64) {
        var rembourrage = '='.repeat((4 - base64.length % 4) % 4);
        var brut = atob((base64 + rembourrage).replace(/-/g, '+').replace(/_/g, '/'));
        var sortie = new Uint8Array(brut.length);
        for (var i = 0; i < brut.length; i++) sortie[i] = brut.charCodeAt(i);
        return sortie;
    }

    function enregistrement() {
        return navigator.serviceWorker.register('/sw.js', { updateViaCache: 'none' }).then(function () {
            return navigator.serviceWorker.ready;
        });
    }

    // Le serveur dit si cette session de connexion a déjà reçu l'abonnement (data-deja) : après une déconnexion,
    // qui retire l'appareil, la nouvelle connexion le renvoie, même dans le même onglet.
    var dejaEnvoye = meta.dataset.deja === '1';

    function confierAuServeur(abonnement, force) {
        var json = abonnement.toJSON();
        if (!force && dejaEnvoye) return Promise.resolve();
        return fetch(urlAbonner, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify({ endpoint: json.endpoint, keys: json.keys })
        }).then(function (r) {
            if (r.ok) dejaEnvoye = true;
        });
    }

    function abonner(force) {
        return enregistrement().then(function (reg) {
            return reg.pushManager.getSubscription().then(function (existant) {
                return existant || reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: cleBinaire(cle) });
            });
        }).then(function (abonnement) { return confierAuServeur(abonnement, force); });
    }

    function message(texteMessage, classe) {
        var div = document.createElement('div');
        div.className = 'alert ' + classe + ' shadow mb-0';
        div.setAttribute('role', 'status');
        div.style.cssText = 'position:fixed;left:50%;transform:translateX(-50%);bottom:calc(16px + env(safe-area-inset-bottom,0px));z-index:2000;max-width:calc(100% - 32px);';
        div.textContent = texteMessage;
        document.body.appendChild(div);
        setTimeout(function () { div.remove(); }, 5000);
    }

    function demander() {
        // La permission ne peut être demandée qu'après un geste de l'utilisateur (clic sur « Activer »).
        Notification.requestPermission().then(function (reponse) {
            fermerBandeau();
            if (reponse === 'granted') {
                abonner(true).then(function () { message(texte.ok, 'alert-success'); }).catch(function () {});
                lienCloche(false);
            } else if (reponse === 'denied') {
                message(texte.refuse, 'alert-warning');
                lienCloche(false);
            }
        });
    }

    function fermerBandeau() {
        var b = document.getElementById('kalannet-push-bandeau');
        if (b) b.remove();
    }

    function bandeau() {
        var report = 0;
        try { report = parseInt(localStorage.getItem('kalannet_push_report') || '0', 10); } catch (e) {}
        if (Date.now() - report < 7 * 24 * 3600 * 1000 || document.getElementById('kalannet-push-bandeau')) return;
        var div = document.createElement('div');
        div.id = 'kalannet-push-bandeau';
        div.setAttribute('role', 'dialog');
        div.className = 'alert alert-light border shadow d-flex flex-wrap align-items-center gap-2 mb-0';
        div.style.cssText = 'position:fixed;left:50%;transform:translateX(-50%);bottom:calc(16px + env(safe-area-inset-bottom,0px));z-index:1990;max-width:calc(100% - 32px);width:520px;';
        var icone = document.createElement('i');
        icone.className = 'bi bi-bell-fill text-success fs-4';
        var p = document.createElement('span');
        p.className = 'flex-grow-1';
        p.style.minWidth = '200px';
        p.textContent = texte.question;
        var oui = document.createElement('button');
        oui.type = 'button'; oui.className = 'btn btn-success'; oui.textContent = texte.activer;
        oui.addEventListener('click', demander);
        var non = document.createElement('button');
        non.type = 'button'; non.className = 'btn btn-outline-secondary'; non.textContent = texte.plusTard;
        non.addEventListener('click', function () {
            try { localStorage.setItem('kalannet_push_report', String(Date.now())); } catch (e) {}
            fermerBandeau();
        });
        div.append(icone, p, oui, non);
        document.body.appendChild(div);
    }

    function lienCloche(visible) {
        var lien = document.getElementById('kalannet-push-activer');
        if (!lien) return;
        lien.classList.toggle('d-none', !visible);
        if (visible && !lien.dataset.pret) {
            lien.dataset.pret = '1';
            lien.addEventListener('click', function (e) { e.preventDefault(); demander(); });
        }
    }

    window.addEventListener('load', function () {
        if (Notification.permission === 'granted') {
            abonner(false).catch(function () {});
        } else if (Notification.permission === 'default') {
            lienCloche(true);
            setTimeout(bandeau, 4000);
        }
    });
})();
