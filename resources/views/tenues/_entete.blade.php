{{-- En-tête commun du module Tenue scolaire : onglets et messages. Attend $actif (ventes|articles|caisse). --}}
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
    <h4 class="mb-0 fw-bold"><i class="bi bi-bag me-2"></i>Tenue scolaire</h4>
    <div class="btn-group">
        <a href="{{ route('tenues.ventes') }}" class="btn btn-sm {{ $actif === 'ventes' ? 'btn-primary' : 'btn-outline-primary' }}"><i class="bi bi-receipt"></i> Ventes</a>
        <a href="{{ route('tenues.articles') }}" class="btn btn-sm {{ $actif === 'articles' ? 'btn-primary' : 'btn-outline-primary' }}"><i class="bi bi-box-seam"></i> Articles et stock</a>
        <a href="{{ route('tenues.caisse') }}" class="btn btn-sm {{ $actif === 'caisse' ? 'btn-primary' : 'btn-outline-primary' }}"><i class="bi bi-cash-stack"></i> Caisse Tenue</a>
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
@endphp
@if($urlRecu)
    {{-- Reçu(s) du ou des paiements qui viennent d'être enregistrés : ouverts et imprimés tout de suite. --}}
    <div class="card shadow-sm mb-3">
        <div class="card-body py-2 d-flex flex-wrap align-items-center gap-2">
            <i class="bi bi-printer"></i> {{ session('recus_a_imprimer') ? count(session('recus_a_imprimer')).' reçu(s)' : 'Reçu du paiement' }}
            <a href="{{ $urlRecu }}" target="_blank" class="btn btn-sm btn-outline-secondary">Ouvrir</a>
        </div>
        <iframe id="recu-tenue" src="{{ $urlRecu }}" style="width:100%;height:420px;border:0"></iframe>
    </div>
    @push('scripts')
    <script>
        (function () {
            const cadre = document.getElementById('recu-tenue');
            if (navigator.pdfViewerEnabled === false) {
                window.open(cadre.src, '_blank');
                return;
            }
            cadre.addEventListener('load', function () {
                try { setTimeout(function () { cadre.contentWindow.focus(); cadre.contentWindow.print(); }, 600); } catch (e) {}
            });
        })();
    </script>
    @endpush
@endif
