<?php

namespace App\Models;

use App\Traits\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** Délibération d'une classe de licence pour une année : jury, date, observations ; arrêtée, elle fige les notes. */
class LmdDeliberation extends Model
{
    use BelongsToSchool;

    protected $table = 'lmd_deliberations';
    protected $primaryKey = 'id_deliberation';

    protected $fillable = ['id_ecole', 'id_classe', 'id_annee', 'date_deliberation', 'president', 'membres', 'observations', 'arretee_at', 'arretee_par'];

    protected $casts = ['date_deliberation' => 'date', 'arretee_at' => 'datetime'];

    public function estArretee(): bool
    {
        return $this->arretee_at !== null;
    }

    /** Membres du jury, un par ligne. */
    public function listeMembres(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $this->membres))));
    }
}
