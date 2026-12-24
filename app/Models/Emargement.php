<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Traits\BelongsToSchool;

class Emargement extends Model
{
    use BelongsToSchool;
    protected $table = 'emargement';
    protected $primaryKey = 'id_emargement';
    public $timestamps = false;

    protected $fillable = [
        'id_enseignant',
        'id_classe',
        'id_matiere',
        'id_module',
        'chapitre',
        'id_lecon',
        'nombre_heure',
        'id_trimestre',
        'id_anneeScolaire',
        'date_emargement',
        'id_ecole',
        'valide',
    ];

    protected $casts = [
        'date_emargement' => 'datetime',
        'valide' => 'boolean',
    ];

    public function enseignant()
    {
        return $this->belongsTo(Enseignant::class, 'id_enseignant', 'id_enseignant');
    }

    public function classe()
    {
        return $this->belongsTo(Classe::class, 'id_classe', 'id_classe');
    }

    public function matiere()
    {
        return $this->belongsTo(Matiere::class, 'id_matiere', 'id_matiere');
    }

    public function trimestre()
    {
        return $this->belongsTo(Trimestre::class, 'id_trimestre', 'id_trimestre');
    }

    public function anneeScolaire()
    {
        return $this->belongsTo(AnneeScolaire::class, 'id_anneeScolaire', 'id_anneeScolaire');
    }

    public function lecon()
    {
        return $this->belongsTo(ProgrammeLecon::class, 'id_lecon', 'id_lecon');
    }

    /** Formation modulaire : le module d'une cohorte, à la place de la matière. */
    public function module()
    {
        return $this->belongsTo(ModuleFormation::class, 'id_module', 'id_module');
    }

    /** Matière, ou module d'une cohorte. */
    public function getLibelleCoursAttribute(): string
    {
        return $this->id_module ? \App\Support\Modulaire\Cours::libelle($this->module) : (string) ($this->matiere->nom_matiere ?? '');
    }
}
