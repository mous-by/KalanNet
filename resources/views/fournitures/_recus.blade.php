{{-- Après une remise (individuelle ou globale) : imprimer les reçus, ticket thermique ou A5. --}}
@if(session('recus_fournitures'))
    @php $ids = implode(',', session('recus_fournitures')); $n = count(session('recus_fournitures')); @endphp
    <div class="alert alert-light border d-flex flex-wrap align-items-center gap-2">
        <i class="bi bi-receipt fs-5 text-success"></i>
        <span class="me-auto fw-semibold">{{ $n > 1 ? "Imprimer les {$n} reçus de remise" : 'Imprimer le reçu de remise' }}</span>
        <a href="{{ route('fournitures.recus', ['eleves' => $ids, 'format' => 'thermique']) }}" target="_blank" class="btn btn-sm btn-success"><i class="bi bi-receipt me-1"></i>Ticket thermique</a>
        <a href="{{ route('fournitures.recus', ['eleves' => $ids, 'format' => 'a5']) }}" target="_blank" class="btn btn-sm btn-outline-success"><i class="bi bi-file-earmark-text me-1"></i>Format A5</a>
    </div>
@endif
