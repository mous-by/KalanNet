<?php

namespace App\Models;

use App\Traits\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** Note d'un apprenant à une session d'un module, sur 100 ; un absent a 0. */
class NoteModule extends Model
{
    use BelongsToSchool;

    protected $table = 'notes_modules';
    protected $primaryKey = 'id_note_module';

    protected $fillable = ['id_ecole', 'id_session_module', 'id_eleve', 'note', 'absent', 'saisie_par'];

    protected $casts = [
        'note' => 'float',
        'absent' => 'boolean',
    ];

    public function session()
    {
        return $this->belongsTo(SessionModule::class, 'id_session_module', 'id_session_module');
    }

    /** Valeur comptée : 0 pour un absent. */
    public function valeur(): float
    {
        return $this->absent ? 0.0 : (float) ($this->note ?? 0);
    }
}
