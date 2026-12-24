<?php

namespace App\Models;

use App\Traits\BelongsToSchool;
use Illuminate\Database\Eloquent\Model;

/** Formateur d'un module dans une cohorte : correcteur par défaut des sessions de ce module. */
class AffectationModule extends Model
{
    use BelongsToSchool;

    protected $table = 'affectations_modules';
    protected $primaryKey = 'id_affectation';

    protected $fillable = ['id_ecole', 'id_classe', 'id_module', 'id_enseignant'];

    public function enseignant()
    {
        return $this->belongsTo(Enseignant::class, 'id_enseignant', 'id_enseignant');
    }

    public function module()
    {
        return $this->belongsTo(ModuleFormation::class, 'id_module', 'id_module');
    }

    public function classe()
    {
        return $this->belongsTo(Classe::class, 'id_classe', 'id_classe');
    }

    /** Formateur affecté (id_enseignant) ou null. */
    public static function formateur(int $idClasse, int $idModule): ?int
    {
        $id = self::withoutGlobalScopes()->where('id_classe', $idClasse)->where('id_module', $idModule)->value('id_enseignant');

        return $id ? (int) $id : null;
    }
}
