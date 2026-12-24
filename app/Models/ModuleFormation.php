<?php

namespace App\Models;

use App\Support\Modulaire\ReglesModulaires;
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

    protected static function booted(): void
    {
        // La catégorie décide : un module disciplinaire est de l'enseignement général (hors relevé de compétences).
        static::saving(function (self $module) {
            $module->enseignement_general = $module->rubrique === Rubriques::DISCIPLINAIRE;
        });
    }

    public function filiere()
    {
        return $this->belongsTo(Filiere::class, 'id_filiere', 'id_filiere');
    }

    public function coefficient(): float
    {
        return ReglesModulaires::pour((int) $this->id_ecole)->coefficient($this->rubrique);
    }

    /** Figure sur le relevé de compétences : tous les modules sauf les disciplinaires (EPS, français, maths…). */
    public function surReleveCompetences(): bool
    {
        return !$this->enseignement_general;
    }
}
