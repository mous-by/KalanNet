<?php

namespace App\Models;

use App\Traits\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** Une session d'évaluation d'un module dans une cohorte (1, 2, 3… sans limite). */
class SessionModule extends Model
{
    use BelongsToSchool;

    protected $table = 'sessions_modules';
    protected $primaryKey = 'id_session_module';

    protected $fillable = [
        'id_ecole', 'id_classe', 'id_module', 'numero', 'date_session', 'id_annee', 'id_enseignant', 'arretee_par', 'arretee_le',
        'copies', 'mode_correction', 'tarif_correction', 'frais_correction',
    ];

    protected $casts = [
        'numero' => 'integer',
        'date_session' => 'date',
        'arretee_le' => 'datetime',
        'copies' => 'integer',
        'tarif_correction' => 'integer',
        'frais_correction' => 'integer',
    ];

    public function module()
    {
        return $this->belongsTo(ModuleFormation::class, 'id_module', 'id_module');
    }

    public function notes()
    {
        return $this->hasMany(NoteModule::class, 'id_session_module', 'id_session_module');
    }

    public function enseignant()
    {
        return $this->belongsTo(Enseignant::class, 'id_enseignant', 'id_enseignant');
    }

    public function estArretee(): bool
    {
        return $this->arretee_le !== null;
    }
}
