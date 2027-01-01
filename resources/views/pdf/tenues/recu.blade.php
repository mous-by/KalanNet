<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <title>Reçu tenue scolaire</title>
    <style>
        @page { margin: 10mm; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 9.5pt; color: #111; }
        .school-name { font-size: 12pt; font-weight: bold; text-align: center; }
        h1 { font-size: 12pt; text-align: center; margin: 4mm 0 1mm; }
        .numero { text-align: center; font-size: 9pt; margin-bottom: 3mm; }
        table.infos td { padding: 1mm 0; }
        table.lignes { width: 100%; border-collapse: collapse; margin-top: 3mm; }
        table.lignes th, table.lignes td { border: 1px solid #999; padding: 1.5mm; }
        table.lignes th { background: #eee; }
        .r { text-align: right; }
        .total td { font-weight: bold; }
        .annule { color: #b91c1c; font-weight: bold; text-align: center; font-size: 14pt; border: 2px solid #b91c1c; padding: 2mm; margin: 3mm 0; }
        .signature { margin-top: 10mm; }
    </style>
</head>
<body>
    @include('pdf.partials.nom_ecole_logo', ['ecole' => $ecole])
    <h1>Reçu — Tenue scolaire</h1>
    <div class="numero">N° {{ \App\Http\Controllers\TenueScolaireController::numeroRecu($paiement) }} du {{ \Illuminate\Support\Carbon::parse($paiement->date_paiement)->format('d/m/Y') }}</div>
    @if($paiement->statut === 'annule')<div class="annule">PAIEMENT ANNULÉ</div>@endif

    <table class="infos">
        <tr><td>Élève :</td><td><strong>{{ $vente->nom_eleve }} {{ $vente->prenom_eleve }}</strong>{{ $vente->matricule ? ' ('.$vente->matricule.')' : '' }}</td></tr>
        <tr><td>Classe :</td><td>{{ $vente->nom_classe }}{{ $vente->annee ? ' — '.$vente->annee : '' }}</td></tr>
    </table>

    <table class="lignes">
        <thead><tr><th>Article</th><th class="r">Qté</th><th class="r">Prix</th><th class="r">Montant</th></tr></thead>
        <tbody>
        @foreach($lignes as $l)
            <tr><td>{{ $l->libelle }}</td><td class="r">{{ $l->quantite }}</td><td class="r">{{ \App\Support\Devise::format((float) $l->prix_unitaire, $ecole) }}</td><td class="r">{{ \App\Support\Devise::format((float) $l->montant, $ecole) }}</td></tr>
        @endforeach
        </tbody>
        <tfoot>
            <tr class="total"><td colspan="3">Total de la vente</td><td class="r">{{ \App\Support\Devise::format((float) $vente->montant_total, $ecole) }}</td></tr>
            <tr class="total"><td colspan="3">Montant de ce paiement</td><td class="r">{{ \App\Support\Devise::format((float) $paiement->montant, $ecole) }}</td></tr>
            <tr><td colspan="3">Total payé à ce jour</td><td class="r">{{ \App\Support\Devise::format($payeApres, $ecole) }}</td></tr>
            <tr class="total"><td colspan="3">Reste à payer</td><td class="r">{{ \App\Support\Devise::format($reste, $ecole) }}</td></tr>
        </tfoot>
    </table>

    <div class="signature">Reçu par : {{ $caissier }}</div>
</body>
</html>
