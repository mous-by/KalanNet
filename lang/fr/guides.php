<?php

// Explications lues à voix haute (bouton « Écouter l'explication ») sur les pages les moins évidentes.
// Une étape = une phrase courte : elle est surlignée pendant sa lecture.
return [
    'bouton' => 'Écouter l’explication',
    'titre_carte' => 'Explication pas à pas',
    'pause' => 'Pause',
    'reprendre' => 'Reprendre',
    'arreter' => 'Arrêter',
    'fermer' => 'Fermer',
    'voix' => 'Voix',
    'etape' => 'Étape',
    'sans_voix' => 'Ce navigateur ne sait pas lire à voix haute : suivez les étapes écrites ci-dessous.',
    'voix_absente' => 'Aucune voix dans cette langue n’est installée sur cet appareil : la lecture utilise une autre voix. Les étapes restent écrites ci-dessous.',

    'emargement_enseignant' => [
        'titre' => 'Faire mon émargement',
        'etapes' => [
            'Vous êtes sur la page Émargements, dans le menu Enseignants.',
            'Cliquez sur le bouton Nouvel émargement, en haut à droite.',
            'Votre nom est déjà rempli. Choisissez la classe, puis la matière que vous avez enseignée.',
            'Indiquez le nombre d’heures réellement faites.',
            'Choisissez la leçon du programme. Si elle n’existe pas, écrivez la leçon effectuée.',
            'Vérifiez le trimestre, l’année scolaire, la date et l’heure. Le chapitre est facultatif.',
            'Cliquez sur Enregistrer. Votre émargement apparaît dans la liste avec le statut En attente.',
            'Il compte dans vos heures seulement après sa validation par l’administration.',
        ],
    ],
    'emargement_pour_enseignant' => [
        'titre' => 'Faire l’émargement d’un enseignant',
        'etapes' => [
            'Vous êtes sur la page Émargements, dans le menu Enseignants.',
            'Cliquez sur le bouton Nouvel émargement, en haut à droite. Si le bouton est grisé, il faut d’abord attribuer des matières aux enseignants, dans la fiche de la classe.',
            'En haut de la fenêtre, cochez le type de contrat, CDI, CDD ou VCT, pour réduire la liste des enseignants.',
            'Choisissez l’enseignant, puis la classe et la matière qu’il a enseignées.',
            'Indiquez le nombre d’heures réellement faites. Pour un vacataire, ces heures servent au calcul de sa paie.',
            'Choisissez la leçon du programme, ou écrivez la leçon effectuée.',
            'Vérifiez le trimestre, l’année scolaire, la date et l’heure, puis cliquez sur Enregistrer.',
            'L’émargement est d’abord En attente. Celui qui a la permission de valider clique ensuite sur le bouton Valider de la ligne.',
            'Un émargement validé ne peut plus être modifié.',
        ],
    ],

    'comptes' => [
        'titre' => 'Donner un compte à un enseignant ou à un parent',
        'etapes' => [
            'La personne doit d’abord avoir sa fiche : l’enseignant dans Enseignants, le parent dans Parents d’élèves, avec un e-mail ou un téléphone.',
            'Ici, dans Configuration, Utilisateurs, cliquez sur le bouton Ajouter.',
            'En haut du formulaire, cochez le type : Enseignant ou Parent. Le formulaire change selon votre choix.',
            'Choisissez la personne dans la liste. Son e-mail et son téléphone se remplissent tout seuls depuis sa fiche.',
            'Cliquez sur Envoyer. Un mot de passe temporaire s’affiche une seule fois : notez-le et donnez-le à la personne en main propre.',
            'Il est valable 72 heures. À sa première connexion, la personne choisit son propre mot de passe.',
            'Vous arrivez ensuite sur ses permissions : les permissions de base sont déjà données, vous pouvez en ajouter.',
            'Les onglets Enseignants et Parents de cette page listent les comptes déjà créés.',
        ],
    ],
    'compte_enseignant' => [
        'titre' => 'Créer le compte d’un enseignant',
        'etapes' => [
            'Le type Enseignant est coché : le compte sera relié à la fiche d’un enseignant.',
            'Dans la liste Enseignant, choisissez la personne. Si elle n’y est pas, créez d’abord sa fiche dans Enseignants, Ajouter Enseignant.',
            'Son e-mail et son téléphone viennent de sa fiche. Corrigez la fiche si l’un des deux est faux.',
            'Cliquez sur Envoyer. Notez le mot de passe temporaire affiché et donnez-le à l’enseignant. Il est valable 72 heures.',
            'À sa première connexion, l’enseignant choisit son propre mot de passe. Il pourra faire son émargement et saisir ses notes si vous lui en donnez la permission.',
        ],
    ],
    'compte_parent' => [
        'titre' => 'Créer le compte d’un parent',
        'etapes' => [
            'Le type Parent est coché : le compte sera relié à la fiche d’un parent d’élève.',
            'Dans la liste Parents, choisissez la personne. Si elle n’y est pas, créez d’abord sa fiche dans Élèves et Parents, Parents d’élèves.',
            'Son e-mail et son téléphone viennent de sa fiche.',
            'Cliquez sur Envoyer. Notez le mot de passe temporaire affiché et donnez-le au parent. Il est valable 72 heures.',
            'Avec ce compte, le parent suit ses enfants : notes, bulletins publiés, absences et paiements.',
        ],
    ],
    'compte_administrateur' => [
        'titre' => 'Créer un compte de l’administration',
        'etapes' => [
            'Le type Administrateurs est coché : pour le directeur, le comptable, le surveillant, et les autres membres de l’administration.',
            'Remplissez le nom et prénom, l’e-mail, le contact, le genre et la fonction.',
            'Choisissez le droit. Un Gestionnaire ne voit que les ordres d’enseignement que vous cochez.',
            'Cliquez sur Envoyer. Notez le mot de passe temporaire et donnez-le à la personne. Il est valable 72 heures.',
            'Pour donner un compte à un enseignant ou à un parent, cochez plutôt Enseignant ou Parent en haut du formulaire.',
        ],
    ],

    'emploi_du_temps' => [
        'titre' => 'Faire l’emploi du temps d’une classe',
        'etapes' => [
            'Avant tout, la classe doit avoir ses matières et leurs enseignants : cela se fait dans la fiche de la classe, menu Classes, Modifier.',
            'Ici, dans Pédagogie, Emploi du temps, choisissez la classe et l’année scolaire.',
            'Cliquez sur « Modifier l’emploi du temps », au-dessus de la grille.',
            'Dans chaque case, jour par jour et heure par heure, choisissez la matière. L’enseignant de la matière se met tout seul ; vous pouvez le changer.',
            'Réglez l’heure de début et l’heure de fin du cours si besoin.',
            'Pour une récréation ou la pause de midi, choisissez sa durée entre deux heures de cours.',
            'La petite croix rouge d’une case enlève ce cours.',
            'Cliquez sur Enregistrer l’Emploi du Temps. Cliquez sur « Voir / Imprimer » pour le voir, puis imprimez-le ou téléchargez le PDF.',
            'Les enseignants retrouvent ensuite leur emploi du temps individuel, et l’émargement leur propose le cours du jour.',
        ],
    ],

    'notes' => [
        'titre' => 'Enregistrer des notes',
        'etapes' => [
            'Vous êtes dans Contrôles et Évaluations, Notes et Évaluations.',
            'Première façon : cliquez sur Préparer une évaluation. Choisissez la date, le libellé, la classe, la matière, l’année, le type de note et la période.',
            'Cliquez sur Créer la fiche d’évaluation. Dans la liste, cliquez ensuite sur Saisir les notes de cette évaluation.',
            'Tapez la note de chaque élève, puis cliquez sur Enregistrer les notes.',
            'Deuxième façon, plus rapide pour recopier des fiches papier : cliquez sur Saisie rapide des notes.',
            'Choisissez la classe, l’année, ce que vous saisissez et la période, puis tapez les notes matière par matière. La touche Entrée passe à l’élève suivant.',
            'Dans les deux cas, les notes doivent être validées : cliquez sur Valider dans la liste. Les notes en attente ne sortent pas sur les bulletins.',
        ],
    ],
    'notes_saisie' => [
        'titre' => 'Saisir les notes de cette évaluation',
        'etapes' => [
            'La fiche de l’évaluation est rappelée en haut : classe, matière, type de note et période.',
            'Tapez la note de chaque élève dans la colonne Note. Le maximum est indiqué dans le titre de la colonne.',
            'Cliquez sur Enregistrer les notes, en bas de la page.',
            'Si un message dit Validation en attente, les notes ne sortiront sur les bulletins qu’après leur validation, dans la liste des évaluations.',
        ],
    ],

    'bulletins' => [
        'titre' => 'Générer les bulletins',
        'etapes' => [
            'Avant tout, les notes de la période doivent être enregistrées et validées, dans Notes et Évaluations.',
            'Ici, dans Générer Bulletins, cliquez sur Générer, sur la ligne de la classe.',
            'Choisissez l’année scolaire et la période. Pour une composition mensuelle, choisissez le mode Composition mensuelle et le mois.',
            'Choisissez le modèle de bulletin. Le choix est retenu pour cette classe.',
            'La liste des élèves apparaît. Cochez les élèves à imprimer et cliquez sur Imprimer la sélection, ou cliquez sur Toute la classe.',
            'Le fichier PDF des bulletins s’ouvre : imprimez-le ou enregistrez-le.',
            'Cliquez sur Publier pour que les parents voient les bulletins dans leur compte.',
            'S’il n’y a aucun bulletin, un message indique combien de notes attendent encore leur validation.',
        ],
    ],

    // Guides affichés tout seuls en haut de la page qui porte ce nom de route (« page_ » + route, points en « _ ») ;
    // une variante « _supadmin » (droit du compte en minuscules) remplace le guide pour ce type de compte.
    'page_inscriptions_create' => [
        'titre' => 'Inscrire un élève',
        'etapes' => [
            'Vous êtes sur l’onglet Inscription individuelle. Les deux autres onglets servent à inscrire une classe entière depuis Excel, et à réinscrire les élèves d’une année à l’autre.',
            'Remplissez le prénom, le nom et le genre de l’élève. Les champs marqués d’une étoile sont obligatoires.',
            'Ajoutez si possible la date et le lieu de naissance, l’adresse et le matricule.',
            'Choisissez la classe et l’année scolaire. La formule de paiement de cette classe s’affiche alors : choisissez-la.',
            'Si l’élève est un cas social, cochez la case et indiquez la nature du cas et le frais de l’année : ce montant remplace celui de la formule.',
            'Si le parent a déjà une fiche, choisissez-le dans la liste et indiquez le lien de parenté. Sinon, laissez Aucun rattachement maintenant.',
            'Ajoutez la photo si vous l’avez, puis cliquez sur Valider l’inscription.',
        ],
    ],
    'page_inscriptions_group_create' => [
        'titre' => 'Inscrire toute une classe depuis Excel',
        'etapes' => [
            'Cliquez d’abord sur Télécharger le modèle Excel, à droite.',
            'Remplissez une ligne par élève : prénom, nom et genre au minimum. Pour un élève subventionné par l’État, mettez Oui dans sa colonne.',
            'Revenez ici et choisissez le fichier rempli.',
            'Choisissez la classe et l’année scolaire, puis la formule de paiement. Si aucune formule n’existe, créez-la d’abord dans Finances, Formule de paiement.',
            'Vérifiez la date d’inscription, puis cliquez sur Importer et inscrire.',
            'Les élèves inscrits apparaissent ensuite dans la liste des élèves de la classe.',
        ],
    ],
    'page_inscriptions_reinscription' => [
        'titre' => 'Réinscrire les élèves pour la nouvelle année',
        'etapes' => [
            'Choisissez la classe actuelle et l’année actuelle des élèves.',
            'Choisissez l’année cible, c’est-à-dire la nouvelle année scolaire.',
            'La classe des élèves qui passent est trouvée toute seule si possible. Vous pouvez aussi la choisir.',
            'Cliquez sur Préparer la liste. Pour chaque élève, KalanNet propose une décision selon ses moyennes : passe, redouble, ou sort.',
            'Vérifiez chaque ligne. Changez la décision finale ou la classe finale si besoin, et ajoutez une observation.',
            'Cochez les élèves à réinscrire, puis cliquez sur Valider les élèves cochés.',
        ],
    ],
    'page_eleves_index' => [
        'titre' => 'Trouver et gérer un élève',
        'etapes' => [
            'Choisissez la classe et l’année scolaire, ou tapez le nom ou le matricule dans Recherche, puis cliquez sur Rechercher.',
            'La liste affiche les élèves avec leur photo, leur matricule et leur date d’inscription.',
            'Au bout de la ligne, le menu à trois points permet de modifier la fiche de l’élève.',
            'Transférer sert quand l’élève part dans une autre école : vous indiquez son travail et sa conduite pour le certificat de transfert.',
            'Retirer de la liste active enlève l’élève des listes sans effacer son historique.',
        ],
    ],
    'page_classes_index' => [
        'titre' => 'Les classes de l’école',
        'etapes' => [
            'La liste montre les classes de l’année en cours. Changez l’année en haut pour voir les autres années, ou choisissez Toutes les années.',
            'Tapez dans la case de recherche pour réduire la liste tout de suite : nom de la classe, filière, cycle ou promotion.',
            'Pour la formation modulaire, les listes Cycle, Filière et Promotion se combinent avec la recherche.',
            'L’effectif indique le nombre d’élèves de la classe pour l’année choisie.',
            'Le menu à trois points, au bout de la ligne, ouvre la classe, la modifie, prépare son emploi du temps ou ses bulletins.',
            'Pour une classe modulaire, ce menu ouvre Modules et notes.',
        ],
    ],
    'page_finances_paiements' => [
        'titre' => 'Encaisser la scolarité',
        'etapes' => [
            'Une caisse doit être active avant tout encaissement. Sinon, ouvrez d’abord Finances, Caisse.',
            'Choisissez la classe, l’année et la période. La liste des élèves à payer s’affiche toute seule.',
            'Les onglets du haut filtrent par type de paiement : mensuel, trimestriel, annuel, par tranche, ou coopérative pour une école publique.',
            'Choisissez le mode de règlement : espèces, mobile money, chèque ou virement.',
            'Tapez le montant reçu sur la ligne de l’élève : la case se coche toute seule. Vous pouvez chercher un élève par son nom.',
            'Cliquez sur Valider les paiements. Une fenêtre récapitule les montants : vérifiez, puis cliquez sur Oui, enregistrer.',
            'Le reçu peut ensuite être imprimé ou envoyé au parent.',
        ],
    ],
    'page_finances_caisse' => [
        'titre' => 'La caisse de l’école',
        'etapes' => [
            'En haut, vous voyez le solde initial et le solde actuel de la caisse active.',
            'S’il n’y a aucune caisse active, créez-en une : donnez un libellé, le montant initial, et cochez Active.',
            'Entrée caisse enregistre une somme reçue en dehors de la scolarité, par exemple un don ou une vente.',
            'Sortie caisse enregistre une somme qui sort de la caisse.',
            'Pour chaque opération, choisissez l’année scolaire, la date, le motif et le montant, puis envoyez.',
            'Le journal des mouvements, en bas, liste toutes les entrées et sorties avec leur statut.',
        ],
    ],
    'page_finances_depenses' => [
        'titre' => 'Enregistrer une dépense',
        'etapes' => [
            'Les dépenses sortent de la caisse active, dont le solde actuel est affiché en haut.',
            'Cliquez sur Nouvelle dépense, indiquez le motif et le montant, puis enregistrez.',
            'La dépense est d’abord En attente. Elle est retirée de la caisse une fois validée par celui qui en a la permission.',
            'La liste indique qui a demandé et qui a validé chaque dépense.',
        ],
    ],
    'page_enseignants_presences' => [
        'titre' => 'Suivre les présences des enseignants',
        'etapes' => [
            'Filtrez par enseignant, par période ou par statut : En attente ou Validé.',
            'Chaque ligne montre les leçons faites et le nombre d’heures.',
            'Validez les présences contrôlées avec le bouton de la ligne : seules les heures validées comptent pour la paie.',
        ],
    ],
    'page_enseignants_salaires' => [
        'titre' => 'Payer les enseignants',
        'etapes' => [
            'En haut, quatre cases résument la période : le nombre d’enseignants, ce qui est à payer, ce qui est déjà versé, et le reste.',
            'Choisissez le mois, l’année, la base de calcul, et si besoin un seul enseignant. La liste se met à jour toute seule.',
            'La base Émargements calcule la paie des vacataires d’après les heures validées.',
            'Dans Paiement groupé des arriérés, indiquez la date du paiement.',
            'Sur chaque ligne, vérifiez le salaire du mois, ce qui est déjà payé et le reste, puis tapez le montant à payer maintenant.',
            'Enregistrez : le montant sort de la caisse, et la fiche de paie peut être imprimée en PDF.',
        ],
    ],
    'page_abonnements_index' => [
        'titre' => 'Payer l’abonnement de l’école',
        'etapes' => [
            'En haut, l’état de l’abonnement indique jusqu’à quand votre école est couverte.',
            'Dans Soumettre un paiement, choisissez la formule. Le montant à payer s’affiche.',
            'Faites le dépôt sur l’un des numéros indiqués, par Orange Money, Moov ou un autre canal proposé.',
            'Choisissez le canal utilisé et, si vous l’avez, la référence du transfert.',
            'Prenez en photo le reçu ou la capture du transfert, avec le bouton Capturer, ou choisissez l’image.',
            'Envoyez. Votre abonnement s’active dès la confirmation du dépôt, et vous recevez votre reçu par notification et par e-mail.',
            'Mes reçus de paiement et l’historique de vos demandes sont plus bas sur cette page.',
        ],
    ],
    'page_abonnements_index_supadmin' => [
        'titre' => 'Valider les paiements des écoles',
        'etapes' => [
            'Les demandes à valider listent les preuves de paiement envoyées par les écoles. Filtrez sur En attente.',
            'Ouvrez la preuve et comparez-la avec le dépôt réellement reçu sur votre compte.',
            'Si le dépôt est bien arrivé, cliquez sur Valider : l’abonnement de l’école est prolongé et son reçu lui est envoyé tout seul.',
            'Sinon, cliquez sur Rejeter, en indiquant si besoin le motif.',
            'Plus bas, vous réglez les formules et leurs prix, les frais d’adhésion des nouvelles écoles et les canaux de dépôt.',
        ],
    ],
    'page_modulaire_index' => [
        'titre' => 'La formation modulaire',
        'etapes' => [
            'Cette page liste les classes de la formation modulaire, c’est-à-dire les cohortes, par cycle, filière et promotion.',
            'Cliquez sur une cohorte pour voir ses modules, saisir les notes et sortir les documents.',
            'En haut, Frais de correction donne ce qui revient à chaque enseignant correcteur.',
            'Anciens apprenants garde les diplômés, et Tableaux du rapport prépare les tableaux du rapport de rentrée.',
            'Les cycles, filières, modules et cohortes se créent dans Configuration, Formation modulaire.',
        ],
    ],
    'page_modulaire_classe' => [
        'titre' => 'Une cohorte : modules, notes et documents',
        'etapes' => [
            'La liste montre les modules évalués de la cohorte, avec leur session et leur état. Tapez dans la recherche pour retrouver un module.',
            'Cliquez sur Notes, au bout d’un module, pour saisir ou corriger les notes de ce module.',
            'Formateurs des modules, en haut, permet de donner un enseignant à chaque module : il devient le correcteur.',
            'Plus bas, choisissez un document, par exemple le relevé individuel ou le certificat de fréquentation, choisissez l’apprenant, puis cliquez sur Ouvrir le document.',
            'Si un apprenant quitte l’établissement : dans la liste des élèves de la cohorte, menu à trois points de sa ligne, Transférer. Il sort des notes et des rapports, et ses notes restent gardées.',
            'En fin de cycle, ajoutez les diplômés aux anciens apprenants.',
        ],
    ],
    'page_modulaire_saisie' => [
        'titre' => 'Saisir les notes d’un module',
        'etapes' => [
            'Vérifiez en haut la session, la date de la session et le correcteur.',
            'Tapez la note de chaque apprenant. Elle s’enregistre toute seule, et le curseur passe à l’apprenant suivant dès que la note est complète.',
            'Un apprenant absent : cochez Abs. sur sa ligne. Il est noté zéro.',
            'Pour retirer une note saisie par erreur, videz simplement la case : la note est retirée à l’enregistrement.',
            'Quand toutes les notes sont saisies, cliquez sur Arrêter la session. Les convoqués sans note sont notés absents, et les frais de correction sont comptés.',
            'Après l’arrêt, une note ne change qu’avec un motif, et chaque modification est tracée.',
        ],
    ],
    'page_modulaire_frais' => [
        'titre' => 'Les frais de correction des enseignants',
        'etapes' => [
            'Choisissez le mois et l’année, puis cliquez sur Afficher.',
            'Chaque enseignant a son bloc : les modules corrigés, le nombre de copies, ce qui lui est dû, ce qui est payé et le reste.',
            'Pour un seul enseignant, choisissez son nom dans la liste Tous les enseignants.',
            'Fiche PDF sort la fiche de l’enseignant, avec les signatures. État en PDF sort l’état de tous les enseignants du mois.',
            'Payer enregistre un versement : le montant sort de la caisse, et on peut payer en plusieurs fois.',
            'Un encadré orange signale les sessions arrêtées sans correcteur : cliquez sur le module pour choisir le correcteur.',
        ],
    ],
    'page_configuration_modulaire' => [
        'titre' => 'Configurer la formation modulaire',
        'etapes' => [
            'Commencez par l’onglet Cycles : par exemple BT et CAP, avec leur durée normale et leur durée maximale.',
            'Dans Filières et modules, créez les filières et leurs modules, ou chargez un référentiel de modules depuis l’onglet Référentiel.',
            'Dans l’onglet Classes, créez les cohortes : un cycle, une filière, une promotion, et un groupe si besoin.',
            'Dans Calcul et frais, réglez la note retenue, la moyenne et le tarif des frais de correction.',
            'Indiquez aussi le titre et le nom du Directeur des études, imprimés sous sa signature.',
        ],
    ],
];
