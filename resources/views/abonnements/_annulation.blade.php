{{-- SupAdmin : annuler un paiement payé (et l'abonnement qu'il a créé), puis le supprimer une fois annulé. --}}
@if(auth()->user()?->droit === 'SupAdmin')
    @if($paiement->statut === 'paye')
        <button type="button" class="btn btn-sm btn-outline-danger w-100 mt-1" data-bs-toggle="modal" data-bs-target="#annulerPaiement{{ $paiement->id }}"><i class="bi bi-x-circle me-1"></i>Annuler</button>
        <div class="modal fade text-start" id="annulerPaiement{{ $paiement->id }}" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <form method="POST" action="{{ route('abonnements.paiements.annuler', $paiement) }}" class="modal-content">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold">Annuler le paiement {{ $paiement->reference }}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
                    </div>
                    <div class="modal-body">
                        <p class="small mb-2">Le paiement{{ $paiement->abonnement_id ? ' et l’abonnement qu’il a créé' : '' }} de {{ $paiement->ecole?->nomEcole ?? 'l’école' }}
                            passent « annulés » : hors chiffre d'affaires, reçu invalide, commission ou reversement du revendeur encore dus annulés,
                            frais d'adhésion de nouveau dus. L'école perd l'accès si elle n'a pas d'autre abonnement actif.</p>
                        <label class="form-label fw-semibold small">Motif</label>
                        <input type="text" name="motif" class="form-control" maxlength="255" minlength="3" required placeholder="Ex. : validé par erreur">
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Fermer</button>
                        <button class="btn btn-danger" type="submit"><i class="bi bi-x-circle me-1"></i>Annuler le paiement</button>
                    </div>
                </form>
            </div>
        </div>
    @elseif($paiement->statut === 'annule')
        <form method="POST" action="{{ route('abonnements.paiements.supprimer', $paiement) }}" class="mt-1"
              onsubmit="return confirm(@js('Supprimer définitivement le paiement '.$paiement->reference.' (et son abonnement annulé) ? Plus aucune trace ne restera.'))">
            @csrf
            @method('DELETE')
            <button class="btn btn-sm btn-outline-danger w-100" type="submit"><i class="bi bi-trash me-1"></i>Supprimer</button>
        </form>
    @endif
@endif
