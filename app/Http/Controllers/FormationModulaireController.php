<?php

namespace App\Http\Controllers;

use App\Models\Classe;
use App\Models\CycleFormation;
use App\Models\Filiere;
use App\Models\ModuleFormation;
use App\Support\Modulaire\Acces;
use App\Support\Modulaire\ExcelModules;
use App\Support\Modulaire\Referentiels;
use App\Support\Modulaire\Rubriques;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Formation modulaire (ETP), lot 1 : paramétrage des cycles (BT, CAP…), des filières et du référentiel des modules.
 * Réservé aux écoles que le SupAdmin a ouvertes au modulaire.
 */
class FormationModulaireController extends Controller
{
    /** Cycles proposés à une école qui n'en a pas encore (règles du DE de l'IFP de Ségou, modifiables ensuite). */
    public const CYCLES_PAR_DEFAUT = [
        // Le BT passe par le CAP en fin de 2e année (palier) ; le CAP reste aussi un cycle à part entière.
        ['code' => 'BT', 'nom' => 'Brevet de technicien', 'duree_annees' => 4, 'duree_max_annees' => 6, 'palier_code' => 'CAP', 'palier_annee' => 2],
        ['code' => 'CAP', 'nom' => 'Certificat d\'aptitude professionnelle', 'duree_annees' => 2, 'duree_max_annees' => 4],
    ];

    public const ORDRE_ETP = 'secondairetechniqueetprofessionnel';

    public function index()
    {
        $ecole = $this->autoriser();
        $cycles = CycleFormation::query()->withCount('filieres')->orderBy('code')->get();
        $filieres = Filiere::query()->whereNotNull('code')->with('cycle')->withCount('modules')->orderBy('code')->get();
        $referentiel = Referentiels::lire('ifp_segou');
        $codesPresents = $filieres->pluck('code')->all();
        // Promotions sorties masquées : seulement les cohortes de l'année choisie (« toutes » pour tout voir).
        $toutes = Classe::query()->where('mode_evaluation', Classe::MODE_MODULAIRE)
            ->orderByDesc('promotion')->orderBy('nom_classe')->get();
        $annee = \App\Support\ClassesAnnee::choisie(request()->query('annee'), $ecole?->idEcole ? (int) $ecole->idEcole : null);
        $cohortes = \App\Support\ClassesAnnee::filtrer($toutes, $annee);

        return view('configuration.modulaire.index', [
            'ecole' => $ecole,
            'cycles' => $cycles,
            'filieres' => $filieres,
            'referentiel' => $referentiel,
            'codesPresents' => $codesPresents,
            'cohortes' => $cohortes,
            'annee' => $annee,
            'annees' => \App\Support\ClassesAnnee::annees(),
            'masquees' => $toutes->count() - $cohortes->count(),
            'peutParametrer' => Acces::peutParametrer(),
        ]);
    }

    /* ---------------- Cycles ---------------- */

    public function cyclesParDefaut()
    {
        $ecole = $this->autoriser(true);
        foreach (self::CYCLES_PAR_DEFAUT as $cycle) {
            $existant = CycleFormation::withoutGlobalScopes()->firstOrCreate(
                ['id_ecole' => $ecole->idEcole, 'code' => $cycle['code']],
                $cycle + ['actif' => true],
            );
            // Un BT déjà créé sans palier reçoit le palier CAP.
            if (!empty($cycle['palier_code']) && !$existant->palier_code) {
                $existant->update(['palier_code' => $cycle['palier_code'], 'palier_annee' => $cycle['palier_annee']]);
            }
        }

        return back()->with('success', 'Cycles BT et CAP créés. Vous pouvez modifier leurs durées.');
    }

    public function cycleStore(Request $request)
    {
        $ecole = $this->autoriser(true);
        $data = $this->validerCycle($request, $ecole->idEcole);
        CycleFormation::create($data + ['id_ecole' => $ecole->idEcole, 'actif' => true]);

        return back()->with('success', 'Cycle créé.');
    }

    public function cycleUpdate(Request $request, int $id)
    {
        $ecole = $this->autoriser(true);
        $cycle = CycleFormation::findOrFail($id);
        $cycle->update($this->validerCycle($request, $ecole->idEcole, $cycle->id_cycle));

        return back()->with('success', 'Cycle modifié.');
    }

