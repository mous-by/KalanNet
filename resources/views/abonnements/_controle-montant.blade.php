{{-- Demande par dépôt en attente : montant dû (calculé par le serveur) et montant lu sur la photo du reçu. --}}
@if($paiement->mode_paiement === 'MANUEL' && $paiement->statut === 'en_attente')
    @php $controle = $paiement->controleMontant(); @endphp
    <div class="small text-muted mt-1">Montant dû : {{ number_format($paiement->montant, 0, ',', ' ') }} FCFA ({{ $paiement->detail_montant_du }})</div>
    <div class="small fw-semibold mt-1 {{ ['ok' => 'text-success', 'superieur' => 'text-primary', 'conteste' => 'text-danger', 'non_lu' => 'text-warning-emphasis'][$controle['etat']] }}">{{ $controle['texte'] }}</div>
@endif
