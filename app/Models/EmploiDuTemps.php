<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmploiDuTemps extends Model
{
    protected $table = 'emploi_du_temps';
    protected $primaryKey = 'id';
    public $timestamps = false;

    protected $fillable = [
        'id_classe',
        'id_matiere',
        'id_module',
        'id_enseignant',
        'id_annee_scolaire',
        'jour',
        'heure_debut',
        'heure_fin'
    ];

    public function classe()
    {
        return $this->belongsTo(Classe::class, 'id_classe', 'id_classe');
    }

    public function matiere()
    {
        return $this->belongsTo(Matiere::class, 'id_matiere', 'id_matiere');
    }

    public function enseignant()
    {
        return $this->belongsTo(Enseignant::class, 'id_enseignant', 'id_enseignant');
    }

    public function anneeScolaire()
    {
        return $this->belongsTo(AnneeScolaire::class, 'id_annee_scolaire', 'id_anneeScolaire');
    }

    /** Formation modulaire : le module d'une cohorte, à la place de la matière. */
    public function module()
    {
        return $this->belongsTo(ModuleFormation::class, 'id_module', 'id_module');
    }

    /** Matière, ou module d'une cohorte. */
    public function getLibelleCoursAttribute(): string
    {
        return $this->id_module ? \App\Support\Modulaire\Cours::libelle($this->module) : (string) ($this->matiere->nom_matiere ?? '');
    }

    /** Clé du cours dans la grille : id de la matière, ou « M{id} » pour le module d'une cohorte. */
    public function getCoursCleAttribute(): string
    {
        return $this->id_module ? \App\Support\Modulaire\Cours::cle((int) $this->id_module) : (string) $this->id_matiere;
    }
}
