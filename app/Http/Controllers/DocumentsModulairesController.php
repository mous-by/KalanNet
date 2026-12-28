<?php

namespace App\Http\Controllers;

use App\Models\Classe;
use App\Models\ModuleFormation;
use App\Support\Modulaire\Acces;
use App\Support\Modulaire\CalculModulaire;
use App\Support\Modulaire\DocumentsModulaires;
use App\Support\Modulaire\ExcelTableau;
use App\Support\Modulaire\Rubriques;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Formation modulaire, lot 3 : documents d'une cohorte en PDF (et Excel pour les tableaux) :
 * liste de la classe, résultat d'un module, relevés de notes et de compétences, résultats de tous les modules,
 * apprenants sans dette et avec dette. Les relevés et les listes portent un QR code de vérification.
 */
class DocumentsModulairesController extends Controller
{
    public function liste(Request $request, int $id)
    {
        $doc = $this->documents($id);
        if ($request->query('format') === 'xlsx') {
            return ExcelTableau::telecharger('Liste de la classe '.$doc->classe->nom_classe, $this->contexte($doc), ['N°', 'Prénom', 'Nom', 'Matricule', 'Sexe'],
                $doc->apprenants->values()->map(fn ($a, $i) => [$i + 1, $a->prenom_eleve, mb_strtoupper($a->nom_eleve), $a->matricule, $a->genre_eleve]),
                $this->fichier($doc, 'liste', 'xlsx'));
        }

        return $this->pdf('liste', $doc, ['titre' => 'Liste de la classe'], $this->fichier($doc, 'liste'));
    }

    public function resultatModule(Request $request, int $id, int $idModule)
    {
        $doc = $this->documents($id);
        $module = ModuleFormation::withoutGlobalScopes()->where('id_filiere', $doc->classe->id_filiere)->findOrFail($idModule);
        $lignes = $doc->apprenants->values()->map(fn ($a) => ['apprenant' => $a] + $doc->resultats->resultat($a->id_eleve, $module->id_module));
        $titre = "Résultat du module N°{$module->numero}";

        if ($request->query('format') === 'xlsx') {
            return ExcelTableau::telecharger($titre, [...$this->contexte($doc), $module->intitule, 'Seuil de validation : '.DocumentsModulaires::note($module->seuil).'/100'],
                ['N°', 'Prénom', 'Nom', 'Matricule', 'Session 1', 'Session 2', 'Observation'],
                $lignes->map(fn ($l, $i) => [$i + 1, $l['apprenant']->prenom_eleve, mb_strtoupper($l['apprenant']->nom_eleve), $l['apprenant']->matricule,
                    $l['session1'], $l['session2'], CalculModulaire::LIBELLES[$l['observation']]]),
                $this->fichier($doc, 'module-'.$module->numero, 'xlsx'));
        }

        return $this->pdf('resultat_module', $doc, ['titre' => $titre, 'module' => $module, 'lignes' => $lignes], $this->fichier($doc, 'module-'.$module->numero));
    }

    /** Relevé de notes (tous les modules) ou de compétences (sans l'enseignement général) d'un apprenant. */
    public function releve(int $id, string $type, int $eleve)
    {
        $doc = $this->documents($id);
        $apprenant = $doc->apprenants->firstWhere('id_eleve', $eleve) ?? abort(404);
        $competences = $type === 'competences';

        return $this->pdf('releves', $doc, ['releves' => [$doc->releve($apprenant, $competences)], 'competences' => $competences],
            $this->fichier($doc, ($competences ? 'releve-competences-' : 'releve-notes-').Str::slug($apprenant->prenom_eleve.' '.$apprenant->nom_eleve)));
    }

    /** Certificat de fréquentation : l'apprenant est inscrit dans la cohorte et suit la formation (apprenants présents seulement). */
    public function frequentation(int $id, int $eleve)
    {
        $doc = $this->documents($id);
        abort_unless($doc->apprenants->contains('id_eleve', $eleve), 404);

        $certificat = $doc->frequentation($eleve);

        return $this->pdf('frequentation', $doc, $certificat,
            $this->fichier($doc, 'certificat-frequentation-'.Str::slug($certificat['eleve']->prenom_eleve.' '.$certificat['eleve']->nom_eleve)));
    }

