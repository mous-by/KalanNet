{{-- Message de premier paiement (abonnement + frais d'adhésion), activé par le SupAdmin : voir App\Support\CampagnePaiement. --}}
@php
    $campagne = \App\Support\CampagnePaiement::pour(auth()->user(), \App\Models\Ecole::withoutGlobalScopes()->find(session('idEcole')));
@endphp
@if($campagne)
    @php $avertissement = $campagne['niveau'] === 'avertissement'; @endphp
    <div class="alert {{ $avertissement ? 'alert-warning' : 'alert-info' }} border-0 border-start border-4 shadow-sm d-flex flex-wrap align-items-center gap-2 mb-3" role="{{ $avertissement ? 'alert' : 'status' }}" data-campagne-paiement="{{ $campagne['cle'] }}">
        <i class="bi {{ $avertissement ? 'bi-exclamation-triangle-fill' : 'bi-info-circle-fill' }} fs-5"></i>
        <div class="flex-grow-1" style="min-width: 220px;"><strong>{{ $avertissement ? 'Rappel important' : 'Information' }} :</strong> {{ $campagne['texte'] }}</div>
        <a href="{{ route('abonnements.index') }}" class="btn btn-sm {{ $avertissement ? 'btn-warning' : 'btn-primary' }} fw-bold"><i class="bi bi-credit-card me-1"></i>Payer maintenant</a>
        <button type="button" class="btn-close" aria-label="Masquer pour aujourd'hui" title="Masquer pour aujourd'hui" data-campagne-masquer></button>
    </div>
    @push('scripts')
    <script>
        (function () {
            const bandeau = document.querySelector('[data-campagne-paiement]');
            if (!bandeau) return;
            const cle = 'campagne_paiement_' + bandeau.dataset.campagnePaiement + '_' + new Date().toISOString().slice(0, 10);
            const lire = (k) => { try { return localStorage.getItem(k); } catch (e) { return null; } };
            const ecrire = (k) => { try { localStorage.setItem(k, '1'); } catch (e) {} };
            if (lire(cle + '_masque')) bandeau.remove();
            bandeau.querySelector('[data-campagne-masquer]')?.addEventListener('click', () => { ecrire(cle + '_masque'); bandeau.remove(); });
            // Avertissement : aussi une fenêtre, une fois par jour.
            @if($avertissement)
            if (!lire(cle + '_fenetre') && typeof Swal !== 'undefined') {
                window.addEventListener('load', () => setTimeout(() => {
                    if (document.querySelector('.modal.show, .swal2-container')) return;
                    ecrire(cle + '_fenetre');
                    Swal.fire({ icon: 'info', title: 'Merci de votre confiance !', text: @json($campagne['texte']), showCancelButton: true, confirmButtonText: 'Payer maintenant', cancelButtonText: 'Plus tard' })
                        .then((r) => { if (r.isConfirmed) window.location.href = @json(route('abonnements.index')); });
                }, 800));
            }
            @endif
        })();
    </script>
    @endpush
@endif
