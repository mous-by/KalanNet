<?php

namespace App\Support\Modulaire;

use App\Models\Classe;
use App\Models\Eleve;
use App\Models\ModuleFormation;
use App\Models\NoteModule;
use App\Models\SessionModule;
use Illuminate\Support\Collection;

/**
 * Résultats d'une cohorte modulaire : notes de chaque session, note retenue, observation, moyennes.
 * Tout est chargé en trois requêtes puis calculé en mémoire avec CalculModulaire.
 */
class ResultatsCohorte
{
    /** @var Collection<int, ModuleFormation> par id_module */
    public Collection $modules;

    /** @var Collection<int, Collection<int, SessionModule>> id_module => sessions triées par numéro */
    public Collection $sessions;

    /** @var array<int, array<int, array<int, array{note: ?float, absent: bool}>>> id_module => id_eleve => numéro => note */
    private array $notes = [];

    /** $arreteesSeulement : ce que voient les parents, sans les sessions en cours de saisie. */
    /** $jusquAnnee : palier (CAP du BT) — seulement les modules des années 1 à N. */
    public function __construct(public Classe $classe, public bool $arreteesSeulement = false, public ?int $jusquAnnee = null)
    {
        $this->modules = ModuleFormation::withoutGlobalScopes()
            ->where('id_filiere', $classe->id_filiere)->where('actif', true)
            ->when($jusquAnnee, fn ($q) => $q->whereNotNull('annee_formation')->where('annee_formation', '<=', $jusquAnnee))
            ->orderBy('numero')->get()->keyBy('id_module');

        $this->sessions = SessionModule::withoutGlobalScopes()
            ->where('id_classe', $classe->id_classe)
            ->when($arreteesSeulement, fn ($q) => $q->whereNotNull('arretee_le'))
            ->orderBy('numero')->get()
            ->groupBy('id_module');

        $numeros = $this->sessions->flatten()->pluck('numero', 'id_session_module')->all();
        $modulesDesSessions = $this->sessions->flatten()->pluck('id_module', 'id_session_module')->all();

        if ($numeros) {
            NoteModule::withoutGlobalScopes()->whereIn('id_session_module', array_keys($numeros))
                ->get(['id_session_module', 'id_eleve', 'note', 'absent'])
                ->each(function (NoteModule $n) use ($numeros, $modulesDesSessions) {
                    $this->notes[$modulesDesSessions[$n->id_session_module]][$n->id_eleve][$numeros[$n->id_session_module]] = [
                        'note' => $n->note, 'absent' => $n->absent,
                    ];
                });
        }
    }

    /** Apprenants actifs de la cohorte, par nom. */
    public static function apprenants(Classe $classe): Collection
    {
        return Eleve::withoutGlobalScopes()->where('id_classe', $classe->id_classe)->where('etat_dossier', 0)
            ->orderBy('nom_eleve')->orderBy('prenom_eleve')
            ->get(['id_eleve', 'nom_eleve', 'prenom_eleve', 'matricule', 'genre_eleve']);
    }

    public function sessionsDe(int $idModule): Collection
    {
        return $this->sessions->get($idModule, collect());
    }

    public function derniereSession(int $idModule): ?SessionModule
    {
        return $this->sessionsDe($idModule)->last();
    }

    /** Évalué dès qu'une première session a eu lieu (au moins une note) ou a été arrêtée. */
    public function evalue(int $idModule): bool
    {
        return !empty($this->notes[$idModule]) || $this->sessionsDe($idModule)->contains(fn ($s) => $s->estArretee());
    }

    /** @return array<int, array{note: ?float, absent: bool}> numéro => note, sessions < $avant si donné */
    public function notesDe(int $idEleve, int $idModule, ?int $avant = null): array
    {
        $notes = $this->notes[$idModule][$idEleve] ?? [];
        if ($avant !== null) {
            $notes = array_filter($notes, fn ($n) => $n < $avant, ARRAY_FILTER_USE_KEY);
        }
        ksort($notes);

        return $notes;
    }

    /** @return array{session1: ?float, session2: ?float, retenue: ?float, observation: string, sessions: int} */
    public function resultat(int $idEleve, int $idModule): array
    {
        $module = $this->modules->get($idModule);
        $notes = $this->notesDe($idEleve, $idModule);
        $retenue = CalculModulaire::noteRetenue($notes);
        $evalue = $this->evalue($idModule);
        $colonnes = CalculModulaire::colonnes($notes);

        return $colonnes + [
            'retenue' => $retenue,
            'observation' => CalculModulaire::observation($retenue, (float) ($module->seuil ?? 60), $evalue),
            'sessions' => count($notes),
        ];
    }

    /**
     * Convoqués à la session $numero d'un module : tous à la session 1 ; ensuite ceux dont la note
     * retenue aux sessions précédentes reste sous le seuil (ou qui n'ont aucune note).
     *
     * @param  iterable<int>  $idsEleves
     * @return list<int>
     */
    public function convoques(int $idModule, int $numero, iterable $idsEleves): array
    {
        $seuil = (float) ($this->modules->get($idModule)->seuil ?? 60);
        $ids = [];
        foreach ($idsEleves as $id) {
            if ($numero <= 1 || (CalculModulaire::noteRetenue($this->notesDe($id, $idModule, $numero)) ?? 0.0) < $seuil) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /** Moyenne pondérée sur 100 ; relevé de compétences : sans l'enseignement général. */
    public function moyenne(int $idEleve, bool $competencesSeulement = false): ?float
    {
        $lignes = [];
        foreach ($this->modules as $id => $module) {
            if ($competencesSeulement && $module->enseignement_general) {
                continue;
            }
            $lignes[] = [
                'note' => CalculModulaire::noteRetenue($this->notesDe($idEleve, $id)),
                'coefficient' => $module->coefficient(),
                'evalue' => $this->evalue($id),
            ];
        }

        return CalculModulaire::moyenne($lignes);
    }

    /** Effectifs Validé / Session d'un module évalué parmi les apprenants donnés. */
    public function bilan(int $idModule, iterable $idsEleves): array
    {
        $bilan = [CalculModulaire::VALIDE => 0, CalculModulaire::SESSION => 0, CalculModulaire::NON_EVALUE => 0];
        foreach ($idsEleves as $id) {
            $bilan[$this->resultat($id, $idModule)['observation']]++;
        }

        return $bilan;
    }
}
