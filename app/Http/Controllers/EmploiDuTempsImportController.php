<?php

namespace App\Http\Controllers;

use App\Models\Classe;
use App\Services\EmploiDuTemps\ImportEmploiDuTemps;
use App\Support\AnneeAffichee;
use App\Support\EmploiDuTemps\LectureWord;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Emplois du temps faits sous Word (ou PDF produits par Word) : dépôt des fichiers, vérification (classes, matières), enregistrement ; et
 * copie de l'emploi du temps d'une classe vers d'autres classes.
 */
class EmploiDuTempsImportController extends Controller
{
    private const CLE_SESSION = 'edt_import_word';

    public function __construct(private ImportEmploiDuTemps $import)
    {
    }

    public function formulaire()
    {
        $this->autoriser();

        return view('pedagogie.timetable-import', [
            'annees' => \App\Models\AnneeScolaire::orderByDesc('id_anneeScolaire')->get(),
            'idAnnee' => session('timetable_id_annee') ?: AnneeAffichee::id(),
        ]);
    }

    public function analyser(Request $request)
    {
        $this->autoriser();
        $request->validate([
            'fichiers' => 'required|array|min:1|max:40',
            'fichiers.*' => 'file|max:5120|mimes:docx,pdf',
            'id_annee' => 'required|integer|exists:anneescolaire,id_anneeScolaire',
        ], [
            'fichiers.required' => 'Choisissez au moins un fichier Word (.docx) ou PDF.',
            'fichiers.*.mimes' => 'Seuls les fichiers Word .docx et PDF sont acceptés (un ancien .doc : ouvrez-le dans Word et « Enregistrer sous » .docx).',
            'fichiers.*.max' => 'Chaque fichier doit faire moins de 5 Mo.',
        ]);

        $tableaux = [];
        $erreurs = [];
        foreach ($request->file('fichiers') as $fichier) {
            $nom = mb_substr($fichier->getClientOriginalName(), 0, 150);
            try {
                $pdf = strtolower($fichier->getClientOriginalExtension()) === 'pdf';
                $lus = $pdf ? \App\Support\EmploiDuTemps\LecturePdf::lire($fichier->getRealPath(), $nom) : LectureWord::lire($fichier->getRealPath(), $nom);
                if ($lus === []) {
                    $erreurs[] = $pdf
                        ? "{$nom} : aucun emploi du temps lisible. Un PDF scanné (une image) ne peut pas être lu : demandez le fichier Word d'origine."
                        : "{$nom} : aucun tableau d'emploi du temps trouvé (il faut une ligne avec les jours : Lundi, Mardi…).";
                }
                array_push($tableaux, ...$lus);
            } catch (\Throwable $e) {
                $erreurs[] = "{$nom} : fichier illisible.";
            }
        }
        if ($tableaux === []) {
            return back()->withErrors(['fichiers' => $erreurs ?: ['Aucun emploi du temps trouvé.']]);
        }
        $request->session()->put(self::CLE_SESSION, ['annee' => (int) $request->input('id_annee'), 'tableaux' => array_slice($tableaux, 0, 60), 'erreurs' => $erreurs]);

        return redirect()->route('pedagogie.timetable.import.apercu');
    }

    public function apercu()
    {
        $this->autoriser();
        $donnees = session(self::CLE_SESSION) ?? null;
        if (!$donnees) {
            return redirect()->route('pedagogie.timetable.import');
        }
        $idEcole = $this->ecole();
        $classes = $this->import->classes($idEcole);
        $matieres = $this->import->matieres($idEcole);
        $libelles = collect($donnees['tableaux'])->flatMap(fn ($t) => collect($t['cases'])->flatten())->unique()->sort(SORT_NATURAL | SORT_FLAG_CASE)->values();

        return view('pedagogie.timetable-import-apercu', [
            'tableaux' => collect($donnees['tableaux'])->map(fn ($t) => $t + ['devinees' => $this->import->classesDevinees($t['fichier'], $t['titre'], $classes)]),
            'erreurs' => $donnees['erreurs'] ?? [],
            'annee' => \App\Models\AnneeScolaire::find($donnees['annee']),
            'classes' => $classes,
            'matieres' => $matieres,
            'correspondances' => $libelles->mapWithKeys(fn ($l) => [$l => $this->import->matiere($l, $matieres)]),
            'existants' => \App\Models\EmploiDuTemps::whereIn('id_classe', $classes->pluck('id_classe'))->where('id_annee_scolaire', $donnees['annee'])
                ->selectRaw('id_classe, COUNT(*) n')->groupBy('id_classe')->pluck('n', 'id_classe'),
        ]);
    }

