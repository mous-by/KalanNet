<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AbonnementPaiement extends Model
{
    protected $table = 'abonnement_paiements';

    protected $fillable = [
        'abonnement_id',
        'ecole_id',
        'offre_id',
        'fournisseur',
        'reference',
        'reference_fournisseur',
        'numero_payeur',
        'mode_paiement',
        'transaction_ref',
        'owner_note',
        'preuve_url',
        'montant',
        'devise',
        'statut',
        'checkout_url',
        'payload',
        'review_note',
        'reviewed_by',
        'reviewed_at',
        'paye_at',
        'montant_du_developpeur',
        'reverse_statut',
        'reverse_at',
        'reverse_par',
        'frais_adhesion',
        'adhesion_tranche',
    ];

    protected $casts = [
        'montant' => 'decimal:2',
        'montant_du_developpeur' => 'decimal:2',
        'payload' => 'array',
        'reviewed_at' => 'datetime',
        'paye_at' => 'datetime',
        'reverse_at' => 'datetime',
    ];

    public function abonnement()
    {
        return $this->belongsTo(Abonnement::class, 'abonnement_id');
    }

    public function offre()
    {
        return $this->belongsTo(AbonnementOffre::class, 'offre_id');
    }

    /** Ce qui est payé : la formule, ou la tranche d'adhésion payée seule (« Frais d'adhésion, tranche 2 sur 3 »). */
    public function getLibelleFormuleAttribute(): string
    {
        if ($this->offre) {
            return (string) $this->offre->nom;
        }

        return $this->adhesion_tranche
            ? 'Frais d’adhésion, tranche '.str_replace('/', ' sur ', (string) $this->adhesion_tranche)
            : 'Frais d’adhésion';
    }

    public function ecole()
    {
        return $this->belongsTo(Ecole::class, 'ecole_id', 'idEcole');
    }
}
