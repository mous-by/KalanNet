{{--
    Case de filtre immédiat d'une liste (public/assets/js/filtre-liste.js).
    @include('partials.filtre-liste', ['cible' => '.ligne-module', 'placeholder' => 'Filtrer : numéro ou intitulé du module'])
--}}
@php $filtreId = 'filtre-'.\Illuminate\Support\Str::random(6); @endphp
<div class="d-flex align-items-center gap-2 {{ $classe ?? 'mb-3' }}">
    <div class="input-group input-group-sm" style="max-width: {{ $largeur ?? '360px' }};">
        <span class="input-group-text"><i class="bi bi-search"></i></span>
        <input type="search" class="form-control" autocomplete="off" data-filtre-liste="{{ $cible }}" data-filtre-compteur="#{{ $filtreId }}"
               placeholder="{{ $placeholder ?? 'Filtrer la liste' }}" aria-label="{{ $placeholder ?? 'Filtrer la liste' }}">
    </div>
    <span class="small text-muted" id="{{ $filtreId }}" aria-live="polite"></span>
</div>
@once
    @push('scripts')
        <style>.filtre-liste-masque { display: none !important; }</style>
        <script src="{{ asset('assets/js/filtre-liste.js') }}?v={{ @filemtime(public_path('assets/js/filtre-liste.js')) }}"></script>
    @endpush
@endonce
