<!DOCTYPE html>
<html lang="fr"><head><meta charset="UTF-8"><title>{{ $titre }}</title>@include('pdf.modulaire._style')</head>
<body>
    @include('pdf.modulaire._entete')
    <div class="titre">{{ $titre }}</div>
    @include('pdf.modulaire._contexte')
    <p class="petit">{{ $d['evalues'] }} module(s) évalué(s) sur {{ $d['referentiel'] }} au référentiel de la filière.</p>
    @include('pdf.modulaire._grille_dettes', [
        'numeros' => $d['modules']->pluck('numero')->all(), 'evalues' => $d['evalues'],
        'rangs' => $lignes->values()->map(fn ($l) => [
            'nom' => mb_strtoupper($l['apprenant']->nom_eleve).' '.$l['apprenant']->prenom_eleve, 'matricule' => $l['apprenant']->matricule,
            'notes' => $d['modules']->mapWithKeys(fn ($m) => [$m->numero => $l['notes'][$m->id_module]['retenue']])->all(),
            'valides' => $l['valides'], 'a_reprendre' => $l['a_reprendre'], 'moyenne' => $l['moyenne_competences'], 'mention' => $l['mention'],
        ])->all(),
    ])
    <p class="petit">Effectif de la liste : {{ $lignes->count() }} sur {{ $doc->apprenants->count() }} · Édité le {{ $e['date'] }}</p>
    <table class="signatures">
        <tr>
            <td style="width:33%">Le Directeur Général<br>de l'établissement</td>
            <td style="width:34%">Le Directeur de l'Académie<br>d'enseignement</td>
            <td style="width:33%">Le Directeur National de l'Enseignement<br>Technique et Professionnel</td>
        </tr>
    </table>
    @include('pdf.modulaire._verification', ['v' => $verification])
</body></html>
