<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Traits\BelongsToSchool;

class Ecole extends Model
{
    use BelongsToSchool;
    protected $table = 'ecole';
    protected $primaryKey = 'idEcole';

    protected $fillable = [
        'nomEcole',
        'afficher_sur_csb',
        'typeEcole',
        'logoEcole',
        'cachet',
        'nomFondamental',
        'nomLycee',
        'nomProfessionnel',
        'id_academie',
        'id_cap',
        'id_revendeur',
        'id_pays',
        'nomComplexe',
        'cap',
        'statut',
        'adresse',
        'telephone',
        'email',
        'academie',
        'notification_sms',
        'notification_email',
        'notification_whatsapp',
        'franco_arabe',
        'adhesion_payee',
        'formation_modulaire',
        'enseignement_superieur',
        'lmd_regles',
        'designation_superieur',
        'lmd_remuneration',
        'modulaire_frais_mode',
        'modulaire_de_titre',
        'modulaire_de_nom',
        'modulaire_frais_montant',
        'modulaire_note_retenue',
        'modulaire_moyenne',
        'modulaire_coefficients',
    ];

    protected $casts = [
        'franco_arabe' => 'boolean',
        'formation_modulaire' => 'boolean',
        'enseignement_superieur' => 'boolean',
        'lmd_regles' => 'array',
        'lmd_remuneration' => 'array',
        'afficher_sur_csb' => 'boolean',
    ];

    protected static function booted(): void
    {
        // Bande des écoles du site de CSB : à jour dès qu'une école est créée, modifiée ou supprimée.
        static::saved(function (self $ecole) {
            if ($ecole->wasRecentlyCreated || $ecole->wasChanged(['nomEcole', 'adresse', 'logoEcole', 'afficher_sur_csb'])) {
                \App\Services\Support\CsbEcoles::planifier((int) $ecole->idEcole);
            }
        });
        static::deleted(fn (self $ecole) => \App\Services\Support\CsbEcoles::planifier((int) $ecole->idEcole));
    }

    public function utilisateurs()
    {
        return $this->hasMany(User::class, 'idEcole', 'idEcole');
    }

    public function academieRef()
    {
        return $this->belongsTo(Academie::class, 'id_academie', 'id_academie');
    }

    public function capRef()
    {
        return $this->belongsTo(Cap::class, 'id_cap', 'id_cap');
    }

    public function revendeur()
    {
        return $this->belongsTo(Revendeur::class, 'id_revendeur');
    }

    public function pays()
    {
        return $this->belongsTo(Pays::class, 'id_pays');
    }

    public function formatMontant(float $montant): string
    {
        return \App\Support\Devise::format($montant, $this);
    }

    // Une école publique ne pratique ni réduction ni subvention : seules les
    // coopératives s'y appliquent.
    /** Type d'établissement de l'enseignement supérieur seul (licence LMD) : ni académie, ni CAP, ni évaluation classique. */
    public const TYPE_SUPERIEUR = 'Enseignement Supérieur';

    public function estSuperieur(): bool
    {
        return $this->typeEcole === self::TYPE_SUPERIEUR;
    }

    /**
     * Désignations d'un établissement de l'enseignement supérieur : nom, article défini, « de … », genre.
     * Elles remplacent « école » dans les libellés de l'établissement (voir App\Support\Universite\Vocabulaire).
     */
    public const DESIGNATIONS = [
        'ecole_superieure' => ['nom' => 'École supérieure', 'le' => 'l’école supérieure', 'de' => 'de l’école supérieure', 'f' => true],
        'institut' => ['nom' => 'Institut supérieur', 'le' => 'l’institut supérieur', 'de' => 'de l’institut supérieur', 'f' => false],
        'faculte' => ['nom' => 'Faculté', 'le' => 'la faculté', 'de' => 'de la faculté', 'f' => true],
        'universite' => ['nom' => 'Université', 'le' => 'l’université', 'de' => 'de l’université', 'f' => true],
    ];

    /** Désignation de l'établissement du supérieur (école supérieure si rien n'est choisi). */
    public function designation(): array
    {
        return self::DESIGNATIONS[$this->designation_superieur ?? ''] ?? self::DESIGNATIONS['ecole_superieure'];
    }

    public function estPublique(): bool
    {
        return strtolower(trim((string) $this->statut)) === 'public';
    }
}
