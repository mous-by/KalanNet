{{-- En-tête commun du module Tenue scolaire : onglets et messages. Attend $actif (ventes|caisse). --}}
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h4 class="mb-0 fw-bold"><i class="bi bi-bag me-2"></i>Tenue scolaire</h4>
    <div class="btn-group">
        <a href="{{ route('tenues.ventes') }}" class="btn btn-sm {{ ($actif ?? 'ventes') === 'ventes' ? 'btn-primary' : 'btn-outline-primary' }}"><i class="bi bi-people"></i> Élèves et prix</a>
        <a href="{{ route('tenues.caisse') }}" class="btn btn-sm {{ ($actif ?? '') === 'caisse' ? 'btn-primary' : 'btn-outline-primary' }}"><i class="bi bi-cash-stack"></i> Caisse Tenue et versements</a>
    </div>
</div>
@if(session('success'))
    <div class="alert alert-success border-0 shadow-sm">{{ session('success') }}</div>
@endif
@if(session('error'))
    <div class="alert alert-danger border-0 shadow-sm">{{ session('error') }}</div>
@endif
@if($errors->any())
    <div class="alert alert-danger border-0 shadow-sm">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
@endif
@php
    $urlRecu = session('recu_a_imprimer') ? route('tenues.recu', session('recu_a_imprimer'))
        : (session('recus_a_imprimer') ? route('tenues.recus', ['ids' => implode(',', session('recus_a_imprimer'))]) : null);
    $urlTicket = $urlRecu ? $urlRecu.(str_contains($urlRecu, '?') ? '&' : '?').'format=thermique' : null;
@endphp
@if($urlRecu)
    {{-- Reçu(s) du ou des paiements qui viennent d'être enregistrés : ouverts et imprimés tout de suite, au format choisi la dernière fois. --}}
    <div class="card shadow-sm mb-3" id="recus-tenue" data-url-a5="{{ $urlRecu }}" data-url-thermique="{{ $urlTicket }}">
        <div class="card-body py-2 d-flex flex-wrap align-items-center gap-2">
            <i class="bi bi-printer"></i> {{ session('recus_a_imprimer') ? count(session('recus_a_imprimer')).' reçu(s)' : 'Reçu du paiement' }}
            <button type="button" class="btn btn-sm btn-success imprimer-tenue" data-format="a5"><i class="bi bi-printer"></i> Reçu (A5)</button>
            <button type="button" class="btn btn-sm btn-outline-success imprimer-tenue" data-format="thermique"><i class="bi bi-receipt"></i> Ticket thermique</button>
        </div>
        <iframe id="recu-tenue" style="width:100%;height:420px;border:0"></iframe>
    </div>
    @push('scripts')
    <script>
        (function () {
            const zone = document.getElementById('recus-tenue');
            const cadre = document.getElementById('recu-tenue');
            const imprimer = function (format, parClic) {
                try { localStorage.setItem('kalannet_format_recu', format === 'thermique' ? 'thermique' : 'a4'); } catch (e) {}
                const url = format === 'thermique' ? zone.dataset.urlThermique : zone.dataset.urlA5;
                if (navigator.pdfViewerEnabled === false) {
                    if (parClic) window.open(url, '_blank');
                    return;
                }
                cadre.style.maxWidth = format === 'thermique' ? '420px' : '';
                cadre.onload = function () {
                    try { setTimeout(function () { cadre.contentWindow.focus(); cadre.contentWindow.print(); }, 600); } catch (e) {}
                };
                cadre.src = url;
            };
            zone.querySelectorAll('.imprimer-tenue').forEach(function (b) {
                b.addEventListener('click', function () { imprimer(b.dataset.format, true); });
            });
            let format = 'a5';
            try { if (localStorage.getItem('kalannet_format_recu') === 'thermique') format = 'thermique'; } catch (e) {}
            if (navigator.pdfViewerEnabled === false) {
                window.open(format === 'thermique' ? zone.dataset.urlThermique : zone.dataset.urlA5, '_blank');
            } else {
                imprimer(format, false);
            }
        })();
    </script>
    @endpush
@endif
