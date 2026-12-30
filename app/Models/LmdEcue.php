<?php

namespace App\Models;

use App\Traits\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/**
 * Élément constitutif d'une UE (matière) : crédits, coefficient (les crédits s'il est vide) et volumes horaires
 * CM, TD, TP et travail personnel de l'étudiant.
 */
class LmdEcue extends Model
{
    use BelongsToSchool;

    protected $table = 'lmd_ecue';
    protected $primaryKey = 'id_ecue';

    protected $fillable = ['id_ecole', 'id_ue', 'code', 'intitule', 'credits', 'coefficient', 'cm', 'td', 'tp', 'tpe', 'ordre'];

    protected $casts = ['credits' => 'integer', 'coefficient' => 'float', 'cm' => 'integer', 'td' => 'integer', 'tp' => 'integer', 'tpe' => 'integer', 'ordre' => 'integer'];

    public function ue()
    {
        return $this->belongsTo(LmdUe::class, 'id_ue', 'id_ue');
    }

    /** Poids dans la moyenne de l'UE. */
    public function poids(): float
    {
        return $this->coefficient !== null ? (float) $this->coefficient : (float) $this->credits;
    }

    public function volume(): int
    {
        return $this->cm + $this->td + $this->tp;
    }
}
