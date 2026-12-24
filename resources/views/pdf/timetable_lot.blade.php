{{-- Plusieurs emplois du temps de cohortes en un PDF : $titre, $style (celui de pdf.timetable), $pages (corps déjà rendus). --}}
<!DOCTYPE html>
<html lang="fr"><head><meta charset="UTF-8"><title>{{ $titre }}</title>
<style>{!! $style !!}
    .saut { page-break-after: always; }
</style></head>
<body>
    @foreach($pages as $page)
        <div class="{{ $loop->last ? '' : 'saut' }}">{!! $page !!}</div>
    @endforeach
</body></html>
