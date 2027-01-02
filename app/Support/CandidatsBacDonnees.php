<?php

namespace App\Support;

use App\Models\Classe;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Liste des candidats au BAC, au format de la maquette de saisie du Centre national des examens : une ligne par élève
 * d'une classe de Terminale. L'identité vient de la fiche de l'élève ; le reste (parents, année du DEF, LV1, LV2 ou
 * option Arts, statut, option) est proposé par KalanNet, puis corrigé ou complété par l'école avant l'export.
 */
class CandidatsBacDonnees
{
    /** Champs complétés par l'école, enregistrés par élève. */
    public const CHAMPS = [
        'matricule', 'nationalite', 'prenom_pere', 'nom_pere', 'prenom_mere', 'nom_mere', 'annee_def',
        'ajournement', 'ref_ajournement', 'lv1', 'lv2', 'statut_eleve', 'option',
    ];

    public const SERIES = ['TAL', 'TLL', 'TSE', 'TSECO', 'TSEXP', 'TSS'];

    /** Deuxième langue (TLL) ou option Arts (TAL) ; « NC » (non concerné) pour les séries scientifiques et sociales. */
    public const LV2_PAR_SERIE = [
        'TAL' => ['ART DRAMATIQUE', 'ART PLASTIQUE', 'MUSIQUE', 'DESSIN'],
        'TLL' => ['ANGLAIS', 'ALLEMAND', 'ARABE', 'RUSSE', 'ESPAGNOL'],
        'TSE' => ['NC'], 'TSECO' => ['NC'], 'TSEXP' => ['NC'], 'TSS' => ['NC'],
    ];

    public const LV1 = ['ANGLAIS', 'FRANCAIS'];

    /** Statut de l'élève : régulier ou candidat libre. */
    public const STATUTS_ELEVE = ['REG' => 'Régulier', 'CL' => 'Candidat libre'];

    public const OPTIONS = ['CLASSIQUE', 'ARABE'];

    /** Statut de l'établissement : public ou privé. */
    public const STATUTS_ETAB = ['PU' => 'Public', 'PR' => 'Privé'];

    public const MOIS = ['JANVIER', 'FEVRIER', 'MARS', 'AVRIL', 'MAI', 'JUIN', 'JUILLET', 'AOUT', 'SEPTEMBRE', 'OCTOBRE', 'NOVEMBRE', 'DECEMBRE'];

    /** Série d'après les classes officielles de 12e année. */
    private const SERIES_OFFICIELLES = [
        'experimental' => 'TSEXP', 'exp' => 'TSEXP', 's economique' => 'TSECO', 'economique' => 'TSECO',
        's exacte' => 'TSE', 'exacte' => 'TSE', 'ss' => 'TSS', 'sciences sociales' => 'TSS',
        'arts' => 'TAL', 'langues' => 'TLL',
    ];

    /**
     * Série d'une classe : d'après son nom (« TSS1 », « 12ème année TSECO », « Terminale TLL »), sinon d'après
     * sa classe officielle de 12e année. Null : pas une Terminale reconnue.
     */
    public static function serie(Classe $classe): ?string
    {
        $nom = Str::upper(Str::ascii((string) $classe->nom_classe));
        if (preg_match('/(?:^|[^A-Z])T\s*-?\s*(SECO|SEXP|SE|SS|LL|AL)(?:\s*\d+)?(?:[^A-Z]|$)/', $nom, $m)) {
            return 'T'.$m[1];
        }
        if ($classe->id_classe_officielle) {
            $officielle = Str::lower(Str::ascii((string) DB::table('classes_officielles')->where('id_classe_officielle', $classe->id_classe_officielle)->value('nom_classe_officielle')));
            if (preg_match('/^12/', $officielle)) {
                foreach (self::SERIES_OFFICIELLES as $mot => $serie) {
                    if (preg_match('/\b'.preg_quote($mot, '/').'\b/', $officielle)) {
                        return $serie;
                    }
                }
            }
        }

        return null;
    }

    /** Classes de Terminale de l'école (secondaire général), dans l'ordre des noms. */
    public static function classes(int $idEcole)
    {
        return Classe::where('idEcole', $idEcole)->where('ordreEnseignement', 'secondairegenerale')->orderBy('nom_classe')->get()
            ->filter(fn (Classe $c) => self::serie($c) !== null)->values();
    }

