<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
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
        .payeur { font-weight: bold; font-size: 11px; }
        .qr { width: 92px; height: 92px; margin-top: 5px; }
    </style>
</head>
<body>
    <div class="center">
        <div class="title">{{ $ecole?->nomEcole ?? __('finances.ecole_fallback') }}</div>
        <div>{{ $ecole?->adresseEcole ?? $ecole?->adresse ?? '' }}</div>
        <div>{{ $ecole?->telephoneEcole ?? $ecole?->telephone ?? '' }}</div>
        <div class="line"></div>
        <div><strong>{{ __('finances.recu_paiement_title') }}</strong></div>
        <div>{{ __('finances.num_hash', ['num' => $paiement->numero_recu]) }}</div>
        <div>{{ __('finances.ref_prefix', ['reference' => $paiement->reference]) }}</div>
    </div>

    <div class="line"></div>
    <table>
        <tr><td>{{ __('finances.th_date') }}</td><td class="right">{{ optional($paiement->date_paiement)->format('d/m/Y H:i') }}</td></tr>
        <tr><td>{{ __('finances.th_eleve') }}</td><td class="right">{{ $paiement->eleve?->prenom_eleve }} {{ $paiement->eleve?->nom_eleve }}</td></tr>
        <tr><td>{{ __('finances.label_classe') }}</td><td class="right">{{ $paiement->classe?->nom_classe }}</td></tr>
        <tr><td>{{ __('finances.th_motif') }}</td><td class="right">{{ $paiement->motif }}</td></tr>
        @if($moisPayes = \App\Support\MoisPayes::libelle($paiement->mois_payes))
        <tr><td>{{ __('finances.th_mois_payes') }}</td><td class="right"><strong>{{ $moisPayes }}</strong></td></tr>
        @endif
    </table>
    {{-- Payeur sur toute la largeur : lisible même sur un rouleau de 58 mm. --}}
    @php $payeur = $payeur ?? ['nom' => $paiement->nom_payeur, 'telephone' => $paiement->telephone]; @endphp
    @if($payeur['nom'] || $payeur['telephone'])
    <div class="line"></div>
    <div>{{ __('finances.th_payeur') }} :</div>
    <div class="payeur">{{ $payeur['nom'] ?: '—' }}</div>
    @if($payeur['telephone'])<div>{{ __('finances.th_telephone') }} : <strong>{{ $payeur['telephone'] }}</strong></div>@endif
    @endif
    <div class="line"></div>
    <table>
        <tr>
            <td>{{ __('finances.total_paye') }}</td>
            <td class="right amount">{{ \App\Support\Devise::format((float) ($paiement->montant_paye ?? $paiement->montant), $paiement->ecole ?? null) }}</td>
        </tr>
        @if(isset($reliquat) && $reliquat !== null)
        <tr>
            <td>{{ __('finances.th_reliquat') }}</td>
            <td class="right amount">{{ $reliquat > 0 ? \App\Support\Devise::format((float) $reliquat, $paiement->ecole ?? null) : __('finances.reliquat_solde') }}</td>
        </tr>
        @endif
    </table>
    <div class="line"></div>
    <div class="center">
        <img src="{{ $qrCode }}" class="qr" alt="QR Code">
        <div>{{ __('finances.scan_verify') }}</div>
    </div>
    <div class="line"></div>
    <div class="center">
        {{ __('finances.thank_you_payment') }}<br>
        KalanNet - {{ now()->format('d/m/Y H:i') }}
    </div>
</body>
</html>
