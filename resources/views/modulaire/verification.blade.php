{{-- Page publique ouverte par le QR code d'un relevé ou d'une liste de la formation modulaire : données actuelles de KalanNet. --}}
@php $n = fn ($x) => \App\Support\Modulaire\DocumentsModulaires::note($x); @endphp
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>Vérification d'un document KalanNet</title>
    <style>
        body { margin: 0; background: #f4f6f8; font-family: 'Segoe UI', Arial, sans-serif; color: #10183f; }
        .carte { max-width: 620px; margin: 32px auto; background: #fff; border-radius: 12px; overflow: hidden; box-shadow: 0 4px 18px rgba(0,0,0,.08); }
        .bandeau { padding: 18px 24px; text-align: center; color: #fff; font-weight: 700; font-size: 18px; background: #1a7a3c; }
        .corps { padding: 20px 24px; }
        table { width: 100%; border-collapse: collapse; font-size: 14px; }
        td, th { padding: 7px 4px; border-bottom: 1px solid #e3e8ec; vertical-align: top; text-align: left; }
        td.l { color: #667; width: 40%; }
        th { font-size: 12px; color: #667; }
        .note { color: #667; font-size: 12px; margin-top: 14px; }
        .valide { color: #1a7a3c; font-weight: 600; } .session { color: #9a5b00; font-weight: 600; }
    </style>
</head>
<body>
<div class="carte">
    <div class="bandeau">✓ Document reconnu par KalanNet</div>
    <div class="corps">
        <table>
            <tr><td class="l">Document n°</td><td><strong>{{ $code }}</strong></td></tr>
            <tr><td class="l">Établissement</td><td>{{ $entete['ecole'] }}</td></tr>
            <tr><td class="l">Classe</td><td>{{ $entete['classe'] }}@if($entete['filiere']) — {{ $entete['filiere'] }}@endif</td></tr>
            @if(!empty($entete['palier']))<tr><td class="l">Palier</td><td>{{ $entete['palier'] }}</td></tr>@endif
            @isset($certificat)
                <tr><td class="l">Document</td><td>Certificat de fréquentation</td></tr>
                <tr><td class="l">{{ $certificat['femme'] ? 'Apprenante' : 'Apprenant' }}</td><td><strong>{{ \App\Support\NomEleve::complet($certificat['eleve']) }}</strong></td></tr>
                <tr><td class="l">Matricule</td><td>{{ $certificat['eleve']->matricule ?: '—' }}</td></tr>
                <tr><td class="l">Situation aujourd'hui</td><td class="valide">{{ $certificat['femme'] ? 'Inscrite' : 'Inscrit' }} dans cette classe</td></tr>
            @endisset
            @if(isset($releve))
                <tr><td class="l">Document</td><td>{{ $releve['competences'] ? 'Relevé de compétences' : 'Relevé de notes' }}</td></tr>
                <tr><td class="l">Apprenant</td><td><strong>{{ \App\Support\NomEleve::complet($releve['apprenant']) }}</strong></td></tr>
                <tr><td class="l">Matricule</td><td>{{ $releve['apprenant']->matricule ?: '—' }}</td></tr>
                <tr><td class="l">Modules validés</td><td>{{ $releve['valides'] }} / {{ $releve['lignes']->count() }}</td></tr>
                <tr><td class="l">Moyenne</td><td>{{ $releve['moyenne'] === null ? '—' : $n($releve['moyenne']).' / 100' }}</td></tr>
                <tr><td class="l">Mention</td><td>{{ $releve['mention'] ?? '—' }}</td></tr>
            @elseif(!isset($certificat))
                <tr><td class="l">Document</td><td>{{ $type === 'LA' ? 'Apprenants n\'ayant pas validé tous les modules' : 'Apprenants ayant validé tous les modules évalués' }}</td></tr>
                <tr><td class="l">Modules évalués</td><td>{{ $d['evalues'] }} sur {{ $d['referentiel'] }}</td></tr>
                <tr><td class="l">Apprenants sur la liste</td><td>{{ $liste->count() }}</td></tr>
            @endif
        </table>

        @if(isset($releve))
            @if($releve['lignes']->isNotEmpty())
                <table style="margin-top:14px">
                    <tr><th>N°</th><th>Module</th><th>Note</th><th>Observation</th></tr>
                    @foreach($releve['lignes'] as $l)
                        <tr><td>{{ $l['module']->numero }}</td><td>{{ $l['module']->intitule }}</td><td>{{ $n($l['retenue']) }}</td><td class="{{ $l['observation'] }}">{{ \App\Support\Modulaire\CalculModulaire::LIBELLES[$l['observation']] }}</td></tr>
                    @endforeach
                </table>
            @endif
        @elseif(!isset($certificat))
            <table style="margin-top:14px">
                <tr><th>Apprenant</th><th>Matricule</th></tr>
                @foreach($liste as $l)
                    <tr><td>{{ \App\Support\NomEleve::complet($l['apprenant']) }}</td><td>{{ $l['apprenant']->matricule }}</td></tr>
                @endforeach
            </table>
        @endif

        <p class="note">Ces informations sont celles de KalanNet aujourd'hui ({{ $entete['date'] }}). Si le document présenté en diffère, il a été modifié, ou des sessions ont eu lieu depuis son édition.</p>
    </div>
</div>
</body>
</html>
