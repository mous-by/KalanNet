<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Liste des candidats au {{ $e['examen'] }} {{ $e['session'] }}</title>
    <style>
        @page { margin: 18px 20px 18px; }
        body { font-family: DejaVu Sans, sans-serif; color: #000; font-size: 9.5px; line-height: 1.2; }
        table { border-collapse: collapse; }
        .suite { page-break-before: always; }
        .entete { width: 100%; margin-bottom: 4px; }
        .entete td { vertical-align: bottom; padding: 0; }
        .cap { font-size: 14px; font-weight: bold; text-align: center; }
        .titre { font-size: 11px; font-weight: bold; background: #d9d9d9; padding: 2px 6px; display: inline-block; }
        .liste { width: 100%; table-layout: fixed; }
        .liste th { border: 1px solid #000; font-weight: normal; font-size: 8px; padding: 2px 1px; text-align: center; vertical-align: middle; }
        .liste td { border: 1px solid #000; height: 25px; padding: 1px 3px; word-wrap: break-word; vertical-align: middle; }
        .ctr { text-align: center; }
        .nb { margin-top: 6px; font-weight: bold; font-size: 10.5px; text-align: center; background: #d9d9d9; padding: 2px; }
        .bas { width: 100%; margin-top: 6px; font-size: 9.5px; }
        .bas td { vertical-align: top; padding: 0; }
    </style>
</head>
<body>
    @foreach($pages as $p => $groupe)
        {{-- Recto : identité de l'élève et de ses parents. --}}
        <div class="{{ $p > 0 ? 'suite' : '' }}">
            <table class="entete">
                <tr>
                    <td style="width: 34%;"><span class="titre">LISTE DES CANDIDATS AU {{ $e['examen'] }} {{ $e['session'] }}</span></td>
                    <td style="width: 32%;" class="cap">CAP {{ mb_strtoupper((string) $e['cap']) }}</td>
                    <td style="width: 34%; text-align: right;">ÉCOLE FONDAMENTALE DE : <strong>{{ $e['ecole'] }}</strong></td>
                </tr>
            </table>
            <table class="liste">
                <thead>
                    <tr>
                        <th rowspan="2" style="width: 4%;">N° place</th>
                        <th rowspan="2" style="width: 13%;">PRÉNOMS de l'élève</th>
                        <th rowspan="2" style="width: 10%;">NOM de l'élève<br>(par ordre alphabétique)</th>
                        <th rowspan="2" style="width: 3.5%;">Sexe</th>
                        <th colspan="4" style="width: 21%;">Date et lieu de naissance</th>
                        <th rowspan="2" style="width: 6%;">Nationalité de l'élève</th>
                        <th rowspan="2" style="width: 9%;">Prénom du père</th>
                        <th rowspan="2" style="width: 7.5%;">Nom du père</th>
                        <th rowspan="2" style="width: 9%;">Prénom de la mère</th>
                        <th rowspan="2" style="width: 7.5%;">Nom de la mère</th>
                        <th rowspan="2" style="width: 6%;">Option {{ $e['examen'] }}</th>
                    </tr>
                    <tr>
                        <th style="width: 3.5%;">Jour</th>
                        <th style="width: 3.5%;">Mois</th>
                        <th style="width: 4.5%;">Année</th>
                        <th style="width: 9.5%;">Lieu</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($groupe as $i => $l)
                        <tr>
                            <td class="ctr">{{ $p * 15 + $i + 1 }}</td>
                            <td>{{ $l['prenom'] }}</td>
                            <td>{{ mb_strtoupper($l['nom']) }}</td>
                            <td class="ctr">{{ $l['sexe'] }}</td>
                            <td class="ctr">{{ $l['jour'] }}</td>
                            <td class="ctr">{{ $l['mois'] }}</td>
                            <td class="ctr">{{ $l['annee'] }}</td>
                            <td>{{ $l['lieu'] }}</td>
                            <td>{{ $l['nationalite'] }}</td>
                            <td>{{ $l['prenom_pere'] }}</td>
                            <td>{{ $l['nom_pere'] ? mb_strtoupper($l['nom_pere']) : '' }}</td>
                            <td>{{ $l['prenom_mere'] }}</td>
                            <td>{{ $l['nom_mere'] ? mb_strtoupper($l['nom_mere']) : '' }}</td>
                            <td class="ctr">{{ $l['option'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @if($dateLimite)
                <div class="nb">NB : Cette fiche doit parvenir au CAP avant le {{ $dateLimite->translatedFormat('j F Y') }}</div>
            @endif
        </div>

        {{-- Verso : scolarité et statut, mêmes lignes. --}}
        <div class="suite">
            <table class="liste">
                <thead>
                    <tr>
                        <th style="width: 4%;">N°</th>
                        <th style="width: 9%;">ANNÉE DE RECRUTEMENT</th>
                        <th style="width: 7%;">ANNÉE 7è</th>
                        <th style="width: 9%;">AJOURNEMENT</th>
                        <th style="width: 10%;">RÉF AJOURNEMENT</th>
                        <th style="width: 7%;">SCO 2C</th>
                        <th style="width: 7%;">SC9è</th>
                        <th style="width: 8%;">STATUT ÉLÈVE</th>
                        <th style="width: 27%;">ÉCOLE</th>
                        <th style="width: 12%;">STATUT ÉCOLE</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($groupe as $i => $l)
                        <tr>
                            <td class="ctr">{{ $p * 15 + $i + 1 }}</td>
                            <td class="ctr">{{ $l['annee_recrutement'] }}</td>
                            <td class="ctr">{{ $l['annee_7e'] }}</td>
                            <td class="ctr">{{ $l['ajournement'] }}</td>
                            <td class="ctr">{{ $l['ref_ajournement'] }}</td>
                            <td class="ctr">{{ $l['sco_2c'] }}</td>
                            <td class="ctr">{{ $l['sc_9e'] }}</td>
                            <td class="ctr">{{ $l['statut_eleve'] }}</td>
                            <td>{{ $e['ecole'] }}</td>
                            <td class="ctr">{{ $e['statut_ecole'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <table class="bas">
                <tr>
                    <td style="width: 55%;">Prénoms et noms du directeur d'école :<br><br><strong>{{ $directeur }}</strong></td>
                    <td style="width: 45%;">
                        * Mettre M ou F pour le sexe<br>
                        * Mettre le nom du pays pour la nationalité<br>
                        * Mettre Classique ou Arabe pour l'option
                    </td>
                </tr>
            </table>
        </div>
    @endforeach
</body>
</html>
