@php
    $user = Auth::user();
    if (!$user) return;
    // Le referentiel "classes officielles"/"programme officiel" est le
    // curriculum publie par le ministere malien : sans objet pour une
    // Ecole de Sante (filiere/annee) et pour les ecoles des autres pays
    // (aucun referentiel gouvernemental modelise dans l'appli pour eux).
    $showOfficialPrograms = $user->droit === 'SupAdmin'
        || (($user->ecole->typeEcole ?? null) !== 'École de Santé' && \App\Support\ExamenNational::estMali($user->ecole));
    $canOpenConfiguration = $user->droit === 'SupAdmin' || $user->userHasAnyPermission([
        'ecoles_apercu',
        'academies_apercu',
        'dcap_apercu',
        'annees_scolaires_apercu',
        'types_notes_apercu',
        'classes_officielles_apercu',
        'status_controles_apercu',
        'administrateur_tabsConfig',
        'enseignants_tabsConfig',
        'parents_tabsConfig',
        'utilisateurs_apercu',
        'utilisateurs_creation',
        'utilisateurs_modification',
        'utilisateurs_supprimer',
        'dae_permission',
        'dcap_permission',
        'permissions_apercu',
        'permission_voir',
        'permissions_assigner',
        'permission_assigner',
    ]);
    $financeMenuPermissions = [
        'finances_planifications_apercu',
        'paiements_apercu',
        'paiements_faire',
        'subventions_etat_apercu',
        'historique_paiement_apercu',
        'caisses_apercu',
        'decaissements_apercu',
        'banques_apercu',
        'versements_apercu',
        'retraits_apercu',
    ];
    $canOpenFinance = $user->droit === 'SupAdmin' || $user->userHasAnyPermission($financeMenuPermissions);
    // Licence à vie (offre ACHAT) : l'école n'a pas à gérer d'abonnement => on masque le menu (sauf SupAdmin).
    $hasLifetimeSubscription = $user->droit !== 'SupAdmin'
        && session('idEcole')
        && \App\Support\SchemaExiste::table('abonnements')
        && \App\Models\Abonnement::where('ecole_id', session('idEcole'))->where('statut', 'actif')->whereNull('fin_at')->exists();
    // Même règle que la page Abonnements (AbonnementController::canManageAbonnements) : l'Admin et le Gestionnaire y
    // ont accès par leur rôle, sans permission cochée. Le lien est donc toujours là, pour payer d'avance (premier
    // paiement avec l'adhésion, renouvellement), et pas seulement quand l'abonnement arrive à son terme.
    $canOpenSubscriptions = (in_array($user->droit, ['SupAdmin', 'Admin', 'Gestionnaire'], true)
            || $user->userHasAnyPermission(['abonnements_apercu', 'abonnements_paiement', 'abonnements_configuration', 'abonnements_validation']))
        && !$hasLifetimeSubscription;
    $studentsParentsMenuPermissions = [
        'eleves_apercu',
        'eleves_dossier',
        'dossiers_eleves_apercu',
        'parents_apercu',
        'inscriptions_apercu',
        'inscriptions_inscrire',
        'reinscriptions_apercu',
        'inscriptions_reinscrire',
    ];
    $canOpenStudentsParents = $user->droit !== 'parent' && ($user->droit === 'SupAdmin' || $user->userHasAnyPermission($studentsParentsMenuPermissions));
    $teacherMenuPermissions = [
        'enseignants_apercu',
        'comptes_enseignants_valider',
        'enseignants_creation',
        'enseignants_création',
        'emargement_faire',
        'presence_apercu',
        'emargement_paiement enseignant',
        'presence_paiement enseignant',
        'emargement_etat de payement',
        'presence_etat de payement',
        'paiements_faire',
    ];
    $canOpenTeachers = $user->droit === 'SupAdmin' || $user->userHasAnyPermission($teacherMenuPermissions);
    $canOpenAnnouncements = $user->droit === 'SupAdmin' || $user->userHasAnyPermission(['annonces_apercu', 'annonces_creation', 'annonces_supprimer']);
    $canViewEvaluations = $user->droit === 'SupAdmin' || $user->userHasPermission('evaluation_apercu');
    $canViewNationalResults = $user->droit === 'SupAdmin' || $user->userHasAnyPermission([
        'resultats_nationaux_apercu',
        'resultats nationaux_apercu',
        'resultats_def_terminal_apercu',
        'reinscriptions_apercu',
        'inscriptions_reinscrire',
    ]);
    $canGenerateBulletins = $user->droit === 'SupAdmin' || $user->userHasAnyPermission([
        'bulletins_apercu',
        'bulletins_generation',
        'bulletins_génération',
        'bulletins_pdf',
        'bulletins_impression',
        'bulletins_publication',
        'generer_bulletins',
        'générer_bulletins',
    ]);
    // Ce qui ne concerne pas l'école (formation modulaire, École de Santé, hors Mali) : règles de ProfilEcole,
    // les mêmes que le verrou des routes.
    $sansObjet = fn (string $f) => \App\Support\ProfilEcole::exclut($f, $user);
    $showOfficialPrograms = $showOfficialPrograms && !$sansObjet('programmes');
    $canViewEvaluations = $canViewEvaluations && !$sansObjet('evaluations');
    $canViewNationalResults = $canViewNationalResults && !$sansObjet('resultats_nationaux');
    $canGenerateBulletins = $canGenerateBulletins && !$sansObjet('bulletins');
    $canAppelEpreuve = !$sansObjet('appels_epreuves') && $user->userHasAnyPermission(['controle_apercu', 'controle_creation', 'controle_création']);
    $canOpenEvaluationsMenu = $canViewEvaluations
        || $canViewNationalResults
        || $canGenerateBulletins
        || $canAppelEpreuve;
