<?php

namespace App\Models;

use App\Traits\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** Résultat arrêté d'une UE pour un étudiant et une année (A, AC ou NA), écrit à l'arrêt de la délibération. */
class LmdResultatUe extends Model
{
    use BelongsToSchool;

    protected $table = 'lmd_resultats_ue';
    protected $primaryKey = 'id_resultat';

    protected $fillable = ['id_ecole', 'id_classe', 'id_annee', 'id_eleve', 'id_ue', 'moyenne', 'statut', 'credits'];

    protected $casts = ['moyenne' => 'float', 'credits' => 'integer'];
}
