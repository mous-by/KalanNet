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
            'Cliquez sur Mode Édition, au-dessus de la grille.',
            'Dans chaque case, jour par jour et heure par heure, choisissez la matière. L’enseignant de la matière se met tout seul ; vous pouvez le changer.',
            'Réglez l’heure de début et l’heure de fin du cours si besoin.',
            'Pour une récréation ou la pause de midi, choisissez sa durée entre deux heures de cours.',
            'La petite croix rouge d’une case enlève ce cours.',
            'Cliquez sur Enregistrer l’Emploi du Temps. Repassez en Mode Lecture pour le voir, puis imprimez-le ou téléchargez le PDF.',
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
];
