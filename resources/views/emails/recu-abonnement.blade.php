<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Paiement validé</title>
</head>
<body style="margin:0;padding:0;background:#f4f6f8;font-family:'Segoe UI',Arial,sans-serif;">
@php $fcfa = fn ($n) => number_format((float) $n, 0, ',', ' ').' '.($devise === 'XOF' ? 'F CFA' : $devise); @endphp
<table width="100%" cellpadding="0" cellspacing="0" style="background:#f4f6f8;padding:32px 16px;">
    <tr>
        <td align="center">
            <table width="580" cellpadding="0" cellspacing="0" style="max-width:580px;width:100%;background:#ffffff;border-radius:12px;overflow:hidden;">
                <tr><td style="height:6px;background:#1a7a3c;"></td></tr>
                <tr>
                    <td style="background:#0a3d20;padding:22px 32px;text-align:center;">
                        <span style="font-size:26px;font-weight:900;letter-spacing:1px;color:#f5c518;">Kalan</span><span style="font-size:26px;font-weight:900;letter-spacing:1px;color:#ffffff;">Net</span>
                    </td>
                </tr>
                <tr>
                    <td style="padding:28px 32px 8px;">
                        <h1 style="margin:0 0 14px;font-size:20px;color:#0a3d20;">Paiement validé : merci !</h1>
                        <p style="margin:0 0 18px;color:#333;font-size:15px;line-height:1.6;">Le paiement {{ $offre ? 'de l’abonnement' : 'des frais d’adhésion' }} de <strong>{{ $ecole?->nomEcole }}</strong> a été vérifié et validé. Votre reçu n° <strong>{{ $numero }}</strong> est joint à cet e-mail (PDF).</p>
                        <table width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e3e8ec;border-radius:8px;font-size:14px;color:#333;">
                            <tr><td style="padding:10px 14px;color:#667;width:150px;border-bottom:1px solid #e3e8ec;">Formule</td><td style="padding:10px 14px;font-weight:600;border-bottom:1px solid #e3e8ec;">{{ $paiement->libelle_formule }}</td></tr>
                            <tr><td style="padding:10px 14px;color:#667;border-bottom:1px solid #e3e8ec;">Montant payé</td><td style="padding:10px 14px;font-weight:600;border-bottom:1px solid #e3e8ec;">{{ $fcfa($montant) }}@if($adhesion > 0)<div style="font-weight:400;color:#889;font-size:12px;margin-top:4px;">dont frais d’adhésion {{ $fcfa($adhesion) }}</div>@endif</td></tr>
                            <tr><td style="padding:10px 14px;color:#667;border-bottom:1px solid #e3e8ec;">Payé le</td><td style="padding:10px 14px;font-weight:600;border-bottom:1px solid #e3e8ec;">{{ optional($paiement->paye_at)->format('d/m/Y à H:i') }}</td></tr>
                            @if($offre)<tr><td style="padding:10px 14px;color:#667;">Échéance</td><td style="padding:10px 14px;font-weight:600;">{{ $fin ? $fin->format('d/m/Y') : 'Licence sans date de fin' }}</td></tr>@endif
                        </table>
                        <p style="margin:24px 0;text-align:center;">
                            <a href="{{ $lienRecu }}" style="display:inline-block;background:#1a7a3c;color:#ffffff;text-decoration:none;font-weight:700;padding:12px 24px;border-radius:8px;">Voir le reçu dans KalanNet</a>
                        </p>
                    </td>
                </tr>
                <tr>
                    <td style="padding:16px 32px 24px;color:#889;font-size:12px;line-height:1.5;border-top:1px solid #eef1f4;">
                        Cet e-mail est envoyé automatiquement après la validation de votre paiement. Le reçu reste disponible dans KalanNet, page Abonnements.
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
