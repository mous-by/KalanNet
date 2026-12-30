<?php

namespace App\Models;

use App\Traits\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** Séance de cours effectuée (CM, TD ou TP) par un enseignant, pour un élément constitutif d'une classe de licence. */
class LmdSeance extends Model
{
    use BelongsToSchool;

    protected $table = 'lmd_seances';
    protected $primaryKey = 'id_seance';

    protected $fillable = ['id_ecole', 'id_annee', 'id_enseignant', 'id_classe', 'id_ecue', 'type', 'date_seance', 'heures', 'observation', 'valide', 'valide_par', 'saisi_par'];

    protected $casts = ['date_seance' => 'date', 'heures' => 'float', 'valide' => 'boolean'];

    public function enseignant()
    {
        return $this->belongsTo(Enseignant::class, 'id_enseignant', 'id_enseignant');
    }

    public function ecue()
    {
        return $this->belongsTo(LmdEcue::class, 'id_ecue', 'id_ecue');
    }

    public function classe()
    {
        return $this->belongsTo(Classe::class, 'id_classe', 'id_classe');
    }
}
