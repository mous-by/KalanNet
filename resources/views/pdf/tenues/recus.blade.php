<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Reçus tenue scolaire</title>
    <style>
        @page { margin: 10mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9.5pt; color: #111; }
        .school-name { font-size: 12pt; font-weight: bold; text-align: center; }
        h1 { font-size: 12pt; text-align: center; margin: 4mm 0 1mm; }
        .numero { text-align: center; font-size: 9pt; margin-bottom: 3mm; }
        table.infos td { padding: 1mm 0; }
        table.lignes { width: 100%; border-collapse: collapse; margin-top: 3mm; }
        table.lignes th, table.lignes td { border: 1px solid #999; padding: 1.5mm; }
        table.lignes th { background: #eee; }
        .r { text-align: right; }
        .total td { font-weight: bold; }
        .annule { color: #b91c1c; font-weight: bold; text-align: center; font-size: 14pt; border: 2px solid #b91c1c; padding: 2mm; margin: 3mm 0; }
        .signature { margin-top: 10mm; }
    </style>
</head>
<body>
    @foreach($recus as $r)
        @include('pdf.tenues._recu-corps', $r + ['ecole' => $ecole])
        @unless($loop->last)<div style="page-break-after: always;"></div>@endunless
    @endforeach
</body>
</html>