    public static function ecoleConcernee(?int $idEcole): bool
    {
        return $idEcole && self::classes($idEcole)->isNotEmpty();
    }

    /** Nationalité au format de la maquette (« MALIENNE »), d'après le pays de l'école. */
    public static function nationalite(int $idEcole): string
    {
        $pays = Devise::resolvePays($idEcole);
        $adjectifs = ['ML' => 'MALIENNE', 'SN' => 'SENEGALAISE', 'CI' => 'IVOIRIENNE', 'BF' => 'BURKINABE', 'GN' => 'GUINEENNE', 'NE' => 'NIGERIENNE', 'MR' => 'MAURITANIENNE'];

        return $adjectifs[Str::upper((string) ($pays->code_iso ?? ''))] ?? Str::upper(Str::ascii((string) ($pays->nom ?? '')));
    }

    /**
     * Base commune aux listes de candidats (BAC, CAP/BT) : identité de la fiche de chaque élève actif de la classe,
     * et la proposition de KalanNet pour les champs communs (matricule, nationalité, parents, année du DEF,
     * ajournement). Ordre alphabétique des noms.
     *
     * @return array<int, array{eleve: object, identite: array<string, mixed>, propose: array<string, mixed>}>
     */
    public static function base(Classe $classe, int $idAnnee): array
    {
        $idEcole = (int) $classe->idEcole;
        $eleves = DB::table('eleve')->where('id_ecole', $idEcole)->where('id_classe', $classe->id_classe)->where('id_annee', $idAnnee)
            ->where('etat_dossier', 0)->orderBy('nom_eleve')->orderBy('prenom_eleve')->get();
        if ($eleves->isEmpty()) {
            return [];
        }
        $parents = DB::table('ligneparents_eleves as l')->join('parents as p', 'p.id_parent', '=', 'l.id_parent')->whereIn('l.id_eleve', $eleves->pluck('id_eleve'))
            ->get(['l.id_eleve', 'l.lien_parent', 'p.nom_prenom_parent'])->groupBy('id_eleve');
        $nationalite = self::nationalite($idEcole);

        $base = [];
        foreach ($eleves as $eleve) {
            $liens = $parents->get($eleve->id_eleve, collect());
            $parent = fn (array $mots) => $liens->first(fn ($p) => in_array(Str::lower(Str::ascii(trim((string) $p->lien_parent))), $mots, true))?->nom_prenom_parent;
            [$prenomPere, $nomPere] = CandidatsDefDonnees::separer($parent(['pere']), (string) $eleve->nom_eleve);
            [$prenomMere, $nomMere] = CandidatsDefDonnees::separer($parent(['mere']), null);

            $date = (string) $eleve->date_naissance;
            $approx = DateNaissance::estApproximative($date);
            preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $date, $m);
            $base[(int) $eleve->id_eleve] = [
                'eleve' => $eleve,
                'identite' => [
                    'id_eleve' => (int) $eleve->id_eleve,
                    'prenom' => (string) $eleve->prenom_eleve,
                    'nom' => (string) $eleve->nom_eleve,
                    'sexe' => PropositionPassageDonnees::fille($eleve->genre_eleve) ? 'F' : 'M',
                    // Date connue à l'année près : « VERS » pour le jour et le mois, comme le demande la maquette.
                    'jour' => isset($m[3]) ? (int) $m[3] : ($approx ? 'VERS' : null),
                    'mois' => isset($m[2]) ? self::MOIS[(int) $m[2] - 1] : ($approx ? 'VERS' : null),
                    'annee' => $m[1] ?? ($approx ? trim(substr($date, strlen(DateNaissance::PREFIXE_VERS))) : null),
                    'lieu' => DateNaissance::lieu($eleve->lieu_naiss),
                ],
                'propose' => [
                    'matricule' => trim((string) $eleve->matricule) ?: null,
                    'nationalite' => $nationalite,
                    'prenom_pere' => $prenomPere,
                    'nom_pere' => $nomPere,
                    'prenom_mere' => $prenomMere,
                    'nom_mere' => $nomMere,
                    'annee_def' => $eleve->annee_def ? (int) $eleve->annee_def : null,
                    'ajournement' => 'Non',
                    'ref_ajournement' => null,
                ],
            ];
        }

