{{-- Page publique ouverte par le QR code d'un reçu d'abonnement : authentique (données du reçu) ou non reconnu. --}}
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Vérification d'un reçu KalanNet</title>
    <style>
        body { margin: 0; background: #f4f6f8; font-family: 'Segoe UI', Arial, sans-serif; color: #10183f; }
        .carte { max-width: 520px; margin: 32px auto; background: #fff; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 18px rgba(0,0,0,.08); }
        .bandeau { padding: 18px 24px; text-align: center; color: #fff; font-weight: 700; font-size: 18px; }
        .ok { background: #1a7a3c; } .ko { background: #b42318; }
        .corps { padding: 20px 24px; }
        .marque { text-align: center; margin-bottom: 12px; }
        .marque img { width: 64px; height: 64px; }
        table { width: 100%; border-collapse: collapse; font-size: 14px; }
        td { padding: 8px 0; border-bottom: 1px solid #e3e8ec; vertical-align: top; }
        td.l { color: #667; width: 42%; }
        .note { color: #667; font-size: 12px; margin-top: 14px; }
    </style>
</head>
<body>
<div class="carte">
    @if($d)
        <div class="bandeau ok">✓ Reçu authentique</div>
        <div class="corps">
            <div class="marque"><img src="{{ asset('assets/images/kalannet-logo-recu.png') }}" alt="KalanNet"></div>
            <table>
                <tr><td class="l">Reçu n°</td><td><strong>{{ $d['numero'] }}</strong></td></tr>
                <tr><td class="l">École</td><td>{{ $d['ecole']?->nomEcole }}</td></tr>
                <tr><td class="l">Formule</td><td>{{ $d['paiement']->libelle_formule }}</td></tr>
                <tr><td class="l">Montant payé</td><td><strong>{{ number_format($d['montant'], 0, ',', ' ') }} {{ $d['devise'] === 'XOF' ? 'F CFA' : $d['devise'] }}</strong></td></tr>
                <tr><td class="l">Payé le</td><td>{{ optional($d['paiement']->paye_at)->format('d/m/Y') }}</td></tr>
                <tr><td class="l">Échéance</td><td>{{ $d['fin'] ? $d['fin']->format('d/m/Y') : 'Licence sans date de fin' }}</td></tr>
            </table>
            <p class="note">Ces informations viennent de KalanNet. Si elles diffèrent du reçu présenté, ce reçu a été modifié.</p>
        </div>
    @else
        <div class="bandeau ko">✗ Reçu non reconnu</div>
        <div class="corps">
            <p>Ce reçu ne correspond à aucun paiement validé dans KalanNet, ou il a été modifié.</p>
        </div>
    @endif
</div>
</body>
</html>
