{{-- Reçu de paiement d'abonnement, A5 (dompdf, DejaVu Sans : accents et F CFA), sur le modèle du reçu A5 d'ETTC.
     Données : App\Services\Abonnements\RecuAbonnement::donnees() et $qr. --}}
@php
    $fcfa = fn ($n) => number_format((float) $n, 0, ',', ' ').' '.($devise === 'XOF' ? 'F CFA' : $devise);
    $logoChemin = public_path('assets/images/kalannet-logo-recu.png');
    $logo = is_file($logoChemin) ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($logoChemin)) : null;
    $premierPaiement = $adhesion > 0;
    $duree = (int) ($offre?->duree_jours ?? 0);
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 9mm 11mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 10px; color: #10183f; }
        .muted { color: #5d6b82; }
        .entete { text-align: center; }
        .marque { font-weight: bold; font-size: 15px; letter-spacing: 1px; }
        .vert { color: #0f7a35; } .jaune { color: #e0a800; } .rouge { color: #d0202a; }
        .pointilles { border-top: 1px dashed #000; margin: 4px 0; }
        .titre { font-weight: bold; font-size: 12px; letter-spacing: .5px; }
        table.lignes { width: 100%; border-collapse: collapse; margin-top: 8px; }
        table.lignes td { padding: 3px 0; border-bottom: 1px solid #dfe7f1; vertical-align: top; }
        table.lignes td.l { color: #5d6b82; width: 36%; }
        .montant { font-size: 17px; font-weight: bold; color: #0f7a35; }
        .statut { font-weight: bold; color: #257e34; }
        .echeance { font-weight: bold; color: #b42318; }
        .detail { font-size: 9px; color: #5d6b82; }
        .pied { width: 100%; margin-top: 6px; }
        .pied td { vertical-align: top; }
        .signature { height: 28px; border-bottom: 1px dotted #5d6b82; width: 150px; margin-top: 4px; }
        .petit { font-size: 8px; }
    </style>
</head>
<body>
    {{-- En-tête : logo centré, marque, éditeur, site, trait pointillé (comme le reçu ETTC). --}}
    <div class="entete">
        @if($logo)<img src="{{ $logo }}" width="62" height="62" alt="">@endif
        <div class="marque"><span class="vert">KAL</span><span class="jaune">AN</span><span class="rouge">NET</span></div>
        <div>Plateforme de gestion scolaire — Computer Service Barry</div>
        <div class="muted">{{ $site }}</div>
        <div class="pointilles"></div>
        <div class="titre">REÇU DE PAIEMENT — {{ $offre ? 'ABONNEMENT' : 'FRAIS D’ADHÉSION' }}</div>
        <div>N° {{ $numero }}</div>
    </div>
    <div class="pointilles"></div>

    <table class="lignes">
        <tr>
            <td class="l">Reçu de</td>
            <td><strong>{{ $ecole?->nomEcole ?? '—' }}</strong>@if($ecole?->adresse) — {{ $ecole->adresse }}@endif
                @if($admin)<div class="detail">Admin : {{ $admin->nomPrenom }}@if($admin->telephone) · {{ $admin->telephone }}@endif</div>@endif
            </td>
        </tr>
        <tr>
            <td class="l">Formule</td>
            <td>{{ $paiement->libelle_formule }}@if($offre)@if($duree > 0) — {{ $duree }} jours @else — licence sans date de fin @endif @endif</td>
        </tr>
        <tr>
            <td class="l">Nature</td>
            @php $trancheTexte = $paiement->adhesion_tranche ? 'tranche '.str_replace('/', ' sur ', $paiement->adhesion_tranche) : null; @endphp
            <td>@if(!$offre)Frais d’adhésion ({{ $trancheTexte ?? 'paiement seul' }})@else{{ $premierPaiement ? ($trancheTexte ? 'Abonnement + frais d’adhésion' : 'Premier paiement : abonnement + frais d’adhésion') : 'Renouvellement de l’abonnement' }}@endif
                @if($offre && $premierPaiement)<div class="detail">Abonnement {{ $fcfa($abonnementSeul) }} + frais d’adhésion ({{ $trancheTexte ?? 'une seule fois' }}) {{ $fcfa($adhesion) }}</div>@endif
            </td>
        </tr>
        <tr><td class="l">Montant payé</td><td class="montant">{{ $fcfa($montant) }}</td></tr>
        <tr>
            <td class="l">Date du paiement</td>
            <td>{{ optional($paiement->paye_at)->format('d/m/Y à H:i') }}
                @if($paiement->mode_paiement === 'MANUEL' && $paiement->created_at)<div class="detail">Preuve envoyée le {{ $paiement->created_at->format('d/m/Y à H:i') }}</div>@endif
            </td>
        </tr>
        <tr>
            <td class="l">Mode de paiement</td>
            <td>{{ $canal }}@if($paiement->transaction_ref) — transaction {{ $paiement->transaction_ref }}@endif
                <div class="detail">Référence KalanNet : {{ $paiement->reference }}</div>
            </td>
        </tr>
        @if($offre)
        <tr>
            <td class="l">Période couverte</td>
            <td>@if($debut && $fin)du {{ $debut->format('d/m/Y') }} au {{ $fin->format('d/m/Y') }}@elseif($debut)à partir du {{ $debut->format('d/m/Y') }}, sans date de fin @else — @endif</td>
        </tr>
        <tr>
            <td class="l">Échéance</td>
            <td>@if($fin)<span class="echeance">{{ $fin->format('d/m/Y') }}</span>
                    <span class="detail"> — {{ $joursRestants }} jour{{ $joursRestants > 1 ? 's' : '' }} restant{{ $joursRestants > 1 ? 's' : '' }} au {{ now()->format('d/m/Y') }}</span>
                    <div class="detail">Renouvelez avant cette date. Payer en avance ne fait perdre aucun jour : la nouvelle période commence à la fin de celle-ci.</div>
                @else Aucune : licence sans date de fin @endif
            </td>
        </tr>
        @endif
        <tr><td class="l">Statut</td><td class="statut">{{ $offre ? 'Payé — abonnement actif' : 'Payé — tranche des frais d’adhésion' }}</td></tr>
    </table>

    <table class="pied">
        <tr>
            <td>
                <div class="muted">{{ $validePar ? 'Paiement vérifié et validé par : '.$validePar : 'Paiement en ligne confirmé par l’opérateur.' }}</div>
                @if($paiement->reviewed_at)<div class="muted petit">le {{ $paiement->reviewed_at->format('d/m/Y à H:i') }}</div>@endif
                <div class="signature"></div>
                <div class="muted petit">Cachet et signature</div>
                <div class="muted petit" style="margin-top: 6px">Reçu délivré le {{ ($paiement->reviewed_at ?? $paiement->paye_at ?? now())->format('d/m/Y à H:i') }}. Conservez-le : il prouve le paiement de votre abonnement KalanNet.@if($verification)<br>Vérification : {{ $verification }}@endif</div>
            </td>
            <td style="text-align: right; width: 100px">
                <img src="{{ $qr }}" width="88" height="88" alt="">
                <div class="muted petit">Scannez pour lire ce reçu</div>
            </td>
        </tr>
    </table>
</body>
</html>
