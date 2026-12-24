<table class="verif"><tr>
    @if($v['qr'])<td><img src="{{ $v['qr'] }}" alt=""></td>@endif
    <td style="padding-left:6px">Document n° <b>{{ $v['code'] }}</b> édité le {{ $e['date'] }} par KalanNet.@if($v['qr'])<br>Scannez le code pour vérifier ce document en ligne.@endif</td>
</tr></table>
