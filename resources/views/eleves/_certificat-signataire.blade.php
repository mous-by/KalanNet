{{-- Certificat de fréquentation : signataire choisi à l'impression, retenu pour les prochains certificats de l'école. --}}
@php
    $ecoleCertificat = \App\Models\Ecole::withoutGlobalScopes()->find(session('idEcole') ?: auth()->user()->idEcole);
    $titreParCycle = \App\Support\PresentationBulletin::signataire($ecoleCertificat ?? (object) [], 'secondairegenerale');
@endphp
<div class="modal fade" id="modalCertificatFrequentation" tabindex="-1" aria-labelledby="modalCertificatFrequentationTitre" aria-hidden="true">
    <div class="modal-dialog">
        <form method="GET" action="#" target="_blank" class="modal-content" id="formCertificatFrequentation">
            <div class="modal-header">
                <h5 class="modal-title" id="modalCertificatFrequentationTitre"><i class="bi bi-patch-check me-2"></i>Certificat de fréquentation</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted">Qui signe le certificat ? Ce choix est retenu pour les prochains certificats.</p>
                <div class="mb-3">
                    <label class="form-label" for="certificat_signataire_titre">Titre</label>
                    <input type="text" name="signataire_titre" id="certificat_signataire_titre" class="form-control" maxlength="100"
                           value="{{ $ecoleCertificat?->certificat_signataire_titre }}" placeholder="{{ $titreParCycle }}">
                    <div class="form-text">Laissé vide : « {{ $titreParCycle }} ». Exemples : Le Censeur, Le Directeur des études.</div>
                </div>
                <div>
                    <label class="form-label" for="certificat_signataire_nom">Prénom et nom (facultatif)</label>
                    <input type="text" name="signataire_nom" id="certificat_signataire_nom" class="form-control" maxlength="150"
                           value="{{ $ecoleCertificat?->certificat_signataire_nom }}" placeholder="Ex. : Moussa Traoré">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
                <button type="submit" class="btn btn-primary" onclick="setTimeout(() => bootstrap.Modal.getInstance(document.getElementById('modalCertificatFrequentation'))?.hide(), 100)"><i class="bi bi-printer me-1"></i>Imprimer</button>
            </div>
        </form>
    </div>
</div>
<script>
    document.getElementById('modalCertificatFrequentation')?.addEventListener('show.bs.modal', (ev) => {
        const url = ev.relatedTarget?.dataset.url;
        if (url) document.getElementById('formCertificatFrequentation').action = url;
    });
</script>
