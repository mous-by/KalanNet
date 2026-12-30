<?php

namespace App\Models;

use App\Traits\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** Notes d'un étudiant à un élément constitutif pour une année : devoir, examen et rattrapage, sur 20. */
class LmdNote extends Model
{
    use BelongsToSchool;

    protected $table = 'lmd_notes';
    protected $primaryKey = 'id_note';

    protected $fillable = ['id_ecole', 'id_classe', 'id_annee', 'id_eleve', 'id_ecue', 'devoir', 'examen', 'rattrapage', 'saisie_par'];

    protected $casts = ['devoir' => 'float', 'examen' => 'float', 'rattrapage' => 'float'];
}
