{{-- Emplois du temps individuels de tous les enseignants : récapitulatif des heures, puis une page chacun. --}}
<!DOCTYPE html>
<html lang="fr"><head><meta charset="UTF-8"><title>Emplois du temps individuels {{ $annee->annee }}</title>
<style>
    @include('pdf.partials.edt_individuel_style')
    .saut { page-break-after: always; }
    .recap { margin-top: 4mm; }
    .recap th, .recap td { border: 1px solid #111; padding: 1.4mm 2mm; font-size: 8.5pt; }
    .recap th { background: #f1f1f1; }
    .recap .nombre { text-align: center; width: 30mm; }
</style></head>
<body>
    <div class="saut">
        <div class="ecole">{{ $ecole?->nomProfessionnel ?: ($ecole?->nomEcole ?? '') }}</div>
        <div class="titre">EMPLOIS DU TEMPS INDIVIDUELS — RÉCAPITULATIF DES HEURES</div>
        <div style="text-align:center">Année scolaire {{ $annee->annee }}@if(!empty($periode)) — période {{ $periode }}@endif</div>
        <table class="recap">
            <thead><tr><th class="nombre">N°</th><th>Enseignant</th><th>Spécialité</th><th>Classes / cohortes</th><th class="nombre">Heures / semaine</th></tr></thead>
            <tbody>
                @foreach($edts as $edt)
                    <tr>
                        <td class="nombre">{{ $loop->iteration }}</td>
                        <td>{{ $edt->enseignant->nom_prenom_enseignant }}</td>
                        <td>{{ $edt->enseignant->specialite }}</td>
                        <td>{{ $edt->cours()->pluck('classe.nom_classe')->filter()->unique()->sort()->implode(', ') }}</td>
                        <td class="nombre"><strong>{{ \App\Support\EmploiDuTempsIndividuel::format($edt->heuresParSemaine()) }}</strong></td>
                    </tr>
                @endforeach
            </tbody>
            <tfoot><tr><th colspan="4" style="text-align:right">Total</th><th class="nombre">{{ \App\Support\EmploiDuTempsIndividuel::format($edts->sum(fn ($e) => $e->heuresParSemaine())) }}</th></tr></tfoot>
        </table>
        <table class="pied"><tr>
            <td>Fait à ……………………, le ……………………</td>
            <td class="signature">{{ $signataire }}</td>
        </tr></table>
    </div>
    @foreach($edts as $edt)
        <div class="{{ $loop->last ? '' : 'saut' }}">
            @include('pdf.partials.edt_individuel', ['enseignant' => $edt->enseignant, 'edt' => $edt])
        </div>
    @endforeach
</body></html>
