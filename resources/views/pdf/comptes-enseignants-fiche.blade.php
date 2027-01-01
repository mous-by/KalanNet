<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Comptes des enseignants</title>
    <style>
        @page { margin: 14mm 12mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10pt; color: #111; }
        h1 { font-size: 13pt; margin: 0 0 2mm; }
        .entete { margin-bottom: 4mm; font-size: 8.5pt; color: #444; }
        .avert { border: 1px solid #b45309; background: #fff7ed; padding: 2mm 3mm; font-size: 8.5pt; margin-bottom: 4mm; }
        table.coupons { width: 100%; border-collapse: separate; border-spacing: 0 0; }
        tr { page-break-inside: avoid; }
        td.coupon { width: 50%; vertical-align: top; padding: 4mm; border: 1px dashed #666; }
        .nom { font-weight: bold; font-size: 10.5pt; margin-bottom: 2mm; }
        .ligne { margin: 1mm 0; }
        .val { font-family: DejaVu Sans Mono, monospace; font-size: 11pt; font-weight: bold; }
        .petit { font-size: 7.5pt; color: #444; margin-top: 2mm; }
        .ignores { margin-top: 5mm; font-size: 8.5pt; }
    </style>
</head>
<body>
    <h1>Comptes KalanNet des enseignants — {{ $ecole->nomEcole }}</h1>
    <div class="entete">Fiche produite le {{ now()->format('d/m/Y à H:i') }} · {{ count($comptes) }} compte(s)</div>
    <div class="avert">
        Document confidentiel : découpez les coupons et remettez chacun en main propre à l'enseignant concerné,
        puis détruisez cette fiche. Chaque mot de passe est temporaire (valable jusqu'au {{ $finValidite }})
        et doit être changé à la première connexion.
    </div>

    <table class="coupons">
        @foreach(array_chunk($comptes, 2) as $paire)
            <tr>
                @foreach($paire as $c)
                    <td class="coupon">
                        <div class="nom">{{ $c['nom'] }}</div>
                        <div class="ligne">Site : <span class="val">{{ $site }}</span></div>
                        <div class="ligne">Identifiant : <span class="val">{{ $c['identifiant'] }}</span></div>
                        <div class="ligne">Mot de passe : <span class="val">{{ $c['mot_de_passe'] }}</span></div>
                        <div class="petit">Valable jusqu'au {{ $finValidite }}. À changer à la première connexion. Ne le communiquez à personne.</div>
                    </td>
                @endforeach
                @if(count($paire) === 1)<td></td>@endif
            </tr>
        @endforeach
    </table>

    @if($ignores)
        <div class="ignores">
            <strong>Sans compte :</strong>
            @foreach($ignores as $i)<div>— {{ $i }}</div>@endforeach
        </div>
    @endif
</body>
</html>
