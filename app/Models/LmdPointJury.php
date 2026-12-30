<?php

namespace App\Models;

use App\Traits\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** Points de jury ajoutés à la moyenne d'un semestre d'un étudiant, avec leur motif. */
class LmdPointJury extends Model
{
    use BelongsToSchool;

    protected $table = 'lmd_points_jury';
    protected $primaryKey = 'id_point';

    protected $fillable = ['id_ecole', 'id_classe', 'id_annee', 'id_eleve', 'semestre', 'points', 'motif', 'saisi_par'];

    protected $casts = ['points' => 'float', 'semestre' => 'integer'];
}
