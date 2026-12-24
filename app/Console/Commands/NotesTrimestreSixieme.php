<?php

namespace App\Console\Commands;

use App\Models\Classe;
use App\Support\TrimestreFondamental1;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Fondamental I, 6e année : notes de trimestre saisies au-dessus de 10 avant que KalanNet ne les limite à 10 (une
 * composition « sur 20 » était acceptée jusqu'à 20). Chaque évaluation concernée est ramenée sur 10 en entier :
 * toutes ses notes sont multipliées par 10 / barème (barème = valeur du type de note, souvent 20 ; --sur pour en
 * imposer un autre). Simulation par défaut ; --appliquer enregistre, après une sauvegarde des anciennes notes.
 */
class NotesTrimestreSixieme extends Command
{
    protected $signature = 'kalannet:notes-trimestre-6e
        {--ecole= : seulement cette école (id)}
        {--evaluation= : seulement cette évaluation (id)}
        {--sur= : barème à utiliser (ex. 20 ou 30) au lieu de la valeur du type de note}
        {--appliquer : enregistrer (sinon simulation)}';

    protected $description = 'Ramène sur 10 les notes de trimestre de 6e année (Fondamental I) saisies au-dessus de 10';

    public function handle(): int
    {
        $sur = $this->option('sur') !== null ? (float) str_replace(',', '.', (string) $this->option('sur')) : null;
        if ($sur !== null && $sur <= 10) {
            $this->error('--sur doit être supérieur à 10.');

            return self::FAILURE;
        }

        $evaluations = DB::table('ligne_evaluation as le')
            ->join('classe as c', 'c.id_classe', '=', 'le.id_classe')
            ->where('c.ordreEnseignement', 'fondamentale1')
            ->where(fn ($q) => $q->whereNull('le.mois')->orWhere('le.mois', '')->orWhere('le.mois', 0))
            ->where('le.note', '>', 10)
            ->when($this->option('ecole'), fn ($q, $id) => $q->where('c.idEcole', (int) $id))
            ->when($this->option('evaluation'), fn ($q, $id) => $q->where('le.id_evaluation', (int) $id))
            ->distinct()->pluck('le.id_evaluation');

        if ($evaluations->isEmpty()) {
            $this->info('Aucune note de trimestre au-dessus de 10 en Fondamental I.');

            return self::SUCCESS;
        }

        $lignesTableau = [];
        $aConvertir = [];
        foreach ($evaluations as $idEvaluation) {
            $lignes = DB::table('ligne_evaluation')->where('id_evaluation', $idEvaluation)->get(['id_ligneEvaluation', 'id_classe', 'id_matiere', 'id_note', 'id_trimestre', 'note']);
            $premiere = $lignes->first();
            $classe = Classe::withoutGlobalScopes()->find($premiere->id_classe);
            $valeurType = (float) DB::table('note')->where('id_note', $premiere->id_note)->value('valeur');
            $bareme = $sur ?? ($valeurType > 10 ? $valeurType : null);
            $notes = $lignes->pluck('note')->filter(fn ($n) => $n !== null)->map(fn ($n) => (float) $n);
            $max = (float) $notes->max();

            $decision = match (true) {
                !TrimestreFondamental1::concerne($classe) => 'ignorée : pas une classe de 6e (le trimestre ne compte pas)',
                $bareme === null => 'à vérifier : barème inconnu (utiliser --sur)',
                $max > $bareme => 'à vérifier : une note dépasse '.$this->nombre($bareme).' (utiliser --sur)',
                default => 'à ramener sur 10 (× 10 / '.$this->nombre($bareme).')',
            };
            if (str_starts_with($decision, 'à ramener')) {
                $aConvertir[$idEvaluation] = ['bareme' => $bareme, 'lignes' => $lignes];
            }
            $lignesTableau[] = [
                $idEvaluation, $classe?->idEcole, $classe?->nom_classe,
                DB::table('matiere')->where('id_matiere', $premiere->id_matiere)->value('nom_matiere'),
                DB::table('trimestre')->where('id_trimestre', $premiere->id_trimestre)->value('nom_trimestre') ?? '—',
                $notes->count(), $notes->filter(fn ($n) => $n > 10)->count(), $this->nombre($max), $decision,
            ];
        }

        $this->table(['Évaluation', 'École', 'Classe', 'Matière', 'Période', 'Notes', '> 10', 'Max', 'Décision'], $lignesTableau);
        $nbNotes = collect($aConvertir)->sum(fn ($e) => $e['lignes']->whereNotNull('note')->count());
        $this->line(count($aConvertir).' évaluation(s) à ramener sur 10, '.$nbNotes.' note(s) recalculée(s) (toutes les notes de chaque évaluation, pas seulement celles au-dessus de 10).');

        if (!$this->option('appliquer')) {
            $this->warn('Simulation : rien n\'est modifié. Relancer avec --appliquer pour enregistrer.');

            return self::SUCCESS;
        }
        if ($aConvertir === []) {
            return self::SUCCESS;
        }

        $sauvegarde = 'sauvegardes/notes_trimestre_6e_'.now()->format('Ymd_His').'.json';
        Storage::disk('local')->put($sauvegarde, json_encode(collect($aConvertir)->map(fn ($e) => [
            'bareme' => $e['bareme'],
            'notes' => $e['lignes']->pluck('note', 'id_ligneEvaluation'),
        ]), JSON_PRETTY_PRINT));

        DB::transaction(function () use ($aConvertir) {
            foreach ($aConvertir as $e) {
                foreach ($e['lignes'] as $ligne) {
                    if ($ligne->note !== null) {
                        DB::table('ligne_evaluation')->where('id_ligneEvaluation', $ligne->id_ligneEvaluation)
                            ->update(['note' => round((float) $ligne->note * 10 / $e['bareme'], 2)]);
                    }
                }
            }
        });

        $this->info('Notes ramenées sur 10. Anciennes notes sauvegardées dans storage/app/'.$sauvegarde.'.');

        return self::SUCCESS;
    }

    private function nombre(float $n): string
    {
        return rtrim(rtrim(number_format($n, 2, ',', ''), '0'), ',');
    }
}
