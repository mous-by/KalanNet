<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 12px; color: #111; }
        table { width: 100%; border-collapse: collapse; margin-top: 18px; }
        th, td { border: 1px solid #333; padding: 8px; }
        th { background: #f2f2f2; }
        .title { text-align: center; font-size: 18px; font-weight: bold; text-transform: uppercase; }
        .muted { color: #666; }
        .right { text-align: right; }
    </style>
</head>
<body>
    <div style="display:flex; justify-content:space-between;">
        <div>
            @if($ecole?->pays?->entete_document_gauche)
                <strong>{{ $ecole->pays->entete_document_gauche }}</strong><br>
            @endif
            {{ $ecole?->academie }}<br>{{ $ecole?->cap }}
        </div>
        <div class="right">
            @if($ecole?->pays?->entete_document_droite)
                <strong>{!! nl2br(e($ecole->pays->entete_document_droite)) !!}</strong>
            @endif
        </div>
    </div>
    <p class="title">{{ $ecole?->nomEcole ?? __('finances.ecole_fallback') }}</p>
    <p class="title">{{ __('finances.recu_paiement_num', ['num' => $paiement->numero_recu]) }}</p>
    <p class="muted">{{ __('finances.reference_date_line', ['reference' => $paiement->reference, 'date' => optional($paiement->date_paiement)->format('d/m/Y')]) }}</p>

    <table>
        <tr><th>{{ __('finances.th_eleve') }}</th><td>{{ $paiement->eleve?->prenom_eleve }} {{ $paiement->eleve?->nom_eleve }}</td></tr>
        <tr><th>{{ __('finances.label_classe') }}</th><td>{{ $paiement->classe?->nom_classe }}</td></tr>
        <tr><th>{{ __('finances.th_echeance') }}</th><td>{{ $paiement->echeance?->libelle ?? $paiement->motif }}</td></tr>
        @if($moisPayes = \App\Support\MoisPayes::libelle($paiement->mois_payes))
        <tr><th>{{ __('finances.th_mois_payes') }}</th><td><strong>{{ $moisPayes }}</strong></td></tr>
        @endif
        <tr><th>{{ __('finances.th_montant_paye') }}</th><td><strong>{{ \App\Support\Devise::format($paiement->montant_paye ?? $paiement->montant, $paiement->ecole ?? null) }}</strong></td></tr>
        @if(isset($reliquat) && $reliquat !== null)
        <tr><th>{{ __('finances.th_reliquat') }}</th><td><strong>{{ $reliquat > 0 ? \App\Support\Devise::format($reliquat, $paiement->ecole ?? null) : __('finances.reliquat_solde') }}</strong></td></tr>
        @endif
        <tr><th>{{ __('finances.th_payeur') }}</th>@php $payeur = $payeur ?? ['nom' => $paiement->nom_payeur, 'telephone' => $paiement->telephone]; @endphp<td>{{ $payeur['nom'] }}{{ $payeur['telephone'] ? ' - '.$payeur['telephone'] : '' }}</td></tr>
        <tr><th>{{ __('finances.th_mode_reglement') }}</th><td>{{ \App\Support\ModeReglement::libelle($paiement->mode_reglement) }}</td></tr>
    </table>

    <div style="margin-top:40px; text-align:right;">
        {{ __('finances.fait_par', ['nom' => auth()->user()->nomPrenom ?? '']) }}<br><br><br>
        {{ __('finances.signature_label') }}
    </div>
</body>
</html>
