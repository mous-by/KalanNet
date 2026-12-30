<?php

namespace App\Models;

use App\Traits\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** Parcours de licence (système LMD) : domaine, mention et parcours, avec ses UE de S1 à S6. */
class LmdParcours extends Model
{
    use BelongsToSchool;

    protected $table = 'lmd_parcours';
    protected $primaryKey = 'id_parcours';

    protected $fillable = ['id_ecole', 'code', 'nom', 'domaine', 'mention', 'diplome', 'actif'];

    protected $casts = ['actif' => 'boolean'];

    public function ues()
    {
        return $this->hasMany(LmdUe::class, 'id_parcours', 'id_parcours')->orderBy('semestre')->orderBy('ordre')->orderBy('code');
    }
}
