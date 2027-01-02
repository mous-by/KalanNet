<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Permission extends Model
{
    protected $table = 'permissions';
    public $timestamps = false;

    protected $fillable = [
        'name',
    ];

    public const CATALOG = [
        'pedagogie_eleves_parents' => [
            'label' => 'Élèves et inscriptions',
            'permissions' => [
                'eleves_apercu' => 'Voir les élèves',
                'eleves_dossier' => 'Voir le dossier d’un élève (fiche, cartes, certificat)',
                'eleves_modification' => 'Modifier un élève',
                'eleves_supprimer' => 'Supprimer un élève',
                'eleves_exporter' => 'Exporter la liste des élèves (Excel / PDF)',
                'inscriptions_apercu' => 'Voir les inscriptions',
                'inscriptions_inscrire' => 'Inscrire un élève',
                'reinscriptions_apercu' => 'Voir les réinscriptions',
                'inscriptions_reinscrire' => 'Réinscrire un élève',
            ],
        ],
        'parents' => [
            'label' => 'Parents',
            'permissions' => [
                'parents_apercu' => 'Voir les parents',
                'parents_creation' => 'Créer un parent',
                'parents_modification' => 'Modifier un parent',
                'parents_supprimer' => 'Supprimer un parent',
            ],
        ],
        'pedagogie_enseignants' => [
            'label' => 'Enseignants',
            'permissions' => [
                'enseignants_apercu' => 'Voir les enseignants',
                'enseignants_creation' => 'Créer un enseignant',
                'enseignants_modification' => 'Modifier un enseignant',
                'enseignants_supprimer' => 'Supprimer un enseignant sans activité',
                'comptes_enseignants_valider' => 'Valider les comptes enseignants (inscriptions et création en groupe)',
                'enseignants_archiver_ou_reactiver' => 'Archiver ou réactiver un enseignant',
                'enseignants_importer' => 'Importer des enseignants (Excel)',
                'enseignants_exporter' => 'Exporter la liste des enseignants (Excel)',
                'enseignants_emploi' => 'Voir l’emploi du temps d’un enseignant',
            ],
        ],
        'emargements_presences' => [
            'label' => 'Émargements et présences des enseignants',
            'permissions' => [
                'emargement_faire' => 'Faire un émargement',
                'emargement_modification' => 'Modifier un émargement',
                'emargement_supprimer' => 'Supprimer un émargement',
                'emargement_validation_admin' => 'Valider un émargement',
                'emargement_etat_de_payement' => 'Voir l’état de paiement des émargements',
                'emargement_paiement_enseignant' => 'Payer les enseignants depuis les émargements',
                'presence_apercu' => 'Voir le cahier de présence',
                'presence_creation' => 'Créer une présence',
                'presence_modification' => 'Modifier une présence',
                'presence_supprimer' => 'Supprimer une présence',
                'presence_etat_de_payement' => 'Voir l’état de paiement des présences',
                'presence_paiement_enseignant' => 'Payer les enseignants depuis le cahier de présence',
            ],
        ],
        'classes_cours' => [
            'label' => 'Classes, matières et emplois du temps',
            'permissions' => [
                'classes_apercu' => 'Voir les classes',
                'classes_creation' => 'Créer une classe',
                'classes_modification' => 'Modifier une classe',
                'classes_supprimer' => 'Supprimer une classe',
                'classes_reinitialiser_eleves' => 'Réinitialiser une classe (effacer les élèves sans activité)',
                'classes_programme_officiel' => 'Associer le programme officiel à une classe',
                'matieres_apercu' => 'Voir les matières',
                'matieres_creation' => 'Créer une matière',
                'matieres_modification' => 'Modifier une matière',
                'matieres_supprimer' => 'Supprimer une matière',
                'filieres_apercu' => 'Voir les filières (École de Santé)',
                'filieres_creation' => 'Créer une filière',
                'filieres_modification' => 'Modifier une filière',
                'filieres_supprimer' => 'Supprimer une filière',
                'planning_apercu' => 'Voir les emplois du temps',
                'planning_creation' => 'Créer un emploi du temps',
            ],
        ],
        'programmes' => [
            'label' => 'Programmes officiels',
            'permissions' => [
                'programmes_apercu' => 'Voir les programmes officiels',
                'programmes_creation' => 'Créer un programme officiel',
                'programmes_modification' => 'Modifier un programme officiel',
                'programmes_supprimer' => 'Supprimer un programme officiel',
                'programmes_pdf' => 'Télécharger un programme en PDF',
            ],
        ],
        'evaluations' => [
            'label' => 'Évaluations, notes et bulletins',
            'permissions' => [
                'evaluation_apercu' => 'Voir les évaluations',
                'evaluation_creation' => 'Créer une évaluation',
                'evaluation_modification' => 'Modifier une évaluation (saisir les notes)',
                'evaluation_supprimer' => 'Supprimer une évaluation',
                'evaluation_validation_notes' => 'Valider les notes saisies',
                'conduite_saisie' => 'Saisir les notes de conduite (toute une classe)',
                'evaluations_communes_apercu' => 'Voir les évaluations communes',
                'controle_apercu' => 'Voir les contrôles (appel aux épreuves, retards)',
                'controle_creation' => 'Créer un contrôle (appel aux épreuves, billet d’entrée)',
                'controle_modification' => 'Modifier un appel de présence (corriger les statuts)',
                'bulletins_acces_bulletin' => 'Voir les bulletins',
                'bulletins_publication' => 'Publier les bulletins',
            ],
        ],
        'documents_officiels' => [
            'label' => 'Documents officiels et examens',
            'permissions' => [
                'rapport_succinct_gerer' => 'Remplir et remettre le rapport succinct de rentrée',
                'proposition_passage_gerer' => 'Préparer et remettre la proposition de passage',
                'cahier_bord_gerer' => 'Remplir et remettre le cahier de bord',
                'candidats_def_gerer' => 'Gérer les candidats au DEF',
                'candidats_bac_gerer' => 'Gérer les candidats au BAC',
            ],
        ],
        'formation_modulaire' => [
            'label' => 'Formation modulaire (ETP)',
            'permissions' => [
                'modulaire_apercu' => 'Voir la formation modulaire',
                'modulaire_parametrage' => 'Paramétrer cycles, filières et modules',
                'modulaire_notes_saisie' => 'Saisir les notes des modules',
                'modulaire_notes_arreter' => 'Arrêter les résultats d\'une session',
                'modulaire_notes_modifier_arretees' => 'Modifier une note après l\'arrêt (avec motif, tracé)',
                'modulaire_frais_correction' => 'Voir et payer les frais de correction',
            ],
        ],
        'enseignement_superieur' => [
            'label' => 'Enseignement supérieur (LMD)',
            'permissions' => [
                'universite_apercu' => 'Voir l\'offre de formation (parcours, UE, règles)',
                'universite_parametrage' => 'Paramétrer parcours, UE, règles et classes',
                'universite_notes_saisie' => 'Saisir les notes (devoir, examen, rattrapage)',
                'universite_resultats' => 'Voir les résultats (moyennes, crédits, décisions)',
                'universite_deliberation' => 'Délibérer (points de jury, arrêt des résultats, procès-verbal)',
                'universite_seances_saisie' => 'Saisir les séances de cours (CM, TD, TP) des enseignants',
                'universite_seances_validation' => 'Valider les séances de cours et voir le service des enseignants',
            ],
        ],
        'finances' => [
            'label' => 'Finances – Paiements des élèves',
            'permissions' => [
                'finances_planifications_apercu' => 'Voir la planification des paiements',
                'finances_planifications_creation' => 'Créer une planification des paiements',
                'finances_planifications_modification' => 'Modifier une planification des paiements',
                'finances_planifications_supprimer' => 'Supprimer une planification des paiements',
                'paiements_apercu' => 'Voir les paiements',
                'paiements_faire' => 'Faire un paiement',
                'paiements_annuler' => 'Annuler un paiement',
                'historique_paiement_apercu' => 'Voir l’historique des paiements',
                'historique_paiement_export' => 'Exporter l’historique des paiements',
                'subventions_etat_apercu' => 'Voir les subventions de l’État',
                'subventions_etat_encaisser' => 'Encaisser une subvention de l’État',
            ],
        ],
        'finances_caisse' => [
            'label' => 'Finances – Caisse, entrées et dépenses',
            'permissions' => [
                'caisses_apercu' => 'Voir la caisse',
                'caisses_creation' => 'Créer une caisse',
                'encaissement_creation' => 'Créer un encaissement',
                'fournitures_montant' => 'Modifier le montant de la garantie des fournitures',
                'decaissements_apercu' => 'Voir les dépenses (décaissements)',
                'decaissements_creation' => 'Créer une dépense',
                'decaissements_validation' => 'Valider une dépense',
            ],
        ],
        'finances_banques' => [
            'label' => 'Finances – Banques',
            'permissions' => [
                'banques_apercu' => 'Voir les banques',
                'banques_creation' => 'Créer une banque',
                'banques_modification' => 'Modifier une banque',
                'versements_apercu' => 'Voir les versements en banque',
                'versements_creation' => 'Verser de l’argent de la caisse en banque',
                'retraits_apercu' => 'Voir les retraits bancaires',
                'retraits_creation' => 'Retirer de l’argent de la banque',
                'retraits_validation' => 'Valider un retrait bancaire',
            ],
        ],
        'tenue_scolaire' => [
            'label' => 'Tenue scolaire (établissements privés)',
            'permissions' => [
                'tenues_apercu' => 'Voir la tenue scolaire (prix, élèves, caisse Tenue)',
                'tenues_articles' => 'Fixer le prix de la tenue de chaque classe',
                'tenues_vendre' => 'Vendre la tenue et encaisser (caisse Tenue)',
                'tenues_annuler' => 'Annuler une tenue ou un paiement de tenue',
                'tenues_caisse' => 'Verser l\'argent de la caisse Tenue dans la grande caisse',
                'tenues_versements_confirmer' => 'Valider (confirmer) les versements Tenue reçus en grande caisse',
            ],
        ],
        'abonnements' => [
            'label' => 'Abonnement à KalanNet',
            'permissions' => [
                'abonnements_apercu' => 'Voir l’abonnement de l’école',
                'abonnements_paiement' => 'Payer l’abonnement',
                'abonnements_validation' => 'Valider les paiements d’abonnement (plateforme)',
                'abonnements_configuration' => 'Configurer les formules d’abonnement (plateforme)',
            ],
        ],
        'communications' => [
            'label' => 'Communications',
            'permissions' => [
                'annonces_apercu' => 'Voir les annonces',
                'annonces_creation' => 'Créer une annonce',
                'annonces_supprimer' => 'Supprimer une annonce',
            ],
        ],
        'configuration' => [
            'label' => 'Configuration – Utilisateurs et permissions',
            'permissions' => [
                'utilisateurs_apercu' => 'Voir les utilisateurs',
                'utilisateurs_creation' => 'Créer un utilisateur',
                'utilisateurs_modification' => 'Modifier un utilisateur',
                'utilisateurs_supprimer' => 'Supprimer un utilisateur',
                'administrateur_tabsconfig' => 'Voir l’onglet Administrateurs',
                'enseignants_tabsconfig' => 'Voir l’onglet Enseignants',
                'parents_tabsconfig' => 'Voir l’onglet Parents',
                'permissions_apercu' => 'Voir la liste des permissions',
                'permissions_assigner' => 'Assigner des permissions',
                'profiles_apercu' => 'Voir son profil',
                'profiles_modification' => 'Modifier son propre profil',
            ],
        ],
        'configuration_ecole' => [
            'label' => 'Configuration – École et référentiels',
            'permissions' => [
                'ecoles_apercu' => 'Voir les écoles',
                'annees_scolaires_apercu' => 'Voir les années scolaires',
                'annees_scolaires_creation' => 'Créer une année scolaire',
                'classes_officielles_apercu' => 'Voir les classes officielles',
                'types_notes_apercu' => 'Voir les types de notes',
                'status_controles_apercu' => 'Voir les statuts de contrôle',
            ],
        ],
        'dae_dcap' => [
            'label' => 'Académies et CAP (DAE, DCAP)',
            'permissions' => [
                'academies_apercu' => 'Voir les académies',
                'dae_apercu' => 'Voir les comptes DAE',
                'dae_voiraction' => 'Voir les actions DAE',
                'dae_activer' => 'Activer un compte DAE',
                'dae_permission' => 'Gérer les permissions DAE',
                'dcap_apercu' => 'Voir les comptes DCAP',
                'dcap_voiraction' => 'Voir les actions DCAP',
                'dcap_activer' => 'Activer un compte DCAP',
                'dcap_permission' => 'Gérer les permissions DCAP',
            ],
        ],
        'revendeurs' => [
            'label' => 'Revendeurs',
            'permissions' => [
                'revendeur_apercu' => 'Voir ses écoles apportées',
                'revendeur_tarifs' => 'Gérer ses tarifs de revente',
            ],
        ],
    ];

    /**
     * Permissions qui ne commandent aucun écran : les cocher ne changerait
     * rien. Elles ne sont plus proposées à l'assignation (les lignes et les
     * attributions existantes sont gardées, sans effet).
     */
    public const SANS_EFFET = [
        'dashboard_apercu',
        'emargement_apercu',
        'planning_supprimer',
        'planning_imprimer',
        'caisses_modification',
        'encaissement_apercu',
        'encaissement_modification',
        'encaissement_supprimer',
        'decaissements_modification',
        'decaissements_supprimer',
        'banques_supprimer',
        'versements_modification',
        'versements_supprimer',
        'retraits_modification',
        'retraits_supprimer',
        'trimestres_apercu',
        'documents_apercu',
        'documents_manage',
        'dae_modifier',
        'dcap_modifier',
    ];

    public function users()
    {
        return $this->belongsToMany(User::class, 'user_permission', 'permission_id', 'user_id');
    }

    public static function normalizeName(?string $name): string
    {
        $name = trim((string) $name);
        $name = str_replace([' ', '-'], '_', $name);
        $name = preg_replace('/_+/', '_', $name);
        $name = trim($name, '_');

        return function_exists('mb_strtolower') ? mb_strtolower($name, 'UTF-8') : strtolower($name);
    }

    /**
     * Permissions réservées au SupAdmin (et, le cas échéant, à d'autres rôles
     * listés). Détenues par un autre rôle, elles sont ignorées : le référentiel
     * des classes officielles est commun à toutes les écoles, et le portail
     * revendeur ne concerne que les revendeurs.
     */
    /**
     * Permissions jamais données d'office aux nouveaux comptes : le SupAdmin
     * les accorde, puis chaque titulaire peut les transmettre à ses subalternes.
     */
    /**
     * Ouvrent la page Utilisateurs : la voir, mais aussi créer, modifier ou
     * supprimer des comptes, ou leur assigner des permissions (on ne peut pas
     * agir sur des comptes sans voir leur liste).
     */
    public const LISTE_UTILISATEURS = [
        'utilisateurs_apercu', 'utilisateurs_creation', 'utilisateurs_modification', 'utilisateurs_supprimer',
        'permissions_assigner', 'administrateur_tabsConfig', 'enseignants_tabsConfig', 'parents_tabsConfig',
        'dae_apercu', 'dcap_apercu',
    ];

    public const JAMAIS_PAR_DEFAUT = [
        'evaluations_communes_apercu',
        'annees_scolaires_creation',
        'classes_reinitialiser_eleves',
        // Annuler un paiement de frais scolaires : le SupAdmin l'accorde à
        // l'Admin qui le demande, qui peut ensuite la donner à son gestionnaire.
        'paiements_annuler',
        // Comptes enseignants : l'Admin valide toujours ; il donne ce droit à qui il veut (gestionnaire…).
        'comptes_enseignants_valider',
    ];

    public const RESERVEES = [
        'classes_officielles_apercu' => [],
        'revendeur_apercu' => ['revendeur'],
        'revendeur_tarifs' => ['revendeur'],
        // Programme officiel = référentiel national (partagé par toutes les
        // écoles du pays) : seul le SupAdmin le crée/modifie/supprime.
        'programmes_creation' => [],
        'programmes_modification' => [],
        'programmes_supprimer' => [],
        // Gestion des comptes DAE/DCAP : propre à ces rôles.
        'dae_apercu' => ['DAE'],
        'dae_voiraction' => ['DAE'],
        'dae_modifier' => ['DAE'],
        'dae_activer' => ['DAE'],
        'dae_permission' => ['DAE'],
        'academies_apercu' => ['DAE'],
        'dcap_apercu' => ['DCAP'],
        'dcap_voiraction' => ['DCAP'],
        'dcap_modifier' => ['DCAP'],
        'dcap_activer' => ['DCAP'],
        'dcap_permission' => ['DCAP'],
        // Écrans de la plateforme.
        'permissions_apercu' => [],
        'abonnements_configuration' => [],
        'abonnements_validation' => [],
        // Module Évaluations communes : tous les rôles sauf les parents.
        'evaluations_communes_apercu' => ['Admin', 'Gestionnaire', 'enseignant', 'DAE', 'DCAP'],
        'paiements_annuler' => ['Admin', 'Gestionnaire'],
        'rapport_succinct_gerer' => ['Admin', 'Gestionnaire'],
        'proposition_passage_gerer' => ['Admin', 'Gestionnaire'],
        'comptes_enseignants_valider' => ['Admin', 'Gestionnaire'],
        'tenues_apercu' => ['Admin', 'Gestionnaire'],
        'tenues_articles' => ['Admin', 'Gestionnaire'],
        'tenues_vendre' => ['Admin', 'Gestionnaire'],
        'tenues_annuler' => ['Admin', 'Gestionnaire'],
        'tenues_caisse' => ['Admin', 'Gestionnaire'],
        'tenues_versements_confirmer' => ['Admin', 'Gestionnaire'],
        'cahier_bord_gerer' => ['Admin', 'Gestionnaire'],
        // La suppression définitive des élèves ne peut être déléguée qu'à un Admin.
        'classes_reinitialiser_eleves' => ['Admin'],
    ];

    public static function accessiblePourRole(string $name, ?string $droit): bool
    {
        $canonical = self::canonicalName($name);
        if ($droit === 'SupAdmin' || !array_key_exists($canonical, self::RESERVEES)) {
            return true;
        }

        return in_array($droit, self::RESERVEES[$canonical], true);
    }

    public static function canonicalName(?string $name): string
    {
        $name = self::normalizeName($name);

        $directAliases = [
            'appercu_programm' => 'programmes_apercu',
            'apercu_programm' => 'programmes_apercu',
            'appercu_programme' => 'programmes_apercu',
            'apercu_programme' => 'programmes_apercu',
            'programme_apercu' => 'programmes_apercu',
            'programme_appercu' => 'programmes_apercu',
            'programm_apercu' => 'programmes_apercu',
            'program_apercu' => 'programmes_apercu',
            'programme_pdf' => 'programmes_pdf',
            'voir_pdf_programme' => 'programmes_pdf',
            'voir_programme_pdf' => 'programmes_pdf',
            'pdf_programme' => 'programmes_pdf',
            'programme_creation' => 'programmes_creation',
            'programme_création' => 'programmes_creation',
            'programme_creer' => 'programmes_creation',
            'programme_créer' => 'programmes_creation',
            'programme_modification' => 'programmes_modification',
            'programme_modifier' => 'programmes_modification',
            'programme_supprimer' => 'programmes_supprimer',
            'programme_suppression' => 'programmes_supprimer',
            'programmes_suppression' => 'programmes_supprimer',
            'enseignants_creation' => 'enseignants_creation',
            'enseignants_création' => 'enseignants_creation',
            'enseignants_archiver_ou_reactiver' => 'enseignants_archiver_ou_reactiver',
            'enseignants_archiver_ou_réactiver' => 'enseignants_archiver_ou_reactiver',
            'inscription_inscrire' => 'inscriptions_inscrire',
            'inscription_reinscrire' => 'inscriptions_reinscrire',
            'parents_création' => 'parents_creation',
            'parents_suppression' => 'parents_supprimer',
            'eleves_suppression' => 'eleves_supprimer',
            'matieres_modif' => 'matieres_modification',
            'matieres_supp' => 'matieres_supprimer',
            'planning_création' => 'planning_creation',
            'planning_supp' => 'planning_supprimer',
            'bulletins_acces_bulletin' => 'bulletins_acces_bulletin',
            'bulletins_acces_au_bulletin' => 'bulletins_acces_bulletin',
            'valider_note_saisi' => 'evaluation_validation_notes',
            'valider_notes_saisies' => 'evaluation_validation_notes',
            'validation_notes' => 'evaluation_validation_notes',
            'notes_validation' => 'evaluation_validation_notes',
            'publier_bulletins' => 'bulletins_publication',
            'publication_bulletins' => 'bulletins_publication',
            'annonces_publications' => 'annonces_apercu',
            'publications_apercu' => 'annonces_apercu',
            'publications_creation' => 'annonces_creation',
            'publications_supprimer' => 'annonces_supprimer',
            'utilisateur_supprimer' => 'utilisateurs_supprimer',
            'utilisateur_creation' => 'utilisateurs_creation',
            'utilisateur_création' => 'utilisateurs_creation',
            'utilisateur_modification' => 'utilisateurs_modification',
            'utilisateur_modifier' => 'utilisateurs_modification',
            'utilisateurs_modifier' => 'utilisateurs_modification',
            'utilisateurs_suppression' => 'utilisateurs_supprimer',
            'dossiers_eleves_apercu' => 'eleves_dossier',
            'permission_voir' => 'permissions_apercu',
            'permission_apercu' => 'permissions_apercu',
            'permission_assigner' => 'permissions_assigner',
            'permissions_assignment' => 'permissions_assigner',
            'emargement_suppresion' => 'emargement_supprimer',
            'emargement_suppression' => 'emargement_supprimer',
            'valider_emargement' => 'emargement_validation_admin',
            'valider_émargement' => 'emargement_validation_admin',
            'emargement_validation' => 'emargement_validation_admin',
            'presence_création' => 'presence_creation',
            'presence_suppression' => 'presence_supprimer',
            'emargement_paiement_enseignant' => 'emargement_paiement_enseignant',
            'emargement_paiement enseignant' => 'emargement_paiement_enseignant',
            'presence_paiement_enseignant' => 'presence_paiement_enseignant',
            'presence_paiement enseignant' => 'presence_paiement_enseignant',
            'emargement_etat_de_payement' => 'emargement_etat_de_payement',
            'emargement_etat de payement' => 'emargement_etat_de_payement',
            'presence_etat_de_payement' => 'presence_etat_de_payement',
            'presence_etat de payement' => 'presence_etat_de_payement',
            'planification_de_paiements_apercu' => 'finances_planifications_apercu',
            'planification_de_paiements_création' => 'finances_planifications_creation',
            'planification_de_paiements_creation' => 'finances_planifications_creation',
            'planification_de_paiements_modification' => 'finances_planifications_modification',
            'planification_de_paiements_suppression' => 'finances_planifications_supprimer',
            'planifications_paiements_apercu' => 'finances_planifications_apercu',
            'banques_création' => 'banques_creation',
            'banques_suppression' => 'banques_supprimer',
            'caisses_création' => 'caisses_creation',
            'encaissement_création' => 'encaissement_creation',
            'encaissement_suppression' => 'encaissement_supprimer',
            'decaissements_création' => 'decaissements_creation',
            'decaissements_suppression' => 'decaissements_supprimer',
            'versements_création' => 'versements_creation',
            'versements_suppression' => 'versements_supprimer',
            'retraits_création' => 'retraits_creation',
            'retraits_suppression' => 'retraits_supprimer',
        ];

        if (isset($directAliases[$name])) {
            return $directAliases[$name];
        }

        [$module, $action] = self::splitName($name);

        return $module . '_' . self::canonicalActionName($action);
    }

    public static function equivalentNames(?string $name): array
    {
        $canonical = self::canonicalName($name);
        $names = [$name, self::normalizeName($name), $canonical];

        $aliases = [
            'programmes_apercu' => [
                'programmes_apercu',
                'programme_apercu',
                'programme_appercu',
                'appercu_programm',
                'apercu_programm',
                'appercu_programme',
                'apercu_programme',
                'programm_apercu',
                'program_apercu',
            ],
            'programmes_pdf' => [
                'programmes_pdf',
                'programme_pdf',
                'voir_pdf_programme',
                'voir_programme_pdf',
                'pdf_programme',
            ],
            'programmes_creation' => [
                'programmes_creation',
                'programme_creation',
                'programme_création',
                'programme_creer',
                'programme_créer',
            ],
            'programmes_modification' => [
                'programmes_modification',
                'programme_modification',
                'programme_modifier',
            ],
            'programmes_supprimer' => [
                'programmes_supprimer',
                'programme_supprimer',
                'programme_suppression',
                'programmes_suppression',
            ],
            'enseignants_creation' => [
                'enseignants_creation',
                'enseignants_création',
            ],
            'enseignants_archiver_ou_reactiver' => [
                'enseignants_archiver_ou_reactiver',
                'enseignants_archiver_ou_réactiver',
                'enseignants_archiver ou réactiver',
            ],
        ];

        return array_values(array_unique(array_filter(array_merge($names, $aliases[$canonical] ?? []))));
    }

    public static function splitName(string $permissionName): array
    {
        $permissionName = self::normalizeName($permissionName);

        $compositeModules = [
            'assistant_ia',
            'classes_officielles',
            'status_controles',
            'annees_scolaires',
            'types_notes',
            'dossiers_eleves',
        ];

        foreach ($compositeModules as $prefix) {
            if ($permissionName === $prefix) {
                return [self::canonicalModuleName($prefix), 'acces'];
            }

            $prefixWithSeparator = $prefix . '_';
            if (str_starts_with($permissionName, $prefixWithSeparator)) {
                $action = substr($permissionName, strlen($prefixWithSeparator));
                return [self::canonicalModuleName($prefix), $action !== '' ? $action : 'acces'];
            }
        }

        $parts = explode('_', $permissionName, 2);

        if (count($parts) === 2 && $parts[0] !== '' && $parts[1] !== '') {
            return [self::canonicalModuleName($parts[0]), $parts[1]];
        }

        return ['autres', $permissionName];
    }

    public static function canonicalModuleName(string $module): string
    {
        $module = self::normalizeName($module);

        $aliases = [
            'inscription' => 'inscriptions',
            'planification' => 'planifications',
            'programme' => 'programmes',
            'programm' => 'programmes',
            'program' => 'programmes',
            'profile' => 'profiles',
        ];

        return $aliases[$module] ?? $module;
    }

    public static function canonicalActionName(string $action): string
    {
        $action = self::normalizeName($action);

        $aliases = [
            'appercu' => 'apercu',
            'aperçu' => 'apercu',
            'creation' => 'creation',
            'création' => 'creation',
            'création_de' => 'creation',
            'creer' => 'creation',
            'créer' => 'creation',
            'modif' => 'modification',
            'modifier' => 'modification',
            'modification' => 'modification',
            'supp' => 'supprimer',
            'supression' => 'supprimer',
            'suppression' => 'supprimer',
            'supprimer' => 'supprimer',
            'archiver_ou_réactiver' => 'archiver_ou_reactiver',
            'archiver_ou_reactiver' => 'archiver_ou_reactiver',
        ];

        return $aliases[$action] ?? $action;
    }

    public static function moduleDisplayLabel(string $module): string
    {
        $module = self::canonicalModuleName($module);

        if (isset(self::CATALOG[$module])) {
            return self::CATALOG[$module]['label'];
        }

        $labels = [
            'assistant_ia' => 'Assistant IA',
            'inscriptions' => 'Inscriptions',
            'planifications' => 'Planifications',
            'programmes' => 'Programmes',
            'finances_planifications' => 'Finances',
            'finances' => 'Finances',
            'profiles' => 'Profils',
            'annees_scolaires' => 'Années scolaires',
            'types_notes' => 'Types de notes',
            'status_controles' => 'Statuts de contrôle',
            'classes_officielles' => 'Classes officielles',
            'dossiers_eleves' => 'Dossiers élèves',
            'autres' => 'Autres',
        ];

        return $labels[$module] ?? ucwords(str_replace('_', ' ', $module));
    }

    public static function groupedByModule()
    {
        $permissions = self::query()
            ->orderBy('name')
            ->get();

        $grouped = [];

        foreach ($permissions->groupBy(fn ($permission) => self::canonicalName($permission->name)) as $canonicalName => $duplicates) {
            if (in_array($canonicalName, self::SANS_EFFET, true)) {
                continue;
            }
            $permission = $duplicates->sortBy('id')->first();
            $catalogEntry = self::catalogEntry($canonicalName);
            [$module, $action] = $catalogEntry
                ? [$catalogEntry['module'], $catalogEntry['label']]
                : self::splitName($canonicalName);
            $action = $catalogEntry ? $action : self::canonicalActionName($action);

            $grouped[$module] ??= [];
            $grouped[$module][] = (object) [
                'id' => $permission->id,
                'name' => $canonicalName,
                'module' => $module,
                'module_display' => self::moduleDisplayLabel($module),
                'action' => $action,
            ];
        }

        $ordered = [];
        foreach (array_keys(self::CATALOG) as $module) {
            if (isset($grouped[$module])) {
                $ordered[$module] = $grouped[$module];
                unset($grouped[$module]);
            }
        }
        ksort($grouped, SORT_NATURAL | SORT_FLAG_CASE);
        $grouped = $ordered + $grouped;

        // Ordre du catalogue (Voir, Créer, Modifier, Supprimer, Valider, puis
        // le reste) ; les permissions hors catalogue suivent, par libellé.
        $rang = array_flip(self::catalogNames());
        foreach ($grouped as $module => $items) {
            usort($items, fn ($a, $b) => [$rang[$a->name] ?? PHP_INT_MAX, $a->action] <=> [$rang[$b->name] ?? PHP_INT_MAX, $b->action]);
            $grouped[$module] = $items;
        }

        return $grouped;
    }

    public static function catalogNames(): array
    {
        return collect(self::CATALOG)
            ->flatMap(fn ($module) => array_keys($module['permissions']))
            ->values()
            ->all();
    }

    public static function catalogEntry(string $canonicalName): ?array
    {
        foreach (self::CATALOG as $module => $definition) {
            if (array_key_exists($canonicalName, $definition['permissions'])) {
                return [
                    'module' => $module,
                    'module_label' => $definition['label'],
                    'label' => $definition['permissions'][$canonicalName],
                ];
            }
        }

        return null;
    }
}
