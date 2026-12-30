{{-- En-tête des documents de licence : tutelle, logo, république ; nom et coordonnées de l'établissement. --}}
<table class="entete">
    <tr>
        <td style="width:40%">{{ mb_strtoupper($e['tutelle']) }}<br><span class="etoiles">*****</span></td>
        <td style="width:20%">@if($e['logo'])<img src="{{ $e['logo'] }}" class="logo" alt="">@endif</td>
        <td style="width:40%">{!! nl2br(e($e['republique'])) !!}</td>
    </tr>
</table>
<div class="ecole">{{ $e['ecole'] }}</div>
@if($e['adresse'] || $e['telephone'])
    <div class="coord">{{ $e['adresse'] }}@if($e['adresse'] && $e['telephone']) · @endif @if($e['telephone'])Tél. {{ $e['telephone'] }}@endif</div>
@endif
