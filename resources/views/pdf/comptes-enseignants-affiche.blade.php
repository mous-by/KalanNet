<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Comptes des enseignants — QR code</title>
    <style>
        @page { margin: 14mm 16mm; }
        body { font-family: DejaVu Sans, sans-serif; color: #111827; text-align: center; }
        .logo { height: 24mm; margin-bottom: 3mm; }
        .ecole { font-size: 17pt; font-weight: bold; text-transform: uppercase; margin: 0; }
        .adresse { font-size: 9pt; color: #4b5563; margin-top: 1mm; }
        .trait { border-top: 2px solid #1d4ed8; width: 60%; margin: 5mm auto; }
        h1 { font-size: 24pt; color: #1d4ed8; margin: 0 0 2mm; }
        .sous-titre { font-size: 12pt; color: #374151; margin: 0 0 6mm; }
        .cadre { display: inline-block; border: 3px solid #1d4ed8; border-radius: 6mm; padding: 5mm; }
        .qr { width: 95mm; height: 95mm; }
        .lien-titre { font-size: 9.5pt; color: #4b5563; margin-top: 5mm; }
        .lien { font-family: DejaVu Sans Mono, monospace; font-size: 10pt; font-weight: bold; word-wrap: break-word; margin: 1mm 12mm 0; }
        table.etapes { width: 100%; margin-top: 7mm; border-collapse: separate; border-spacing: 3mm 0; }
        table.etapes td { width: 33%; vertical-align: top; background: #eff6ff; border-radius: 3mm; padding: 3.5mm 3mm; font-size: 10pt; text-align: left; }
        .num { font-size: 16pt; font-weight: bold; color: #1d4ed8; }
        .validite { margin-top: 7mm; font-size: 10.5pt; }
        .note { margin-top: 3mm; font-size: 8.5pt; color: #6b7280; }
    </style>
</head>
<body>
    @if($logo)<img src="{{ $logo }}" class="logo" alt="">@endif
    <p class="ecole">{{ $ecole->nomEcole }}</p>
    @if($ecole->adresse || $ecole->telephone)
        <div class="adresse">{{ collect([$ecole->adresse, $ecole->telephone ? 'Tél. '.$ecole->telephone : null])->filter()->implode(' · ') }}</div>
    @endif
    <div class="trait"></div>

    <h1>Enseignants : créez votre compte</h1>
    <p class="sous-titre">Scannez ce QR code avec l'appareil photo de votre téléphone</p>

    <div class="cadre"><img src="{{ $qr }}" class="qr" alt="QR code"></div>

    <div class="lien-titre">ou ouvrez ce lien :</div>
    <div class="lien">{{ $lien }}</div>

    <table class="etapes">
        <tr>
            <td><div class="num">1</div>Scannez le QR code ou ouvrez le lien.</td>
            <td><div class="num">2</div>Donnez votre nom, votre téléphone et choisissez votre mot de passe.</td>
            <td><div class="num">3</div>L'école valide votre demande : connectez-vous avec votre téléphone et ce mot de passe.</td>
        </tr>
    </table>

    <div class="validite">Inscriptions ouvertes jusqu'au <strong>{{ $ouvertJusquAu->format('d/m/Y à H:i') }}</strong></div>
    <div class="note">Réservé aux enseignants de l'établissement : aucun compte n'est ouvert sans la validation de l'école.
        Notez la référence affichée après l'envoi de votre demande. Ne partagez pas ce QR code hors de l'établissement.</div>
</body>
</html>
