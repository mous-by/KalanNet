{{--
    Explication pas à pas, lue à voix haute dans la langue choisie (synthèse vocale de l'appareil, rien n'est envoyé).
    @include('partials.guide-vocal', ['guide' => 'notes'])
    Plusieurs variantes selon un choix de la page (boutons radio) :
    @include('partials.guide-vocal', ['variantes' => ['0' => 'compte_enseignant', '2' => 'compte_parent'], 'selon' => '.user-type-radio', 'defaut' => 'compte_administrateur'])
--}}
@php
    $guideCles = isset($variantes) ? array_values(array_unique(array_merge(array_values($variantes), [$defaut ?? reset($variantes)]))) : [$guide];
    $guideTextes = collect($guideCles)->mapWithKeys(fn ($cle) => [$cle => [
        'titre' => __('guides.'.$cle.'.titre'),
        'etapes' => (array) __('guides.'.$cle.'.etapes'),
    ]])->all();
    $guideLocale = app()->getLocale();
    $guideLangue = ['fr' => 'fr-FR', 'en' => 'en-US', 'ar' => 'ar-SA'][$guideLocale] ?? $guideLocale;
    $guideLibelles = collect(['pause', 'reprendre', 'etape', 'voix', 'sans_voix', 'voix_absente'])->mapWithKeys(fn ($cle) => [$cle => __('guides.'.$cle)])->all();
    $guideId = 'guide-vocal-'.\Illuminate\Support\Str::random(6);
@endphp
<div class="guide-vocal mb-3 no-print" id="{{ $guideId }}" data-guide-vocal
     data-langue="{{ $guideLangue }}"
     data-defaut="{{ isset($variantes) ? ($defaut ?? reset($variantes)) : $guide }}"
     @isset($variantes) data-variantes='@json($variantes)' data-selon="{{ $selon }}" @endisset
     data-textes='@json($guideTextes)'
     data-libelles='@json($guideLibelles)'>
    <button type="button" class="btn btn-sm btn-outline-primary rounded-pill px-3" data-guide-ecouter>
        <i class="bi bi-volume-up-fill me-1"></i>{{ __('guides.bouton') }}
    </button>
    <div class="card border-0 shadow-sm mt-2 d-none" data-guide-carte>
        <div class="card-body py-3">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                <div class="fw-bold"><i class="bi bi-headphones me-1"></i><span data-guide-titre></span></div>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-sm btn-light" data-guide-pause><i class="bi bi-pause-fill me-1"></i><span>{{ __('guides.pause') }}</span></button>
                    <button type="button" class="btn btn-sm btn-light" data-guide-arreter><i class="bi bi-stop-fill me-1"></i>{{ __('guides.arreter') }}</button>
                    <button type="button" class="btn btn-sm btn-light" data-guide-fermer aria-label="{{ __('guides.fermer') }}"><i class="bi bi-x-lg"></i></button>
                </div>
            </div>
            <div class="small text-muted mb-2 d-none" data-guide-message></div>
            <ol class="mb-0 ps-3 guide-vocal-etapes" data-guide-etapes></ol>
        </div>
    </div>
</div>
@once
    @push('scripts')
        <style>
            .guide-vocal-etapes li { padding: .25rem .4rem; border-radius: .4rem; cursor: pointer; transition: background-color .2s; }
            .guide-vocal-etapes li.guide-en-cours { background: rgba(13, 110, 253, .12); font-weight: 600; }
        </style>
        <script src="{{ asset('assets/js/guide-vocal.js') }}?v={{ @filemtime(public_path('assets/js/guide-vocal.js')) }}"></script>
    @endpush
@endonce
