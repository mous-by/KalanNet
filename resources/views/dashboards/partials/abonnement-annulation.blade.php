{{-- SupAdmin : annuler un abonnement (motif), puis le supprimer une fois annulé. --}}
@if($abonnementRow->statut === 'annule')
    <form method="POST" action="{{ route('dashboard.abonnements.supprimer', $abonnementRow) }}"
          onsubmit="return confirm(@js('Supprimer définitivement l’abonnement de '.$nomEcole.' et ses paiements ? Plus aucune trace ne restera.'))">
        @csrf
        @method('DELETE')
        <button class="btn btn-sm btn-outline-danger" type="submit"><i class="bi bi-trash me-1"></i>Supprimer</button>
    </form>
@else
    <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#annulerAbonnement{{ $abonnementRow->id }}"><i class="bi bi-x-circle me-1"></i>Annuler</button>
    <div class="modal fade text-start" id="annulerAbonnement{{ $abonnementRow->id }}" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" action="{{ route('dashboard.abonnements.annuler', $abonnementRow) }}" class="modal-content">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title fw-bold">Annuler l'abonnement · {{ $nomEcole }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
                </div>
                <div class="modal-body">
                    <p class="small mb-2">L'abonnement ({{ $abonnementRow->offre?->nom ?? 'offre inconnue' }}) et ses paiements seront marqués « annulés » :
                        ils sortent du chiffre d'affaires, le reçu ne se vérifie plus, la commission ou le reversement du revendeur encore dus sont annulés,
                        et les frais d'adhésion qu'ils réglaient redeviennent dus. L'école perd l'accès si elle n'a pas d'autre abonnement actif.</p>
                    <label class="form-label fw-semibold small">Motif</label>
                    <input type="text" name="motif" class="form-control" maxlength="255" minlength="3" required placeholder="Ex. : saisie en double, paiement remboursé">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Fermer</button>
                    <button class="btn btn-danger" type="submit"><i class="bi bi-x-circle me-1"></i>Annuler l'abonnement</button>
                </div>
            </form>
        </div>
    </div>
@endif
