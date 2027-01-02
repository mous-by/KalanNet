{{-- Certificat de fréquentation scolaire d'un élève du secondaire général : une page A4. --}}
@php
    $nomComplet = trim($eleve->prenom_eleve.' '.mb_strtoupper((string) $eleve->nom_eleve));
    $parents = trim($pere.($pere !== '' && $mere !== '' ? ' et de ' : '').$mere);
    $logo = \App\Support\LogoEcole::dataUri($ecole);
    $naissance = \App\Support\DateNaissance::afficher($eleve->date_naissance, '');
@endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Certificat de fréquentation – {{ $nomComplet }}</title>
    <style>
        @page { margin: 26px 34px; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #000; }
        .entete { width: 100%; border-collapse: collapse; }
        .entete td { vertical-align: top; font-size: 10.5px; line-height: 1.5; text-align: center; }
        .etoiles { letter-spacing: 1px; }
        .logo { max-width: 70px; max-height: 70px; }
        .ecole { text-align: center; font-size: 15px; font-weight: bold; text-transform: uppercase; margin-top: 12px; }
        .coord { text-align: center; font-size: 10.5px; margin-top: 2px; }
        .titre { text-align: center; font-size: 17px; font-weight: bold; text-transform: uppercase; margin: 34px auto 4px; border: 1.5px solid #000; padding: 8px 0; width: 75%; }
        .sous { text-align: center; font-size: 11px; }
        .numero { margin: 18px 0 0 22px; font-size: 11.5px; }
        .texte { font-size: 13px; line-height: 2; text-align: justify; margin: 18px 22px 0; }
        .identite { border-collapse: collapse; margin: 6px 0 4px 12px; font-size: 13px; }
        .identite td { padding: 3px 6px; vertical-align: top; }
        .identite td.l { width: 120px; }
        .fait { text-align: right; margin: 34px 22px 0; font-size: 12.5px; }
        .signe { text-align: right; margin: 10px 40px 0 0; font-weight: bold; font-size: 12.5px; height: 130px; }
    </style>
</head>
<body>
    <table class="entete">
        <tr>
            <td style="width: 40%">
                @if($ecole?->pays?->entete_document_gauche)
                    <strong>{!! nl2br(e($ecole->pays->entete_document_gauche)) !!}</strong><br><span class="etoiles">*****</span><br>
                @endif
                @if($e['academie'])ACADÉMIE D'ENSEIGNEMENT DE {{ mb_strtoupper($e['academie']) }}@endif
                @if(!empty($e['cap']))<br>CENTRE D'ANIMATION PÉDAGOGIQUE DE {{ mb_strtoupper($e['cap']) }}@endif
            </td>
            <td style="width: 20%">@if($logo)<img src="{{ $logo }}" class="logo" alt="">@endif</td>
            <td style="width: 40%">
                @if($ecole?->pays?->entete_document_droite)<strong>{!! nl2br(e($ecole->pays->entete_document_droite)) !!}</strong>@endif
            </td>
        </tr>
    </table>
    <div class="ecole">{{ $e['ecole'] }}</div>
    @if($ecole?->adresse || $ecole?->telephone)
        <div class="coord">{{ $ecole->adresse }}@if($ecole->adresse && $ecole->telephone) · @endif @if($ecole->telephone)Tél. {{ $ecole->telephone }}@endif</div>
    @endif

    <div class="titre">Certificat de fréquentation scolaire</div>
    @if($annee)<div class="sous">Année scolaire {{ $annee }}</div>@endif
    <div class="numero">N° ………… / {{ now()->format('Y') }}</div>

    <div class="texte">
        @php
            $titreSansArticle = trim(preg_replace("/^(Le|La|Les)\s+|^L'/u", '', $signataireTitre));
            $titreMinuscule = mb_strtolower(mb_substr($signataireTitre, 0, 1)).mb_substr($signataireTitre, 1);
            $soussigne = preg_match('/^La\s/u', $signataireTitre) ? 'soussignée' : 'soussigné';
        @endphp
        <p>Je {{ $soussigne }}, @if($signataireNom)<b>{{ $signataireNom }}</b>, {{ $titreSansArticle }}@else{{ $titreMinuscule }}@endif de l'établissement <b>{{ $e['ecole'] }}</b>, certifie que :</p>
        <table class="identite">
            <tr><td class="l">{{ $femme ? 'La nommée' : 'Le nommé' }}</td><td>: <b>{{ $nomComplet }}</b></td></tr>
            <tr><td class="l">{{ $femme ? 'Née le' : 'Né le' }}</td><td>: {{ $naissance !== '' ? $naissance : '…………………' }} à {{ $eleve->lieu_naiss && $eleve->lieu_naiss !== 'Non renseigné' ? $eleve->lieu_naiss : '…………………' }}</td></tr>
            @if($parents !== '')
                <tr><td class="l">{{ $femme ? 'Fille de' : 'Fils de' }}</td><td>: {{ $parents }}</td></tr>
            @endif
        </table>
        <p style="margin-top: 10px">est {{ $femme ? 'inscrite' : 'inscrit' }} dans notre établissement sous le numéro matricule <b>{{ $eleve->matricule ?: '…………' }}</b>
            @if(!empty($modulaire))et suit régulièrement la formation @if(!empty($filiere))<b>{{ $filiere }}</b>, @endif{{ 'cohorte' }} <b>{{ $e['classe'] }}</b>@else et fréquente régulièrement la classe de <b>{{ $e['classe'] }}</b>@endif{{ $annee ? ' au titre de l\'année scolaire '.$annee : '' }}.</p>
        <p>En foi de quoi, le présent certificat lui est délivré pour servir et valoir ce que de droit.</p>
    </div>

    <div class="fait">Fait{{ $ville !== '' ? ' à '.$ville : ' à …………………' }}, le {{ now()->format('d/m/Y') }}</div>
    <div class="signe">{{ $signataireTitre }}@if($signataireNom)<div style="margin-top: 60px; font-weight: bold; text-decoration: underline">{{ $signataireNom }}</div>@endif</div>
</body>
</html>