@endphp

<!--start sidebar -->
<aside class="sidebar-wrapper" data-simplebar="true">
    <div class="sidebar-header">
        {{-- <div>
            <img src="{{ asset('assets/images/logo_gsco1.png') }}" class="logo-icon" alt="logo icon">
        </div> --}}
        <div>
            <h4 class="logo-text fw-bold mb-0" style="font-family: 'Arial Black', Impact, sans-serif; letter-spacing: 2px; text-transform: uppercase; text-shadow: 1px 1px 0 rgba(0,0,0,0.3), 2px 2px 0 rgba(0,0,0,0.2), 3px 3px 0 rgba(0,0,0,0.1), 4px 4px 4px rgba(0,0,0,0.4);"><span style="color:#4ade80;">KAL</span><span style="color:#facc15;">AN</span><span style="color:#f87171;">NET</span></h4>
        </div>
        <div class="toggle-icon ms-auto" style="color: var(--text-on-accent) !important;"><i class="bi bi-list"></i></div>
    </div>
    <!--navigation-->
    <ul class="metismenu" id="menu">
        <li>
            <a href="{{ route('dashboard') }}">
                <div class="parent-icon"><i class="bi bi-house-fill"></i></div>
                <div class="menu-title">{{ __('messages.menu.dashboard') }}</div>
            </a>
        </li>

        @if ($user->droit === 'revendeur')
        <li>
            <a href="{{ route('revendeur.dashboard') }}">
                <div class="parent-icon"><i class="bi bi-building-fill"></i></div>
                <div class="menu-title">Mes écoles</div>
            </a>
        </li>
        <li>
            <a href="{{ route('revendeur.tarifs') }}">
                <div class="parent-icon"><i class="bi bi-tags-fill"></i></div>
                <div class="menu-title">Mes tarifs</div>
            </a>
        </li>
        @endif

        {{-- DAE / DCAP : uniquement leur espace de supervision (lecture). --}}
        @if (in_array($user->droit, ['DAE', 'DCAP'], true))
            <li class="menu-label">{{ $user->droit === 'DAE' ? 'Académie' : 'CAP' }}</li>
            <li>
                <a href="{{ route('territoire.effectifs') }}">
                    <div class="parent-icon"><i class="bi bi-people-fill"></i></div>
                    <div class="menu-title">Effectifs</div>
                </a>
            </li>
            @if($user->droit === 'DAE')
            <li>
                <a href="{{ route('territoire.rapports-succincts') }}">
                    <div class="parent-icon"><i class="bi bi-file-earmark-text"></i></div>
                    <div class="menu-title">Rapports succincts</div>
                </a>
            </li>
            <li>
                <a href="{{ route('territoire.rapports-secondaire') }}">
                    <div class="parent-icon"><i class="bi bi-clipboard-data"></i></div>
                    <div class="menu-title">Rapports de rentrée et de fin d'année</div>
                </a>
            </li>
            <li>
                <a href="{{ route('territoire.cahiers-bord') }}">
                    <div class="parent-icon"><i class="bi bi-journal-bookmark"></i></div>
                    <div class="menu-title">Cahiers de bord</div>
                </a>
            </li>
            <li>
                <a href="{{ route('territoire.listes-modulaires') }}">
                    <div class="parent-icon"><i class="bi bi-mortarboard"></i></div>
                    <div class="menu-title">Listes de la formation modulaire</div>
                </a>
            </li>
            @endif
            @if($user->droit === 'DCAP')
            <li>
                <a href="{{ route('territoire.rapports-succincts') }}">
                    <div class="parent-icon"><i class="bi bi-file-earmark-text"></i></div>
                    <div class="menu-title">Rapports succincts</div>
                </a>
            </li>
            <li>
                <a href="{{ route('territoire.cahiers-bord') }}">
                    <div class="parent-icon"><i class="bi bi-journal-bookmark"></i></div>
                    <div class="menu-title">Cahiers de bord</div>
                </a>
            </li>
            <li>
                <a href="{{ route('territoire.propositions-passage') }}">
                    <div class="parent-icon"><i class="bi bi-list-check"></i></div>
                    <div class="menu-title">Propositions de passage</div>
                </a>
            </li>
            @endif
            @if(\App\Http\Controllers\EvaluationCommuneController::autorise($user))
            <li>
                <a href="{{ route('territoire.evaluations.index') }}">
                    <div class="parent-icon"><i class="bi bi-journal-check"></i></div>
                    <div class="menu-title">Évaluations communes</div>
                </a>
            </li>
            @endif
            <li>
                <a href="{{ route('territoire.annonces.index') }}">
                    <div class="parent-icon"><i class="bi bi-megaphone-fill"></i></div>
                    <div class="menu-title">Annonces</div>
                </a>
            </li>
        @else
        <li class="menu-label">{{ __('messages.menu.pedagogy') }}</li>
        
        @if ($canOpenStudentsParents)
        <li>
            <a href="javascript:;" class="has-arrow">
                <div class="parent-icon"><i class="bi bi-people-fill"></i></div>
                <div class="menu-title">{{ __('messages.menu.students_parents') }}</div>
            </a>
            <ul>
                @if ($user->droit === 'SupAdmin' || $user->userHasPermission('eleves_apercu'))
                <li><a href="{{ route('eleves.index') }}"><i class="bi bi-circle"></i>{{ __('messages.menu.students_list') }}</a></li>
                @endif
                @if ($user->droit === 'SupAdmin' || $user->userHasAnyPermission(['eleves_dossier', 'dossiers_eleves_apercu']))
                <li><a href="{{ route('eleves.dossiers') }}"><i class="bi bi-circle"></i>{{ __('messages.menu.student_files') }}</a></li>
                @endif
                @if ($user->droit === 'SupAdmin' || $user->userHasAnyPermission(['eleves_dossier', 'dossiers_eleves_apercu']))
                <li><a href="{{ route('eleves.cartes') }}"><i class="bi bi-circle"></i>{{ __('messages.menu.student_cards') }}</a></li>
                @unless(\App\Support\ProfilEcole::exclut(\App\Support\ProfilEcole::FOURNITURES, $user))
                <li><a href="{{ route('fournitures.classe') }}"><i class="bi bi-circle"></i>Remise des fournitures</a></li>
                @endunless
                @endif
                @if ($user->droit === 'SupAdmin' || $user->userHasPermission('parents_apercu'))
                <li><a href="{{ route('pedagogie.parents') }}"><i class="bi bi-circle"></i>{{ __('messages.menu.student_parents') }}</a></li>
                @endif
                @if ($user->droit === 'SupAdmin' || $user->userHasAnyPermission(['inscriptions_apercu', 'inscriptions_inscrire']))
                <li><a href="{{ route('inscriptions.create') }}"><i class="bi bi-circle"></i>{{ __('messages.menu.registrations') }}</a></li>
                <li><a href="{{ route('inscriptions.group.create') }}"><i class="bi bi-circle"></i>{{ __('messages.menu.group_registration') }}</a></li>
                @endif
                @if ($user->droit === 'SupAdmin' || $user->userHasAnyPermission(['reinscriptions_apercu', 'inscriptions_reinscrire']))
                <li><a href="{{ route('inscriptions.reinscription') }}"><i class="bi bi-circle"></i>{{ __('messages.menu.re_registration') }}</a></li>
                @endif
            </ul>
        </li>
        @endif

        @if ($canOpenTeachers)
        <li>
            <a href="javascript:;" class="has-arrow">
                <div class="parent-icon"><i class="bi bi-person-badge-fill"></i></div>
                <div class="menu-title">{{ __('messages.menu.teachers') }}</div>
            </a>
            <ul>
                @if ($user->droit === 'SupAdmin' || $user->userHasPermission('enseignants_apercu'))
                    <li><a href="{{ route('enseignants.index') }}"><i class="bi bi-circle"></i>{{ __('messages.menu.teachers_list') }}</a></li>
                @endif
                @if ($user->droit === 'SupAdmin' || $user->userHasAnyPermission(['enseignants_creation', 'enseignants_création']))
                    <li><a href="{{ route('enseignants.create') }}"><i class="bi bi-circle"></i>{{ __('messages.menu.add_teacher') }}</a></li>
                @endif
                @if (\App\Services\Enseignants\ComptesEnseignants::peutValider($user) && (session('idEcole') ?: $user->idEcole))
                    @php $demandesComptes = app(\App\Services\Enseignants\ComptesEnseignants::class)->nombreEnAttente((int) (session('idEcole') ?: $user->idEcole)); @endphp
                    <li><a href="{{ route('comptes-enseignants.index') }}"><i class="bi bi-circle"></i>Comptes des enseignants @if($demandesComptes)<span class="badge bg-warning text-dark ms-1">{{ $demandesComptes }}</span>@endif</a></li>
                @endif
                @if (($user->droit === 'SupAdmin' || $user->userHasPermission('emargement_faire')) && !$sansObjet('emargements'))
                    <li><a href="{{ route('enseignants.emargements') }}"><i class="bi bi-circle"></i>{{ __('messages.menu.emargements') }}</a></li>
                @endif
                {{-- Supérieur : séances de cours (CM, TD, TP) et service des enseignants, à la place des émargements. --}}
                @if (session('idEcole') && $sansObjet('emargements') && \App\Support\Universite\Acces::peutSaisirSeances($user))
                    <li><a href="{{ route('universite.seances') }}"><i class="bi bi-circle"></i>Séances de cours</a></li>
                    <li><a href="{{ route('universite.enseignants') }}"><i class="bi bi-circle"></i>Service et grades</a></li>
                @endif
                @if (($user->droit === 'SupAdmin' || $user->userHasPermission('presence_apercu')) && !$sansObjet('presences'))
                    <li><a href="{{ route('enseignants.presences') }}"><i class="bi bi-circle"></i>{{ __('messages.menu.attendance_book') }}</a></li>
                @endif
                @if (in_array($user->droit, ['SupAdmin', 'Admin', 'Gestionnaire'], true) && ($user->droit === 'SupAdmin' || $user->userHasPermission('enseignants_apercu')) && \App\Support\Modulaire\CarriereEnseignant::ecoleCourante($user))
                    <li><a href="{{ route('enseignants.heures-sup') }}"><i class="bi bi-circle"></i>Heures supplémentaires</a></li>
                @endif
                @if ($user->droit === 'SupAdmin' || $user->userHasAnyPermission(['emargement_paiement enseignant', 'presence_paiement enseignant', 'paiements_faire']))
                    <li><a href="{{ route('enseignants.salaires') }}"><i class="bi bi-circle"></i>{{ __('messages.menu.salaries') }}</a></li>
                @endif
                @if ($user->droit === 'SupAdmin' || $user->userHasAnyPermission(['emargement_etat de payement', 'presence_etat de payement', 'emargement_etat_de_payement', 'presence_etat_de_payement', 'paiements_faire']))
                    <li><a href="{{ route('enseignants.salaires.etat') }}"><i class="bi bi-circle"></i>{{ __('messages.menu.payment_status') }}</a></li>
                @endif
            </ul>
        </li>
        @endif

        @if ($user->droit === 'enseignant' || $user->userHasPermission('classes_apercu') || $user->userHasPermission('enseignants_emploi') || $user->userHasPermission('planning_apercu') || $user->userHasAnyPermission(['programmes_apercu', 'programme_apercu', 'appercu_programm', 'programmes_pdf', 'voir_pdf_programme', 'programmes_creation', 'programme_création', 'programmes_modification', 'programme_modification', 'programmes_supprimer', 'programme_supprimer']))
        <li>
            <a href="javascript:;" class="has-arrow">
                <div class="parent-icon"><i class="bi bi-building"></i></div>
                <div class="menu-title">{{ __('messages.menu.classes_courses') }}</div>
            </a>
            <ul>
                @if ($user->userHasPermission('classes_apercu'))
                <li><a href="{{ route('classes.index') }}"><i class="bi bi-circle"></i>{{ __('messages.menu.classes') }}</a></li>
                @if ($user->droit === 'SupAdmin')
                <li><a href="{{ route('classes.associations') }}"><i class="bi bi-circle"></i>{{ __('messages.menu.associate_classes') }}</a></li>
                <li><a href="{{ route('series-lycees.index') }}"><i class="bi bi-circle"></i>Séries des lycées</a></li>
                @endif
                @endif
                @if ($user->userHasPermission('matieres_apercu') && !$sansObjet('matieres'))
                <li><a href="{{ route('pedagogie.matieres') }}"><i class="bi bi-circle"></i>{{ __('messages.menu.subjects') }}</a></li>
                @endif
                @if ($showOfficialPrograms && ($user->userHasAnyPermission(['programmes_apercu', 'programme_apercu', 'appercu_programm', 'programmes_pdf', 'voir_pdf_programme', 'programmes_creation', 'programme_création', 'programmes_modification', 'programme_modification', 'programmes_supprimer', 'programme_supprimer']) || $user->droit === 'SupAdmin'))
                <li><a href="{{ route('programmes.index') }}"><i class="bi bi-circle"></i>{{ __('messages.menu.official_programs') }}</a></li>
                @endif
                @if (($user->droit === 'enseignant' || $user->userHasPermission('classes_apercu') || $user->userHasPermission('enseignants_emploi') || $user->userHasPermission('planning_apercu')) && !$sansObjet('emplois_du_temps'))
                <li><a href="{{ route('pedagogie.timetable') }}"><i class="bi bi-circle"></i>{{ __('messages.menu.timetable') }}</a></li>
                @endif
            </ul>
        </li>
        @endif

        @if ($canOpenEvaluationsMenu)
        <li>
            <a href="javascript:;" class="has-arrow">
                <div class="parent-icon"><i class="bi bi-check-circle-fill"></i></div>
                <div class="menu-title">{{ __('messages.menu.tests_evaluations') }}</div>
            </a>
            <ul>
                @if($canAppelEpreuve)
                <li><a href="{{ route('appels-epreuves.index') }}"><i class="bi bi-circle"></i>{{ __('messages.menu.presence_call') }}</a></li>
                @endif
                @if($canAppelEpreuve && \App\Http\Controllers\BilletEntreeController::autorise($user) && \App\Http\Controllers\BilletEntreeController::ecoleConcernee((int) session('idEcole')))
                <li><a href="{{ route('billets-entree.index') }}"><i class="bi bi-circle"></i>Billet d'entrée (retards)</a></li>
                @endif
                @if($canViewEvaluations)
                <li><a href="{{ route('evaluations.index') }}"><i class="bi bi-circle"></i>{{ __('messages.menu.grades_evaluations') }}</a></li>
                @endif
                @if($canViewNationalResults)
                <li><a href="{{ route('pedagogie.resultats-nationaux.index') }}"><i class="bi bi-circle"></i>{{ __('messages.menu.national_results') }}</a></li>
                @endif
                @if($canGenerateBulletins)
                <li><a href="{{ route('pedagogie.bulletins.classes') }}"><i class="bi bi-circle"></i>{{ __('messages.menu.generate_bulletins') }}</a></li>
                {{-- Moyenne trimestrielle et résultats des compositions : modèles du CAP, écoles qui ont un fondamental. --}}
                @if(session('idEcole') && \App\Models\Classe::where('idEcole', session('idEcole'))->whereIn('ordreEnseignement', ['fondamentale1', 'fondamentale2'])->exists())
                <li><a href="{{ route('pedagogie.resultats-trimestriels') }}"><i class="bi bi-circle"></i>Résultats trimestriels</a></li>
                @endif
                @endif
            </ul>
        </li>
        @endif

        @if(session('idEcole') && \App\Support\Modulaire\Acces::peutVoirNotes($user))
        <li>
            <a href="{{ route('modulaire.index') }}">
                <div class="parent-icon"><i class="bi bi-mortarboard-fill"></i></div>
                <div class="menu-title">Formation modulaire</div>
            </a>
        </li>
        @endif

        @if(session('idEcole') && \App\Support\Universite\Acces::peutVoirNotes($user))
        <li>
            <a href="{{ route('universite.index') }}">
                <div class="parent-icon"><i class="bi bi-bank"></i></div>
                <div class="menu-title">Licence : notes et résultats</div>
            </a>
        </li>
        @endif

        <li class="menu-label">{{ __('messages.menu.management') }}</li>

        {{-- Rapport succinct de rentrée : écoles du préscolaire et du fondamental. --}}
        @if(session('idEcole') && \App\Http\Controllers\RapportSuccinctController::autorise($user) && \App\Support\RapportSuccinctDonnees::portees((int) session('idEcole')) !== [])
            <li>
                <a href="{{ route('rapport-succinct.index') }}">
                    <div class="parent-icon"><i class="bi bi-file-earmark-text"></i></div>
                    <div class="menu-title">{{ in_array('secondaire', \App\Support\RapportSuccinctDonnees::portees((int) session('idEcole')), true) ? 'Rapports' : 'Rapport succinct' }}</div>
                </a>
            </li>
        @endif

        {{-- Cahier de bord : tous sauf les écoles de santé ; au CAP, ou à l'académie pour le secondaire. --}}
        @if(session('idEcole') && \App\Http\Controllers\CahierBordController::autorise($user) && \App\Support\CahierBordDonnees::cycles((int) session('idEcole')) !== [])
            <li>
                <a href="{{ route('cahier-bord.index') }}">
                    <div class="parent-icon"><i class="bi bi-journal-bookmark"></i></div>
                    <div class="menu-title">Cahier de bord</div>
                </a>
            </li>
        @endif

        {{-- Proposition de passage, redoublement, exclusion : écoles du fondamental. --}}
        @if(session('idEcole') && \App\Http\Controllers\PropositionPassageController::autorise($user) && \App\Support\PropositionPassageDonnees::ecoleConcernee((int) session('idEcole')))
            <li>
                <a href="{{ route('proposition-passage.index') }}">
                    <div class="parent-icon"><i class="bi bi-list-check"></i></div>
                    <div class="menu-title">Proposition de passage</div>
                </a>
            </li>
        @endif

        {{-- Candidats aux examens : DEF (classe d'examen du fondamental) et BAC (Terminale, maquette de saisie), dans un seul menu. --}}
        @php
            $menuCandidatsDef = session('idEcole') && \App\Http\Controllers\CandidatsDefController::autorise($user) && \App\Support\CandidatsDefDonnees::ecoleConcernee((int) session('idEcole'));
            $menuCandidatsBac = session('idEcole') && \App\Http\Controllers\CandidatsBacController::autorise($user) && \App\Support\CandidatsBacDonnees::ecoleConcernee((int) session('idEcole'));
        @endphp
        @if($menuCandidatsDef || $menuCandidatsBac)
            <li>
                <a href="javascript:;" class="has-arrow">
                    <div class="parent-icon"><i class="bi bi-person-lines-fill"></i></div>
                    <div class="menu-title">Candidats aux examens</div>
                </a>
                <ul>
                    @if($menuCandidatsDef)
                        <li><a href="{{ route('candidats-def.index') }}"><i class="bi bi-circle"></i>Candidats au DEF</a></li>
                    @endif
                    @if($menuCandidatsBac)
                        <li><a href="{{ route('candidats-bac.index') }}"><i class="bi bi-circle"></i>Candidats au BAC</a></li>
                    @endif
                </ul>
            </li>
        @endif

        {{-- Évaluations communes reçues de l'académie / du CAP : Admin et Gestionnaire. --}}
        @if(!$sansObjet('evaluations_communes') && in_array($user->droit, ['Admin', 'Gestionnaire'], true) && \App\Http\Controllers\EvaluationCommuneController::autorise($user))
            <li>
                <a href="{{ route('evaluations-communes.index') }}">
                    <div class="parent-icon"><i class="bi bi-journal-check"></i></div>
                    <div class="menu-title">Évaluations communes</div>
                </a>
            </li>
        @endif

        @if($canOpenAnnouncements)
            <li>
                <a href="{{ route('annonces.index') }}">
                    <div class="parent-icon"><i class="bi bi-megaphone-fill"></i></div>
                    <div class="menu-title">{{ __('messages.menu.announcements') }}</div>
                </a>
            </li>
        @endif
        
        @if ($canOpenFinance)
        <li>
            <a href="javascript:;" class="has-arrow">
                <div class="parent-icon"><i class="bi bi-wallet2"></i></div>
                <div class="menu-title">{{ __('messages.menu.finances') }}</div>
            </a>
            <ul>
                @if ($user->droit === 'SupAdmin' || $user->userHasPermission('finances_planifications_apercu'))
                <li><a href="{{ route('finances.planifications') }}"><i class="bi bi-circle"></i>{{ __('messages.menu.planning') }}</a></li>
                @endif
                @if ($user->droit === 'SupAdmin' || $user->userHasAnyPermission(['paiements_apercu', 'paiements_faire']))
                <li><a href="{{ route('finances.paiements') }}"><i class="bi bi-circle"></i>{{ __('messages.menu.student_payments') }}</a></li>
                @endif
                @php
                    $isFondamentale = $user->ecole && in_array($user->ecole->typeEcole, ['Fondamentale I', 'Fondamentale II', 'Fondamental I', 'Fondamental II', 'Collège']);
                    $isEcolePublique = (bool) $user->ecole?->estPublique();
                @endphp
                @if (!$isFondamentale && !$isEcolePublique && !$sansObjet('subventions') && ($user->droit === 'SupAdmin' || $user->userHasAnyPermission(['subventions_etat_apercu', 'paiements_apercu'])))
                <li><a href="{{ route('finances.subventions-etat') }}"><i class="bi bi-circle"></i>{{ __('messages.menu.state_subsidies') }}</a></li>
                @endif
                @if ($user->userHasPermission('historique_paiement_apercu'))
                <li><a href="{{ route('finances.paiements.historique') }}"><i class="bi bi-circle"></i>{{ __('messages.menu.payment_history') }}</a></li>
                @endif
                @if ($user->userHasPermission('caisses_apercu'))
                <li><a href="{{ route('finances.caisse') }}"><i class="bi bi-circle"></i>{{ __('messages.menu.cash_journal') }}</a></li>
                @endif
                @if ($user->droit === 'SupAdmin' || $user->userHasPermission('decaissements_apercu'))
                <li><a href="{{ route('finances.depenses') }}"><i class="bi bi-circle"></i>{{ __('messages.menu.expenses') }}</a></li>
                @endif
                @if ($user->userHasPermission('banques_apercu'))
                <li><a href="{{ route('finances.banques') }}"><i class="bi bi-circle"></i>{{ __('messages.menu.banks') }}</a></li>
                @endif
                @if ($user->userHasPermission('versements_apercu'))
                <li><a href="{{ route('finances.versements') }}"><i class="bi bi-circle"></i>{{ __('messages.menu.deposits') }}</a></li>
                @endif
                @if ($user->userHasPermission('retraits_apercu'))
                <li><a href="{{ route('finances.retraits') }}"><i class="bi bi-circle"></i>{{ __('messages.menu.withdrawals') }}</a></li>
                @endif
            </ul>
        </li>
        @endif

        @php
            $tenuesPermissions = ['tenues_apercu', 'tenues_articles', 'tenues_vendre', 'tenues_annuler', 'tenues_caisse', 'tenues_versements_confirmer'];
            $canOpenTenues = !$sansObjet('tenues') && $user->userHasAnyPermission($tenuesPermissions)
                && \App\Support\ProfilEcole::estPrive(\App\Models\Ecole::withoutGlobalScopes()->find(session('idEcole') ?: $user->idEcole));
            $versementsTenue = $canOpenTenues && $user->userHasPermission('tenues_versements_confirmer')
                ? app(\App\Services\TenueScolaire\TenueScolaire::class)->versementsEnAttente((int) (session('idEcole') ?: $user->idEcole)) : 0;
        @endphp
        @if ($canOpenTenues)
        <li>
            <a href="javascript:;" class="has-arrow">
                <div class="parent-icon"><i class="bi bi-bag-fill"></i></div>
                <div class="menu-title">Tenue scolaire @if($versementsTenue)<span class="badge bg-warning text-dark ms-1">{{ $versementsTenue }}</span>@endif</div>
            </a>
            <ul>
                <li><a href="{{ route('tenues.ventes') }}"><i class="bi bi-circle"></i>Élèves et prix</a></li>
                <li><a href="{{ route('tenues.caisse') }}"><i class="bi bi-circle"></i>Caisse Tenue et versements @if($versementsTenue)<span class="badge bg-warning text-dark ms-1">{{ $versementsTenue }}</span>@endif</a></li>
            </ul>
        </li>
        @endif

        @if($canOpenSubscriptions)
            <li>
                <a href="{{ route('abonnements.index') }}">
                    <div class="parent-icon"><i class="bi bi-credit-card-2-front-fill"></i></div>
                    <div class="menu-title">{{ __('messages.menu.subscriptions') }}</div>
                </a>
            </li>
        @endif

        @if($user->droit === 'SupAdmin')
            <li>
                <a href="{{ route('satisfaction.index') }}">
                    <div class="parent-icon"><i class="bi bi-emoji-smile-fill"></i></div>
                    <div class="menu-title">Avis de satisfaction</div>
                </a>
            </li>
        @endif

        @if($canOpenConfiguration)
            <li>
                <a href="{{ route('configuration.index') }}">
                    <div class="parent-icon"><i class="bi bi-gear-fill"></i></div>
                    <div class="menu-title">{{ __('messages.menu.configuration') }}</div>
                </a>
            </li>
        @endif

        @endif

        <li>
            <a href="{{ route('documentation.index') }}">
                <div class="parent-icon"><i class="bi bi-book-fill"></i></div>
                <div class="menu-title">{{ __('messages.menu.documentation') }}</div>
            </a>
        </li>

        {{-- Téléphone et tablette : la déconnexion reste à portée de main, même quand la barre du haut est étroite. --}}
        <li class="kalan-menu-deconnexion">
            <form action="{{ route('logout') }}" method="POST" id="deconnexionMenuLateral">
                @csrf
            </form>
            <a href="javascript:;" onclick="document.getElementById('deconnexionMenuLateral').submit()">
                <div class="parent-icon"><i class="bi bi-box-arrow-right"></i></div>
                <div class="menu-title">{{ __('messages.navbar.logout') }}</div>
            </a>
        </li>

    </ul>
    <!--end navigation-->
</aside>
<!--end sidebar -->
