<?php

namespace App\Http\Controllers;

use App\Models\Classe;
use App\Models\Ecole;
use App\Models\LmdEcue;
use App\Models\LmdParcours;
use App\Models\LmdUe;
use App\Support\Universite\Acces;
use App\Support\Universite\ReglesLmd;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Enseignement supérieur (LMD, licence), lot 1 : offre de formation. Parcours, maquette (UE et éléments constitutifs
 * de S1 à S6, crédits, volumes horaires), règles de calcul de l'école et classes L1 à L3.
 * Réservé aux écoles que le SupAdmin a ouvertes à l'enseignement supérieur.
 */
class UniversiteController extends Controller
{
    /** Licence : 3 niveaux, 2 semestres chacun (L1 = S1 et S2…), 30 crédits par semestre. */
    public const NIVEAUX = [1 => 'L1', 2 => 'L2', 3 => 'L3'];

    public const CREDITS_SEMESTRE = 30;

    public static function semestres(int $niveau): array
    {
        return [2 * $niveau - 1, 2 * $niveau];
    }

    public function index()
    {
        $ecole = $this->autoriser();
        $parcours = LmdParcours::query()->withCount('ues')->orderBy('code')->get();
        $classes = Classe::query()->where('mode_evaluation', Classe::MODE_LMD)->orderBy('niveau_lmd')->orderBy('nom_classe')->get();
        $credits = DB::table('lmd_ecue')->join('lmd_ue', 'lmd_ue.id_ue', '=', 'lmd_ecue.id_ue')
            ->where('lmd_ue.id_ecole', $ecole->idEcole)->groupBy('lmd_ue.id_parcours')->selectRaw('lmd_ue.id_parcours, sum(lmd_ecue.credits) as total')
            ->pluck('total', 'id_parcours');

        return view('configuration.universite.index', [
            'ecole' => $ecole,
            'parcours' => $parcours,
            'credits' => $credits,
            'classes' => $classes,
            'regles' => ReglesLmd::lire($ecole),
            'grille' => \App\Support\Universite\ServiceEnseignants::grille($ecole),
            'peutParametrer' => Acces::peutParametrer(),
        ]);
    }

    /* ---------------- Parcours ---------------- */

    public function parcoursStore(Request $request)
    {
        $ecole = $this->autoriser(true);
        $parcours = LmdParcours::create($this->validerParcours($request, $ecole->idEcole) + ['id_ecole' => $ecole->idEcole]);

        return redirect()->route('configuration.universite.maquette', $parcours->id_parcours)
            ->with('success', "Parcours « {$parcours->code} » créé. Ajoutez maintenant ses UE, semestre par semestre.");
    }

    public function parcoursUpdate(Request $request, int $id)
    {
        $ecole = $this->autoriser(true);
        $parcours = LmdParcours::findOrFail($id);
        $parcours->update($this->validerParcours($request, $ecole->idEcole, $parcours->id_parcours));

        return back()->with('success', 'Parcours modifié.');
    }

    public function parcoursDestroy(int $id)
    {
        $this->autoriser(true);
        $parcours = LmdParcours::findOrFail($id);
        if (Classe::query()->where('id_lmd_parcours', $parcours->id_parcours)->exists()) {
            return back()->with('error', "Le parcours « {$parcours->code} » a des classes : supprimez-les ou rattachez-les à un autre parcours d'abord.");
        }
        DB::transaction(function () use ($parcours) {
            $ues = LmdUe::query()->where('id_parcours', $parcours->id_parcours)->pluck('id_ue');
            LmdEcue::query()->whereIn('id_ue', $ues)->delete();
            LmdUe::query()->whereIn('id_ue', $ues)->delete();
            $parcours->delete();
        });

        return redirect()->route('configuration.universite')->with('success', 'Parcours supprimé, avec ses UE.');
    }

