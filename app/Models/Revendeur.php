<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Revendeur extends Model
{
    protected $table = 'revendeurs';

    protected $fillable = [
        'nom',
        'numero_orange_wave',
        'numero_mobicash',
        'actif',
        'peut_valider_paiements',
        'commission_pourcent',
    ];

    protected $casts = [
        'actif' => 'boolean',
        'peut_valider_paiements' => 'boolean',
        'commission_pourcent' => 'decimal:2',
    ];

    public function offres()
    {
        return $this->hasMany(RevendeurOffre::class, 'id_revendeur');
    }

    public function utilisateur()
    {
        return $this->hasOne(User::class, 'id_revendeur');
    }

    public function ecoles()
    {
        return $this->hasMany(Ecole::class, 'id_revendeur', 'id');
    }
}
