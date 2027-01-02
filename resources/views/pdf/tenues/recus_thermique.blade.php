<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Reçu tenue scolaire</title>
    <style>
        @page { margin: 8px; }
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 10px; color: #111; margin: 0; }
        .center { text-align: center; }
        .right { text-align: right; }
        .line { border-top: 1px dashed #111; margin: 8px 0; }
        table { width: 100%; border-collapse: collapse; }
        td { padding: 2px 0; vertical-align: top; }
        .title { font-weight: bold; font-size: 12px; text-transform: uppercase; }
        .amount { font-weight: bold; font-size: 12px; }
        .annule { font-weight: bold; font-size: 12px; border: 1px solid #111; padding: 3px; margin-top: 4px; }
    </style>
</head>
<body>
    {{-- Un ticket par page (plusieurs élèves encaissés ensemble). --}}
    @foreach($recus as $r)
        @include('pdf.tenues._recu-thermique-corps', $r + ['ecole' => $ecole])
        @unless($loop->last)<div style="page-break-after: always;"></div>@endunless
    @endforeach
</body>
</html>
