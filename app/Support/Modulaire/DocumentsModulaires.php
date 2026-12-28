<?php

namespace App\Support\Modulaire;

use App\Models\Academie;
use App\Models\Classe;
use App\Models\CycleFormation;
use App\Models\Ecole;
use App\Models\Filiere;
use App\Support\LogoEcole;
use App\Support\NomAcademie;
use Endroid\QrCode\Builder\Builder;
use Endroid\QrCode\Writer\PngWriter;
use Illuminate\Support\Collection;

/**
 * Données des documents de la formation modulaire (relevés, résultats, listes avec et sans dette, liste de la classe).
 * Les PDF et les fichiers Excel lisent tous ces mêmes tableaux.
 */
class DocumentsModulaires
{
    public ResultatsCohorte $resultats;
    public Collection $apprenants;
    public ?Filiere $filiere;
    public ?CycleFormation $cycle;
    public ?Ecole $ecole;
    /** Documents du palier (CAP du BT) : modules des années 1 à palier_annee. */
    public bool $palier = false;

    public function __construct(public Classe $classe, bool $arreteesSeulement = false, bool $palier = false)
    {
        $this->filiere = Filiere::withoutGlobalScopes()->find($classe->id_filiere);
        $this->cycle = CycleFormation::withoutGlobalScopes()->find($classe->id_cycle);
        $this->palier = $palier && $this->cycle?->aUnPalier();
        $this->resultats = new ResultatsCohorte($classe, $arreteesSeulement, $this->palier ? $this->cycle->palier_annee : null);
        $this->apprenants = ResultatsCohorte::apprenants($classe);
        $this->ecole = Ecole::withoutGlobalScopes()->find($classe->idEcole);
    }

    /** En-tête officiel : Ministère, Direction nationale de l'ETP, Académie, établissement, logo. */
    public function entete(): array
    {
        $academie = $this->ecole?->id_academie ? Academie::withoutGlobalScopes()->find($this->ecole->id_academie)?->nom_academie : null;

        return [
            'ecole' => trim((string) ($this->ecole?->nomProfessionnel ?: $this->ecole?->nomEcole)),
            'academie' => mb_strtoupper(NomAcademie::sansPrefixe($academie ?: $this->ecole?->academie)),
            'adresse' => $this->ecole?->adresse,
            'telephone' => $this->ecole?->telephone,
            'logo' => LogoEcole::dataUri($this->ecole),
            'classe' => $this->classe->nom_classe,
            'cycle' => $this->cycle ? $this->cycle->code.' – '.$this->cycle->nom : null,
            'palier' => $this->palier ? $this->cycle->libellePalier() : null,
            'filiere' => $this->filiere ? $this->filiere->code.' – '.$this->filiere->nom_filiere : null,
            'promotion' => $this->classe->promotion,
            'groupe' => $this->classe->groupe,
            'date' => now()->format('d/m/Y'),
            // Signature du Directeur des études (Configuration → Formation modulaire) ; vide = titre par défaut, sans nom.
            'de_titre' => trim((string) ($this->ecole?->modulaire_de_titre ?? '')) ?: 'Le Directeur des études',
            'de_nom' => trim((string) ($this->ecole?->modulaire_de_nom ?? '')),
        ];
    }

    /** Modules évalués dans la cohorte, par numéro (relevé de compétences : sans l'enseignement général). */
    public function modulesEvalues(bool $competencesSeulement = false): Collection
    {
        return $this->resultats->modules
            ->filter(fn ($m) => ($this->resultats->evalue($m->id_module) || $this->resultats->aDesAcquis($m->id_module)) && (!$competencesSeulement || !$m->enseignement_general))
            ->values();
    }

