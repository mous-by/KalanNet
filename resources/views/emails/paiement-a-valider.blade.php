<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Nouveau paiement à valider</title>
</head>
<body style="margin:0;padding:0;background:#f4f6f8;font-family:'Segoe UI',Arial,sans-serif;">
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
                        <h1 style="margin:0 0 14px;font-size:20px;color:#0a3d20;">Nouveau paiement à valider</h1>
                        <p style="margin:0 0 14px;color:#333;font-size:15px;line-height:1.6;">Bonjour {{ $nom }},</p>
                        <p style="margin:0 0 18px;color:#333;font-size:15px;line-height:1.6;">Une école vient d'envoyer sa preuve de paiement. Elle attend la validation pour que son abonnement soit activé.</p>
                        <table width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e3e8ec;border-radius:8px;font-size:14px;color:#333;">
                            <tr><td style="padding:10px 14px;color:#667;width:110px;border-bottom:1px solid #e3e8ec;">École</td><td style="padding:10px 14px;font-weight:600;border-bottom:1px solid #e3e8ec;">{{ $ecole }}</td></tr>
                            <tr><td style="padding:10px 14px;color:#667;border-bottom:1px solid #e3e8ec;">Montant</td><td style="padding:10px 14px;font-weight:600;border-bottom:1px solid #e3e8ec;">{{ $montant }}</td></tr>
                            <tr><td style="padding:10px 14px;color:#667;border-bottom:1px solid #e3e8ec;">Objet</td><td style="padding:10px 14px;font-weight:600;border-bottom:1px solid #e3e8ec;">{{ $objet }}</td></tr>
                            <tr><td style="padding:10px 14px;color:#667;border-bottom:1px solid #e3e8ec;">Canal</td><td style="padding:10px 14px;font-weight:600;border-bottom:1px solid #e3e8ec;">{{ $canal }}</td></tr>
                            <tr><td style="padding:10px 14px;color:#667;">Référence</td><td style="padding:10px 14px;font-weight:600;">{{ $reference }}</td></tr>
                        </table>
                        <p style="margin:24px 0 24px;text-align:center;">
                            <a href="{{ $lien }}" style="display:inline-block;background:#1a7a3c;color:#ffffff;text-decoration:none;font-weight:700;padding:12px 24px;border-radius:8px;">Vérifier et valider</a>
                        </p>
                    </td>
                </tr>
                <tr>
                    <td style="padding:16px 32px 24px;color:#889;font-size:12px;line-height:1.5;border-top:1px solid #eef1f4;">
                        Cet e-mail est envoyé automatiquement à chaque preuve de paiement reçue. Comparez la photo du reçu avec le dépôt réellement reçu avant de valider.
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
