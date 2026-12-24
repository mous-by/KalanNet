<?php

namespace App\Support\Modulaire;

use App\Models\AffectationModule;
use App\Models\Classe;
use App\Models\ModuleFormation;
use Illuminate\Support\Collection;

/**
 * Un « cours » d'une cohorte modulaire est un module. Dans les formulaires (émargement, cahier de présence, emploi du
 * temps, web et application), il occupe la place de la matière avec la valeur « M{id_module} » : les écrans existants
 * restent les mêmes, et le serveur reconnaît un module à ce préfixe puis vérifie la cohorte et le formateur.
 */
class Cours
{
    public const PREFIXE = 'M';

    public static function cle(int $idModule): string
    {
        return self::PREFIXE.$idModule;
    }

    /** id_module si la valeur désigne un module (« M12 »), sinon null. */
    public static function module(mixed $valeur): ?int
    {
        return is_string($valeur) && preg_match('/^'.self::PREFIXE.'(\d+)$/', $valeur, $m) ? (int) $m[1] : null;
    }

    public static function libelle(?ModuleFormation $module): string
    {
        return $module ? 'Module '.$module->numero.' – '.$module->intitule : 'Module';
    }

    /**
     * Affectations formateur – cohorte – module visibles par l'utilisateur (un enseignant : les siennes ; la direction :
     * celles de l'école).
     */
    public static function affectations(?int $idEnseignant, ?int $idEcole): Collection
    {
        return AffectationModule::withoutGlobalScopes()
            ->with(['classe:id_classe,nom_classe,idEcole,mode_evaluation', 'module:id_module,numero,intitule', 'enseignant:id_enseignant,nom_prenom_enseignant'])
            ->when($idEnseignant, fn ($q) => $q->where('id_enseignant', $idEnseignant))
            ->when($idEcole, fn ($q) => $q->where('id_ecole', $idEcole))
            ->get()
            ->filter(fn ($a) => $a->classe && $a->module && $a->enseignant)
            ->values();
    }

    /**
     * Le module appartient-il à la filière de la cohorte, et l'enseignant en est-il le formateur ?
     * Lève une erreur de validation sur $champ sinon.
     */
    public static function verifier(Classe $classe, int $idModule, ?int $idEnseignant, string $champ = 'id_matiere'): ModuleFormation
    {
        $module = ModuleFormation::withoutGlobalScopes()->where('id_filiere', $classe->id_filiere)->find($idModule);
        if (!$classe->estModulaire() || !$module) {
            throw \Illuminate\Validation\ValidationException::withMessages([$champ => 'Ce module n\'appartient pas à cette cohorte.']);
        }
        if ($idEnseignant !== null && AffectationModule::formateur((int) $classe->id_classe, $idModule) !== $idEnseignant) {
            throw \Illuminate\Validation\ValidationException::withMessages([$champ => 'Cet enseignant n\'est pas le formateur de ce module dans cette cohorte.']);
        }

        return $module;
    }

    /**
     * Ligne d'émargement ou d'emploi du temps d'un module, pour l'application : la relation « matiere » porte le libellé du
     * module et l'id « M{id} », pour qu'une version de l'application qui ne connaît que les matières l'affiche quand même.
     */
    public static function presenterCommeMatiere(\Illuminate\Database\Eloquent\Model $ligne): void
    {
        if (!$ligne->id_module) {
            return;
        }
        $ligne->setRelation('matiere', self::commeMatiere((int) $ligne->id_module, self::libelle($ligne->module)));
        $ligne->setAttribute('id_matiere', self::cle((int) $ligne->id_module));
    }

    /**
     * Matière fictive (non enregistrée) qui représente un module : id « M{id} ». La clé est déclarée texte, sinon
     * Eloquent la convertit en entier (0).
     */
    public static function commeMatiere(int $idModule, string $libelle): \App\Models\Matiere
    {
        $matiere = new \App\Models\Matiere();
        $matiere->setKeyType('string')->setIncrementing(false);

        return $matiere->forceFill(['id_matiere' => self::cle($idModule), 'nom_matiere' => $libelle]);
    }
}