    public function cycleDestroy(int $id)
    {
        $this->autoriser(true);
        $cycle = CycleFormation::findOrFail($id);
        if (Filiere::where('id_cycle', $cycle->id_cycle)->exists() || Classe::where('id_cycle', $cycle->id_cycle)->exists()) {
            return back()->with('error', 'Ce cycle est utilisé par une filière ou une classe : retirez-le d\'abord.');
        }
        $cycle->delete();

        return back()->with('success', 'Cycle supprimé.');
    }

    protected function validerCycle(Request $request, int $idEcole, ?int $ignorer = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:12', Rule::unique('cycles_formation', 'code')->where('id_ecole', $idEcole)->ignore($ignorer, 'id_cycle')],
            'nom' => 'required|string|max:120',
            'duree_annees' => 'required|integer|min:1|max:10',
            'duree_max_annees' => 'required|integer|min:1|max:15|gte:duree_annees',
            'palier_code' => 'nullable|string|max:12|required_with:palier_annee',
            'palier_annee' => 'nullable|integer|min:1|lt:duree_annees|required_with:palier_code',
        ], [
            'palier_annee.lt' => 'Le palier doit se situer avant la fin du cycle.',
            'palier_code.required_with' => 'Indiquez le code du palier (CAP).',
            'palier_annee.required_with' => 'Indiquez l\'année du palier.',
            'code.unique' => 'Ce code de cycle existe déjà.',
            'duree_max_annees.gte' => 'La durée maximale ne peut pas être inférieure à la durée normale.',
        ]);
        $data['code'] = mb_strtoupper(trim($data['code']));
        $data['palier_code'] = filled($data['palier_code'] ?? null) ? mb_strtoupper(trim($data['palier_code'])) : null;
        $data['palier_annee'] = $data['palier_code'] ? (int) $data['palier_annee'] : null;

        return $data;
    }

    /* ---------------- Filières ---------------- */

    public function filiereStore(Request $request)
    {
        $ecole = $this->autoriser(true);
        $data = $this->validerFiliere($request, $ecole->idEcole);
        Filiere::create($data + ['id_ecole' => $ecole->idEcole, 'actif' => true]);

        return back()->with('success', 'Filière créée. Ajoutez maintenant ses modules.');
    }

    public function filiereUpdate(Request $request, int $id)
    {
        $ecole = $this->autoriser(true);
        $filiere = Filiere::findOrFail($id);
        $filiere->update($this->validerFiliere($request, $ecole->idEcole, $filiere->id_filiere));

        return back()->with('success', 'Filière modifiée.');
    }

    public function filiereDestroy(int $id)
    {
        $this->autoriser(true);
        $filiere = Filiere::findOrFail($id);
        if (Classe::where('id_filiere', $filiere->id_filiere)->exists()) {
            return back()->with('error', 'Impossible de supprimer cette filière : elle est utilisée par une classe.');
        }
        DB::transaction(function () use ($filiere) {
            ModuleFormation::where('id_filiere', $filiere->id_filiere)->delete();
            $filiere->delete();
        });

        return redirect()->route('configuration.modulaire')->with('success', 'Filière et modules supprimés.');
    }

    protected function validerFiliere(Request $request, int $idEcole, ?int $ignorer = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:12', Rule::unique('filieres', 'code')->where('id_ecole', $idEcole)->ignore($ignorer, 'id_filiere')],
            'nom_filiere' => 'required|string|max:100',
            'id_cycle' => ['nullable', 'integer', Rule::exists('cycles_formation', 'id_cycle')->where('id_ecole', $idEcole)],
            'secteur' => 'nullable|in:'.implode(',', array_keys(Filiere::SECTEURS)),
        ], ['code.unique' => 'Ce code de filière existe déjà.']);
        $data['code'] = mb_strtoupper(trim($data['code']));

        return $data;
    }

    /* ---------------- Référentiel des modules ---------------- */

    public function modules(int $id)
    {
        $this->autoriser();
        $filiere = Filiere::with('cycle')->whereNotNull('code')->findOrFail($id);
        $modules = ModuleFormation::where('id_filiere', $filiere->id_filiere)->orderBy('numero')->get();

        return view('configuration.modulaire.modules', [
            'filiere' => $filiere,
            'modules' => $modules,
            'anomalies' => Referentiels::anomalies($modules->map->only(['numero', 'intitule'])->all()),
            'peutParametrer' => Acces::peutParametrer(),
            'rubriques' => Rubriques::LIBELLES,
            'dureeMax' => $filiere->cycle?->duree_max_annees ?? 6,
        ]);
    }

    public function moduleStore(Request $request, int $id)
    {
        $ecole = $this->autoriser(true);
        $filiere = Filiere::whereNotNull('code')->findOrFail($id);
        $data = $this->validerModule($request, $filiere->id_filiere);
        ModuleFormation::create($data + ['id_ecole' => $ecole->idEcole, 'id_filiere' => $filiere->id_filiere, 'actif' => true]);

        return back()->with('success', 'Module ajouté.');
    }

    public function moduleUpdate(Request $request, int $id)
    {
        $this->autoriser(true);
        $module = ModuleFormation::findOrFail($id);
        $module->update($this->validerModule($request, $module->id_filiere, $module->id_module));

        return back()->with('success', 'Module modifié.');
    }

    public function moduleDestroy(int $id)
    {
        $this->autoriser(true);
        ModuleFormation::findOrFail($id)->delete();

        return back()->with('success', 'Module supprimé.');
    }

    protected function validerModule(Request $request, int $idFiliere, ?int $ignorer = null): array
    {
        $data = $request->validate([
            'numero' => ['required', 'integer', 'min:1', 'max:999', Rule::unique('modules_formation', 'numero')->where('id_filiere', $idFiliere)->ignore($ignorer, 'id_module')],
            'intitule' => 'required|string|max:255',
            'rubrique' => ['required', Rule::in(array_keys(Rubriques::COEFFICIENTS))],
            'annee_formation' => 'nullable|integer|min:1|max:15',
            'volume_horaire' => 'nullable|integer|min:0|max:5000',
            'seuil' => 'required|numeric|min:0|max:100',
        ], ['numero.unique' => 'Ce numéro de module existe déjà dans la filière.']);
        $data['enseignement_general'] = Rubriques::estDisciplinaire($data['rubrique']);
        $data['est_stage'] = $request->boolean('est_stage');

        return $data;
    }

    public function modeleExcel()
    {
        $this->autoriser();
        $classeur = app(ExcelModules::class)->modele();

        return response()->streamDownload(function () use ($classeur) {
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($classeur))->save('php://output');
        }, 'modele_referentiel_modules.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function importExcel(Request $request, int $id)
    {
        $ecole = $this->autoriser(true);
        $filiere = Filiere::whereNotNull('code')->findOrFail($id);
        $request->validate(['fichier' => 'required|file|mimes:xlsx,xls|max:5120'], [
            'fichier.required' => 'Choisissez le fichier Excel à importer.',
            'fichier.mimes' => 'Le fichier doit être au format Excel (.xlsx ou .xls).',
        ]);

        $lu = app(ExcelModules::class)->lire($request->file('fichier')->getRealPath());
        if ($lu['erreurs']) {
            return back()->with('error', 'Aucun module importé. À corriger : '.implode(' ', array_slice($lu['erreurs'], 0, 15)));
        }

        $bilan = ['ajoutes' => 0, 'modifies' => 0];
        DB::transaction(function () use ($lu, $filiere, $ecole, &$bilan) {
            foreach ($lu['modules'] as $m) {
                $module = ModuleFormation::where('id_filiere', $filiere->id_filiere)->where('numero', $m['numero'])->first();
                if ($module) {
                    $module->update($m);
                    $bilan['modifies']++;
                } else {
                    ModuleFormation::create($m + ['id_ecole' => $ecole->idEcole, 'id_filiere' => $filiere->id_filiere, 'actif' => true]);
                    $bilan['ajoutes']++;
                }
            }
        });

        return back()->with('success', "Import terminé : {$bilan['ajoutes']} module(s) ajouté(s), {$bilan['modifies']} mis à jour.");
    }

    public function chargerReferentiel(Request $request)
    {
        $ecole = $this->autoriser(true);
        $donnees = Referentiels::lire('ifp_segou');
        $data = $request->validate([
            'codes' => 'required|array|min:1',
            'codes.*' => ['string', Rule::in(array_column($donnees['filieres'], 'code'))],
            'id_cycle' => ['nullable', 'integer', Rule::exists('cycles_formation', 'id_cycle')->where('id_ecole', $ecole->idEcole)],
        ], ['codes.required' => 'Cochez au moins une filière.']);

        $bilan = Referentiels::charger('ifp_segou', $data['codes'], $ecole->idEcole, $data['id_cycle'] ?? null);

        return back()->with('success', "Référentiel chargé : {$bilan['filieres']} filière(s) créée(s), {$bilan['modules']} module(s) ajouté(s). Vérifiez les rubriques et les années prévues de chaque filière.");
    }

    /* ---------------- Cohortes (classes modulaires) ---------------- */

    public function cohorteStore(Request $request)
    {
        $ecole = $this->autoriser(true);
        $data = $this->validerCohorte($request, $ecole->idEcole);
        Classe::create($data + [
            'idEcole' => $ecole->idEcole,
            'ordreEnseignement' => self::ORDRE_ETP,
            'mode_evaluation' => Classe::MODE_MODULAIRE,
        ]);

        return redirect()->to(route('configuration.modulaire').'#cohortes')->with('success', "Classe « {$data['nom_classe']} » créée. Inscrivez-y les apprenants comme dans toute classe.");
    }

    public function cohorteUpdate(Request $request, int $id)
    {
        $ecole = $this->autoriser(true);
        $classe = Classe::where('mode_evaluation', Classe::MODE_MODULAIRE)->findOrFail($id);
        $classe->update($this->validerCohorte($request, $ecole->idEcole, $classe->id_classe));

        return redirect()->to(route('configuration.modulaire').'#cohortes')->with('success', 'Classe modifiée.');
    }

    /** Nom automatique : « BT AA 2025 G1 » (cycle, filière, année d'entrée, groupe). */
    public static function nomCohorte(string $cycle, string $filiere, int $promotion, ?string $groupe): string
    {
        return mb_substr(trim("{$cycle} {$filiere} {$promotion} ".($groupe ?? '')), 0, 50);
    }

    protected function validerCohorte(Request $request, int $idEcole, ?int $ignorer = null): array
    {
        $data = $request->validate([
            'id_cycle' => ['required', 'integer', Rule::exists('cycles_formation', 'id_cycle')->where('id_ecole', $idEcole)],
            'id_filiere' => ['required', 'integer', Rule::exists('filieres', 'id_filiere')->where('id_ecole', $idEcole)->whereNotNull('code')],
            'promotion' => 'required|integer|min:2000|max:2100',
            'groupe' => ['nullable', 'string', 'max:10', 'regex:/^[\pL\pN -]+$/u'],
        ], [
            'promotion.required' => 'Indiquez l\'année d\'entrée de la promotion.',
            'groupe.regex' => 'Le groupe ne contient que des lettres et des chiffres (ex. G1, A).',
        ]);

        $cycle = CycleFormation::findOrFail($data['id_cycle']);
        $filiere = Filiere::findOrFail($data['id_filiere']);
        $data['groupe'] = filled($data['groupe'] ?? null) ? mb_strtoupper(trim($data['groupe'])) : null;
        $data['nom_classe'] = self::nomCohorte($cycle->code, $filiere->code, (int) $data['promotion'], $data['groupe']);

        $existe = Classe::where('idEcole', $idEcole)->where('nom_classe', $data['nom_classe'])
            ->when($ignorer, fn ($q) => $q->where('id_classe', '!=', $ignorer))->exists();
        if ($existe) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'groupe' => "La classe « {$data['nom_classe']} » existe déjà : précisez un autre groupe.",
            ]);
        }

        return $data;
    }

    /* ---------------- Accès ---------------- */

    protected function autoriser(bool $parametrage = false)
    {
        $ecole = Acces::ecoleCourante();
        abort_unless($ecole, 404);
        abort_unless($parametrage ? Acces::peutParametrer() : Acces::peutVoir(), 403, 'Permission insuffisante.');

        return $ecole;
    }
}
