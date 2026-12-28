{{--
    Case de filtre immédiat d'une liste (public/assets/js/filtre-liste.js).
    @include('partials.filtre-liste', ['cible' => '.ligne-module', 'placeholder' => 'Filtrer : numéro ou intitulé du module'])
    Listes en plus (facultatif) : 'selects' => [['cle' => 'cycle', 'tous' => 'Tous les cycles', 'options' => [valeur => libellé]]] ;
    chaque élément filtré porte alors data-filtre-cycle="valeur".
--}}
@php
    $filtreId = 'filtre-'.\Illuminate\Support\Str::random(6);
    $filtreSelects = collect($selects ?? [])->filter(fn ($s) => count($s['options'] ?? []) > 1)->values();
@endphp
<div class="d-flex flex-wrap align-items-center gap-2 {{ $classe ?? 'mb-3' }}">
    <div class="input-group input-group-sm" style="max-width: {{ $largeur ?? '360px' }};">
        <span class="input-group-text"><i class="bi bi-search"></i></span>
        <input type="search" class="form-control" autocomplete="off" data-filtre-liste="{{ $cible }}" data-filtre-compteur="#{{ $filtreId }}"
               @if($filtreSelects->isNotEmpty()) data-filtre-selects="{{ $filtreSelects->keys()->map(fn ($i) => '#'.$filtreId.'-'.$i)->implode(', ') }}" @endif
               placeholder="{{ $placeholder ?? 'Filtrer la liste' }}" aria-label="{{ $placeholder ?? 'Filtrer la liste' }}">
    </div>
    @foreach($filtreSelects as $i => $liste)
        <select class="form-select form-select-sm w-auto" id="{{ $filtreId }}-{{ $i }}" data-filtre-cle="{{ $liste['cle'] }}" data-sans-recherche aria-label="{{ $liste['tous'] }}">
            <option value="">{{ $liste['tous'] }}</option>
            @foreach($liste['options'] as $valeur => $libelle)
                <option value="{{ $valeur }}">{{ $libelle }}</option>
            @endforeach
        </select>
    @endforeach
    <span class="small text-muted" id="{{ $filtreId }}" aria-live="polite"></span>
</div>
@once
    @push('scripts')
        <style>.filtre-liste-masque { display: none !important; }</style>
        <script src="{{ asset('assets/js/filtre-liste.js') }}?v={{ @filemtime(public_path('assets/js/filtre-liste.js')) }}"></script>
    @endpush
@endonce
