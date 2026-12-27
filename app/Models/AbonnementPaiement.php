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
        'montant_lu',
        'montant_conteste',
        'encaisse_revendeur',
        'commission_revendeur',
        'commission_statut',
        'commission_versee_at',
        'commission_versee_par',
    ];

    protected $casts = [
        'montant' => 'decimal:2',
        'montant_du_developpeur' => 'decimal:2',
        'payload' => 'array',
        'montant_lu' => 'decimal:2',
        'montant_conteste' => 'boolean',
        'encaisse_revendeur' => 'boolean',
        'commission_revendeur' => 'decimal:2',
        'commission_versee_at' => 'datetime',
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

    /**
     * Comparaison du montant lu sur le reçu avec le montant dû (enregistré à la demande, calculé par le serveur).
     *
     * @return array{etat: string, texte: string}  etat : ok, superieur, conteste, non_lu
     */
    public function controleMontant(): array
    {
        $f = fn ($n) => number_format((float) $n, 0, ',', ' ').' FCFA';
        $lu = $this->montant_lu !== null ? (float) $this->montant_lu : null;
        $du = (float) $this->montant;

        return match (true) {
            $lu === null => ['etat' => 'non_lu', 'texte' => '⚠ Montant non lu — vérifiez la photo'],
            (bool) $this->montant_conteste && $lu < $du => ['etat' => 'conteste', 'texte' => '⚠ Montant contesté par l’école (lu : '.$f($lu).')'],
            $lu > $du => ['etat' => 'superieur', 'texte' => 'Montant supérieur au dû (lu : '.$f($lu).')'],
            $lu < $du => ['etat' => 'conteste', 'texte' => '⚠ Montant lu inférieur au dû (lu : '.$f($lu).')'],
            default => ['etat' => 'ok', 'texte' => 'Montant lu : '.$f($lu).' ✓'],
        };
    }

    /** Détail du montant dû : « Abonnement trimestriel 10 000 + tranche d'adhésion 2/3 : 2 500 ». */
    public function getDetailMontantDuAttribute(): string
    {
        $f = fn ($n) => number_format((float) $n, 0, ',', ' ');
        $adhesion = (float) ($this->frais_adhesion ?? 0);
        if (!$this->offre_id) {
            return 'Frais d’adhésion'.($this->adhesion_tranche ? ', tranche '.$this->adhesion_tranche : '');
        }
        $formule = $this->offre?->nom ?? 'Formule';
        if ($adhesion <= 0) {
            return $formule;
        }

        return $formule.' '.$f((float) $this->montant - $adhesion).' + '
            .($this->adhesion_tranche ? 'tranche d’adhésion '.$this->adhesion_tranche : 'frais d’adhésion').' : '.$f($adhesion);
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
