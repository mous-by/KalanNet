<?php

namespace App\Support\Universite;

use App\Models\Ecole;

/**
 * Vocabulaire de l'enseignement supérieur : dans un établissement de type « Enseignement Supérieur », les pages,
 * les réponses JSON du site et les PDF disent « étudiant » et « année universitaire » au lieu d'« élève » et
 * d'« année scolaire » (en français ; voir App\Http\Middleware\VocabulaireSuperieur et App\Support\Universite\PdfVocabulaire).
 * Les adresses (/eleves…) n'ont pas d'accent et ne changent pas. Un établissement d'un autre type qui ouvre aussi
 * une licence garde son vocabulaire.
 */
class Vocabulaire
{
    /** Motif => remplacement, appliqués dans l'ordre (le féminin d'abord). */
    private const MOTS = [
        '/(?<!\p{L})CARTES? (D[’\']IDENTITÉ )?SCOLAIRES?(?!\p{L})/u' => 'CARTE D’ÉTUDIANT',
        '/(?<!\p{L})([Cc])artes ([Ss])colaires(?!\p{L})/u' => '$1artes d’étudiant',
        '/(?<!\p{L})([Cc])arte ([Ss])colaire(?!\p{L})/u' => '$1arte d’étudiant',
        '/(?<!\p{L})([Cc])artes d[’\'](identité|identite) scolaires(?!\p{L})/u' => '$1artes d’étudiant',
        '/(?<!\p{L})([Cc])arte d[’\'](identité|identite) scolaire(?!\p{L})/u' => '$1arte d’étudiant',
        '/(?<!\p{L})([Uu]ne) élève(?!\p{L})/u' => '$1 étudiante',
        '/(?<!\p{L})([Cc]ette) élève(?!\p{L})/u' => '$1 étudiante',
        '/(?<!\p{L})ÉLÈVES(?!\p{L})/u' => 'ÉTUDIANTS',
        '/(?<!\p{L})ÉLÈVE(?!\p{L})/u' => 'ÉTUDIANT',
        '/(?<!\p{L})Élèves(?!\p{L})/u' => 'Étudiants',
        '/(?<!\p{L})Élève(?!\p{L})/u' => 'Étudiant',
        '/(?<!\p{L})élèves(?!\p{L})/u' => 'étudiants',
        '/(?<!\p{L})élève(?!\p{L})/u' => 'étudiant',
        '/(?<!\p{L})ANNÉES SCOLAIRES(?!\p{L})/u' => 'ANNÉES UNIVERSITAIRES',
        '/(?<!\p{L})ANNÉE SCOLAIRE(?!\p{L})/u' => 'ANNÉE UNIVERSITAIRE',
        '/(?<!\p{L})Elèves(?!\p{L})/u' => 'Étudiants',
        '/(?<!\p{L})Elève(?!\p{L})/u' => 'Étudiant',
        '/(?<!\p{L})([Aa])nnées Scolaires(?!\p{L})/u' => '$1nnées Universitaires',
        '/(?<!\p{L})([Aa])nnée Scolaire(?!\p{L})/u' => '$1nnée Universitaire',
        '/(?<!\p{L})([Aa])nnées scolaires(?!\p{L})/u' => '$1nnées universitaires',
        '/(?<!\p{L})([Aa])nnée scolaire(?!\p{L})/u' => '$1nnée universitaire',
    ];

    public static function actif(): bool
    {
        if (app()->getLocale() !== 'fr' || !auth()->check()) {
            return false;
        }
        $idEcole = (int) (session('idEcole') ?: auth()->user()->idEcole);
        if (!$idEcole) {
            return false;
        }

        return once(fn () => (bool) Ecole::withoutGlobalScopes()->find($idEcole)?->estSuperieur());
    }