    /**
     * Tous les relevés de la cohorte : générateur (comme les bulletins), un PDF par apprenant, plusieurs à la fois,
     * puis un seul PDF ou un ZIP. ?format=pdf : l'ancien PDF unique, construit d'un coup par le serveur.
     */
    public function releves(Request $request, int $id, string $type)
    {
        $doc = $this->documents($id);
        $competences = $type === 'competences';
        abort_if($doc->apprenants->isEmpty(), 404);

        if ($request->query('format') !== 'pdf') {
            $libelle = $competences ? 'relevés de compétences' : 'relevés de notes';

            return view('bulletins.generator', [
                'classe' => $doc->classe,
                'titreGenerateur' => 'Génération des '.$libelle.($doc->palier ? ' – '.$doc->cycle->palier_code : ''),
                'studentsUrl' => route('modulaire.documents.apprenants', [$doc->classe->id_classe, $type]).($doc->palier ? '?palier=1' : ''),
                'nomLot' => $competences ? 'Releves_competences' : 'Releves_notes',
                'mots' => ['bulletins' => 'relevés', 'bulletin' => 'relevé', 'Bulletins' => 'Relevés', 'élèves' => 'apprenants', 'élève' => 'apprenant', 'Aucun élève' => 'Aucun apprenant'],
                'deuxParFeuille' => false,
                'id_annee' => '', 'id_trimestre' => '', 'mois' => '', 'ids' => '[]', 'fin_annee' => false,
            ]);
        }

        return $this->pdf('releves', $doc, [
            'releves' => $doc->apprenants->map(fn ($a) => $doc->releve($a, $competences))->all(),
            'competences' => $competences,
        ], $this->fichier($doc, $competences ? 'releves-competences' : 'releves-notes'));
    }

    /** Apprenants de la cohorte pour le générateur de relevés : nom et adresse du relevé de chacun. */
    public function apprenants(int $id, string $type)
    {
        $doc = $this->documents($id);
        $suffixe = $doc->palier ? '?palier=1' : '';

        return response()->json($doc->apprenants->values()->map(fn ($a) => [
            'id' => (int) $a->id_eleve,
            'nom' => mb_strtoupper((string) $a->nom_eleve),
            'prenom' => (string) $a->prenom_eleve,
            'matricule' => $a->matricule,
            'url' => route('modulaire.documents.releve', [$doc->classe->id_classe, $type, $a->id_eleve]).$suffixe,
        ]));
    }

    public function resultats(Request $request, int $id)
    {
        $doc = $this->documents($id);
        $t = $doc->tableau();

        if ($request->query('format') === 'xlsx') {
            $entetes = ['N°', 'Prénom', 'Nom', 'Matricule', ...$t['modules']->map(fn ($m) => 'M'.$m->numero)->all(), 'Validés', 'Moy. générale', 'Moy. compétences', 'Mention'];

            return ExcelTableau::telecharger('Résultats des modules'.$this->suffixe($doc), $this->contexte($doc), $entetes,
                $t['lignes']->values()->map(fn ($l, $i) => [$i + 1, $l['apprenant']->prenom_eleve, mb_strtoupper($l['apprenant']->nom_eleve), $l['apprenant']->matricule,
                    ...$t['modules']->map(fn ($m) => $l['notes'][$m->id_module]['retenue'])->all(),
                    $l['valides'].'/'.$t['modules']->count(), $l['moyenne'], $l['moyenne_competences'], $l['mention']]),
                $this->fichier($doc, 'resultats', 'xlsx'));
        }

        // Au-delà de 22 modules, le tableau passe en A3 paysage pour rester lisible.
        return $this->pdf('resultats', $doc, ['titre' => 'Résultats des modules'.$this->suffixe($doc), 'tableau' => $t], $this->fichier($doc, 'resultats'),
            $t['modules']->count() > 22 ? 'a3' : 'a4', 'landscape');
    }

