{{-- Bilan d'un import Word ou d'une copie d'emploi du temps. --}}
@if(session('resultats_edt'))
    <div class="card shadow-sm mb-3 border-0 border-start border-4 border-success">
        <div class="card-body">
            <h6 class="fw-bold mb-2"><i class="bi bi-check2-circle text-success me-1"></i>Emplois du temps enregistrés</h6>
            <ul class="mb-0 small">
                @foreach(session('resultats_edt') as $r)
                    <li>
                        <strong>{{ $r['classe'] }}</strong> :
                        @if($r['saute'])
                            <span class="text-danger">non modifiée, {{ $r['saute'] }}.</span>
                        @else
                            {{ $r['cours'] }} cours.
                            @if($r['ignores'])<span class="text-warning-emphasis">Cases laissées vides : {{ implode(', ', $r['ignores']) }}.</span>@endif
                        @endif
                    </li>
                @endforeach
            </ul>
            <div class="small text-muted mt-2">L'enseignant de chaque cours est celui de la matière dans la classe (Classes → matières). Une matière sans enseignant donne un cours sans enseignant, à compléter dans la grille.</div>
        </div>
    </div>
@endif
