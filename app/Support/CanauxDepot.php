<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Canaux de dépôt de la plateforme pour le réabonnement manuel (table canaux_depot, une ligne par canal), réglés par
 * le SupAdmin dans Abonnements : numéro de téléphone ou code marchand, code QR facultatif, actif ou non.
 * L'école ne voit que les canaux actifs. Sans table ou sans ligne, les numéros par défaut s'appliquent.
 */
class CanauxDepot
{
    /** Canaux connus ; « mode » est la valeur enregistrée dans le paiement (AbonnementPaymentService::MANUAL_MODES). */
    public const CANAUX = [
        'orange_money' => ['libelle' => 'Orange Money', 'mode' => 'Orange Money', 'defaut' => '74745669'],
        'wave' => ['libelle' => 'Wave', 'mode' => 'Wave', 'defaut' => '74745669'],
        'mobicash' => ['libelle' => 'MobiCash', 'mode' => 'MobiCash', 'defaut' => '67205736'],
    ];

    public const TYPES = ['numero' => 'Numéro de téléphone', 'marchand' => 'Code marchand'];

    public const DOSSIER = 'uploads/qr_depot';

    /**
     * Réglage de chaque canal, actif ou non.
     *
     * @return array<string, array{canal: string, libelle: string, mode: string, type: string, valeur: string, qr: ?string, actif: bool}>
     */
    public static function tous(): array
    {
        $lignes = SchemaExiste::table('canaux_depot') ? DB::table('canaux_depot')->get()->keyBy('canal') : collect();

        $canaux = [];
        foreach (self::CANAUX as $canal => $info) {
            $ligne = $lignes->get($canal);
            $type = isset(self::TYPES[$ligne->type ?? '']) ? $ligne->type : 'numero';
            $valeur = trim((string) ($ligne->valeur ?? ''));
            // Un numéro vide reprend le numéro par défaut ; un code marchand n'a pas de valeur par défaut.
            if ($valeur === '' && $type === 'numero') {
                $valeur = $info['defaut'];
            }
            $canaux[$canal] = [
                'canal' => $canal,
                'libelle' => $info['libelle'],
                'mode' => $info['mode'],
                'type' => $type,
                'valeur' => $valeur,
                'qr' => ($ligne->qr ?? null) ?: null,
                'actif' => $ligne ? (bool) $ligne->actif : true,
            ];
        }

        return $canaux;
    }

    /** Canaux montrés aux écoles : actifs, avec une valeur ou un code QR. */
    public static function actifs(): array
    {
        return array_filter(self::tous(), fn ($c) => $c['actif'] && ($c['valeur'] !== '' || $c['qr']));
    }

    /** « Orange Money - 74745669 » ou « Orange Money - code marchand 123456 ». */
    public static function libelleMode(array $canal): string
    {
        if ($canal['valeur'] === '') {
            return $canal['libelle'].' - code QR';
        }

        return $canal['libelle'].' - '.($canal['type'] === 'marchand' ? 'code marchand ' : '').$canal['valeur'];
    }

    /**
     * Enregistre les canaux. $reglages : canal => [type, valeur, actif] ; $qr : image envoyée par canal ;
     * $retirer : canaux dont le code QR est supprimé.
     *
     * @param  array<string, array{type?: string, valeur?: ?string, actif?: mixed}>  $reglages
     * @param  array<string, ?UploadedFile>  $qr
     * @param  list<string>  $retirer
     */
    public static function enregistrer(array $reglages, array $qr, array $retirer, ?int $par): void
    {
        $actuels = self::tous();
        $aSupprimer = [];

        foreach (self::CANAUX as $canal => $info) {
            $reglage = $reglages[$canal] ?? [];
            $type = isset(self::TYPES[$reglage['type'] ?? '']) ? $reglage['type'] : 'numero';
            $valeurs = [
                'type' => $type,
                'valeur' => self::nettoyer($reglage['valeur'] ?? null, $type),
                'actif' => !empty($reglage['actif']),
                'modifie_par' => $par,
                'updated_at' => now(),
            ];

            $fichier = $qr[$canal] ?? null;
            if ($fichier instanceof UploadedFile) {
                $nom = FichierTeleverse::nom($fichier, 'qr_'.$canal.'_', FichierTeleverse::IMAGES, 'qr.'.$canal);
                $fichier->move(public_path(self::DOSSIER), $nom);
                $valeurs['qr'] = self::DOSSIER.'/'.$nom;
                $aSupprimer[] = $actuels[$canal]['qr'];
            } elseif (in_array($canal, $retirer, true)) {
                $valeurs['qr'] = null;
                $aSupprimer[] = $actuels[$canal]['qr'];
            }

            DB::table('canaux_depot')->updateOrInsert(['canal' => $canal], $valeurs + (DB::table('canaux_depot')->where('canal', $canal)->exists() ? [] : ['created_at' => now()]));
        }

        // Anciennes images remplacées ou retirées : supprimées seulement si elles sont bien dans le dossier des QR.
        foreach (array_filter($aSupprimer) as $chemin) {
            if (str_starts_with($chemin, self::DOSSIER.'/') && !str_contains($chemin, '..') && is_file(public_path($chemin))) {
                @unlink(public_path($chemin));
            }
        }
    }

    /** Numéro : chiffres et « + », sans espaces. Code marchand : gardé tel quel, sans espaces autour. Vide => null. */
    private static function nettoyer(?string $valeur, string $type): ?string
    {
        $valeur = trim((string) $valeur);
        if ($type === 'numero') {
            $valeur = str_replace(' ', '', $valeur);
        }

        return $valeur === '' ? null : $valeur;
    }
}
