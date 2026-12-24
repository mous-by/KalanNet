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

    /** Maîtres d'une classe du Jardin (pas de matières, donc pas de ligneclasse). */
    public function maitres()
    {
        return $this->belongsToMany(Enseignant::class, 'classe_maitres', 'id_classe', 'id_enseignant');
    }

    /** Classes qui ont des notes et des bulletins (le Jardin n'en a pas). */
    public function scopeAvecNotes($query)
    {
        // Ni le Jardin (pas de notes), ni les cohortes modulaires (notes par module, écrans de la formation modulaire).
        return $query->where(fn ($q) => $q->whereNull('ordreEnseignement')->orWhere('ordreEnseignement', '!=', \App\Support\Ordres::JARDIN))
            ->where(fn ($q) => $q->whereNull('mode_evaluation')->orWhere('mode_evaluation', '!=', self::MODE_MODULAIRE));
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
    ];

    protected $casts = [
        'deux_maitres' => 'boolean',
    ];

    public const MODE_MODULAIRE = 'modulaire';

    /** Cohorte de la formation modulaire (cycle + filière + promotion + groupe), notée par modules et sessions. */
    public function estModulaire(): bool
    {
        return ($this->mode_evaluation ?? null) === self::MODE_MODULAIRE;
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
