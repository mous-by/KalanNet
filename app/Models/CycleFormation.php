<?php

namespace App\Models;

use App\Traits\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** Cycle de formation modulaire (BT, CAP…) : durée normale et durée maximale, rattrapage compris. */
class CycleFormation extends Model
{
    use BelongsToSchool;

    protected $table = 'cycles_formation';
    protected $primaryKey = 'id_cycle';

    protected $fillable = ['id_ecole', 'code', 'nom', 'duree_annees', 'duree_max_annees', 'actif'];

    protected $casts = [
        'duree_annees' => 'integer',
        'duree_max_annees' => 'integer',
        'actif' => 'boolean',
    ];

    public function filieres()
    {
        return $this->hasMany(Filiere::class, 'id_cycle', 'id_cycle');
    }

    public function libelle(): string
    {
        return $this->code.' – '.$this->nom;
    }
}
