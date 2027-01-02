<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Traits\BelongsToSchool;

class Classe extends Model
{
    use BelongsToSchool;
    protected $table = 'classe';
    protected $primaryKey = 'id_classe';
    public $timestamps = false;

    /** Listes de classes : ordre alphabétique par défaut (voir TriParDefautBuilder). */
    public function newEloquentBuilder($query)
    {
        return new \App\Support\Eloquent\TriParDefautBuilder($query);
    }

    /**
     * Ordre alphabétique, les nombres dans l'ordre naturel : « 2ème année »
     * avant « 10ème année », puis les noms sans numéro (CP, Petite section…).
     */
    public function trierParDefaut($requete): void
    {
        if ($requete->getQuery()->getConnection()->getDriverName() === 'mysql') {
            $requete->orderByRaw('CAST(classe.nom_classe AS UNSIGNED) = 0, CAST(classe.nom_classe AS UNSIGNED), classe.nom_classe, classe.id_classe');
        } else {
            $requete->orderBy('classe.nom_classe')->orderBy('classe.id_classe');
        }
    }

    /** Maîtres d'une classe du Jardin (pas de matières, donc pas de ligneclasse). */
    public function maitres()
    {
        return $this->belongsToMany(Enseignant::class, 'classe_maitres', 'id_classe', 'id_enseignant');
    }

    /** Classes qui ont des notes et des bulletins (le Jardin n'en a pas). */
    public function scopeAvecNotes($query)
    {
        // Ni le Jardin (pas de notes), ni les cohortes modulaires (notes par module), ni les classes LMD (notes par UE).
        return $query->where(fn ($q) => $q->whereNull('ordreEnseignement')->orWhere('ordreEnseignement', '!=', \App\Support\Ordres::JARDIN))
            ->where(fn ($q) => $q->whereNull('mode_evaluation')->orWhereNotIn('mode_evaluation', [self::MODE_MODULAIRE, self::MODE_LMD]));
    }

    protected $fillable = [
        'nom_classe',
        'ordreEnseignement',
        'idEcole',
        'id_classe_officielle',
        'id_filiere',
        'deux_maitres',
        'id_maitre_arabe',
        'id_maitre_francais',
        'modele_bulletin',
        'note_classe_mode',
        'serie',
        'mode_evaluation',
        'id_cycle',
        'promotion',
        'groupe',
        'id_lmd_parcours',
        'niveau_lmd',
    ];

    protected $casts = [
        'deux_maitres' => 'boolean',
    ];

    public const MODE_MODULAIRE = 'modulaire';

    /** Enseignement supérieur : parcours de licence + niveau (L1, L2, L3), noté par UE et semestres. */
    public const MODE_LMD = 'lmd';

    public const ORDRE_SUPERIEUR = 'superieur';

    /** Cohorte de la formation modulaire (cycle + filière + promotion + groupe), notée par modules et sessions. */
    public function estModulaire(): bool
    {
        return ($this->mode_evaluation ?? null) === self::MODE_MODULAIRE;
    }

    public function estLmd(): bool
    {
        return ($this->mode_evaluation ?? null) === self::MODE_LMD;
    }

    public function ecole()
    {
        return $this->belongsTo(Ecole::class, 'idEcole', 'idEcole');
    }

    public function filiere()
    {
        return $this->belongsTo(Filiere::class, 'id_filiere', 'id_filiere');
    }

    public function eleves()
    {
        return $this->hasMany(Eleve::class, 'id_classe', 'id_classe');
    }

    public function ligneClasses()
    {
        return $this->hasMany(LigneClasse::class, 'id_classe', 'id_classe');
    }

    public function classeOfficielle()
    {
        return $this->belongsTo(ClasseOfficielle::class, 'id_classe_officielle', 'id_classe_officielle');
    }
}
