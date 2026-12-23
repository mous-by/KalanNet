{{-- En-tête officiel : Ministère, Direction nationale de l'ETP, Académie ; République ; logo et nom de l'établissement. --}}
<table class="entete">
    <tr>
        <td style="width:40%" class="centre">
            MINISTÈRE DE L'ÉDUCATION NATIONALE<br><span class="etoiles">*****</span><br>
            DIRECTION NATIONALE DE L'ENSEIGNEMENT<br>TECHNIQUE ET PROFESSIONNEL<br><span class="etoiles">*****</span><br>
            @if($e['academie'])ACADÉMIE D'ENSEIGNEMENT DE {{ $e['academie'] }}@endif
        </td>
        <td style="width:20%" class="centre">@if($e['logo'])<img src="{{ $e['logo'] }}" class="logo" alt="">@endif</td>
        <td style="width:40%" class="centre">RÉPUBLIQUE DU MALI<br>Un Peuple – Un But – Une Foi</td>
    </tr>
</table>
<div class="ecole">{{ $e['ecole'] }}</div>
@if($e['adresse'] || $e['telephone'])
    <div class="coord">{{ $e['adresse'] }}@if($e['adresse'] && $e['telephone']) · @endif @if($e['telephone'])Tél. {{ $e['telephone'] }}@endif</div>
@endif
