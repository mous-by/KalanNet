<?php

namespace Tests\Integration;

use App\Models\AnneeScolaire;
use App\Models\Classe;
use App\Models\ModuleFormation;
use App\Support\Modulaire\ResultatsCohorte;
use Illuminate\Support\Facades\DB;

/** Cohorte de test de la formation modulaire : école ouverte au modulaire, filière TST de 3 modules, 3 apprenants. */
trait PreparationModulaire
{
    protected int $ecole;
    protected Classe $classe;
    protected ModuleFormation $m1;
    protected ModuleFormation $m2;
    protected ModuleFormation $m3;
    /** @var array<string, int> */
    protected array $eleves = [];

    protected function setUp(): void
    {
        parent::setUp();
        $ids = DB::table('utilisateurs')->where('droit', 'Admin')->where('statut', 1)->orderBy('idEcole')->limit(300)->pluck('idEcole');
        foreach ($ids as $id) {
            if (!\App\Support\SubscriptionGate::isBlocked((int) $id)
                && DB::table('utilisateurs')->where('idEcole', $id)->where('droit', 'Enseignant')->where('statut', 1)->whereNotNull('id_enseignant')->exists()) {
                $this->ecole = (int) $id;
                break;
            }
        }
        if (!isset($this->ecole)) {
            $this->markTestSkipped('Aucune école avec Admin, enseignants et abonnement en cours.');
        }

        DB::table('ecole')->where('idEcole', $this->ecole)->update(['formation_modulaire' => true]);
        $this->actingAs($this->adminComplet($this->ecole))->withSession(['idEcole' => $this->ecole]);

        $idCycle = DB::table('cycles_formation')->insertGetId(['id_ecole' => $this->ecole, 'code' => 'TBT', 'nom' => 'Test', 'duree_annees' => 4, 'duree_max_annees' => 6, 'actif' => 1]);
        $idFiliere = DB::table('filieres')->insertGetId(['id_ecole' => $this->ecole, 'code' => 'TST', 'nom_filiere' => 'Filière test', 'id_cycle' => $idCycle, 'actif' => 1]);
        $module = fn ($n, $rubrique, $general = false, $annee = 1) => ModuleFormation::withoutGlobalScopes()->create([
            'id_ecole' => $this->ecole, 'id_filiere' => $idFiliere, 'numero' => $n, 'intitule' => "Module test {$n}",
            'rubrique' => $rubrique, 'enseignement_general' => $general, 'annee_formation' => $annee, 'seuil' => 60, 'actif' => true,
        ]);
        $this->m1 = $module(1, 'particuliere');
        $this->m2 = $module(2, 'generale', true);
        $this->m3 = $module(3, 'particuliere', false, 2);

        $this->classe = Classe::withoutGlobalScopes()->create([
            'nom_classe' => 'TBT TST 2025', 'idEcole' => $this->ecole, 'ordreEnseignement' => 'secondairetechniqueetprofessionnel',
            'mode_evaluation' => 'modulaire', 'id_cycle' => $idCycle, 'id_filiere' => $idFiliere, 'promotion' => 2025,
        ]);
        $annee = AnneeScolaire::enCours($this->ecole)?->id_anneeScolaire ?? DB::table('anneescolaire')->value('id_anneeScolaire');
        foreach (['Awa', 'Bakary', 'Coumba'] as $prenom) {
            $this->eleves[$prenom] = DB::table('eleve')->insertGetId([
                'nom_eleve' => 'ZTEST', 'prenom_eleve' => $prenom, 'genre_eleve' => 'F', 'lieu_naiss' => 'Ségou', 'image' => '',
                'cas_social' => 0, 'date_inscription' => now()->toDateString(), 'id_classe' => $this->classe->id_classe,
                'id_annee' => $annee, 'id_ecole' => $this->ecole,
            ]);
        }
    }

    protected function url(ModuleFormation $m, string $action = ''): string
    {
        return "/modulaire/classes/{$this->classe->id_classe}/modules/{$m->id_module}".($action ? "/{$action}" : '');
    }

    protected function saisir(ModuleFormation $m, int $session, array $notes, array $absents = [], array $extra = [])
    {
        $champsNotes = [];
        foreach ($notes as $prenom => $note) {
            $champsNotes[$this->eleves[$prenom]] = $note;
        }
        $champsAbsents = [];
        foreach ($absents as $prenom) {
            $champsAbsents[$this->eleves[$prenom]] = 1;
        }

        return $this->post($this->url($m, 'notes'), ['session' => $session, 'notes' => $champsNotes, 'absent' => $champsAbsents] + $extra);
    }

    protected function resultat(string $prenom, ModuleFormation $m): array
    {
        return (new ResultatsCohorte($this->classe->fresh()))->resultat($this->eleves[$prenom], $m->id_module);
    }

}
