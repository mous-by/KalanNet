{{-- Certificat de fréquentation scolaire d'un apprenant de la formation modulaire : une page, en-tête officiel, code de vérification. --}}
@php
    $a = $eleve;
    $nomComplet = \App\Support\NomEleve::complet($a);
    $parents = trim($pere.($pere !== '' && $mere !== '' ? ' et de ' : '').$mere);
    $classeDe = $annee_formation ? ($annee_formation === 1 ? '1re année' : $annee_formation.'e année') : null;
@endphp
<!DOCTYPE html>
<html lang="fr"><head><meta charset="UTF-8"><title>Certificat de fréquentation scolaire – {{ $nomComplet }}</title>@include('pdf.modulaire._style')
<style>
    .certificat { font-size: 13px; line-height: 2; text-align: justify; margin: 30px 22px 0; }
    .identite { border-collapse: collapse; margin: 6px 0 4px 12px; font-size: 13px; }
    .identite td { padding: 3px 6px; vertical-align: top; }
    .identite td.l { width: 110px; }
    .certificat b { font-size: 13.5px; }
    .fait { text-align: right; margin: 28px 22px 0; font-size: 12.5px; }
    .pied { width: 100%; border-collapse: collapse; margin-top: 18px; }
    .pied td { vertical-align: top; }
    .pied .verif { margin-top: 0; }
    .pied .signe { text-align: center; font-weight: bold; font-size: 12.5px; height: 120px; }
</style></head>
<body>
    @include('pdf.modulaire._entete')
    <div class="titre" style="margin-top:18px">Certificat de fréquentation scolaire</div>
    @if($annee_scolaire)<div class="c" style="font-size:11px">Année scolaire {{ $annee_scolaire }}</div>@endif

    <div class="certificat">
        <p>Je soussigné, le Directeur Général de l'établissement <b>{{ $e['ecole'] }}</b>, certifie que :</p>
        <table class="identite">
            <tr><td class="l">{{ $femme ? 'La nommée' : 'Le nommé' }}</td><td>: <b>{{ $nomComplet }}</b></td></tr>
            <tr><td class="l">{{ $femme ? 'Née le' : 'Né le' }}</td><td>: {{ $naissance ?? '…………………' }} à {{ $a->lieu_naiss ?: '…………………' }}</td></tr>
            @if($parents !== '')
                <tr><td class="l">{{ $femme ? 'Fille de' : 'Fils de' }}</td><td class="parents">: {{ $parents }}</td></tr>
            @endif
        </table>
        <p style="margin-top:10px">Est élève de l'établissement <b>{{ $e['ecole'] }}</b> où {{ $femme ? 'elle est inscrite' : 'il est inscrit' }} sous le numéro
            <b>{{ $a->matricule ?: '…………' }}</b> et fréquente la classe de {!! $classeDe ? '<b>'.e($classeDe).'</b> ' : '' !!}{{ $e['cycle'] ? '('.$e['cycle'].') ' : '' }}de la filière de formation
            <b>« {{ $doc->filiere?->nom_filiere ?? ($e['filiere'] ?? '—') }} »</b>.</p>
        <p>En foi de quoi je lui délivre le présent certificat pour servir et valoir ce que de droit.</p>
    </div>

    <div class="fait">Fait{{ $ville !== '' ? ' à '.$ville : '' }}, le {{ $e['date'] }}</div>
    <table class="pied"><tr>
        <td style="width:50%">@include('pdf.modulaire._verification', ['v' => $verification])</td>
        <td class="signe">Le Directeur Général</td>
    </tr></table>
</body></html>
