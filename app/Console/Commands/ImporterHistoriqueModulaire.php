<?php

namespace App\Console\Commands;

use App\Services\Modulaire\ImportHistoriqueModulaire;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Reprise de l'historique d'une école en formation modulaire (fichier JSON lignes préparé hors de l'application).
 *
 *   php artisan kalannet:historique-modulaire fichier.jsonl --ecole=ID --simulation   tout est fait puis annulé : bilan seul
 *   php artisan kalannet:historique-modulaire fichier.jsonl --ecole=ID                import réel, en une seule transaction
 *   … --depuis=2015                                                                 seulement les promotions 2015 et suivantes
 *
 * L'école doit être en formation modulaire et vide (ni classe ni apprenant) : une reprise ne se fait qu'une fois et
 * ne touche jamais une autre école. Le bilan n'affiche que des effectifs ; le détail des anomalies (matricules) va
 * dans le fichier --rapport, à garder en privé. Le fichier source contient des données personnelles : ne jamais le
 * versionner, le supprimer du serveur après l'import.
 */
class ImporterHistoriqueModulaire extends Command
{
    protected $signature = 'kalannet:historique-modulaire
        {fichier : Fichier JSON lignes de l\'historique}
        {--ecole= : Identifiant de l\'école cible}
        {--depuis= : Première promotion reprise (ex. 2015) ; sans cette option, toutes les promotions}
        {--simulation : Tout faire puis tout annuler, pour voir le bilan}
        {--rapport= : Fichier où écrire le détail des anomalies (privé)}';

    protected $description = "Reprend l'historique d'une école en formation modulaire (cohortes, apprenants, notes, formateurs) dans une école vide";

    public function handle(): int
    {
        ini_set('memory_limit', '2048M');
        $idEcole = (int) $this->option('ecole');
        $fichier = (string) $this->argument('fichier');
        $ecole = DB::table('ecole')->where('idEcole', $idEcole)->first();

        if (!$ecole) {
            $this->error('École introuvable : précisez --ecole=ID.');

            return self::FAILURE;
        }
        if (!(int) ($ecole->formation_modulaire ?? 0)) {
            $this->error("« {$ecole->nomEcole} » n'est pas en formation modulaire.");

            return self::FAILURE;
        }
        $occupee = DB::table('classe')->where('idEcole', $idEcole)->exists() || DB::table('eleve')->where('id_ecole', $idEcole)->exists();
        if ($occupee) {
            $this->error("« {$ecole->nomEcole} » a déjà des classes ou des apprenants : la reprise ne se fait que dans une école vide.");

            return self::FAILURE;
        }
        if (!is_readable($fichier)) {
            $this->error('Fichier illisible.');

            return self::FAILURE;
        }

        $simulation = (bool) $this->option('simulation');
        $this->info(($simulation ? 'SIMULATION' : 'IMPORT').' dans « '.$ecole->nomEcole." » (école {$idEcole})");
        $depuis = $this->option('depuis') !== null ? (int) $this->option('depuis') : null;
        if ($depuis !== null && ($depuis < 1990 || $depuis > (int) date('Y') + 1)) {
            $this->error('--depuis : une année de promotion (ex. 2015).');

            return self::FAILURE;
        }
        if ($depuis) {
            $this->line("Promotions reprises : {$depuis} et suivantes (les apprenants sans promotion ne sont pas repris).");
        }
        $import = new ImportHistoriqueModulaire($fichier, $idEcole, $depuis);
        $this->table(['Table du fichier', 'Lignes'], collect($import->contenu())->map(fn ($n, $t) => [$t, $n])->values()->all());

        if (!$simulation && $this->input->isInteractive() && !$this->confirm('Lancer l\'import réel ?', false)) {
            return self::FAILURE;
        }

        $debut = microtime(true);
        DB::beginTransaction();
        try {
            $resultat = $import->importer();
            $simulation ? DB::rollBack() : DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->error('Échec, rien n\'a été enregistré : '.$e->getMessage());

            return self::FAILURE;
        }

        $this->table(['Bilan', 'Nombre'], collect($resultat['bilan'])->map(fn ($n, $k) => [$k, $n])->values()->all());
        if ($chemin = $this->option('rapport')) {
            file_put_contents($chemin, json_encode($resultat['anomalies'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            @chmod($chemin, 0600);
            $this->line("Détail des anomalies : {$chemin}");
        }
        $this->info(($simulation ? 'Simulation terminée, rien n\'a été enregistré' : 'Import terminé').' ('.round(microtime(true) - $debut).' s).');

        return self::SUCCESS;
    }
}
