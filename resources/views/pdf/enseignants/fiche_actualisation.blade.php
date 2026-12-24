<!DOCTYPE html>
<html lang="fr"><head><meta charset="UTF-8"><title>Fiche d'actualisation</title>
<style>
    body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #111; }
    h1 { font-size: 16px; text-align: center; margin: 4px 0 2px; }
    .sous { text-align: center; color: #555; margin-bottom: 12px; }
    table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
    td, th { border: 1px solid #999; padding: 5px 6px; vertical-align: top; }
    th { background: #eee; text-align: left; }
    .l { width: 32%; color: #444; }
    .vide td { height: 18px; }
    .sign td { border: none; padding-top: 30px; }
</style></head>
<body>
    <h1>FICHE D'ACTUALISATION – ENSEIGNANT</h1>
    <div class="sous">{{ $enseignant->ecole?->nomEcole }} · Éditée le {{ now()->format('d/m/Y') }}@if($enseignant->actualise_le) · Dernière actualisation : {{ \Illuminate\Support\Carbon::parse($enseignant->actualise_le)->format('d/m/Y') }}@endif</div>
    <p>Vérifiez les informations ci-dessous, corrigez à la main ce qui a changé, puis signez et remettez la fiche à la direction.</p>
    <table>
        <tr><th colspan="2">Identité</th></tr>
        <tr><td class="l">Nom et prénom</td><td>{{ $enseignant->nom_prenom_enseignant }}</td></tr>
        <tr><td class="l">Matricule</td><td>{{ $enseignant->matricule }}</td></tr>
        <tr><td class="l">Date et lieu de naissance</td><td>{{ $enseignant->date_naissance_enseignant }} {{ $enseignant->lieu_naissance_enseignant ? 'à '.$enseignant->lieu_naissance_enseignant : '' }}</td></tr>
        <tr><td class="l">Téléphone</td><td>{{ $enseignant->telephone_enseignant }}</td></tr>
        <tr><td class="l">E-mail</td><td>{{ $enseignant->email_enseignant }}</td></tr>
        <tr><td class="l">Situation familiale</td><td>{{ $enseignant->statut_matrimonial }}@if($enseignant->nombre_enfants !== null) · {{ $enseignant->nombre_enfants }} enfant(s)@endif</td></tr>
        <tr><th colspan="2">Situation professionnelle</th></tr>
        <tr><td class="l">Diplôme</td><td>{{ $enseignant->diplome_enseignant }}</td></tr>
        <tr><td class="l">Spécialité</td><td>{{ $enseignant->specialite }}</td></tr>
        <tr><td class="l">Contrat</td><td>{{ $enseignant->type_contrat_enseignant }}</td></tr>
        <tr><td class="l">Service employeur</td><td>{{ $enseignant->service_employeur }}</td></tr>
        <tr><td class="l">Ancienneté</td><td>{{ $enseignant->anciennete_annees }} an(s)</td></tr>
        @if($carriere = \App\Support\Modulaire\CarriereEnseignant::lire($enseignant->id_enseignant))
            <tr><th colspan="2">Carrière</th></tr>
            <tr><td class="l">Statut</td><td>{{ \App\Support\Modulaire\CarriereEnseignant::STATUTS[$carriere->statut_agent] ?? '' }}</td></tr>
            <tr><td class="l">Grade</td><td>{{ $carriere->grade }}</td></tr>
            <tr><td class="l">Corps</td><td>{{ $carriere->corps }}</td></tr>
            <tr><td class="l">Catégorie · classe · échelon</td><td>{{ $carriere->categorie }} · {{ $carriere->classe }} · {{ $carriere->echelon }}</td></tr>
            <tr><td class="l">Niveau d'étude · filière</td><td>{{ $carriere->niveau_etude }}@if($carriere->filiere) · {{ $carriere->filiere }}@endif</td></tr>
            <tr><td class="l">Recrutement · prise de service</td><td>{{ $carriere->annee_recrutement }}@if($carriere->date_prise_service) · {{ \Illuminate\Support\Carbon::parse($carriere->date_prise_service)->format('d/m/Y') }}@endif</td></tr>
            <tr><td class="l">N° décisions (recrutement · grade · avancement)</td><td>{{ $carriere->decision_recrutement }} · {{ $carriere->decision_grade }} · {{ $carriere->decision_avancement }}</td></tr>
            <tr><td class="l">Pays de naissance</td><td>{{ $carriere->pays_naissance }}</td></tr>
        @endif
    </table>
    <table>
        <tr><th>Expérience professionnelle : employeur</th><th>Poste</th><th style="width:20%">Période</th></tr>
        @foreach($experiences as $x)
            <tr><td>{{ $x->employeur }}</td><td>{{ $x->poste }}</td><td>{{ $x->annee_debut }}@if($x->annee_fin) – {{ $x->annee_fin }}@elseif($x->annee_debut) – {{ 'aujourd’hui' }}@endif</td></tr>
        @endforeach
        @for($i = 0; $i < 3; $i++)<tr class="vide"><td></td><td></td><td></td></tr>@endfor
    </table>
    <table>
        <tr><th>Classe</th><th>Matière ou module enseigné</th></tr>
        @forelse($affectations as $a)
            <tr><td>{{ $a->nom_classe }}</td><td>{{ $a->nom_matiere }}</td></tr>
        @empty
            <tr><td colspan="2">Aucune affectation.</td></tr>
        @endforelse
    </table>
    <table class="sign"><tr><td>Signature de l'enseignant</td><td style="text-align:right">Visa de la direction</td></tr></table>
</body></html>
