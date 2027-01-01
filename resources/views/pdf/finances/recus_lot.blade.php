{{-- Plusieurs reçus en un PDF : $style (celui du reçu), $pages (corps déjà rendus), un reçu par page. --}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}"><head><meta charset="utf-8">
<style>{!! $style !!}
    .saut { page-break-after: always; }
</style></head>
<body>
    @foreach($pages as $page)
        <div class="{{ $loop->last ? '' : 'saut' }}">{!! $page !!}</div>
    @endforeach
</body></html>
