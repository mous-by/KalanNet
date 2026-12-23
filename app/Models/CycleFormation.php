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

    protected $fillable = ['id_ecole', 'code', 'nom', 'duree_annees', 'duree_max_annees', 'palier_code', 'palier_annee', 'actif'];

    protected $casts = [
        'duree_annees' => 'integer',
        'duree_max_annees' => 'integer',
        'palier_annee' => 'integer',
        'actif' => 'boolean',
    ];

    public function filieres()
    {
        return $this->hasMany(Filiere::class, 'id_cycle', 'id_cycle');
    }

    /** Palier intermédiaire (le BT passe par le CAP en fin de 2e année) : documents sur les modules des années 1 à N. */
    public function aUnPalier(): bool
    {
        return $this->palier_code && $this->palier_annee && $this->palier_annee < $this->duree_annees;
    }

    public function libellePalier(): string
    {
        return 'Palier '.$this->palier_code.' – modules des années 1 à '.$this->palier_annee;
    }

    public function libelle(): string
    {
        return $this->code.' – '.$this->nom;
    }
}
