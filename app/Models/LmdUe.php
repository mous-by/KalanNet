<?php

namespace App\Models;

use App\Traits\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** Unité d'enseignement d'un parcours LMD, pour un semestre ; ses crédits sont ceux de ses éléments constitutifs. */
class LmdUe extends Model
{
    use BelongsToSchool;

    public const NATURES = [
        'fondamentale' => 'Fondamentale',
        'methodologique' => 'Méthodologique',
        'transversale' => 'Transversale',
        'decouverte' => 'Découverte',
    ];

    protected $table = 'lmd_ue';
    protected $primaryKey = 'id_ue';

    protected $fillable = ['id_ecole', 'id_parcours', 'semestre', 'code', 'intitule', 'nature', 'non_compensable', 'ordre'];

    protected $casts = ['semestre' => 'integer', 'non_compensable' => 'boolean', 'ordre' => 'integer'];

    public function parcours()
    {
        return $this->belongsTo(LmdParcours::class, 'id_parcours', 'id_parcours');
    }

    public function ecues()
    {
        return $this->hasMany(LmdEcue::class, 'id_ue', 'id_ue')->orderBy('ordre')->orderBy('id_ecue');
    }

    public function credits(): int
    {
        return (int) $this->ecues->sum('credits');
    }
}
