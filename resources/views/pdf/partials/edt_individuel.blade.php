{{-- Une page d'emploi du temps individuel : $enseignant, $annee, $ecole, $edt, $signataire, $periode (facultative). --}}
@php
    $lignes = fn ($texte) => collect(preg_split('/\R/', (string) $texte))->map(fn ($l) => trim($l))->filter()->values()->all();
    $nomAcademie = \App\Support\NomAcademie::sansPrefixe($ecole?->academieRef?->nom_academie ?? $ecole?->academie ?? '');
    $officielGauche = array_values(array_filter(array_merge(
        $lignes($ecole?->pays?->entete_document_gauche),
        [$nomAcademie !== '' ? __('bulletins.academie_de', ['name' => $nomAcademie]) : null],
    )));
    $officielDroite = $lignes($ecole?->pays?->entete_document_droite);
    $logo = !empty($ecole?->logoEcole) && is_file($f = public_path(ltrim($ecole->logoEcole, '/'))) ? $f : null;
    $creneaux = $edt->creneaux();
    $placement = $edt->placement();
    $jours = $edt->joursAffiches();
    $heures = $edt->heuresParSemaine();
    $hauteur = count($creneaux) ? min(18, max(7, 105 / count($creneaux))) : 14;
@endphp

    @if($officielGauche || $officielDroite || $logo)
        <table class="entete"><tr>
            <td style="width:40%">@foreach($officielGauche as $l)<div class="{{ $loop->first ? 'fort' : '' }}">{{ $l }}</div>@endforeach</td>
            <td style="width:20%">@if($logo)<img src="{{ $logo }}" alt="">@endif</td>
            <td style="width:40%">@foreach($officielDroite as $l)<div class="{{ $loop->first ? 'fort' : '' }}">{{ $l }}</div>@endforeach</td>
        </tr></table>
    @endif
    <div class="ecole">{{ $ecole?->nomProfessionnel ?: ($ecole?->nomEcole ?? '') }}</div>
    <div class="titre">EMPLOI DU TEMPS INDIVIDUEL</div>
    <table class="infos"><tr>
        <td><span class="lib">Professeur :</span> <strong>{{ $enseignant->nom_prenom_enseignant }}</strong></td>
        @if($enseignant->specialite)<td><span class="lib">Spécialité :</span> {{ $enseignant->specialite }}</td>@endif
        <td><span class="lib">Année scolaire :</span> {{ $annee->annee }}</td>
        @if(!empty($periode))<td><span class="lib">Période :</span> {{ $periode }}</td>@endif
        <td><span class="lib">Nombre d'heures :</span> <strong>{{ \App\Support\EmploiDuTempsIndividuel::format($heures) }}</strong> par semaine</td>
    </tr></table>

    @if(!$creneaux)
        <div class="vide">Aucun cours enregistré pour cet enseignant cette année.</div>
    @else
        <table class="grille">
            <thead><tr><th class="heure">Horaire</th>@foreach($jours as $jour)<th>{{ $jour }}</th>@endforeach</tr></thead>
            <tbody>
                @foreach($creneaux as $creneau)
                    <tr>
                        <td class="heure" style="height: {{ $hauteur }}mm">{{ str_replace('-', ' – ', $creneau) }}</td>
                        @foreach($jours as $jour)
                            <td>
                                @foreach($placement[$jour][$creneau] ?? [] as $cours)
                                    <div class="cours">
                                        <div>{{ \App\Support\ArabePdf::texte($cours->libelle_cours) }}</div>
                                        <div class="classe">{{ $cours->classe?->nom_classe }}</div>
                                    </div>
                                @endforeach
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <table class="pied"><tr>
        <td>Fait à ……………………, le ……………………<div style="font-size:6.4pt; color:#888; margin-top:1mm">Édité le {{ now()->format('d/m/Y') }}</div></td>
        <td class="signature">{{ $signataire }}</td>
    </tr></table>
