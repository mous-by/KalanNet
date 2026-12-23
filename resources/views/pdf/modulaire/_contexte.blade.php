<table class="contexte">
    <tr>
        <td><b>Classe :</b> {{ $e['classe'] }}</td>
        <td><b>Cycle :</b> {{ $e['cycle'] ?? '—' }}</td>
        <td class="r"><b>Promotion :</b> {{ $e['promotion'] }}@if($e['groupe']) · <b>Groupe :</b> {{ $e['groupe'] }}@endif</td>
    </tr>
    <tr><td colspan="3"><b>Filière :</b> {{ $e['filiere'] ?? '—' }}</td></tr>
    @if(!empty($e['palier']))<tr><td colspan="3"><b>{{ $e['palier'] }}</b></td></tr>@endif
</table>
