<?php

namespace App\Support\Modulaire;

use App\Models\Enseignant;
use App\Support\SchemaExiste;
use Illuminate\Support\Facades\DB;

/**
 * Carrière de l'enseignant dans un établissement à formation modulaire ou un lycée public (secondaire général,
 * technique et professionnel) : grade, corps, catégorie, échelon,
 * décisions et volume horaire hebdomadaire normal. Le volume normal vient du grade (arrêté fixant les volumes
 * horaires des enseignants) et reste modifiable fiche par fiche ; un vacataire n'a pas de volume normal :
 * toutes ses heures sont des heures supplémentaires.
 */
class CarriereEnseignant
{
    /** Grade => volume horaire hebdomadaire normal (null : à saisir). */
    public const GRADES = [
        'Professeur agrégé' => 12,
        'Professeur principal' => 16,
        'Professeur titulaire' => 18,
        'Professeur stagiaire' => null,
        'Maître principal' => 20,
        'Maître titulaire' => 23,
        'Maître auxiliaire' => 24,
    ];

    public const STATUTS = [
        'fonctionnaire_etat' => "Fonctionnaire de l'État",
        'fonctionnaire_collectivites' => 'Fonctionnaire des collectivités',
        'contractuel' => "Contractuel de l'État",
        'contractuel_collectivites' => 'Contractuel des collectivités',
        'conventionnaire' => 'Conventionnaire',
        'vacataire' => 'Vacataire',
    ];

    public const CATEGORIES = ['A', 'B1', 'B2', 'B', 'C', 'D'];

    public const NIVEAUX = ['BAC', 'BAC+2', 'BAC+3', 'BAC+4', 'BAC+5', 'BAC+6 et plus'];

    public const CHAMPS = [
        'statut_agent', 'grade', 'corps', 'categorie', 'classe', 'echelon', 'niveau_etude', 'filiere',
        'annee_recrutement', 'date_prise_service', 'decision_recrutement', 'decision_grade', 'decision_avancement',
        'pays_naissance', 'volume_horaire_normal',
    ];

    public static function regles(): array
    {
        return [
            'etp' => 'nullable|array',
            'etp.statut_agent' => 'nullable|in:'.implode(',', array_keys(self::STATUTS)),
            'etp.grade' => 'nullable|in:'.implode(',', array_keys(self::GRADES)),
            'etp.corps' => 'nullable|string|max:120',
            'etp.categorie' => 'nullable|in:'.implode(',', self::CATEGORIES),
            'etp.classe' => 'nullable|integer|between:1,9',
            'etp.echelon' => 'nullable|integer|between:1,20',
            'etp.niveau_etude' => 'nullable|in:'.implode(',', self::NIVEAUX),
            'etp.filiere' => 'nullable|string|max:120',
            'etp.annee_recrutement' => 'nullable|integer|between:1960,'.date('Y'),
            'etp.date_prise_service' => 'nullable|date',
            'etp.decision_recrutement' => 'nullable|string|max:120',
            'etp.decision_grade' => 'nullable|string|max:120',
            'etp.decision_avancement' => 'nullable|string|max:120',
            'etp.pays_naissance' => 'nullable|string|max:80',
            'etp.volume_horaire_normal' => 'nullable|numeric|between:0,40',
            'etp.administratif' => 'nullable|boolean',
        ];
    }

    /**
     * Valeurs déjà saisies dans l'école, proposées pendant la saisie (moins de frappe, moins de fautes) :
     * corps, filières d'origine, spécialités, diplômes ; les spécialités reprennent aussi les filières de l'école.
     */
    public static function suggestions(int $idEcole): array
    {
        $distinct = fn ($table, $colonne) => DB::table($table)->where('id_ecole', $idEcole)->whereNotNull($colonne)->where($colonne, '!=', '')
            ->distinct()->orderBy($colonne)->limit(200)->pluck($colonne)->all();
        $carriere = SchemaExiste::table('enseignants_etp');

        return [
            'corps' => $carriere ? $distinct('enseignants_etp', 'corps') : [],
            'filiere' => $carriere ? $distinct('enseignants_etp', 'filiere') : [],
            'specialite' => collect($distinct('enseignants', 'specialite'))
                ->merge(DB::table('filieres')->where('id_ecole', $idEcole)->pluck('nom_filiere'))->unique()->sort()->values()->all(),
            'diplome' => $distinct('enseignants', 'diplome_enseignant'),
        ];
    }

