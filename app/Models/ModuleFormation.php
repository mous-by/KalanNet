<?php

namespace App\Models;

use App\Support\Modulaire\Rubriques;
use App\Traits\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** Module du référentiel d'une filière (approche par compétences), noté sur 100. */
class ModuleFormation extends Model
{
    use BelongsToSchool;

    protected $table = 'modules_formation';
    protected $primaryKey = 'id_module';

    protected $fillable = [
        'id_ecole', 'id_filiere', 'numero', 'intitule', 'rubrique', 'enseignement_general',
        'annee_formation', 'volume_horaire', 'seuil', 'est_stage', 'actif',
    ];

    protected $casts = [
        'numero' => 'integer',
        'annee_formation' => 'integer',
        'volume_horaire' => 'integer',
        'seuil' => 'float',
        'enseignement_general' => 'boolean',
        'est_stage' => 'boolean',
        'actif' => 'boolean',
    ];

    public function filiere()
    {
        return $this->belongsTo(Filiere::class, 'id_filiere', 'id_filiere');
    }

    public function coefficient(): float
    {
        return Rubriques::coefficient($this->rubrique);
    }

    /** Figure sur le relevé de compétences : tous les modules sauf l'enseignement général (EPS, français, maths…). */
    public function surReleveCompetences(): bool
    {
        return !$this->enseignement_general;
    }
}
