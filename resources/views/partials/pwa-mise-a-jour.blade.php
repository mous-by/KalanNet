{{--
    Pages hors session (connexion, changement de mot de passe) : elles aussi se mettent à jour seules,
    et l'application installée (PWA) y garde son service worker à jour.
--}}
<meta name="kalannet-version" content="{{ \App\Support\VersionApp::actuelle() }}" data-url="{{ route('version') }}">
<script src="{{ asset('assets/mon_js/mise-a-jour.js') }}?v={{ filemtime(public_path('assets/mon_js/mise-a-jour.js')) }}"></script>
<script>
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', function () {
            navigator.serviceWorker.register('/sw.js', { updateViaCache: 'none' }).catch(function () {});
        });
    }
</script>
