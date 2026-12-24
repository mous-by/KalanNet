<?php

namespace App\Models;

use App\Traits\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

class Filiere extends Model
{
    use BelongsToSchool;

    protected $table = 'filieres';
    protected $primaryKey = 'id_filiere';

    protected $fillable = [
        'nom_filiere',
        'code',
        'id_cycle',
        'id_ecole',
        'actif',
    ];

    protected $casts = [
        'actif' => 'boolean',
    ];

    public function ecole()
    {
        return $this->belongsTo(Ecole::class, 'id_ecole', 'idEcole');
    }

    public function cycle()
    {
        return $this->belongsTo(CycleFormation::class, 'id_cycle', 'id_cycle');
    }

    public function modules()
    {
        return $this->hasMany(ModuleFormation::class, 'id_filiere', 'id_filiere')->orderBy('numero');
    }

    public function classes()
    {
        return $this->hasMany(Classe::class, 'id_filiere', 'id_filiere');
    }
}
