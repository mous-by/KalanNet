@extends('layouts.app')

@section('content')
    {{-- Ouverte en scannant le QR code du bon de fournitures : vérification, garantie, remise d'un clic et reçu. --}}
    <div class="row justify-content-center">
        <div class="col-12 col-md-8 col-lg-6">
            @if(session('success'))
                <div class="alert alert-success border-0 border-start border-success border-4"><i class="bi bi-check-circle-fill me-1"></i>{{ session('success') }}</div>
            @endif
            @if(session('error'))
                <div class="alert alert-danger border-0 border-start border-danger border-4"><i class="bi bi-x-octagon-fill me-1"></i>{{ session('error') }}</div>
            @endif
            @include('fournitures._recus')

            <div class="card theme-card shadow-sm">
                <div class="card-header theme-header"><i class="bi bi-box-seam me-1"></i>Bon de fournitures : vérification</div>
                <div class="card-body">
                    <div class="d-flex align-items-center gap-3 mb-3">
                        @if($photo = \App\Support\PhotoEleve::url($eleve->image))
                            <img src="{{ $photo }}" alt="" style="width: 72px; height: 72px; object-fit: cover; border-radius: 12px;">
                        @else
                            <div class="d-flex align-items-center justify-content-center bg-light" style="width: 72px; height: 72px; border-radius: 12px;"><i class="bi bi-person fs-2 text-muted"></i></div>
                        @endif
                        <div>
                            <div class="fs-5 fw-bold">{{ $eleve->prenom_eleve }} {{ mb_strtoupper($eleve->nom_eleve) }}</div>
                            <div class="text-muted small">{{ $eleve->matricule }}</div>
                            <div>{{ $eleve->classe?->nom_classe }} · {{ $annee?->annee }}</div>
                        </div>
                    </div>

                    <div class="d-flex align-items-center gap-2 mb-3 small">
                        @if($garantie)
                            <span class="badge bg-success"><i class="bi bi-shield-check me-1"></i>Garantie payée</span>
                            <span class="text-muted">{{ number_format((float) $garantie->montant, 0, ',', ' ') }} F le {{ \Illuminate\Support\Carbon::parse($garantie->paye_le)->format('d/m/Y') }}</span>
                        @else
                            <span class="badge bg-warning text-dark"><i class="bi bi-cash-coin me-1"></i>Garantie à payer</span>
                            <span class="text-muted">{{ number_format($montantGarantie, 0, ',', ' ') }} F, une seule fois pour tout le cycle</span>
                        @endif
                    </div>

                    @if(!$secondaire)
                        <div class="alert alert-warning mb-0">Cet élève n'est pas au secondaire : le bon de fournitures ne s'applique pas.</div>
                    @elseif((int) $eleve->etat_dossier !== 0)
                        <div class="alert alert-warning mb-0">Le dossier de cet élève n'est plus actif (sorti, transféré…). Vérifiez avant toute remise.</div>
                    @elseif($dejaRemis)
                        <div class="p-3 rounded-3 text-center mb-3" style="background: #fee2e2; color: #991b1b;">
                            <div class="fs-1"><i class="bi bi-x-circle-fill"></i></div>
                            <div class="fw-bold fs-5">Déjà servi pour {{ $annee?->annee }}</div>
                            <div>Fournitures remises le {{ \Illuminate\Support\Carbon::parse($dejaRemis->remis_le)->format('d/m/Y à H:i') }}@if($dejaRemis->par) par {{ $dejaRemis->par }}@endif.</div>
                        </div>
                        <div class="d-flex flex-wrap justify-content-center gap-2">
                            <a href="{{ route('fournitures.recus', ['eleves' => $eleve->id_eleve, 'format' => 'thermique']) }}" target="_blank" class="btn btn-sm btn-outline-success"><i class="bi bi-receipt me-1"></i>Reçu thermique</a>
                            <a href="{{ route('fournitures.recus', ['eleves' => $eleve->id_eleve, 'format' => 'a5']) }}" target="_blank" class="btn btn-sm btn-outline-success"><i class="bi bi-file-earmark-text me-1"></i>Reçu A5</a>
                            <form method="POST" action="{{ route('fournitures.annuler', $eleve->id_eleve) }}" class="d-inline" onsubmit="return confirm('Annuler cette remise (enregistrée par erreur) ?');">
                                @csrf @method('DELETE')
                                <button type="submit" class="btn btn-link btn-sm text-danger">Annuler cette remise (erreur)</button>
                            </form>
                        </div>
                    @else
                        <div class="p-3 rounded-3 text-center mb-3" style="background: #dcfce7; color: #166534;">
                            <div class="fs-1"><i class="bi bi-check-circle-fill"></i></div>
                            <div class="fw-bold fs-5">Bon valable : pas encore servi pour {{ $annee?->annee }}</div>
                        </div>
                        @if(!$garantie && !$peutEncaisser)
                            <div class="alert alert-warning small mb-0">La garantie de {{ number_format($montantGarantie, 0, ',', ' ') }} F doit d'abord être encaissée par une personne autorisée à encaisser.</div>
                        @else
                            <form method="POST" action="{{ route('fournitures.remettre', $eleve->id_eleve) }}" @unless($garantie) onsubmit="return confirm('Encaisser {{ number_format($montantGarantie, 0, ',', ' ') }} F de garantie dans la caisse et enregistrer la remise ?');" @endunless>
                                @csrf
                                <button type="submit" class="btn btn-success btn-lg w-100">
                                    <i class="bi bi-box-seam me-1"></i>{{ $garantie ? 'Enregistrer la remise des fournitures' : 'Encaisser '.number_format($montantGarantie, 0, ',', ' ').' F et remettre les fournitures' }}
                                </button>
                            </form>
                        @endif
                    @endif

                    @if($historique->isNotEmpty())
                        <hr>
                        <div class="fw-bold small text-uppercase text-muted mb-2">Remises enregistrées</div>
                        <ul class="list-unstyled small mb-0">
                            @foreach($historique as $h)
                                <li><i class="bi bi-check2 text-success me-1"></i>{{ $h['annee'] }} : le {{ \Illuminate\Support\Carbon::parse($h['remis_le'])->format('d/m/Y') }}@if($h['par']) par {{ $h['par'] }}@endif</li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>
            <div class="text-center mt-3"><a href="{{ route('fournitures.classe', ['id_classe' => $eleve->id_classe, 'id_annee' => $eleve->id_annee]) }}" class="small">Voir toute la classe</a></div>
        </div>
    </div>
@endsection
