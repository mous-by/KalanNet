<?php

namespace App\Http\Controllers;

use App\Support\SchemaExiste;
use App\Models\Evaluation;
use App\Models\AppNotification;
use App\Models\LigneClasse;
use App\Models\LigneEvaluation;
use App\Models\Classe;
use App\Models\Ecole;
use App\Models\Eleve;
use App\Models\Enseignant;
use App\Models\User;
use App\Models\Matiere;
use App\Models\AnneeScolaire;
use App\Models\Note;
use App\Models\Trimestre;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use App\Support\Ordres;
use App\Support\TrimestreFondamental1;

class EvaluationController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizePermission('evaluation_apercu');
        $context = $this->evaluationContext();
        $filters = $request->only(['id_classe', 'id_matiere', 'id_annee_scolaire']);
        $user = Auth::user();
        $idEcole = session('idEcole') ?: $user->idEcole;

        // Par défaut : l'année en cours et les évaluations récentes ou à venir (« Toutes les années » reste possible).
        if (!$request->has('id_annee_scolaire')) {
            $filters['id_annee_scolaire'] = \App\Support\AnneeAffichee::id($idEcole ? (int) $idEcole : null);
        }
        $filters['periode'] = $this->periodeDemandee($request);
        // SupAdmin : l'école qu'il a choisie ; sans école, toutes les écoles mais seulement ce qui est en cours
        // (« toute la période » de toutes les écoles lisait des millions de lignes).
        $portee = $user->droit === 'SupAdmin' ? ((int) session('idEcole') ?: null) : (int) $idEcole;
        $toutesEcoles = $user->droit === 'SupAdmin' && !$portee;
        if ($toutesEcoles && empty($filters['id_classe']) && $filters['periode'] !== 'en_cours') {
            $filters['periode'] = 'en_cours';
            $request->session()->now('info', 'Sans école choisie, seules les évaluations en cours de toutes les écoles sont affichées. Choisissez une école ou une classe pour voir toute la période.');
        }
        $depuis = now()->subDays(self::JOURS_EN_COURS)->toDateString();
        [$periodeType, $periodeValeur] = [substr($filters['periode'], 0, 1), (int) substr($filters['periode'], 1)];

        $validationSelect = SchemaExiste::colonne('ligne_evaluation', 'validation_status')
            ? "MIN(COALESCE(ligne_evaluation.validation_status, 'valide')) as validation_status"
            : "'valide' as validation_status";

        $evaluations = LigneEvaluation::query()
            ->with(['evaluation', 'classe', 'matiere', 'trimestre'])
            ->selectRaw("MIN(ligne_evaluation.id_ligneEvaluation) as id_ligneEvaluation, ligne_evaluation.id_evaluation, ligne_evaluation.id_classe, ligne_evaluation.id_matiere, ligne_evaluation.id_annee_scolaire, ligne_evaluation.id_trimestre, ligne_evaluation.mois, MAX(LOWER(n.typeNote)) as type_note, {$validationSelect}")
            ->join('evaluation as e', 'e.id_evaluation', '=', 'ligne_evaluation.id_evaluation')
            ->leftJoin('note as n', 'n.id_note', '=', 'ligne_evaluation.id_note')
            ->when($portee, fn ($q) => $q->whereIn(
                'ligne_evaluation.id_classe',
                Classe::withoutGlobalScopes()->where('idEcole', $portee)->select('id_classe')
            ))
            ->when($user->id_enseignant, fn ($q, $teacherId) => $q->where('ligne_evaluation.id_enseignant', $teacherId))
            ->when($filters['id_classe'] ?? null, fn ($q, $value) => $q->where('ligne_evaluation.id_classe', $value))
            ->when($filters['id_matiere'] ?? null, fn ($q, $value) => $q->where('ligne_evaluation.id_matiere', $value))
            ->when($filters['id_annee_scolaire'] ?? null, fn ($q, $value) => $q->where('ligne_evaluation.id_annee_scolaire', $value))
            ->when($filters['periode'] === 'en_cours', fn ($q) => $q->where('e.date_evaluation', '>=', $depuis))
            ->when($periodeType === 't' && $periodeValeur, fn ($q) => $q->where('ligne_evaluation.id_trimestre', $periodeValeur))
            ->when($periodeType === 'm' && $periodeValeur, fn ($q) => $q->where('ligne_evaluation.mois', $periodeValeur))
            ->groupBy('ligne_evaluation.id_evaluation', 'ligne_evaluation.id_classe', 'ligne_evaluation.id_matiere', 'ligne_evaluation.id_annee_scolaire', 'ligne_evaluation.id_trimestre', 'ligne_evaluation.mois')
            ->orderByDesc('e.date_evaluation')
            ->paginate(20)
            ->withQueryString();

        $compositionsEnDouble = $this->compositionsEnDouble($portee, $user->id_enseignant ?: null, $filters['id_annee_scolaire'] ?? null);

        return view('evaluations.index', $context + compact('evaluations', 'filters', 'compositionsEnDouble', 'depuis'));
    }

    protected const MOIS = [1 => 'Janvier', 2 => 'Février', 3 => 'Mars', 4 => 'Avril', 5 => 'Mai', 6 => 'Juin', 9 => 'Septembre', 10 => 'Octobre', 11 => 'Novembre', 12 => 'Décembre'];

    /** « En cours » : évaluations des derniers jours et à venir. */
    private const JOURS_EN_COURS = 45;

    /**
     * Période choisie : « en_cours » (défaut), « tout », « t{id} » (trimestre) ou « m{n} » (mois). Les anciens liens
     * avec id_trimestre ou mois restent compris.
     */
    private function periodeDemandee(Request $request): string
    {
        $periode = (string) $request->query('periode', '');
        if ($periode === 'en_cours' || $periode === 'tout' || preg_match('/^[tm]\d{1,2}$/', $periode)) {
            return $periode;
        }
        if ($request->filled('mois')) {
            return 'm'.(int) $request->query('mois');
        }
        if ($request->filled('id_trimestre')) {
            return 't'.(int) $request->query('id_trimestre');
        }

        // Une recherche précise (classe ou matière) montre toute la période ; sinon, ce qui est en cours.
        return $request->filled('id_classe') || $request->filled('id_matiere') ? 'tout' : 'en_cours';
    }

    /**
     * Matières qui ont plusieurs compositions dans un même trimestre : le bulletin n'en retient qu'une. Au Fondamental II,
     * c'est souvent une composition mensuelle saisie dans le trimestre avant que le mois soit possible ; il suffit de
     * modifier sa programmation et de choisir son mois.
     *
     * @return \Illuminate\Support\Collection<int, object>
     */
    private function compositionsEnDouble(?int $idEcole, ?int $idEnseignant, ?int $idAnnee = null)
    {
        // Avertissement propre à une école : sans école choisie (SupAdmin), il ne veut rien dire et lirait toute la base.
        if (!$idEcole) {
            return collect();
        }

        return DB::table('ligne_evaluation as le')
            ->join('note as n', 'n.id_note', '=', 'le.id_note')
            ->join('classe as c', 'c.id_classe', '=', 'le.id_classe')
            ->join('matiere as m', 'm.id_matiere', '=', 'le.id_matiere')
            ->leftJoin('trimestre as t', 't.id_trimestre', '=', 'le.id_trimestre')
            ->join('evaluation as e', 'e.id_evaluation', '=', 'le.id_evaluation')
            ->where('c.idEcole', $idEcole)
            ->when($idAnnee, fn ($q) => $q->where('le.id_annee_scolaire', $idAnnee))
            ->when($idEnseignant, fn ($q) => $q->where('le.id_enseignant', $idEnseignant))
            ->whereNull('le.mois')->whereNotNull('le.id_trimestre')
            ->where(fn ($q) => $q->whereRaw('LOWER(n.typeNote) = ?', ['composition'])->orWhereIn(DB::raw('LOWER(n.codeNote)'), ['cp', 'composition']))
            ->groupBy('le.id_classe', 'le.id_matiere', 'le.id_trimestre', 'le.id_annee_scolaire', 'c.nom_classe', 'c.ordreEnseignement', 'm.nom_matiere', 't.nom_trimestre')
            ->havingRaw('COUNT(DISTINCT le.id_evaluation) > 1')
            ->selectRaw("c.nom_classe, c.ordreEnseignement, m.nom_matiere, t.nom_trimestre, GROUP_CONCAT(DISTINCT CONCAT(e.libeller, ' (', DATE_FORMAT(e.date_evaluation, '%d/%m/%Y'), ')') ORDER BY e.date_evaluation SEPARATOR ' ; ') as evaluations")
            ->limit(20)
            ->get();
    }

    public function create()
    {
        $this->authorizePermission('evaluation_creation');

        return view('evaluations.form', $this->evaluationContext() + [
            'evaluation' => new Evaluation(),
            'details' => collect(),
            'mode' => 'create',
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizePermission('evaluation_creation');
        $data = $this->validateProgramme($request);
        $idEnseignant = $this->enseignantDeLEvaluation($request, $data);

        $students = $this->studentsForEvaluation($data['id_classe'], $data['id_annee_scolaire'], $data['id_matiere'])->pluck('id_eleve')->all();
        if (empty($students)) {
            throw ValidationException::withMessages(['id_classe' => 'Aucun élève trouvé pour cette classe, cette année scolaire et — le cas échéant — cette langue LV2.']);
        }

        DB::transaction(function () use ($data, $idEnseignant, $students) {
            $evaluation = Evaluation::create([
                'libeller' => $data['libeller'],
                'date_evaluation' => $data['date_evaluation'],
                'heure_debut' => $data['heure_debut'],
                'heure_fin' => $data['heure_fin'],
            ]);

            foreach ($students as $idEleve) {
                LigneEvaluation::create([
                    'id_evaluation' => $evaluation->id_evaluation,
                    'id_classe' => $data['id_classe'],
                    'id_matiere' => $data['id_matiere'],
                    'id_annee_scolaire' => $data['id_annee_scolaire'],
                    'id_trimestre' => $data['id_trimestre'] ?? null,
                    'id_note' => $data['id_note'],
                    'id_eleve' => $idEleve,
                    'note' => null,
                    'id_enseignant' => $idEnseignant,
                    'mois' => $data['mois'] ?? null,
                ]);
            }
        });

        return redirect()->route('evaluations.index')->with('success', 'Évaluation programmée avec succès. Vous pouvez maintenant saisir les notes.');
    }

    public function show($id)
    {
        $this->authorizePermission('evaluation_apercu');
        $evaluation = Evaluation::findOrFail($id);

        $details = LigneEvaluation::with(['eleve', 'matiere', 'classe', 'noteType', 'trimestre'])
            ->where('id_evaluation', $evaluation->id_evaluation)
            ->orderBy('id_classe')
            ->orderBy('id_matiere')
            ->orderBy('id_eleve')
            ->get();
        $details = $this->triParNom($details);
        $this->authorizeEvaluationLines($details);

        $firstLine = $details->first();
        $matiere = $firstLine?->matiere ?? new Matiere(['nom_matiere' => 'Non renseignée']);
        $classe = $firstLine?->classe ?? new Classe(['nom_classe' => 'Non renseignée']);
        $this->authorizeClasse($classe);
        $maxNote = $this->maxNoteFor($firstLine?->noteType, $firstLine?->classe, $firstLine?->mois);

        return view('evaluations.show', compact('evaluation', 'details', 'matiere', 'classe', 'maxNote'));
    }

    public function downloadNotesPdf($id)
    {
        $this->authorizePermission('evaluation_apercu');
        $evaluation = Evaluation::findOrFail($id);

        $details = LigneEvaluation::with(['eleve', 'matiere', 'classe', 'noteType'])
            ->where('id_evaluation', $evaluation->id_evaluation)
            ->orderBy('id_eleve')
            ->get();
        $this->authorizeEvaluationLines($details);

        $firstLine = $details->first();
        $matiere = $firstLine?->matiere ?? new Matiere(['nom_matiere' => 'Non renseignée']);
        $classe = $firstLine?->classe ?? new Classe(['nom_classe' => 'Non renseignée']);
        $this->authorizeClasse($classe);

        $details = $this->triParNom($details);
        $maxNote = $this->maxNoteFor($firstLine?->noteType, $firstLine?->classe, $firstLine?->mois);
        $ecole = Ecole::withoutGlobalScopes()->find($classe->idEcole ?: session('idEcole'));

        $pdf = Pdf::loadView('pdf.evaluation_notes', compact('evaluation', 'details', 'matiere', 'classe', 'maxNote', 'ecole'))
            ->setPaper('a4', 'portrait');

        return $pdf->download('Notes_' . str_replace(' ', '_', $classe->nom_classe) . '_' . str_replace(' ', '_', $matiere->nom_matiere) . '.pdf');
    }

    /**
     * Fiches de notes vierges : une par matière de la classe, à imprimer et
     * remettre aux enseignants qui notent sur papier. L'administration saisit
     * ensuite les notes dans KalanNet (élèves dans le même ordre qu'à l'écran).
     */
    public function fichesVierges(Request $request)
    {
        $this->authorizePermission('evaluation_apercu');
        $context = $this->evaluationContext();
        $user = Auth::user();
        $idEcole = session('idEcole') ?: $user->idEcole;

        $classe = $request->filled('id_classe')
            ? $context['classes']->firstWhere('id_classe', (int) $request->query('id_classe'))
            : null;
        $lignes = $classe ? $this->matieresPourFiches($classe) : collect();

        $choix = [
            'id_annee_scolaire' => (int) ($request->query('id_annee_scolaire') ?: \App\Support\AnneeAffichee::id($idEcole ? (int) $idEcole : null)),
            'periode' => (string) $request->query('periode', ''),
            'devoirs' => max(0, min(3, (int) $request->query('devoirs', 2))),
            'composition' => !$request->has('devoirs') || $request->boolean('composition'),
        ];

        return view('evaluations.fiches-vierges', $context + compact('classe', 'lignes', 'choix'));
    }

    public function fichesViergesPdf(Request $request)
    {
        $this->authorizePermission('evaluation_apercu');
        $data = $request->validate([
            'id_classe' => 'required|integer',
            'id_annee_scolaire' => 'required|integer|exists:anneescolaire,id_anneeScolaire',
            'matieres' => 'required|array|min:1',
            'matieres.*' => 'integer',
            'devoirs' => 'required|integer|min:0|max:3',
            'composition' => 'nullable|boolean',
            'periode' => ['nullable', 'regex:/^[tm]\d{1,2}$/'],
            'format' => 'nullable|in:pdf,zip,xlsx',
        ], [
            'matieres.required' => 'Cochez au moins une matière.',
        ]);
        $avecComposition = $request->boolean('composition');
        if ((int) $data['devoirs'] === 0 && !$avecComposition) {
            return back()->withInput()->withErrors(['devoirs' => 'Choisissez au moins un devoir ou la composition.']);
        }

        $classe = Classe::with(['ligneClasses.matiere', 'ligneClasses.enseignant'])->find($data['id_classe']);
        $this->authorizeClasse($classe);
        $annee = AnneeScolaire::findOrFail($data['id_annee_scolaire']);

        $fiches = $this->matieresPourFiches($classe)
            ->whereIn('id_matiere', array_map('intval', $data['matieres']))
            ->map(fn (LigneClasse $ligne) => [
                'matiere' => $ligne->matiere,
                'enseignant' => $ligne->enseignant?->nom_prenom_enseignant,
                'eleves' => $this->studentsForEvaluation($classe->id_classe, $annee->id_anneeScolaire, $ligne->id_matiere),
            ])
            ->filter(fn (array $fiche) => $fiche['eleves']->isNotEmpty())
            ->values();

        if ($fiches->isEmpty()) {
            return back()->withInput()->withErrors(['matieres' => 'Aucun élève inscrit dans cette classe pour cette année scolaire : il n\'y a rien à imprimer.']);
        }

        $periode = $data['periode'] ?? '';
        $periodeLibelle = match (true) {
            str_starts_with($periode, 't') => Trimestre::find((int) substr($periode, 1))?->nom_trimestre,
            str_starts_with($periode, 'm') => self::MOIS[(int) substr($periode, 1)] ?? null,
            default => null,
        };

        $vue = [
            'classe' => $classe,
            'annee' => $annee,
            'colonnes' => $this->colonnesFiche((int) $data['devoirs'], $avecComposition),
            'periodeLibelle' => $periodeLibelle,
            'ecole' => Ecole::withoutGlobalScopes()->find($classe->idEcole ?: session('idEcole')),
        ];
        $nom = fn (string $texte) => trim(preg_replace('/[^A-Za-z0-9]+/', '_', \Illuminate\Support\Str::ascii($texte)), '_');
        $base = 'Fiches_notes_' . $nom($classe->nom_classe);

        // Excel : une feuille par matière, à imprimer ou à remplir à l'ordinateur.
        if (($data['format'] ?? 'pdf') === 'xlsx') {
            $classeur = app(\App\Services\Evaluations\FichesNotesExcel::class)
                ->creer($fiches, $classe, $annee, $vue['colonnes'], $periodeLibelle, $vue['ecole']);

            return response()->streamDownload(
                fn () => \PhpOffice\PhpSpreadsheet\IOFactory::createWriter($classeur, 'Xlsx')->save('php://output'),
                $base . '.xlsx',
                ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
            );
        }

        // Un fichier PDF par matière, réunis dans un .zip (à envoyer séparément à chaque enseignant).
        if (($data['format'] ?? 'pdf') === 'zip') {
            $chemin = tempnam(sys_get_temp_dir(), 'fiches');
            $zip = new \ZipArchive();
            $zip->open($chemin, \ZipArchive::OVERWRITE);
            foreach ($fiches as $i => $fiche) {
                $contenu = Pdf::loadView('pdf.fiches_notes_vierges', $vue + ['fiches' => collect([$fiche])])->setPaper('a4', 'portrait')->output();
                $zip->addFromString(sprintf('%02d_%s.pdf', $i + 1, $nom($fiche['matiere']->nom_matiere) ?: 'matiere'), $contenu);
            }
            $zip->close();

            return response()->download($chemin, $base . '.zip', ['Content-Type' => 'application/zip'])->deleteFileAfterSend();
        }

        // Un seul PDF, une fiche par matière sur sa propre page : une impression sort toutes les fiches.
        return Pdf::loadView('pdf.fiches_notes_vierges', $vue + ['fiches' => $fiches])->setPaper('a4', 'portrait')->stream($base . '.pdf');
    }

    /**
     * Colonnes de notes d'une fiche : les devoirs puis la composition, chacun noté
     * sur le barème de son type de note dans l'école (20 par défaut).
     *
     * @return array<int, array{libelle: string, sur: float}>
     */
    protected function colonnesFiche(int $devoirs, bool $composition): array
    {
        $types = Note::all();
        $devoir = $types->first(fn (Note $note) => $this->estDevoir($note));
        $compo = $types->first(fn (Note $note) => strtolower((string) $note->typeNote) === 'composition'
            || in_array(strtolower((string) $note->codeNote), ['cp', 'composition'], true));

        $colonnes = [];
        for ($i = 1; $i <= $devoirs; $i++) {
            $colonnes[] = ['libelle' => $devoirs > 1 ? 'Devoir '.$i : 'Devoir', 'sur' => $this->maxNoteFor($devoir)];
        }
        if ($composition) {
            $colonnes[] = ['libelle' => 'Composition', 'sur' => $this->maxNoteFor($compo)];
        }

        return $colonnes;
    }

    /** Matières de la classe pour les fiches (celles de l'enseignant connecté seulement), une ligne par matière. */
    protected function matieresPourFiches(Classe $classe)
    {
        $classe->loadMissing(['ligneClasses.matiere', 'ligneClasses.enseignant']);
        $user = Auth::user();

        // Un compte enseignant ne voit que ses matières ; sans fiche enseignant reliée, aucune (jamais toutes).
        $idEnseignant = $user->droit === 'enseignant' ? (int) $user->id_enseignant : ((int) $user->id_enseignant ?: null);

        return $classe->ligneClasses
            ->when($idEnseignant !== null, fn ($items) => $items->filter(fn ($ligne) => $idEnseignant > 0 && (int) $ligne->id_enseignants === $idEnseignant))
            ->filter(fn ($ligne) => $ligne->matiere)
            ->unique('id_matiere')
            ->values();
    }

    public function edit(int $id)
    {
        $this->authorizePermission('evaluation_apercu');
        $evaluation = Evaluation::findOrFail($id);
        $details = $this->triParNom(LigneEvaluation::with(['eleve', 'matiere', 'classe', 'noteType', 'trimestre'])
            ->where('id_evaluation', $evaluation->id_evaluation)
            ->orderBy('id_ligneEvaluation')
            ->get());

        abort_if($details->isEmpty(), 404);
        $this->authorizeEvaluationLines($details);
        $this->authorizeClasse($details->first()->classe);
        $noteClasse = $this->noteClasseInfo($evaluation, $details->first());
        $premiere = $details->first();
        $maxNote = $this->maxNoteFor($premiere->noteType, $premiere->classe, $premiere->mois);
        // Trimestre de 6e (Fondamental I) : notes sur 10, coefficient appliqué au calcul (fenêtre d'aide à la saisie).
        $aideSurDix = TrimestreFondamental1::trimestre($premiere->classe, $premiere->mois) && TrimestreFondamental1::concerne($premiere->classe)
            ? ['matiere' => $premiere->matiere?->nom_matiere, 'coef' => TrimestreFondamental1::coefficients((int) $premiere->id_classe)[(int) $premiere->id_matiere] ?? 1.0]
            : null;

        $verrou = $this->verrouNotes($premiere->classe, (int) $premiere->id_annee_scolaire, $premiere->id_trimestre ? (int) $premiere->id_trimestre : null, $premiere->mois ? (int) $premiere->mois : null);
        $verrouillees = $details->filter(fn ($l) => $this->noteVerrouillee($verrou, $l))->pluck('id_ligneEvaluation')->map(fn ($id) => (int) $id)->all();
        $messageVerrou = $verrouillees ? $this->messageVerrou($verrou) : null;

        return view('evaluations.edit', compact('evaluation', 'details', 'noteClasse', 'maxNote', 'aideSurDix', 'verrouillees', 'messageVerrou'));
    }

    public function editProgramme(int $id)
    {
        $this->authorizePermission('evaluation_modification');
        $evaluation = Evaluation::findOrFail($id);
        $details = LigneEvaluation::with(['classe', 'matiere', 'noteType', 'trimestre'])
            ->where('id_evaluation', $evaluation->id_evaluation)
            ->orderBy('id_ligneEvaluation')
            ->get();

        abort_if($details->isEmpty(), 404);
        $this->authorizeEvaluationLines($details);
        $this->authorizeClasse($details->first()->classe);

        return view('evaluations.programme', $this->evaluationContext() + compact('evaluation', 'details'));
    }

    public function updateProgramme(Request $request, int $id)
    {
        $this->authorizePermission('evaluation_modification');
        $evaluation = Evaluation::findOrFail($id);
        $details = LigneEvaluation::with('classe')->where('id_evaluation', $evaluation->id_evaluation)->get();

        abort_if($details->isEmpty(), 404);
        $this->authorizeEvaluationLines($details);
        $this->authorizeClasse($details->first()->classe);

        $data = $this->validateProgramme($request);
        $students = $this->studentsForEvaluation($data['id_classe'], $data['id_annee_scolaire'], $data['id_matiere'])->pluck('id_eleve')->all();
        if (empty($students)) {
            throw ValidationException::withMessages(['id_classe' => 'Aucun élève trouvé pour cette classe, cette année scolaire et — le cas échéant — cette langue LV2.']);
        }
        $idEnseignant = $this->enseignantDeLEvaluation($request, $data, (int) $details->first()->id_enseignant ?: null);

        DB::transaction(function () use ($evaluation, $data, $students, $idEnseignant) {
            $evaluation->update([
                'libeller' => $data['libeller'],
                'date_evaluation' => $data['date_evaluation'],
                'heure_debut' => $data['heure_debut'],
                'heure_fin' => $data['heure_fin'],
                'updated_at' => now(),
            ]);

            $existingNotes = LigneEvaluation::where('id_evaluation', $evaluation->id_evaluation)
                ->pluck('note', 'id_eleve');
            // Changer la période ou l'horaire ne change pas les notes : leur validation est gardée aussi.
            $validations = SchemaExiste::colonne('ligne_evaluation', 'validation_status')
                ? DB::table('ligne_evaluation')->where('id_evaluation', $evaluation->id_evaluation)
                    ->get(['id_eleve', 'validation_status', 'validated_by', 'validated_at'])->keyBy('id_eleve')
                : collect();

            LigneEvaluation::where('id_evaluation', $evaluation->id_evaluation)->delete();

            foreach ($students as $idEleve) {
                LigneEvaluation::create([
                    'id_evaluation' => $evaluation->id_evaluation,
                    'id_classe' => $data['id_classe'],
                    'id_matiere' => $data['id_matiere'],
                    'id_annee_scolaire' => $data['id_annee_scolaire'],
                    'id_trimestre' => $data['id_trimestre'] ?? null,
                    'id_note' => $data['id_note'],
                    'id_eleve' => $idEleve,
                    'note' => $existingNotes[$idEleve] ?? null,
                    'id_enseignant' => $idEnseignant,
                    'mois' => $data['mois'] ?? null,
                ]);
                if (isset($validations[$idEleve]) && $validations[$idEleve]->validation_status !== null) {
                    DB::table('ligne_evaluation')->where('id_evaluation', $evaluation->id_evaluation)->where('id_eleve', $idEleve)->update([
                        'validation_status' => $validations[$idEleve]->validation_status,
                        'validated_by' => $validations[$idEleve]->validated_by,
                        'validated_at' => $validations[$idEleve]->validated_at,
                    ]);
                }
            }
        });

        return redirect()->route('evaluations.index')->with('success', 'Programmation de l’évaluation modifiée avec succès.');
    }

    public function update(Request $request, int $id)
    {
        $this->authorizePermission('evaluation_modification');
        $evaluation = Evaluation::findOrFail($id);
        $details = LigneEvaluation::with(['classe.ecole', 'noteType', 'matiere', 'eleve'])->where('id_evaluation', $evaluation->id_evaluation)->get();
        abort_if($details->isEmpty(), 404);
        $this->authorizeEvaluationLines($details);
        $this->authorizeClasse($details->first()->classe);

        $maxNote = $this->maxNoteFor($details->first()->noteType, $details->first()->classe, $details->first()->mois);
        $data = $request->validate([
            'id_ligneEvaluation' => 'required|array|min:1',
            'id_ligneEvaluation.*' => 'required|integer|exists:ligne_evaluation,id_ligneEvaluation',
            'note' => 'required|array|min:1',
            'note.*' => 'nullable|numeric|min:0|max:' . $maxNote,
        ]);

        // Defense en profondeur : meme si studentsForEvaluation() n'aurait
        // jamais du creer ces lignes pour ces eleves, on revalide ici la
        // cohesion langue eleve/matiere avant d'ecrire une note — couvre
        // notamment le cas d'un eleve qui a change de LV2 depuis la
        // programmation de l'evaluation (voir §"anciennes notes" de l'audit).
        $linesById = $details->keyBy('id_ligneEvaluation');
        foreach ($data['id_ligneEvaluation'] as $lineId) {
            $line = $linesById->get($lineId);
            if ($line && $line->matiere?->est_lv2 && (int) $line->eleve?->id_matiere_lv2 !== (int) $line->id_matiere) {
                throw ValidationException::withMessages([
                    'id_ligneEvaluation' => "La langue LV2 de {$line->eleve?->prenom_eleve} {$line->eleve?->nom_eleve} ne correspond plus à la matière de cette évaluation.",
                ]);
            }
        }

        // Notes verrouillées (validées dans le privé, bulletin publié) : refusées si elles changent.
        $premiere = $details->first();
        $verrou = $this->verrouNotes($premiere->classe, (int) $premiere->id_annee_scolaire, $premiere->id_trimestre ? (int) $premiere->id_trimestre : null, $premiere->mois ? (int) $premiere->mois : null);
        $envoi = [];
        foreach ($data['id_ligneEvaluation'] as $index => $lineId) {
            $envoi[(int) $lineId] = $this->normalizeNote($data['note'][$index] ?? null);
        }
        $envoi = $this->retirerNotesVerrouillees($verrou, $linesById, $envoi);

        DB::transaction(function () use ($evaluation, $envoi, $details) {
            $validationStatus = $this->saisieAValider($details->first()->classe) ? 'en_attente' : 'valide';
            $validationColumns = $this->validationColumns($validationStatus);

            foreach ($envoi as $lineId => $note) {
                LigneEvaluation::where('id_evaluation', $evaluation->id_evaluation)
                    ->where('id_ligneEvaluation', $lineId)
                    ->update(array_merge(['note' => $note], $validationColumns));
            }
        });

        $this->notifyNoteValidators($evaluation);

        $message = $this->saisieAValider($details->first()->classe)
            ? 'Notes enregistrées. Elles sont en attente de validation avant bulletin.'
            : 'Notes enregistrées avec succès.';

        // Enregistrement automatique de la page : réponse courte, sans recharger.
        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'heure' => now()->format('H:i')]);
        }

        return redirect()->route('evaluations.edit', $evaluation->id_evaluation)->with('success', $message);
    }

    public function validateNotes(int $id)
    {
        $this->authorizeNoteValidation();

        $evaluation = Evaluation::findOrFail($id);
        $details = LigneEvaluation::with(['classe'])->where('id_evaluation', $evaluation->id_evaluation)->get();

        abort_if($details->isEmpty(), 404);
        $this->authorizeClasse($details->first()->classe);

        LigneEvaluation::where('id_evaluation', $evaluation->id_evaluation)
            ->update($this->validationColumns('valide'));

        return back()->with('success', 'Notes validées. Elles sont maintenant disponibles pour les bulletins.');
    }

    public function destroy(int $id)
    {
        $this->authorizePermission('evaluation_supprimer');
        $evaluation = Evaluation::findOrFail($id);
        $firstLine = LigneEvaluation::with('classe')->where('id_evaluation', $evaluation->id_evaluation)->first();
        if ($firstLine) {
            $this->authorizeEvaluationLines(collect([$firstLine]));
            // Classe d'une autre école : filtrée (null) par BelongsToSchool, donc 404.
            $this->authorizeClasse($firstLine->classe);
        }
        // Notes verrouillées (validées dans le privé, bulletin publié) : l'évaluation ne se supprime plus.
        if ($firstLine) {
            $verrou = $this->verrouNotes($firstLine->classe, (int) $firstLine->id_annee_scolaire, $firstLine->id_trimestre ? (int) $firstLine->id_trimestre : null, $firstLine->mois ? (int) $firstLine->mois : null);
            $bloquee = $verrou !== '' && LigneEvaluation::where('id_evaluation', $evaluation->id_evaluation)->get()->contains(fn ($l) => $this->noteVerrouillee($verrou, $l));
            if ($bloquee) {
                return back()->with('error', 'Suppression impossible. '.$this->messageVerrou($verrou));
            }
        }

        DB::transaction(function () use ($evaluation) {
            LigneEvaluation::where('id_evaluation', $evaluation->id_evaluation)->delete();
            // Devoir retenu seul pour la note de classe : la matière revient à la moyenne des devoirs.
            if (SchemaExiste::table('note_classe_choix')) {
                DB::table('note_classe_choix')->where('id_evaluation', $evaluation->id_evaluation)->delete();
            }
            $evaluation->delete();
        });

        return redirect()->route('evaluations.index')->with('success', 'Évaluation supprimée avec succès.');
    }

    public function matieresByClasse(int $idClasse)
    {
        $classe = Classe::with('ligneClasses.matiere')->findOrFail($idClasse);
        $this->authorizeClasse($classe);

        $user = Auth::user();
        $matieres = $classe->ligneClasses
            ->when($user->id_enseignant, fn ($items) => $items->where('id_enseignants', $user->id_enseignant))
            ->filter(fn ($ligne) => $ligne->matiere)
            ->unique('id_matiere')
            ->values()
            ->map(fn ($ligne) => [
                'id_matiere' => $ligne->matiere->id_matiere,
                'nom_matiere' => $ligne->matiere->nom_matiere,
                'id_enseignant' => $ligne->id_enseignants,
            ]);

        return response()->json(['matiere' => $matieres]);
    }

    public function students(Request $request)
    {
        $data = $request->validate([
            'id_classe' => 'required|integer|exists:classe,id_classe',
            'id_annee_scolaire' => 'required|integer|exists:anneescolaire,id_anneeScolaire',
            'id_matiere' => 'nullable|integer|exists:matiere,id_matiere',
        ]);

        $students = $this->studentsForEvaluation((int) $data['id_classe'], (int) $data['id_annee_scolaire'], isset($data['id_matiere']) ? (int) $data['id_matiere'] : null)
            ->map(fn ($eleve) => [
                'id_eleve' => $eleve->id_eleve,
                'matricule' => $eleve->matricule,
                'nom' => trim($eleve->prenom_eleve . ' ' . $eleve->nom_eleve),
            ]);

        return response()->json(['eleves' => $students]);
    }

    protected function evaluationContext(): array
    {
        $user = Auth::user();
        $idEcole = session('idEcole') ?: $user->idEcole;

        $classes = Classe::query()
            ->avecNotes()
            ->with('ligneClasses.matiere')
            ->when($user->droit !== 'SupAdmin', fn ($q) => $q->where('idEcole', $idEcole))
            // Un compte enseignant : ses classes seulement ; sans fiche enseignant reliée, aucune.
            ->when($user->droit === 'enseignant' || $user->id_enseignant, fn ($q) => $q->whereHas('ligneClasses', fn ($l) => $l->where('id_enseignants', (int) $user->id_enseignant ?: -1)))
            ->orderBy('nom_classe')
            ->get();

        return [
            'classes' => $classes,
            // Un administrateur ou un gestionnaire programme l'évaluation au nom d'un enseignant.
            'choisirEnseignant' => !$user->id_enseignant,
            'enseignants' => $user->id_enseignant ? collect() : Enseignant::query()
                ->where('is_deleted', 0)
                ->when($user->droit !== 'SupAdmin', fn ($q) => $q->where('id_ecole', $idEcole))
                ->orderBy('nom_prenom_enseignant')
                ->get(['id_enseignant', 'nom_prenom_enseignant']),
            'annees' => AnneeScolaire::orderByDesc('date_debut')->get(),
            'notes' => Note::orderBy('typeNote')->get(),
            'trimestres' => Trimestre::orderBy('id_trimestre')->get(),
            'moisOptions' => self::MOIS,
        ];
    }

    protected function validateProgramme(Request $request): array
    {
        // « 08h00 » (saisie mobile) comme « 08:00 » ; sinon after: ne sait pas comparer.
        \App\Support\GrilleEmploiDuTemps::normaliserHeuresRequete($request);
        $data = $request->validate([
            'libeller' => 'required|string|max:150',
            'date_evaluation' => 'required|date',
            'heure_debut' => 'required|date_format:H:i',
            'heure_fin' => 'required|date_format:H:i|after:heure_debut',
            'id_classe' => 'required|integer|exists:classe,id_classe',
            'id_matiere' => 'required|integer|exists:matiere,id_matiere',
            'id_annee_scolaire' => 'required|integer|exists:anneescolaire,id_anneeScolaire',
            'id_trimestre' => 'nullable|integer|exists:trimestre,id_trimestre',
            'mois' => 'nullable|integer|between:1,12',
            'id_note' => 'required|integer|exists:note,id_note',
        ]);

        $classe = Classe::find((int) $data['id_classe']);
        // Classe de l'école active seulement (portée de l'école) ; une cohorte modulaire se note par module.
        if (!$classe) {
            throw ValidationException::withMessages(['id_classe' => 'Classe introuvable.']);
        }
        if ($classe->estModulaire()) {
            throw ValidationException::withMessages(['id_classe' => 'Cohorte modulaire : saisissez les notes dans Formation modulaire, module par module.']);
        }
        $this->ensureTeacherCanEvaluate((int) $data['id_classe'], (int) $data['id_matiere']);
        if (Ordres::surDix($classe?->ordreEnseignement)) {
            // 6e année : un trimestre (sur 10) est possible en plus des compositions mensuelles, pour les matières
            // composées au trimestre.
            if (empty($data['mois']) && !empty($data['id_trimestre']) && TrimestreFondamental1::concerne($classe)) {
                if (!TrimestreFondamental1::matiereComposee($classe, (int) $data['id_matiere'])) {
                    throw ValidationException::withMessages(['id_matiere' => 'Cette matière n\'est pas composée au trimestre dans cette classe (voir la page de la classe : « Matières composées au trimestre »).']);
                }
                $data['mois'] = null;
                return $data;
            }
            if (empty($data['mois'])) {
                throw ValidationException::withMessages(['mois' => TrimestreFondamental1::concerne($classe)
                    ? 'Choisissez un mois (composition mensuelle) ou un trimestre.' : 'Le mois est obligatoire pour cette classe.']);
            }
            $data['id_trimestre'] = null;
            return $data;
        }

        // Fondamental II : compositions mensuelles en plus des trimestres. Un mois choisi en fait une composition du mois,
        // suivie à part : elle a son bulletin mensuel et n'entre pas dans la moyenne du trimestre.
        if ($classe?->ordreEnseignement === 'fondamentale2' && !empty($data['mois'])) {
            $data['id_trimestre'] = null;
            return $data;
        }

        if (empty($data['id_trimestre'])) {
            throw ValidationException::withMessages(['id_trimestre' => 'La période est obligatoire pour cette classe.']);
        }

        $data['mois'] = null;
        return $data;
    }

    /**
     * $idMatiere pilote le filtre LV2 : si la matiere programmee est une
     * langue LV2 (Matiere::est_lv2), seuls les eleves ayant choisi
     * exactement cette langue (Eleve::id_matiere_lv2) sont retournes — un
     * professeur d'Arabe ne doit jamais voir un eleve germaniste, chinois
     * ou russophone dans sa liste a noter. Pour toute autre matiere, le
     * comportement reste inchange (filtre classe + annee uniquement).
     */
    protected function studentsForEvaluation(int $idClasse, int $idAnnee, ?int $idMatiere = null)
    {
        $classe = Classe::findOrFail($idClasse);
        $this->authorizeClasse($classe);

        $isLv2 = $idMatiere && Matiere::where('id_matiere', $idMatiere)->where('est_lv2', true)->exists();

        return Eleve::query()
            ->where('id_classe', $idClasse)
            ->where('id_annee', $idAnnee)
            ->where('etat_dossier', 0)
            ->when($isLv2, fn ($q) => $q->where('id_matiere_lv2', $idMatiere))
            ->orderBy('nom_eleve')->orderBy('prenom_eleve')
            ->get();
    }

    /**
     * Enseignant à qui revient l'évaluation : l'enseignant connecté lui-même ;
     * pour un administrateur ou un gestionnaire, l'enseignant choisi dans le
     * formulaire, sinon celui de la matière dans la classe, sinon l'actuel.
     */
    protected function enseignantDeLEvaluation(Request $request, array $data, ?int $actuel = null): int
    {
        $user = Auth::user();
        if ($user->id_enseignant) {
            return (int) $user->id_enseignant;
        }

        $idEcole = Classe::withoutGlobalScopes()->whereKey($data['id_classe'])->value('idEcole');
        $choisi = $request->validate([
            'id_enseignant' => ['nullable', 'integer', Rule::exists('enseignants', 'id_enseignant')->where('id_ecole', $idEcole)->where('is_deleted', 0)],
        ], [
            'id_enseignant.exists' => "Cet enseignant n'appartient pas à l'école.",
        ])['id_enseignant'] ?? null;

        $idEnseignant = $choisi
            ?: DB::table('ligneclasse')->where('id_classe', $data['id_classe'])->where('id_matiere', $data['id_matiere'])->value('id_enseignants')
            ?: $actuel;

        if (!$idEnseignant) {
            throw ValidationException::withMessages([
                'id_enseignant' => "Aucun enseignant n'est attribué à cette matière dans la classe : choisissez l'enseignant.",
            ]);
        }

        return (int) $idEnseignant;
    }

    /**
     * Note de classe de la matière pour la période de ce devoir : moyenne de
     * tous les devoirs (par défaut) ou ce devoir seulement. Réglable par
     * l'enseignant de l'évaluation ou par un utilisateur qui peut la modifier.
     */
    public function noteClasse(Request $request, int $id)
    {
        $message = $this->appliquerNoteClasse($request, $id);

        return redirect()->route('evaluations.edit', $id)->with('success', $message);
    }

    /** Enregistre le choix de la note de classe (web et application mobile) ; renvoie le message à afficher. */
    protected function appliquerNoteClasse(Request $request, int $id): string
    {
        $this->authorizePermission('evaluation_modification');
        $evaluation = Evaluation::findOrFail($id);
        $details = LigneEvaluation::with(['classe', 'noteType'])->where('id_evaluation', $evaluation->id_evaluation)->get();
        abort_if($details->isEmpty(), 404);
        $this->authorizeEvaluationLines($details);
        $this->authorizeClasse($details->first()->classe);

        $ligne = $details->first();
        abort_unless($this->estDevoir($ligne->noteType), 422, 'Seul un devoir peut servir de note de classe.');
        $mode = $request->validate(['mode' => 'required|in:moyenne,unique'])['mode'];

        $cle = [
            'id_classe' => $ligne->id_classe,
            'id_matiere' => $ligne->id_matiere,
            'id_annee' => $ligne->id_annee_scolaire,
            'id_trimestre' => $ligne->mois ? null : $ligne->id_trimestre,
            'mois' => $ligne->mois ?: null,
        ];

        if ($mode === 'unique') {
            DB::table('note_classe_choix')->updateOrInsert($cle, [
                'mode' => 'unique',
                'id_evaluation' => $evaluation->id_evaluation,
                'modifie_par' => Auth::id(),
                'updated_at' => now(),
                'created_at' => now(),
            ]);
            $message = 'Note de classe : seul ce devoir compte pour cette matière et cette période.';
        } else {
            DB::table('note_classe_choix')->where($cle)->delete();
            $message = 'Note de classe : moyenne de tous les devoirs de la période.';
        }

        return $message;
    }

    /** Ce que la page de saisie affiche du choix de la note de classe (null si ce n'est pas un devoir). */
    protected function noteClasseInfo(Evaluation $evaluation, LigneEvaluation $ligne): ?array
    {
        if (!$this->estDevoir($ligne->noteType) || !SchemaExiste::table('note_classe_choix')) {
            return null;
        }

        $periode = fn ($query, string $prefixe = '') => $ligne->mois
            ? $query->where($prefixe.'mois', $ligne->mois)
            : $query->where($prefixe.'id_trimestre', $ligne->id_trimestre)->whereNull($prefixe.'mois');

        $choix = $periode(DB::table('note_classe_choix')
            ->where('id_classe', $ligne->id_classe)
            ->where('id_matiere', $ligne->id_matiere)
            ->where('id_annee', $ligne->id_annee_scolaire))
            ->where('mode', 'unique')
            ->first();

        $devoirs = $periode(DB::table('ligne_evaluation as le')
            ->join('note as n', 'n.id_note', '=', 'le.id_note')
            ->join('evaluation as e', 'e.id_evaluation', '=', 'le.id_evaluation')
            ->where('le.id_classe', $ligne->id_classe)
            ->where('le.id_matiere', $ligne->id_matiere)
            ->where('le.id_annee_scolaire', $ligne->id_annee_scolaire), 'le.')
            ->where(fn ($q) => $q->whereRaw('LOWER(n.typeNote) = ?', ['devoir'])->orWhereRaw('LOWER(n.codeNote) in (?, ?)', ['dv', 'devoir']))
            ->distinct()
            ->get(['e.id_evaluation', 'e.libeller']);

        return [
            'mode' => $choix ? 'unique' : 'moyenne',
            'ce_devoir' => $choix && (int) $choix->id_evaluation === (int) $evaluation->id_evaluation,
            'devoir_retenu' => $choix ? $devoirs->firstWhere('id_evaluation', $choix->id_evaluation)?->libeller : null,
            'nb_devoirs' => $devoirs->count(),
        ];
    }

    protected function estDevoir(?Note $note): bool
    {
        return $note && (strtolower((string) $note->typeNote) === 'devoir' || in_array(strtolower((string) $note->codeNote), ['dv', 'devoir'], true));
    }

    /** Lignes d'évaluation dans l'ordre alphabétique des élèves : nom, puis prénom. */
    protected function triParNom($details)
    {
        return $details->sortBy([
            fn ($a, $b) => strcasecmp((string) $a->eleve?->nom_eleve, (string) $b->eleve?->nom_eleve),
            fn ($a, $b) => strcasecmp((string) $a->eleve?->prenom_eleve, (string) $b->eleve?->prenom_eleve),
        ])->values();
    }

    protected function authorizeClasse(?Classe $classe): void
    {
        // Classe invisible pour l'école active (autre école ou supprimée) : 404, comme les autres ressources.
        abort_if($classe === null, 404);

        $user = Auth::user();
        if ($user->droit !== 'SupAdmin' && (int) $classe->idEcole !== (int) (session('idEcole') ?: $user->idEcole)) {
            abort(403);
        }
    }

    protected function authorizeEvaluationLines($details): void
    {
        abort_if($details->isEmpty(), 404);

        $user = Auth::user();
        if (!$user->id_enseignant) {
            return;
        }

        $belongsToTeacher = $details->every(fn (LigneEvaluation $line) => (int) $line->id_enseignant === (int) $user->id_enseignant);
        if (!$belongsToTeacher) {
            abort(403);
        }
    }

    protected function ensureTeacherCanEvaluate(int $classId, int $subjectId): void
    {
        $teacherId = Auth::user()->id_enseignant;
        if (!$teacherId) {
            return;
        }

        $isAssigned = DB::table('ligneclasse')
            ->where('id_classe', $classId)
            ->where('id_matiere', $subjectId)
            ->where('id_enseignants', $teacherId)
            ->exists();

        if (!$isAssigned) {
            throw ValidationException::withMessages([
                'id_matiere' => 'Vous ne pouvez préparer ou modifier une évaluation que pour vos propres matières.',
            ]);
        }
    }

    protected function normalizeNote($value): ?float
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (float) str_replace(',', '.', (string) $value);
    }

    protected function maxNoteFor(?Note $note, ?Classe $classe = null, mixed $mois = null): float
    {
        $value = (float) ($note?->valeur ?? 20);
        $value = $value > 0 ? $value : 20;

        // Fondamental I, trimestre de 6e année : notes sur 10, quel que soit le type de note.
        return TrimestreFondamental1::trimestre($classe, $mois) ? min($value, 10.0) : $value;
    }

    protected function validationColumns(string $status): array
    {
        if (!SchemaExiste::colonne('ligne_evaluation', 'validation_status')) {
            return [];
        }

        return [
            'validation_status' => $status,
            'validated_by' => $status === 'valide' ? Auth::id() : null,
            'validated_at' => $status === 'valide' ? now() : null,
        ];
    }

    protected function requiresPrivateNoteValidation(?Classe $classe): bool
    {
        $statut = strtolower(trim((string) ($classe?->ecole?->statut ?? '')));

        return $statut === 'prive';
    }

    /**
     * Verrou des notes d'une période pour l'utilisateur connecté :
     * - « publie » : le bulletin de la période est publié (ou celui du trimestre d'une composition mensuelle) :
     *   toutes les notes sont verrouillées, dans le public comme dans le privé ;
     * - « prive » : établissement privé, les notes déjà validées sont verrouillées (une note en attente reste modifiable) ;
     * - « » : pas de verrou. Celui qui peut valider les notes (Admin, gestionnaire autorisé) garde toujours la main.
     */
    protected function verrouNotes(?Classe $classe, int $idAnnee, ?int $idTrimestre, ?int $mois): string
    {
        $user = Auth::user();
        if (!$classe || !$user || $user->droit === 'SupAdmin' || $this->peutValiderNotes()) {
            return '';
        }
        if (SchemaExiste::table('bulletin_publications')) {
            $publie = DB::table('bulletin_publications')->where('id_classe', $classe->id_classe)->where('id_annee', $idAnnee)
                ->where(function ($q) use ($idTrimestre, $mois) {
                    if ($mois) {
                        $q->where('mois', $mois)
                            ->orWhere(fn ($t) => $t->whereNull('mois')->where('id_trimestre', $idTrimestre ?: \App\Http\Controllers\BilletEntreeController::trimestreDuMois($mois)));
                    } else {
                        $q->whereNull('mois')->where('id_trimestre', (int) $idTrimestre);
                    }
                })->exists();
            if ($publie) {
                return 'publie';
            }
        }

        return $this->requiresPrivateNoteValidation($classe->loadMissing('ecole')) ? 'prive' : '';
    }

    /** Note verrouillée d'après le verrou de sa période : toutes si publiée ; dans le privé, celles déjà validées. */
    protected function noteVerrouillee(string $verrou, $ligne): bool
    {
        if ($verrou === 'publie') {
            return true;
        }

        return $verrou === 'prive' && $ligne && $ligne->note !== null
            && (($ligne->validation_status ?? 'valide') ?: 'valide') === 'valide';
    }

    protected function messageVerrou(string $verrou): string
    {
        return $verrou === 'publie'
            ? 'Les bulletins de cette période sont publiés : les notes ne se modifient plus. Demandez à l\'administration.'
            : 'Une note validée ne se modifie plus. Demandez à l\'administration (celui qui valide les notes) de la corriger.';
    }

    /**
     * Refuse toute modification d'une note verrouillée ; une note verrouillée renvoyée à l'identique est simplement
     * ignorée. $envoi : id de ligne => note normalisée (ou null). Renvoie les lignes à écrire.
     */
    protected function retirerNotesVerrouillees(string $verrou, $lignesParId, array $envoi): array
    {
        if ($verrou === '') {
            return $envoi;
        }
        foreach ($envoi as $idLigne => $note) {
            $ligne = $lignesParId->get($idLigne);
            if (!$this->noteVerrouillee($verrou, $ligne)) {
                continue;
            }
            $inchangee = $note === null || ($ligne->note !== null && (float) $ligne->note === (float) $note);
            if (!$inchangee) {
                throw ValidationException::withMessages(['note' => $this->messageVerrou($verrou)]);
            }
            unset($envoi[$idLigne]);
        }

        return $envoi;
    }

    /** Droit de valider les notes saisies (Admin ou gestionnaire autorisé). */
    protected function peutValiderNotes(): bool
    {
        return (bool) Auth::user()?->userHasAnyPermission(['evaluation_validation_notes', 'valider_note_saisi', 'valider_notes_saisies']);
    }

    /**
     * École privée : les notes saisies attendent une validation, sauf si celui qui les saisit a lui-même le droit de
     * les valider (Admin, gestionnaire autorisé à la place de l'enseignant) : elles sont alors validées aussitôt.
     */
    protected function saisieAValider(?Classe $classe): bool
    {
        return $this->requiresPrivateNoteValidation($classe) && !$this->peutValiderNotes();
    }

    protected function notifyNoteValidators(Evaluation $evaluation): void
    {
        if (!SchemaExiste::table('app_notifications') || !SchemaExiste::colonne('ligne_evaluation', 'validation_status')) {
            return;
        }

        $firstLine = LigneEvaluation::with(['classe.ecole', 'matiere', 'enseignant'])
            ->where('id_evaluation', $evaluation->id_evaluation)
            ->first();

        if (!$firstLine || !$this->saisieAValider($firstLine->classe)) {
            return;
        }

        $schoolId = $firstLine->classe?->idEcole ?: (session('idEcole') ?: Auth::user()?->idEcole);
        $validators = User::with('permissions')
            ->where('idEcole', $schoolId)
            ->where('statut', 1)
            ->where('idUtilisateur', '!=', Auth::id())
            ->get()
            ->filter(fn ($user) => $user->userHasAnyPermission(['evaluation_validation_notes', 'valider_note_saisi', 'valider_notes_saisies']));

        foreach ($validators as $validator) {
            $alreadyNotified = AppNotification::where('user_id', $validator->idUtilisateur)
                ->whereNull('read_at')
                ->where('type', 'notes_validation')
                ->where(function ($query) use ($evaluation) {
                    $query->where('data->id_evaluation', $evaluation->id_evaluation)
                        ->orWhere('link', route('evaluations.show', $evaluation->id_evaluation, false));
                })
                ->exists();

            if ($alreadyNotified) {
                continue;
            }

            AppNotification::create([
                'user_id' => $validator->idUtilisateur,
                'type' => 'notes_validation',
                'title' => 'Notes à valider',
                'message' => trim(($firstLine->enseignant?->nom_prenom_enseignant ?? 'Un enseignant')
                    . ' a saisi des notes'
                    . ' - ' . ($firstLine->classe?->nom_classe ?? 'Classe')
                    . ' / ' . ($firstLine->matiere?->nom_matiere ?? 'Matière')),
                'link' => route('evaluations.show', $evaluation->id_evaluation, false),
                'data' => [
                    'id_evaluation' => $evaluation->id_evaluation,
                    'id_classe' => $firstLine->id_classe,
                    'id_matiere' => $firstLine->id_matiere,
                    'id_enseignant' => $firstLine->id_enseignant,
                ],
            ]);
        }
    }

    protected function authorizeNoteValidation(): void
    {
        $user = Auth::user();

        if ($user->droit !== 'SupAdmin' && !$user->userHasAnyPermission(['evaluation_validation_notes', 'valider_note_saisi', 'valider_notes_saisies'])) {
            abort(403);
        }
    }

    protected function authorizePermission(string $permission): void
    {
        $user = Auth::user();
        if (!$user || ($user->droit !== 'SupAdmin' && !$user->userHasPermission($permission))) {
            abort(403, 'Permission insuffisante.');
        }
    }
}
