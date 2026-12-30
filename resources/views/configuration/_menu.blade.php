@php
    $connectedUser = Auth::user();
    $showUsers  = in_array($connectedUser->droit, ['SupAdmin', 'Admin'], true)
                  || $connectedUser->userHasAnyPermission(['utilisateurs_apercu', 'administrateur_tabsConfig', 'enseignants_tabsConfig', 'parents_tabsConfig', 'dae_apercu', 'dcap_apercu']);
    $showAssign = in_array($connectedUser->droit, ['SupAdmin', 'Admin'], true)
                  || $connectedUser->userHasAnyPermission(['permissions_assigner', 'permission_assigner', 'dae_permission', 'dcap_permission']);
    $showEcoles    = $connectedUser->droit === 'SupAdmin' || $connectedUser->userHasPermission('ecoles_apercu');
    // Reserve a l'Admin : c'est lui qui connait le systeme scolaire de son
    // propre pays, pas le SupAdmin (base au Mali) pour chaque pays ou
    // KalanNet s'etend -- meme principe que le libre-service academie/CAP.
    // Sans objet pour une Ecole de Sante (filiere/annee, pas d'examen
    // national de type DEF/BAC).
    $adminEcoleType = $connectedUser->droit === 'Admin' ? ($connectedUser->ecole->typeEcole ?? null) : null;
    // Sans objet non plus pour une école malienne (pays de référence, déjà
    // configuré et partagé par toutes les écoles du Mali).
    $showPays      = $connectedUser->droit === 'Admin' && $adminEcoleType !== 'École de Santé'
                     && !\App\Support\ExamenNational::estMali($connectedUser->ecole);
    // Symétrique de Pays : les filières (Infirmier, Sage-femme...) ne
    // concernent QUE les Écoles de Santé.
    $showFilieres  = $connectedUser->droit === 'Admin' && $adminEcoleType === 'École de Santé';
    $showAcademies = $connectedUser->droit === 'SupAdmin' || $connectedUser->userHasPermission('academies_apercu');
    $showCaps      = $connectedUser->droit === 'SupAdmin' || $connectedUser->userHasPermission('dcap_apercu');
    $showAnnees    = $connectedUser->droit === 'SupAdmin' || $connectedUser->userHasAnyPermission(['annees_scolaires_apercu', 'annees_scolaires_creation']);
    $showNotes     = $connectedUser->droit === 'SupAdmin' || $connectedUser->userHasPermission('types_notes_apercu');
    // Le referentiel "classes officielles" est le curriculum publie par le
    // ministere malien : sans objet pour une Ecole de Sante et pour les
    // ecoles des autres pays (meme raisonnement que Pays/Filieres ci-dessus).
    $showClasses   = $connectedUser->droit === 'SupAdmin'
                     || ($connectedUser->userHasPermission('classes_officielles_apercu')
                         && ($connectedUser->ecole->typeEcole ?? null) !== 'École de Santé'
                         && \App\Support\ExamenNational::estMali($connectedUser->ecole));
    $showStatus    = $connectedUser->droit === 'SupAdmin' || $connectedUser->userHasPermission('status_controles_apercu');
    $showModulaire = \App\Support\Modulaire\Acces::peutVoir($connectedUser);
    $showUniversite = \App\Support\Universite\Acces::peutVoir($connectedUser);
    // Ce qui ne concerne pas l'école (ProfilEcole : formation modulaire, École de Santé, hors Mali).
    $showNotes = $showNotes && !\App\Support\ProfilEcole::exclut('types_notes', $connectedUser);
    $showClasses = $showClasses && !\App\Support\ProfilEcole::exclut('classes_officielles', $connectedUser);
    $showStatus = $showStatus && !\App\Support\ProfilEcole::exclut('statuts_controles', $connectedUser);
    $showPerms     = $connectedUser->droit === 'SupAdmin' || $connectedUser->userHasAnyPermission(['permissions_apercu', 'permission_voir']);
@endphp

