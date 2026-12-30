<?php

namespace App\Support;

use App\Models\Ecole;
use App\Models\User;
use App\Support\Modulaire\Acces;
use Illuminate\Support\Str;

/**
 * Ce qui concerne chaque école selon son profil, en un seul endroit : le menu web, le menu de configuration,
 * l'application mobile et le verrou des routes (middleware « profil ») lisent les mêmes règles.
 *
 *  - École entièrement modulaire (ETP, aucune classe classique) : pas de notes par matière, de bulletins,
 *    de cahier de présence (les heures se déclarent par l'émargement), d'appels d'épreuve, d'examens DEF/BAC, de programmes ni de référentiels de l'évaluation classique.
 *  - Établissement de l'enseignement supérieur (licence LMD) : comme le modulaire, les notes et résultats passent par
 *    l'offre de formation (UE, crédits) ; le cahier de présence reste.
 *  - École de Santé (filière / année) : pas d'examen national DEF/BAC, pas d'évaluation commune d'académie,
 *    pas de programme ni de classe officiels de l'Éducation nationale.
 *  - École hors Mali : pas de programme ni de classe officiels (seul le référentiel malien est modélisé).
 *
 * Le SupAdmin voit tout.
 */
class ProfilEcole
{
    public const EVALUATIONS = 'evaluations';
    public const BULLETINS = 'bulletins';
    public const APPELS_EPREUVES = 'appels_epreuves';
    public const RESULTATS_NATIONAUX = 'resultats_nationaux';
    public const PROGRAMMES = 'programmes';
    public const EVALUATIONS_COMMUNES = 'evaluations_communes';
    public const MATIERES = 'matieres';
    public const TYPES_NOTES = 'types_notes';
    public const CLASSES_OFFICIELLES = 'classes_officielles';
    public const STATUTS_CONTROLES = 'statuts_controles';
    public const PRESENCES = 'presences';
    public const FOURNITURES = 'fournitures';
    public const EMARGEMENTS = 'emargements';
    public const EMPLOIS_DU_TEMPS = 'emplois_du_temps';
    public const SUBVENTIONS = 'subventions';

    public const LIBELLES = [
        self::EVALUATIONS => 'Notes & Évaluations',
        self::BULLETINS => 'Bulletins',
        self::APPELS_EPREUVES => 'Appel de présence aux épreuves',
        self::RESULTATS_NATIONAUX => 'Résultats nationaux',
        self::PROGRAMMES => 'Programmes officiels',
        self::EVALUATIONS_COMMUNES => 'Évaluations communes',
        self::MATIERES => 'Matières',
        self::TYPES_NOTES => 'Types de notes',
        self::CLASSES_OFFICIELLES => 'Classes officielles',
        self::STATUTS_CONTROLES => 'Statuts des contrôles',
        self::PRESENCES => 'Cahier de présence',
    ];

    private const MODULAIRE = [
        self::EVALUATIONS, self::BULLETINS, self::APPELS_EPREUVES, self::RESULTATS_NATIONAUX, self::PROGRAMMES,
        self::EVALUATIONS_COMMUNES, self::MATIERES, self::TYPES_NOTES, self::CLASSES_OFFICIELLES, self::STATUTS_CONTROLES,
        self::PRESENCES,
    ];

    private const SUPERIEUR = [
        self::EVALUATIONS, self::BULLETINS, self::APPELS_EPREUVES, self::RESULTATS_NATIONAUX, self::PROGRAMMES,
        self::EVALUATIONS_COMMUNES, self::MATIERES, self::TYPES_NOTES, self::CLASSES_OFFICIELLES, self::STATUTS_CONTROLES,
        self::FOURNITURES, self::PRESENCES, self::EMARGEMENTS, self::EMPLOIS_DU_TEMPS, self::SUBVENTIONS,
    ];

    private const SANTE = [self::RESULTATS_NATIONAUX, self::EVALUATIONS_COMMUNES, self::PROGRAMMES, self::CLASSES_OFFICIELLES];

    private const HORS_MALI = [self::PROGRAMMES, self::CLASSES_OFFICIELLES];

    /** Fonctions sans objet pour l'école de l'utilisateur (une lecture par requête). */
    public static function exclusions(?User $user = null): array
    {
        $user ??= auth()->user();
        if (!$user || $user->droit === 'SupAdmin') {
            return [];
        }
        $idEcole = (int) (session('idEcole') ?: $user->idEcole);
        if (!$idEcole) {
            return [];
        }

        $cle = 'profil_ecole_'.$idEcole;
        if (request()->attributes->has($cle)) {
            return request()->attributes->get($cle);
        }

        $ecole = Ecole::withoutGlobalScopes()->find($idEcole);
        $exclusions = [];
        if ($ecole) {
            if (Acces::ecoleToutModulaire($user)) {
                $exclusions = array_merge($exclusions, self::MODULAIRE);
            }
            if (self::estSante($ecole)) {
                $exclusions = array_merge($exclusions, self::SANTE);
            }
            if ($ecole->estSuperieur()) {
                $exclusions = array_merge($exclusions, self::SUPERIEUR);
            }
            if (!ExamenNational::estMali($ecole)) {
                $exclusions = array_merge($exclusions, self::HORS_MALI);
            }
        }
        $exclusions = array_values(array_unique($exclusions));
        request()->attributes->set($cle, $exclusions);

        return $exclusions;
    }

    public static function exclut(string $fonction, ?User $user = null): bool
    {
        return in_array($fonction, self::exclusions($user), true);
    }

    public static function estSante(?Ecole $ecole): bool
    {
        return str_contains(Str::lower(Str::ascii((string) $ecole?->typeEcole)), 'sante');
    }

    /** Pourquoi la fonction est refusée, pour le message affiché. */
    public static function motif(?User $user = null): string
    {
        $user ??= auth()->user();
        if (Acces::ecoleToutModulaire($user)) {
            return 'votre établissement suit la formation modulaire';
        }
        $ecole = Ecole::withoutGlobalScopes()->find(session('idEcole') ?: $user?->idEcole);
        if ($ecole?->estSuperieur()) {
            return 'votre établissement relève de l\'enseignement supérieur (notes par UE dans l\'offre de formation)';
        }

        return self::estSante($ecole) ? 'elle ne s\'applique pas à une École de Santé' : 'elle ne concerne pas votre établissement';
    }
}