    public function enregistrer(Request $request)
    {
        $this->autoriser();
        $donnees = session(self::CLE_SESSION) ?? abort(404);
        $data = $request->validate([
            'classes' => 'nullable|array',
            'classes.*' => 'array',
            'classes.*.*' => 'integer',
            'matieres' => 'nullable|array',
            'remplacer' => 'nullable|boolean',
        ]);
        $idEcole = $this->ecole();
        $autorisees = $this->import->classes($idEcole)->keyBy('id_classe');
        $permises = $this->import->matieres($idEcole);
        // Libellés envoyés encodés (ils peuvent contenir des points ou des crochets).
        $correspondances = [];
        foreach ((array) ($data['matieres'] ?? []) as $cle => $id) {
            $libelle = base64_decode((string) $cle, true);
            if ($libelle !== false && $id && $permises->has((int) $id)) {
                $correspondances[$libelle] = (int) $id;
            }
        }

        $resultats = [];
        $dejaFaites = [];
        foreach ($donnees['tableaux'] as $i => $tableau) {
            foreach (array_unique(array_map('intval', $data['classes'][$i] ?? [])) as $idClasse) {
                $classe = $autorisees->get($idClasse);
                if (!$classe || isset($dejaFaites[$idClasse])) {
                    continue;
                }
                $dejaFaites[$idClasse] = true;
                $resultats[] = $this->import->enregistrer($classe, (int) $donnees['annee'], $tableau, $correspondances, $request->boolean('remplacer'));
            }
        }
        if ($resultats === []) {
            return back()->withErrors(['classes' => 'Choisissez la classe d\'au moins un emploi du temps.']);
        }
        $request->session()->forget(self::CLE_SESSION);

        return redirect()->route('pedagogie.timetable.import')->with('resultats_edt', $resultats);
    }

    public function copier(Request $request)
    {
        $this->autoriser();
        $data = $request->validate([
            'id_classe' => 'required|integer',
            'id_annee' => 'required|integer|exists:anneescolaire,id_anneeScolaire',
            'cibles' => 'required|array|min:1',
            'cibles.*' => 'integer',
            'remplacer' => 'nullable|boolean',
        ], ['cibles.required' => 'Cochez au moins une classe.']);
        $classes = $this->import->classes($this->ecole())->keyBy('id_classe');
        $source = $classes->get((int) $data['id_classe']) ?? abort(404);
        $resultats = [];
        foreach (array_unique(array_map('intval', $data['cibles'])) as $id) {
            if ($id !== (int) $source->id_classe && ($cible = $classes->get($id))) {
                $resultats[] = $this->import->copier($source, $cible, (int) $data['id_annee'], $request->boolean('remplacer'));
            }
        }

        return back()->with('resultats_edt', $resultats);
    }

    /** Un enseignant par matière pour tout l'emploi du temps d'une classe (EDT importé sans enseignants, par exemple). */
    public function enseignants(Request $request)
    {
        $this->autoriser();
        $data = $request->validate([
            'id_classe' => 'required|integer',
            'id_annee' => 'required|integer|exists:anneescolaire,id_anneeScolaire',
            'enseignants' => 'required|array',
            'enseignants.*' => 'nullable|integer',
            'dans_la_classe' => 'nullable|boolean',
        ]);
        $classe = $this->import->classes($this->ecole())->firstWhere('id_classe', (int) $data['id_classe']) ?? abort(404);
        abort_if($classe->estModulaire(), 404);
        $choix = [];
        foreach ($data['enseignants'] as $idMatiere => $idEnseignant) {
            $choix[(int) $idMatiere] = (int) $idEnseignant;
        }
        $n = $this->import->affecterEnseignants($classe, (int) $data['id_annee'], $choix, $request->boolean('dans_la_classe'));

        return back()->with('success', $n ? "Enseignants affectés : {$n} cours mis à jour." : "Aucun cours n'a changé.");
    }

    private function autoriser(): void
    {
        $user = Auth::user();
        abort_if(!$user || $user->droit === 'enseignant' || !$user->userHasPermission('planning_creation'), 403, 'Permission insuffisante.');
    }

    private function ecole(): int
    {
        $id = (int) (session('idEcole') ?: Auth::user()->idEcole);
        abort_if($id <= 0, 403);

        return $id;
    }
}