<div class="card theme-card shadow-sm h-100">
    <div class="card-header theme-header d-flex align-items-center gap-2 py-3">
        <i class="bi bi-gear-fill fs-5"></i>
        <span class="fw-semibold">{{ __('configuration.title') }}</span>
    </div>
    <div class="card-body p-2">

        {{-- Aperçu général (SupAdmin) --}}
        @if($connectedUser->droit === 'SupAdmin')
            <ul class="nav flex-column mb-1">
                <li class="nav-item">
                    @include('configuration._menu_link', ['route' => 'configuration.index', 'icon' => 'bi-grid-fill', 'label' => __('configuration.menu_apercu')])
                </li>
            </ul>
            <hr class="my-2 opacity-25">
        @endif

        {{-- Utilisateurs --}}
        @if($showUsers || $showAssign)
            <p class="text-uppercase fw-bold px-2 mb-1" class="config-menu-section-label">{{ __('configuration.menu_section_utilisateurs') }}</p>
            <ul class="nav flex-column mb-1">
                @if($showUsers)
                    <li class="nav-item">
                        @include('configuration._menu_link', ['route' => 'configuration.utilisateurs', 'icon' => 'bi-people-fill', 'label' => __('configuration.menu_utilisateurs')])
                    </li>
                @endif
                @if($showAssign)
                    <li class="nav-item">
                        @include('configuration._menu_link', ['route' => 'configuration.utilisateurs.permissions.assigner', 'icon' => 'bi-person-check-fill', 'label' => __('configuration.menu_assigner_permissions')])
                    </li>
                @endif
            </ul>
            <hr class="my-2 opacity-25">
        @endif

        {{-- Structure scolaire --}}
        @if($showEcoles || $showAcademies || $showCaps || $showPays || $showFilieres)
            <p class="text-uppercase fw-bold px-2 mb-1" class="config-menu-section-label">{{ __('configuration.menu_section_structure') }}</p>
            <ul class="nav flex-column mb-1">
                @if($showEcoles)
                    <li class="nav-item">
                        @include('configuration._menu_link', ['route' => 'configuration.ecoles', 'icon' => 'bi-building-fill', 'label' => __('configuration.menu_ecoles')])
                    </li>
                @endif
                @if($showAcademies)
                    <li class="nav-item">
                        @include('configuration._menu_link', ['route' => 'configuration.academies', 'icon' => 'bi-bank2', 'label' => __('configuration.menu_academies')])
                    </li>
                @endif
                @if($showCaps)
                    <li class="nav-item">
                        @include('configuration._menu_link', ['route' => 'configuration.caps', 'icon' => 'bi-diagram-3-fill', 'label' => __('configuration.menu_caps')])
                    </li>
                @endif
                @if($showPays)
                    <li class="nav-item">
                        @include('configuration._menu_link', ['route' => 'configuration.pays', 'icon' => 'bi-globe-americas', 'label' => __('configuration.menu_pays')])
                    </li>
                @endif
                @if($showFilieres)
                    <li class="nav-item">
                        @include('configuration._menu_link', ['route' => 'configuration.filieres', 'icon' => 'bi-diagram-3-fill', 'label' => __('configuration.menu_filieres')])
                    </li>
                @endif
            </ul>
            <hr class="my-2 opacity-25">
        @endif

        {{-- Revendeurs --}}
        @if($connectedUser->droit === 'SupAdmin')
            <p class="text-uppercase fw-bold px-2 mb-1" class="config-menu-section-label">{{ __('configuration.menu_section_partenaires') }}</p>
            <ul class="nav flex-column mb-1">
                <li class="nav-item">
                    @include('configuration._menu_link', ['route' => 'configuration.revendeurs', 'icon' => 'bi-briefcase-fill', 'label' => __('configuration.menu_revendeurs')])
                </li>
            </ul>
            <hr class="my-2 opacity-25">
        @endif

        {{-- Données : sauvegarde de la base --}}
        @if($connectedUser->droit === 'SupAdmin')
            <p class="text-uppercase fw-bold px-2 mb-1" class="config-menu-section-label">{{ __('configuration.menu_section_donnees') }}</p>
            <ul class="nav flex-column mb-1">
                <li class="nav-item">
                    @include('configuration._menu_link', ['route' => 'configuration.sauvegarde', 'icon' => 'bi-database-down', 'label' => __('configuration.menu_sauvegarde')])
                </li>
            </ul>
            <hr class="my-2 opacity-25">
        @endif

        {{-- Paramètres pédagogiques --}}
        @if($showAnnees || $showNotes || $showClasses || $showStatus)
            <p class="text-uppercase fw-bold px-2 mb-1" class="config-menu-section-label">{{ __('configuration.menu_section_parametres') }}</p>
            <ul class="nav flex-column mb-1">
                @if($showAnnees)
                    <li class="nav-item">
                        @include('configuration._menu_link', ['route' => 'configuration.annees', 'icon' => 'bi-calendar3', 'label' => __('configuration.menu_annees')])
                    </li>
                @endif
                @if($showNotes)
                    <li class="nav-item">
                        @include('configuration._menu_link', ['route' => 'configuration.types-notes', 'icon' => 'bi-clipboard2-check-fill', 'label' => __('configuration.menu_types_notes')])
                    </li>
                @endif
                @if($showClasses)
                    <li class="nav-item">
                        @include('configuration._menu_link', ['route' => 'configuration.classes-officielles', 'icon' => 'bi-building-check', 'label' => __('configuration.menu_classes_officielles')])
                    </li>
                @endif
                @if($showStatus)
                    <li class="nav-item">
                        @include('configuration._menu_link', ['route' => 'configuration.status-controles', 'icon' => 'bi-check2-circle', 'label' => __('configuration.menu_status_controles')])
                    </li>
                @endif
            </ul>
            <hr class="my-2 opacity-25">
        @endif

        {{-- Formation modulaire (ETP) --}}
        @if($showModulaire)
            <p class="text-uppercase fw-bold px-2 mb-1" class="config-menu-section-label">Formation modulaire</p>
            <ul class="nav flex-column mb-1">
                <li class="nav-item">
                    @include('configuration._menu_link', ['route' => 'configuration.modulaire', 'icon' => 'bi-mortarboard-fill', 'label' => 'Cycles, filières et modules'])
                </li>
            </ul>
            <hr class="my-2 opacity-25">
        @endif

        {{-- Enseignement supérieur (LMD) --}}
        @if($showUniversite)
            <p class="text-uppercase fw-bold px-2 mb-1" class="config-menu-section-label">Enseignement supérieur</p>
            <ul class="nav flex-column mb-1">
                <li class="nav-item">
                    @include('configuration._menu_link', ['route' => 'configuration.universite', 'icon' => 'bi-bank', 'label' => 'Offre de formation (LMD)'])
                </li>
            </ul>
            <hr class="my-2 opacity-25">
        @endif

        {{-- Sécurité --}}
        @if($showPerms)
            <p class="text-uppercase fw-bold px-2 mb-1" class="config-menu-section-label">{{ __('configuration.menu_section_securite') }}</p>
            <ul class="nav flex-column mb-1">
                <li class="nav-item">
                    @include('configuration._menu_link', ['route' => 'configuration.permissions', 'icon' => 'bi-shield-lock-fill', 'label' => __('configuration.menu_permissions')])
                </li>
            </ul>
        @endif

    </div>
</div>