    protected function validerParcours(Request $request, int $idEcole, ?int $ignorer = null): array
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:12', 'regex:/^[\pL\pN-]+$/u',
                Rule::unique('lmd_parcours', 'code')->where('id_ecole', $idEcole)->ignore($ignorer, 'id_parcours')],
            'nom' => 'required|string|max:150',
            'domaine' => 'nullable|string|max:120',
            'mention' => 'nullable|string|max:120',
            'actif' => 'nullable|boolean',
        ], [
            'code.regex' => 'Le code ne contient que des lettres, des chiffres et des tirets (ex. INFO, GEST-COMPTA).',
            'code.unique' => 'Ce code est déjà pris par un autre parcours.',
        ]);
        $data['code'] = mb_strtoupper(trim($data['code']));
        $data['actif'] = $request->boolean('actif', true);

        return $data;
    }

    /* ---------------- Maquette : UE et éléments constitutifs ---------------- */

    public function maquette(int $id)
    {
        $this->autoriser();
        $parcours = LmdParcours::query()->with('ues.ecues')->findOrFail($id);

        return view('configuration.universite.maquette', [
            'parcours' => $parcours,
            'parSemestre' => $parcours->ues->groupBy('semestre'),
            'peutParametrer' => Acces::peutParametrer(),
        ]);
    }

    public function ueStore(Request $request, int $id)
    {
        $ecole = $this->autoriser(true);
        $parcours = LmdParcours::findOrFail($id);
        $data = $this->validerUe($request, $parcours->id_parcours);
        $ue = LmdUe::create($data + ['id_ecole' => $ecole->idEcole, 'id_parcours' => $parcours->id_parcours,
            'ordre' => (int) LmdUe::query()->where('id_parcours', $parcours->id_parcours)->where('semestre', $data['semestre'])->max('ordre') + 1]);

        return $this->retourMaquette($parcours->id_parcours, $ue->semestre, "UE « {$ue->code} » ajoutée. Ajoutez-lui ses éléments constitutifs et leurs crédits.");
    }

    public function ueUpdate(Request $request, int $id)
    {
        $this->autoriser(true);
        $ue = LmdUe::findOrFail($id);
        $ue->update($this->validerUe($request, $ue->id_parcours, $ue->id_ue));

        return $this->retourMaquette($ue->id_parcours, $ue->semestre, 'UE modifiée.');
    }

    public function ueDestroy(int $id)
    {
        $this->autoriser(true);
        $ue = LmdUe::findOrFail($id);
        DB::transaction(function () use ($ue) {
            LmdEcue::query()->where('id_ue', $ue->id_ue)->delete();
            $ue->delete();
        });

        return $this->retourMaquette($ue->id_parcours, $ue->semestre, "UE « {$ue->code} » supprimée.");
    }

    protected function validerUe(Request $request, int $idParcours, ?int $ignorer = null): array
    {
        $data = $request->validate([
            'semestre' => 'required|integer|between:1,6',
            'code' => ['required', 'string', 'max:20', 'regex:/^[\pL\pN.\-_]+$/u',
                Rule::unique('lmd_ue', 'code')->where('id_parcours', $idParcours)->ignore($ignorer, 'id_ue')],
            'intitule' => 'required|string|max:255',
            'nature' => 'required|in:'.implode(',', array_keys(LmdUe::NATURES)),
            'non_compensable' => 'nullable|boolean',
        ], [
            'code.regex' => 'Le code ne contient que des lettres, des chiffres, des points et des tirets (ex. UEF1.1).',
            'code.unique' => 'Ce code est déjà pris par une autre UE du parcours.',
        ]);
        $data['code'] = mb_strtoupper(trim($data['code']));
        $data['non_compensable'] = $request->boolean('non_compensable');

        return $data;
    }

    public function ecueStore(Request $request, int $id)
    {
        $ecole = $this->autoriser(true);
        $ue = LmdUe::findOrFail($id);
        LmdEcue::create($this->validerEcue($request) + ['id_ecole' => $ecole->idEcole, 'id_ue' => $ue->id_ue,
            'ordre' => (int) LmdEcue::query()->where('id_ue', $ue->id_ue)->max('ordre') + 1]);

        return $this->retourMaquette($ue->id_parcours, $ue->semestre, 'Élément constitutif ajouté à l\'UE « '.$ue->code.' ».');
    }

    public function ecueUpdate(Request $request, int $id)
    {
        $this->autoriser(true);
        $ecue = LmdEcue::with('ue')->findOrFail($id);
        $ecue->update($this->validerEcue($request));

        return $this->retourMaquette($ecue->ue->id_parcours, $ecue->ue->semestre, 'Élément constitutif modifié.');
    }

    public function ecueDestroy(int $id)
    {
        $this->autoriser(true);
        $ecue = LmdEcue::with('ue')->findOrFail($id);
        $ecue->delete();

        return $this->retourMaquette($ecue->ue->id_parcours, $ecue->ue->semestre, 'Élément constitutif supprimé.');
    }

    protected function validerEcue(Request $request): array
    {
        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:20'],
            'intitule' => 'required|string|max:255',
            'credits' => 'required|integer|between:1,30',
            'coefficient' => 'nullable|numeric|min:0.5|max:30',
            'cm' => 'nullable|integer|between:0,500',
            'td' => 'nullable|integer|between:0,500',
            'tp' => 'nullable|integer|between:0,500',
            'tpe' => 'nullable|integer|between:0,1000',
        ]);
        foreach (['cm', 'td', 'tp', 'tpe'] as $champ) {
            $data[$champ] = (int) ($data[$champ] ?? 0);
        }
        $data['code'] = filled($data['code'] ?? null) ? mb_strtoupper(trim($data['code'])) : null;

        return $data;
    }

    /** Maquette en Excel, déjà remplie (deux lignes d'exemple si elle est vide), à compléter puis réimporter. */
    public function maquetteExcel(int $id)
    {
        $this->autoriser();
        $parcours = LmdParcours::findOrFail($id);
        $classeur = app(\App\Support\Universite\ExcelMaquette::class)->classeur($parcours);

        return response()->streamDownload(function () use ($classeur) {
            (new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($classeur))->save('php://output');
        }, 'maquette_'.\Illuminate\Support\Str::slug($parcours->code, '_').'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    public function maquetteImport(Request $request, int $id)
    {
        $ecole = $this->autoriser(true);
        $parcours = LmdParcours::findOrFail($id);
        $request->validate(['fichier' => 'required|file|mimes:xlsx,xls|max:5120'], [
            'fichier.required' => 'Choisissez le fichier Excel à importer.',
            'fichier.mimes' => 'Le fichier doit être au format Excel (.xlsx ou .xls).',
        ]);

        $lu = app(\App\Support\Universite\ExcelMaquette::class)->lire($request->file('fichier')->getRealPath());
        if ($lu['erreurs']) {
            return back()->with('error', 'Rien n\'a été importé. À corriger : '.implode(' ', array_slice($lu['erreurs'], 0, 15)));
        }

        $bilan = ['ue' => 0, 'ajoutes' => 0, 'modifies' => 0];
        DB::transaction(function () use ($lu, $parcours, $ecole, &$bilan) {
            foreach ($lu['ues'] as $ligne) {
                $ecues = $ligne['ecues'];
                unset($ligne['ecues']);
                $ue = LmdUe::query()->where('id_parcours', $parcours->id_parcours)->where('code', $ligne['code'])->first();
                if ($ue) {
                    $ue->update($ligne);
                } else {
                    $ue = LmdUe::create($ligne + ['id_ecole' => $ecole->idEcole, 'id_parcours' => $parcours->id_parcours,
                        'ordre' => (int) LmdUe::query()->where('id_parcours', $parcours->id_parcours)->where('semestre', $ligne['semestre'])->max('ordre') + 1]);
                }
                $bilan['ue']++;
                foreach ($ecues as $e) {
                    $existant = LmdEcue::query()->where('id_ue', $ue->id_ue)
                        ->where(fn ($q) => $e['code'] ? $q->where('code', $e['code']) : $q->whereRaw('lower(intitule) = ?', [mb_strtolower($e['intitule'])]))
                        ->first();
                    if ($existant) {
                        $existant->update($e);
                        $bilan['modifies']++;
                    } else {
                        LmdEcue::create($e + ['id_ecole' => $ecole->idEcole, 'id_ue' => $ue->id_ue,
                            'ordre' => (int) LmdEcue::query()->where('id_ue', $ue->id_ue)->max('ordre') + 1]);
                        $bilan['ajoutes']++;
                    }
                }
            }
        });

        return redirect()->route('configuration.universite.maquette', $parcours->id_parcours)
            ->with('success', "Import terminé : {$bilan['ue']} UE, {$bilan['ajoutes']} élément(s) ajouté(s), {$bilan['modifies']} mis à jour. Vérifiez les 30 crédits de chaque semestre.");
    }

    private function retourMaquette(int $idParcours, int $semestre, string $message)
    {
        return redirect()->to(route('configuration.universite.maquette', $idParcours).'#s'.$semestre)->with('success', $message);
    }

    /* ---------------- Règles de calcul ---------------- */

    public function regles(Request $request)
    {
        $ecole = $this->autoriser(true);
        $data = ReglesLmd::normaliser($request->validate(ReglesLmd::validation()));
        Ecole::withoutGlobalScopes()->whereKey($ecole->idEcole)->update(['lmd_regles' => json_encode($data)]);

        return redirect()->to(route('configuration.universite').'#regles')->with('success', 'Règles de calcul enregistrées.');
    }

    public function remuneration(Request $request)
    {
        $ecole = $this->autoriser(true);
        $data = \App\Support\Universite\ServiceEnseignants::normaliser($request->validate(\App\Support\Universite\ServiceEnseignants::validation()));
        Ecole::withoutGlobalScopes()->whereKey($ecole->idEcole)->update(['lmd_remuneration' => json_encode($data)]);

        return redirect()->to(route('configuration.universite').'#remuneration')->with('success', 'Rémunération des enseignants enregistrée.');
    }

    /* ---------------- Classes (L1, L2, L3 d'un parcours) ---------------- */

    public function classeStore(Request $request)
    {
        $ecole = $this->autoriser(true);
        $data = $this->validerClasse($request, $ecole->idEcole);
        Classe::create($data + [
            'idEcole' => $ecole->idEcole,
            'ordreEnseignement' => Classe::ORDRE_SUPERIEUR,
            'mode_evaluation' => Classe::MODE_LMD,
        ]);

        return redirect()->to(route('configuration.universite').'#classes')
            ->with('success', "Classe « {$data['nom_classe']} » créée. Inscrivez-y les étudiants comme dans toute classe.");
    }

    public function classeUpdate(Request $request, int $id)
    {
        $ecole = $this->autoriser(true);
        $classe = Classe::query()->where('mode_evaluation', Classe::MODE_LMD)->findOrFail($id);
        $classe->update($this->validerClasse($request, $ecole->idEcole, $classe->id_classe));

        return redirect()->to(route('configuration.universite').'#classes')->with('success', 'Classe modifiée.');
    }

    /** Nom automatique : « L1 INFO », « L2 INFO G2 » (niveau, parcours, groupe). */
    public static function nomClasse(int $niveau, string $parcours, ?string $groupe): string
    {
        return mb_substr(trim((self::NIVEAUX[$niveau] ?? 'L'.$niveau).' '.$parcours.' '.($groupe ?? '')), 0, 50);
    }

    protected function validerClasse(Request $request, int $idEcole, ?int $ignorer = null): array
    {
        $data = $request->validate([
            'id_lmd_parcours' => ['required', 'integer', Rule::exists('lmd_parcours', 'id_parcours')->where('id_ecole', $idEcole)],
            'niveau_lmd' => 'required|integer|in:'.implode(',', array_keys(self::NIVEAUX)),
            'groupe' => ['nullable', 'string', 'max:10', 'regex:/^[\pL\pN -]+$/u'],
        ], [
            'groupe.regex' => 'Le groupe ne contient que des lettres et des chiffres (ex. G1, A).',
        ]);

        $parcours = LmdParcours::findOrFail($data['id_lmd_parcours']);
        $data['groupe'] = filled($data['groupe'] ?? null) ? mb_strtoupper(trim($data['groupe'])) : null;
        $data['nom_classe'] = self::nomClasse((int) $data['niveau_lmd'], $parcours->code, $data['groupe']);

        $existe = Classe::query()->where('idEcole', $idEcole)->where('nom_classe', $data['nom_classe'])
            ->when($ignorer, fn ($q) => $q->where('id_classe', '!=', $ignorer))->exists();
        if ($existe) {
            throw ValidationException::withMessages([
                'groupe' => "La classe « {$data['nom_classe']} » existe déjà : précisez un autre groupe.",
            ]);
        }

        return $data;
    }

    /* ---------------- Accès ---------------- */

    protected function autoriser(bool $parametrage = false): Ecole
    {
        $ecole = Acces::ecoleCourante();
        abort_unless($ecole, 404);
        abort_unless($parametrage ? Acces::peutParametrer() : Acces::peutVoir(), 403, 'Permission insuffisante.');

        return $ecole;
    }
}