    /** Apprenants sans dette (tous les modules évalués validés) ou avec dette (modules à reprendre). */
    public function dettes(Request $request, int $id, string $sorte)
    {
        $doc = $this->documents($id);
        $d = $doc->dettes();
        $avec = $sorte === 'avec';
        $titre = $avec
            ? 'Apprenants n\'ayant pas validé tous les modules'
            : ($d['complet'] ? 'Apprenants ayant validé tous les modules' : 'Apprenants ayant validé tous les modules évalués');
        $titre .= $this->suffixe($doc);
        $lignes = $avec ? $d['avec'] : $d['sans'];

        if ($request->query('format') === 'xlsx') {
            $colonnes = $d['modules']->map(fn ($m) => 'M'.$m->numero)->all();
            $entetes = $avec ? ['N°', 'Prénom', 'Nom', 'Matricule', ...$colonnes, 'Modules validés', 'Modules à reprendre'] : ['N°', 'Prénom', 'Nom', 'Matricule', ...$colonnes, 'Moyenne', 'Mention'];

            return ExcelTableau::telecharger($titre, [...$this->contexte($doc), "{$d['evalues']} module(s) évalué(s) sur {$d['referentiel']}"], $entetes,
                $lignes->values()->map(fn ($l, $i) => [$i + 1, $l['apprenant']->prenom_eleve, mb_strtoupper($l['apprenant']->nom_eleve), $l['apprenant']->matricule,
                    ...$d['modules']->map(fn ($m) => $l['notes'][$m->id_module]['retenue'])->all(),
                    ...($avec ? [$l['valides'].'/'.$d['evalues'], implode(', ', $l['a_reprendre'])] : [$l['moyenne_competences'], $l['mention']])]),
                $this->fichier($doc, $avec ? 'avec-dette' : 'sans-dette', 'xlsx'));
        }

        return $this->pdf('dettes', $doc, [
            'titre' => $titre, 'avec' => $avec, 'lignes' => $lignes, 'd' => $d,
            'verification' => $doc->verification($avec ? 'LA' : 'LS', (int) $doc->classe->promotion),
        ], $this->fichier($doc, $avec ? 'avec-dette' : 'sans-dette'), $d['modules']->count() > 22 ? 'a3' : 'a4', 'landscape');
    }

    /**
     * Maquette Excel pour l'édition des attestations : apprenants sans dette, et ceux que la direction ajoute
     * « sous réserve » (modules encore en session).
     */
    public function maquette(Request $request, int $id)
    {
        // Données personnelles (naissance, parents) et suivi des envois : réservé à la direction.
        abort_unless(Acces::peutParametrer(), 403, 'Permission insuffisante.');
        $data = $request->validate([
            'reserve' => 'nullable|array', 'reserve.*' => 'integer',
            'session' => 'nullable|date', 'centre' => 'nullable|string|max:120',
        ]);
        $doc = $this->documents($id);

        return (new \App\Support\Modulaire\MaquetteAttestations($doc))->telecharger(
            array_map('intval', $data['reserve'] ?? []), $data['session'] ?? null, $data['centre'] ?? null,
            $this->fichier($doc, 'maquette-attestations', 'xlsx'));
    }

    /** Les attestations de la cohorte sont arrivées : notées reçues (celles des apprenants envoyés). */
    public function attestationsRecues(int $id)
    {
        abort_unless(Acces::peutParametrer(), 403, 'Permission insuffisante.');
        $doc = $this->documents($id);
        $n = DB::table('attestations_modulaires')->where('id_classe', $doc->classe->id_classe)->where('palier', $doc->palier)
            ->whereNull('recue_le')->update(['recue_le' => now()->toDateString(), 'updated_at' => now()]);

        return back()->with('success', $n.' attestation(s) notée(s) reçue(s).');
    }