        return $base;
    }

    /**
     * Lignes de la classe : identité de la fiche de l'élève, puis ce que l'école a enregistré, sinon la proposition
     * de KalanNet.
     *
     * @param  array<int|string, array<string, mixed>>  $enregistrees
     * @return array<int, array<string, mixed>>
     */
    public static function lignes(Classe $classe, int $idAnnee, string $serie, array $enregistrees = [], bool $recalculer = false): array
    {
        $base = self::base($classe, $idAnnee);
        if ($base === []) {
            return [];
        }
        $lv2Fiches = DB::table('matiere')->whereIn('id_matiere', collect($base)->pluck('eleve.id_matiere_lv2')->filter()->unique())->pluck('nom_matiere', 'id_matiere');
        $option = DB::table('ecole')->where('idEcole', $classe->idEcole)->value('franco_arabe') ? 'ARABE' : 'CLASSIQUE';
        $choixLv2 = self::LV2_PAR_SERIE[$serie] ?? ['NC'];
        // Régulier si l'État paie (école publique, ou élève subventionné du privé) ; sinon CL.
        $publique = (bool) \App\Models\Ecole::withoutGlobalScopes()->find($classe->idEcole)?->estPublique();

        $lignes = [];
        foreach ($base as $id => $b) {
            // LV2 de la fiche de l'élève (« Allemand LV2 » → ALLEMAND) quand elle fait partie des choix de la série.
            $lv2Fiche = Str::upper(Str::ascii(trim(preg_replace('/\bLV\s*2\b/i', '', (string) ($lv2Fiches[$b['eleve']->id_matiere_lv2] ?? '')))));
            $propose = $b['propose'] + [
                'lv1' => 'ANGLAIS',
                'lv2' => count($choixLv2) === 1 ? $choixLv2[0] : (in_array($lv2Fiche, $choixLv2, true) ? $lv2Fiche : null),
                'statut_eleve' => $publique || ($b['eleve']->statut_paiement ?? 'normal') === 'subventionne' ? 'REG' : 'CL',
                'option' => $option,
            ];
            $enregistree = $recalculer ? [] : array_intersect_key((array) ($enregistrees[$id] ?? []), array_flip(self::CHAMPS));
            // Une LV2 enregistrée qui ne correspond plus à la série choisie est reproposée.
            if (isset($enregistree['lv2']) && !in_array($enregistree['lv2'], $choixLv2, true)) {
                unset($enregistree['lv2']);
            }
            $lignes[$id] = $b['identite'] + ['propose' => $propose] + $enregistree + $propose;
        }

        return $lignes;
    }

    /** En-tête : académie, établissement, statut, session (année de fin de l'année scolaire), contacts. */
    public static function entete(Classe $classe, object $annee, ?object $fiche = null): array
    {
        $ecole = \App\Models\Ecole::withoutGlobalScopes()->with('academieRef')->find($classe->idEcole);
        $fin = (int) substr((string) ($annee->date_fin ?? ''), 0, 4) ?: ((int) substr((string) ($annee->date_debut ?? ''), 0, 4) + 1);
        $nomAcademie = NomAcademie::sansPrefixe($ecole?->academieRef?->nom_academie ?? $ecole?->academie ?? '');

        return [
            'academie' => $nomAcademie,
            'ecole' => $ecole?->nomLycee ?: $ecole?->nomEcole,
            'sigle' => $fiche?->sigle ?: null,
            'statut_etab' => $fiche?->statut_etab ?: (($ecole?->statut ?? '') === 'public' ? 'PU' : 'PR'),
            'telephone' => $fiche?->telephone ?? $ecole?->telephone,
            'email' => $fiche?->email ?? $ecole?->email,
            'serie' => $fiche?->serie ?: self::serie($classe),
            'mois_session' => $fiche?->mois_session ?: 'JUIN',
            'session' => $fin,
            'classe' => $classe->nom_classe,
            'annee' => $annee->annee,
        ];
    }
}
