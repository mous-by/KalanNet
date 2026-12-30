@php
    $lignesTexte = fn ($texte) => collect(preg_split('/\R/', (string) $texte))->map(fn ($l) => trim($l))->filter()->values()->all();
    $nomAcademie = \App\Support\NomAcademie::sansPrefixe($ecole?->academieRef?->nom_academie ?? $ecole?->academie ?? '');
    $gauche = array_values(array_filter(array_merge($lignesTexte($ecole?->pays?->entete_document_gauche), [$nomAcademie !== '' ? __('bulletins.academie_de', ['name' => $nomAcademie]) : null])));
    $droite = $lignesTexte($ecole?->pays?->entete_document_droite);
    $nomEcole = $ecole?->nomProfessionnel ?: ($ecole?->nomEcole ?? '');
    $h = fn ($v) => $v === null ? '' : \App\Support\EmploiDuTempsIndividuel::format((float) $v);
    $titre = 'LISTE DES PROFESSEURS AYANT DES HEURES SUPPLÉMENTAIRES'
        .($filtres['libelle'] !== '' ? ' AU TITRE DU '.mb_strtoupper($filtres['libelle']) : '')
        .' DE L\'ANNÉE SCOLAIRE '.$annee->annee.($nomEcole !== '' ? ' – '.mb_strtoupper($nomEcole) : '');
@endphp
<!DOCTYPE html>
<html lang="fr"><head><meta charset="UTF-8"><title>Heures supplémentaires</title>
<style>
    @include('pdf.partials.edt_individuel_style')
    .liste th, .liste td { border: 1px solid #111; padding: 1.2mm 1.5mm; font-size: 8pt; }
    .liste th { background: #f1f1f1; text-align: center; }
    .liste .n { text-align: center; }
    .titre-liste { text-align: center; font-weight: bold; font-size: 10.5pt; margin: 3mm 0; }
    .saut { page-break-before: always; }
</style></head>
<body>
    <table class="entete"><tr>
        <td style="width:45%">@foreach($gauche as $l)<div class="{{ $loop->first ? 'fort' : '' }}">{{ $l }}</div>@endforeach</td>
        <td style="width:10%"></td>
        <td style="width:45%">@foreach($droite as $l)<div class="{{ $loop->first ? 'fort' : '' }}">{{ $l }}</div>@endforeach</td>
    </tr></table>
    <div class="titre-liste">{{ $titre }}</div>
    <table class="liste">
        <thead><tr><th>N°</th><th>PRÉNOM ET NOM</th><th>N° MLE</th><th>CORPS</th><th>STATUT</th><th>SPÉCIALITÉ</th><th>VOLUME HORAIRE NORMAL</th><th>VOLUME HORAIRE EXÉCUTÉ</th><th>NOMBRE HEURES SUP/SEM</th><th>PÉRIODE</th></tr></thead>
        <tbody>
            @forelse($lignes as $l)
                <tr>
                    <td class="n">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</td>
                    <td>{{ $l['enseignant']->nom_prenom_enseignant }}</td>
                    <td>{{ $l['enseignant']->matricule }}</td>
                    <td>{{ $l['carriere']->corps ?? '' }}</td>
                    <td>{{ \App\Support\Modulaire\HeuresSupplementaires::statut($l['carriere'], $l['enseignant']) }}</td>
                    <td>{{ $l['enseignant']->specialite }}</td>
                    <td class="n">{{ $l['normal'] ? $h($l['normal']) : '' }}</td>
                    <td class="n">{{ $h($l['execute']) }}</td>
                    <td class="n">{{ $l['sup'] === null ? 'à compléter' : $h($l['sup']) }}</td>
                    <td class="n">{{ $periode }}</td>
                </tr>
            @empty
                <tr><td colspan="10" class="n">Aucun enseignant avec des heures supplémentaires.</td></tr>
            @endforelse
        </tbody>
    </table>
    <table class="pied"><tr>
        <td>Fait à ……………………, le ……………………</td>
        <td class="signature">{{ $filtres['signataire'] }}</td>
    </tr></table>

    @if($avecEdt)
        @foreach($lignes as $l)
            <div class="saut">
                @include('pdf.partials.edt_individuel', ['enseignant' => $l['enseignant'], 'edt' => $l['edt'], 'signataire' => $filtres['signataire_edt'] ?? 'Le Directeur des Études'])
            </div>
        @endforeach
    @endif
</body></html>