    /** Relevé d'un apprenant : modules évalués, Session 1, Session 2, observation, moyenne, mention. */
    public function releve(object $apprenant, bool $competences): array
    {
        $lignes = $this->modulesEvalues($competences)
            ->filter(fn ($m) => $this->resultats->evaluePour($apprenant->id_eleve, $m->id_module))
            ->values()->map(function ($m) use ($apprenant) {
            $r = $this->resultats->resultat($apprenant->id_eleve, $m->id_module);

            return ['module' => $m, 'session1' => $r['session1'], 'session2' => $r['session2'], 'retenue' => $r['retenue'], 'observation' => $r['observation'], 'acquis' => $r['acquis']];
        });
        $moyenne = $this->resultats->moyenne($apprenant->id_eleve, $competences);
        $moyenneCompetences = $competences ? $moyenne : $this->resultats->moyenne($apprenant->id_eleve, true);

        return [
            'apprenant' => $apprenant,
            'competences' => $competences,
            'lignes' => $lignes,
            'moyenne' => $moyenne,
            'mention' => Mentions::pour($moyenneCompetences),
            'valides' => $lignes->where('observation', CalculModulaire::VALIDE)->count(),
            'verification' => $this->verification('R'.($competences ? 'C' : 'N'), $apprenant->id_eleve),
        ];
    }

    /** Tableau de tous les modules évalués : une ligne par apprenant, les notes retenues, moyennes et mention. */
    public function tableau(): array
    {
        $modules = $this->modulesEvalues();
        $lignes = $this->apprenants->map(function ($a) use ($modules) {
            $notes = [];
            $valides = 0;
            foreach ($modules as $m) {
                $r = $this->resultats->resultat($a->id_eleve, $m->id_module);
                $notes[$m->id_module] = $r;
                $valides += $r['observation'] === CalculModulaire::VALIDE ? 1 : 0;
            }
            $competences = $this->resultats->moyenne($a->id_eleve, true);

            return [
                'apprenant' => $a,
                'notes' => $notes,
                'valides' => $valides,
                'moyenne' => $this->resultats->moyenne($a->id_eleve),
                'moyenne_competences' => $competences,
                'mention' => Mentions::pour($competences),
            ];
        });

        return ['modules' => $modules, 'lignes' => $lignes];
    }

    /**
     * Apprenants sans dette (tous les modules évalués validés) et avec dette (modules à reprendre).
     * Seuls les modules de compétence comptent : un module disciplinaire (enseignement général)
     * n'est jamais une dette et n'entre pas dans la condition du diplôme.
     *
     * @return array{sans: Collection, avec: Collection, evalues: int, referentiel: int, complet: bool}
     */
    public function dettes(): array
    {
        $t = $this->tableau();
        $t['modules'] = $t['modules']->reject(fn ($m) => $m->enseignement_general)->values();
        $evalues = $t['modules']->count();
        $referentiel = $this->resultats->modules->reject(fn ($m) => $m->enseignement_general)->count();
        $lignes = $t['lignes']->map(function ($l) use ($t) {
            // Un module que la cohorte n'a pas encore évalué n'est une dette pour personne.
            $l['a_reprendre'] = $t['modules']->filter(fn ($m) => $l['notes'][$m->id_module]['observation'] === CalculModulaire::SESSION)
                ->pluck('numero')->values()->all();
            $l['valides'] = $t['modules']->filter(fn ($m) => $l['notes'][$m->id_module]['observation'] === CalculModulaire::VALIDE)->count();

            return $l;
        });

        return [
            'sans' => $lignes->filter(fn ($l) => $evalues > 0 && $l['a_reprendre'] === [])->values(),
            'avec' => $lignes->filter(fn ($l) => $l['a_reprendre'] !== [])->values(),
            'evalues' => $evalues,
            // Modules évalués, dans l'ordre des numéros : colonnes de notes des listes (comme sur les documents de l'IFP).
            'modules' => $t['modules'],
            'referentiel' => $referentiel,
            'complet' => $evalues > 0 && $evalues === $referentiel,
        ];
    }

    /* ---------------- Vérification par QR code ---------------- */