    /** Statut proposé d'après le type de contrat (modifiable). */
    public const STATUT_PAR_CONTRAT = ['FONCTIONNAIRE' => 'fonctionnaire_etat', 'VCT' => 'vacataire', 'CDI' => 'contractuel', 'CDD' => 'contractuel'];

    public static function lire(int $idEnseignant): ?object
    {
        if (!SchemaExiste::table('enseignants_etp')) {
            return null;
        }

        return DB::table('enseignants_etp')->where('id_enseignant', $idEnseignant)->first();
    }

    public static function enregistrer(Enseignant $enseignant, array $etp): void
    {
        $valeurs = [];
        foreach (self::CHAMPS as $champ) {
            $valeur = $etp[$champ] ?? null;
            $valeurs[$champ] = $valeur === '' ? null : $valeur;
        }
        // En poste dans l'administration (case du formulaire : absente = non) : règle des écoles publiques seulement.
        if (SchemaExiste::colonne('enseignants_etp', 'administratif')) {
            $valeurs['administratif'] = !empty($etp['administratif']) && self::reglePublique((int) $enseignant->id_ecole);
        }
        // Volume normal laissé vide : celui du grade, calculé à la lecture (voir volumeNormal()).
        DB::table('enseignants_etp')->updateOrInsert(['id_enseignant' => $enseignant->id_enseignant], $valeurs + [
            'id_ecole' => $enseignant->id_ecole, 'updated_at' => now(), 'created_at' => now(),
        ]);
    }

    /**
     * École publique : un agent en poste dans l'administration qui donne cours n'a pas de volume normal
     * (toutes ses heures sont supplémentaires, règle du Directeur des études). Ne vaut pas pour le privé.
     */
    /** École où servent la fiche carrière et l'état des heures supplémentaires : formation modulaire ou lycée public. */
    public static function ecoleCourante(?\App\Models\User $user = null): ?\App\Models\Ecole
    {
        if ($ecole = Acces::ecoleCourante($user)) {
            return $ecole;
        }
        $user ??= auth()->user();
        $idEcole = (int) (session('idEcole') ?: $user?->idEcole);

        return $idEcole && self::secondairePublic($idEcole) ? \App\Models\Ecole::withoutGlobalScopes()->find($idEcole) : null;
    }

    /** Lycée public : de type secondaire ou avec des classes du secondaire (complexe). Pas de frais de correction ici. */
    public static function secondairePublic(int $idEcole): bool
    {
        return once(function () use ($idEcole) {
            $ecole = \App\Models\Ecole::withoutGlobalScopes()->find($idEcole);

            return $ecole && $ecole->estPublique()
                && (str_starts_with(\Illuminate\Support\Str::lower(\Illuminate\Support\Str::ascii((string) $ecole->typeEcole)), 'secondaire')
                    || DB::table('classe')->where('idEcole', $idEcole)->whereIn('ordreEnseignement', \App\Support\RapportSuccinctDonnees::SECONDAIRE)->exists());
        });
    }

    public static function reglePublique(int $idEcole): bool
    {
        return once(fn () => (bool) \App\Models\Ecole::withoutGlobalScopes()->find($idEcole)?->estPublique());
    }

    /**
     * Volume hebdomadaire normal : 0 pour un vacataire, et dans le public pour un agent en poste dans l'administration
     * qui donne cours ; sinon celui de la fiche ou du grade (null : inconnu).
     */
    public static function volumeNormal(?object $carriere, ?Enseignant $enseignant = null): ?float
    {
        $administration = !empty($carriere->administratif) && self::reglePublique((int) ($carriere->id_ecole ?? $enseignant?->id_ecole));
        if (($carriere->statut_agent ?? null) === 'vacataire' || $administration
            || (!$carriere && $enseignant?->type_contrat_enseignant === 'VCT')) {
            return 0.0;
        }
        if ($carriere?->volume_horaire_normal !== null && $carriere?->volume_horaire_normal !== '') {
            return (float) $carriere->volume_horaire_normal;
        }
        $parGrade = self::GRADES[$carriere->grade ?? ''] ?? null;

        return $parGrade === null ? null : (float) $parGrade;
    }
}