    /**
     * Libellés de l'établissement (fr) : « école » devient sa désignation (faculté, institut supérieur…), avec
     * l'article qui convient. Le SupAdmin, qui gère toutes les écoles, garde les libellés de la liste des écoles.
     */
    private const LIBELLES = [
        'configuration' => [
            'th_ecole' => '{Nom}',
            'pays_ecole_pays' => 'Pays {de} :',
            'eco_modal_nom_label' => 'Nom {de}',
            'eco_modal_logo_label' => 'Logo {de}',
            'eco_modal_revendeur_help' => 'Optionnel — {le} paiera alors le tarif fixé par ce revendeur.',
        ],
        'eleves' => ['row_ecole' => '{Nom}'],
        'cartes' => [
            'show_logo_label' => 'Afficher le logo {de}',
            'cachet_label' => 'Cachet {de}',
            'cachet_confirmer_suppression' => 'Supprimer le cachet {de} ? Il ne sera plus apposé sur les cartes.',
            'cachet_absent' => 'Aucun cachet enregistré. L’Admin peut en ajouter un.',
            'cachet_enregistre' => 'Cachet {de} enregistré : il sera apposé sur les cartes.',
            'cachet_supprime' => 'Cachet {de} supprimé.',
            'entete_aide' => 'Prérempli avec la tutelle de l’enseignement supérieur (Configuration → Offre de formation → Règles), modifiable ici pour les cartes. Une ligne par retour à la ligne.',
            'card_title_default' => 'CARTE D’ÉTUDIANT',
            'entete_gauche_placeholder' => 'Ex. : MINISTÈRE DE L’ENSEIGNEMENT SUPÉRIEUR ET DE LA RECHERCHE SCIENTIFIQUE',
        ],
        'finances' => ['ecole_fallback' => '{Nom}'],
    ];

    private const LIBELLES_GESTION = [
        'configuration' => [
            'menu_ecoles' => '{Nom}',
            'stat_ecoles' => '{Nom}',
            'eco_gestion' => 'Fiche {de}',
            'eco_search_placeholder' => 'Rechercher...',
            'eco_empty' => 'Aucun établissement trouvé.',
            'eco_modal_create_title' => 'Nouvel établissement',
            'eco_modal_edit_title' => 'Modifier la fiche {de}',
        ],
    ];

    /** Applique les libellés de la désignation de l'établissement courant (à appeler avant le rendu). */
    public static function appliquerDesignation(): void
    {
        if (!self::actif()) {
            return;
        }
        $ecole = Ecole::withoutGlobalScopes()->find((int) (session('idEcole') ?: auth()->user()->idEcole));
        if (!$ecole) {
            return;
        }
        $groupes = self::LIBELLES;
        if (auth()->user()->droit !== 'SupAdmin') {
            $groupes = array_merge_recursive($groupes, self::LIBELLES_GESTION);
        }
        $translator = app('translator');
        foreach (self::libelles($ecole->designation(), $groupes) as $groupe => $lignes) {
            $translator->load('*', $groupe, 'fr');   // d'abord le fichier : addLines marquerait le groupe comme chargé
            $translator->addLines(collect($lignes)->mapWithKeys(fn ($v, $k) => ["{$groupe}.{$k}" => $v])->all(), 'fr');
        }
    }

    /** @return array<string, array<string, string>> */
    public static function libelles(array $designation, array $groupes = self::LIBELLES): array
    {
        $remplacements = ['{Nom}' => $designation['nom'], '{le}' => $designation['le'], '{de}' => $designation['de']];

        return array_map(fn ($lignes) => array_map(fn ($ligne) => strtr($ligne, $remplacements), $lignes), $groupes);
    }

    public static function remplacer(string $texte): string
    {
        if ($texte === '' || (!str_contains($texte, 'lève') && !str_contains($texte, 'LÈVE') && !str_contains($texte, 'colaire') && !str_contains($texte, 'COLAIRE') && !str_contains($texte, 'Scolaire'))) {
            return $texte;
        }

        return preg_replace(array_keys(self::MOTS), array_values(self::MOTS), $texte) ?? $texte;
    }

    /** Toutes les chaînes d'une donnée (réponse JSON), clés comprises non : seules les valeurs changent. */
    public static function remplacerDonnees(mixed $donnees): mixed
    {
        if (is_string($donnees)) {
            return self::remplacer($donnees);
        }
        if (is_array($donnees)) {
            return array_map([self::class, 'remplacerDonnees'], $donnees);
        }

        return $donnees;
    }
}