    /** Remise de l'attestation à l'apprenant : refusée tant qu'il a un module à valider. */
    public function remettreAttestation(int $id, int $eleve)
    {
        abort_unless(Acces::peutParametrer(), 403, 'Permission insuffisante.');
        $doc = $this->documents($id);
        $a = (new \App\Support\Modulaire\MaquetteAttestations($doc))->suivi()->firstWhere('id_eleve', $eleve) ?? abort(404);
        if ($a->etat === 'gardee') {
            return back()->with('error', 'Attestation gardée : module(s) '.implode(', ', $a->a_valider).' encore à valider.');
        }
        if (!$a->recue_le) {
            return back()->with('error', 'Cette attestation n\'est pas encore reçue.');
        }
        DB::table('attestations_modulaires')->where('id_attestation', $a->id_attestation)
            ->update(['remise_le' => now()->toDateString(), 'updated_at' => now()]);

        return back()->with('success', 'Attestation remise le '.now()->format('d/m/Y').'.');
    }

    /**
     * Page publique ouverte par le QR code : montre les données actuelles du document
     * (sans connexion ; la clé empêche de deviner les adresses).
     */
    public function verifier(string $code, string $cle)
    {
        abort_unless(preg_match('/^(RN|RC|LS|LA|CF)(P?)-(\d{1,10})-(\d{1,10})$/', $code, $m) && hash_equals(DocumentsModulaires::cle($code), $cle), 404);
        $classe = Classe::withoutGlobalScopes()->where('mode_evaluation', Classe::MODE_MODULAIRE)->find((int) $m[3]) ?? abort(404);
        $doc = new DocumentsModulaires($classe, false, $m[2] === 'P');
        $donnees = ['type' => $m[1], 'entete' => $doc->entete(), 'code' => $code];

        if ($m[1] === 'CF') {
            // Certificat de fréquentation : reconnu tant que l'apprenant est toujours inscrit dans la cohorte.
            abort_unless($doc->apprenants->contains('id_eleve', (int) $m[4]), 404);
            $donnees['certificat'] = $doc->frequentation((int) $m[4]);
        } elseif (in_array($m[1], ['RN', 'RC'], true)) {
            $apprenant = $doc->apprenants->firstWhere('id_eleve', (int) $m[4]) ?? abort(404);
            $donnees['releve'] = $doc->releve($apprenant, $m[1] === 'RC');
        } else {
            $d = $doc->dettes();
            $donnees['liste'] = $m[1] === 'LA' ? $d['avec'] : $d['sans'];
            $donnees['d'] = $d;
        }

        return view('modulaire.verification', $donnees);
    }

    /* ---------------- Outils ---------------- */

    protected function documents(int $id): DocumentsModulaires
    {
        abort_unless(Acces::ecoleCourante(), 404);
        abort_unless(Acces::peutVoirNotes(), 403, 'Permission insuffisante.');

        $doc = new DocumentsModulaires(Classe::where('mode_evaluation', Classe::MODE_MODULAIRE)->findOrFail($id), false, request()->boolean('palier'));
        // Palier demandé pour un cycle qui n'en a pas (CAP seul, par exemple) : rien à montrer.
        abort_if(request()->boolean('palier') && !$doc->palier, 404);

        return $doc;
    }

    /** « – CAP » au titre d'un document du palier. */
    protected function suffixe(DocumentsModulaires $doc): string
    {
        return $doc->palier ? ' – '.$doc->cycle->palier_code : '';
    }

    protected function pdf(string $vue, DocumentsModulaires $doc, array $donnees, string $fichier, string $format = 'a4', string $orientation = 'portrait')
    {
        return Pdf::loadView('pdf.modulaire.'.$vue, $donnees + ['e' => $doc->entete(), 'doc' => $doc, 'libelles' => CalculModulaire::LIBELLES, 'rubriques' => Rubriques::LIBELLES])
            ->setPaper($format, $orientation)
            ->stream($fichier);
    }

    protected function contexte(DocumentsModulaires $doc): array
    {
        $e = $doc->entete();

        return array_values(array_filter([$e['ecole'], 'Classe : '.$e['classe'], $e['filiere'] ? 'Filière : '.$e['filiere'] : null, $e['palier'], 'Édité le '.$e['date']]));
    }

    protected function fichier(DocumentsModulaires $doc, string $nom, string $extension = 'pdf'): string
    {
        return Str::slug($doc->classe->nom_classe).'-'.$nom.($doc->palier ? '-'.Str::slug($doc->cycle->palier_code) : '').'.'.$extension;
    }
}