    /** Code du document et lien public de vérification (le QR code ne s'affiche que sur le site en ligne). */
    /**
     * Données du certificat de fréquentation d'un apprenant inscrit dans la cohorte : identité, année scolaire,
     * année de formation (promotion = année d'entrée), lieu et code de vérification.
     */
    public function frequentation(int $idEleve): array
    {
        $eleve = \App\Models\Eleve::withoutGlobalScopes()->whereKey($idEleve)
            ->first(['id_eleve', 'nom_eleve', 'prenom_eleve', 'matricule', 'genre_eleve', 'date_naissance', 'lieu_naiss', 'date_inscription']);
        $annee = \App\Models\AnneeScolaire::enCours((int) $this->classe->idEcole);
        $debut = $annee ? (int) substr((string) $annee->annee, 0, 4) : (int) now()->year;
        $rang = $this->classe->promotion ? $debut - (int) $this->classe->promotion + 1 : null;
        // Au-delà de la durée du cycle (redoublants), on reste sur la dernière année : au plus 4 en BT, 2 en CAP.
        $duree = (int) ($this->cycle?->duree_annees ?: 0);
        if ($rang !== null) {
            $rang = max(1, $duree > 0 ? min($rang, $duree) : $rang);
        }
        $parents = \App\Support\SchemaExiste::table('eleves_etp')
            ? \Illuminate\Support\Facades\DB::table('eleves_etp')->where('id_eleve', $idEleve)->first(['pere_prenom', 'mere_nom_prenom']) : null;
        $femme = in_array(mb_strtolower(trim((string) $eleve?->genre_eleve)), ['f', 'féminin', 'feminin', 'fille'], true);
        $naissance = null;
        if ($eleve?->date_naissance) {
            try { $naissance = \Illuminate\Support\Carbon::parse($eleve->date_naissance)->format('d/m/Y'); } catch (\Throwable) {}
        }

        return [
            'eleve' => $eleve,
            'femme' => $femme,
            'naissance' => $naissance,
            'annee_scolaire' => $annee?->annee,
            'annee_formation' => $rang,
            'pere' => trim((string) ($parents->pere_prenom ?? '')),
            'mere' => trim((string) ($parents->mere_nom_prenom ?? '')),
            'ville' => $this->ville(),
            'verification' => $this->verification('CF', $idEleve),
        ];
    }

    /** Ville du « Fait à » : celle de l'académie, sinon le début de l'adresse de l'établissement. */
    private function ville(): string
    {
        $academie = trim((string) $this->entete()['academie']);
        if ($academie !== '') {
            return mb_convert_case(mb_strtolower($academie), MB_CASE_TITLE);
        }

        return trim((string) preg_split('/[-,–]/u', (string) ($this->ecole?->adresse ?? ''))[0]);
    }

    public function verification(string $type, int $id): array
    {
        // « P » : document du palier (CAP du BT), vérifié sur les mêmes modules.
        $code = $type.($this->palier ? 'P' : '').'-'.$this->classe->id_classe.'-'.$id;
        $lien = route('modulaire.verifier', ['code' => $code, 'cle' => self::cle($code)]);

        return ['code' => $code, 'lien' => $lien, 'qr' => self::enLigne() ? self::qr($lien) : null];
    }

    public static function cle(string $code): string
    {
        return substr(hash_hmac('sha256', 'modulaire|'.$code, (string) config('app.key')), 0, 16);
    }

    /** Site en ligne : adresse publique en HTTPS (une adresse locale ne s'ouvre pas sur un téléphone). */
    public static function enLigne(): bool
    {
        $url = (string) config('app.url');

        return str_starts_with($url, 'https://') && !preg_match('~://(localhost|127\.|192\.168\.|10\.)~', $url);
    }

    private static function qr(string $texte): string
    {
        $qr = (new Builder())->build(writer: new PngWriter(), data: $texte, size: 160, margin: 2);

        return 'data:image/png;base64,'.base64_encode($qr->getString());
    }

    /* ---------------- Affichage ---------------- */

    public static function note(?float $n): string
    {
        return $n === null ? '' : rtrim(rtrim(number_format($n, 2, ',', ''), '0'), ',');
    }
}
