<?php

use App\Http\Controllers\Api\V1\AbonnementController;
use App\Http\Controllers\Api\V1\AnnouncementController;
use App\Http\Controllers\Api\V1\AppelEpreuveController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BulletinController;
use App\Http\Controllers\Api\V1\ClasseController;
use App\Http\Controllers\Api\V1\ConfigurationController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\EleveController;
use App\Http\Controllers\Api\V1\EmargementController;
use App\Http\Controllers\Api\V1\EnseignantController;
use App\Http\Controllers\Api\V1\EvaluationController;
use App\Http\Controllers\Api\V1\FiliereController;
use App\Http\Controllers\Api\V1\FinanceController;
use App\Http\Controllers\Api\V1\MatiereController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\ParentController;
use App\Http\Controllers\Api\V1\PresenceController;
use App\Http\Controllers\Api\V1\ProgrammeController;
use App\Http\Controllers\Api\V1\ResultatNationalController;
use App\Http\Controllers\Api\V1\TeacherSalaryController;
use App\Http\Controllers\Api\V1\TimetableController;
use App\Http\Controllers\AssistantController;
use App\Http\Controllers\BulletinController as WebBulletinController;
use App\Http\Controllers\EleveController as WebEleveController;
use App\Http\Controllers\FinanceController as WebFinanceController;
use App\Http\Controllers\ProgrammeController as WebProgrammeController;
use App\Http\Controllers\TeacherSalaryController as WebTeacherSalaryController;
use App\Http\Middleware\Api\BridgeSanctumAuth;
use App\Http\Middleware\Api\EnsureActiveSubscriptionApi;
use App\Http\Middleware\Api\SeedSchoolSession;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    // Versions de l'application mobile (sans connexion) : elle s'en sert pour proposer ou imposer la mise à jour.
    Route::get('/version-mobile', function () {
        $package = (string) config('mobile.android_package');

        return response()->json([
            'version_min' => (string) config('mobile.version_min'),
            'version_derniere' => (string) config('mobile.version_derniere'),
            'android' => [
                'market' => 'market://details?id=' . $package,
                'web' => 'https://play.google.com/store/apps/details?id=' . $package,
            ],
        ])->header('Cache-Control', 'no-store');
    })->middleware('throttle:60,1');

    Route::post('/auth/login', [AuthController::class, 'login']);
    Route::post('/auth/select-school', [AuthController::class, 'selectSchool']);

    Route::middleware(['auth:sanctum', BridgeSanctumAuth::class, SeedSchoolSession::class, \App\Http\Middleware\Api\CheckMaintenanceModeApi::class, \App\Http\Middleware\Api\EnsurePasswordChangedApi::class, \App\Http\Middleware\RestreindreSuperviseurs::class, EnsureActiveSubscriptionApi::class])->group(function () {
        Route::post('/auth/logout', [AuthController::class, 'logout']);
        Route::get('/auth/me', [AuthController::class, 'me']);
        Route::put('/auth/theme', [AuthController::class, 'updateTheme']);
        Route::put('/auth/locale', [AuthController::class, 'updateLocale']);
        Route::put('/auth/profile', [AuthController::class, 'updateProfile']);
        Route::put('/auth/password', [AuthController::class, 'updatePassword']);

        Route::get('/dashboard', [DashboardController::class, 'index']);
        Route::get('/dashboard/ecoles', [DashboardController::class, 'ecoles'])->middleware('throttle:60,1');
        Route::put('/dashboard/abonnements/{abonnement}/dates', [DashboardController::class, 'updateSubscriptionDates']);

        // Accès d'assistance : demande en attente et réponse d'un Admin de l'école (application mobile).

        Route::get('/assistance/demande', [\App\Http\Controllers\AssistanceController::class, 'demandeEnAttente']);

        Route::post('/assistance/{id}/repondre', [\App\Http\Controllers\AssistanceController::class, 'repondre'])->whereNumber('id');

        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount']);
        Route::post('/push/jeton', [\App\Http\Controllers\PushController::class, 'abonnerMobile'])->middleware('throttle:20,1');
        Route::delete('/push/jeton', [\App\Http\Controllers\PushController::class, 'desabonnerMobile'])->middleware('throttle:20,1');
        Route::post('/notifications/{id}/read', [NotificationController::class, 'markAsRead']);

        Route::get('/eleves', [EleveController::class, 'index']);
        Route::post('/eleves', [EleveController::class, 'store']);
        Route::get('/eleves/inscription-options', [EleveController::class, 'inscriptionOptions']);
        Route::get('/eleves/cartes-scolaires', [EleveController::class, 'cartes']);
        // Mobile : les PDF se téléchargent en GET (le téléchargement du mobile ne sait pas envoyer de formulaire).
        Route::match(['get', 'post'], '/eleves/cartes-scolaires/pdf', [WebEleveController::class, 'downloadCartesPdf']);
        Route::get('/eleves/cartes-scolaires/apercu', [WebEleveController::class, 'apercuCartes']);
        Route::post('/eleves/liste/pdf', [WebEleveController::class, 'downloadListPdf']);
        Route::post('/eleves/liste/excel', [WebEleveController::class, 'downloadListExcel']);
        Route::get('/eleves/transferts/{id}/fiche', [WebEleveController::class, 'transferCertificate']);
        Route::get('/eleves/photos', [EleveController::class, 'photos']);
        Route::post('/eleves/{id}/photo', [EleveController::class, 'updatePhoto'])->whereNumber('id')->middleware('throttle:60,1');
        Route::get('/eleves/{id}', [EleveController::class, 'show']);
        Route::put('/eleves/{id}', [EleveController::class, 'update']);
        Route::post('/eleves/{id}/transfert', [EleveController::class, 'transfer']);
        Route::post('/eleves/{id}/reintegrer', [EleveController::class, 'reintegrate']);
        Route::delete('/eleves/{id}', [EleveController::class, 'destroy']);

        // Évaluations communes (DAE / DCAP et écoles).
        Route::get('/evaluations-communes/territoire', [\App\Http\Controllers\Api\V1\EvaluationCommuneController::class, 'territoireIndex']);
        Route::post('/evaluations-communes/territoire', [\App\Http\Controllers\Api\V1\EvaluationCommuneController::class, 'territoireStore']);
        Route::get('/evaluations-communes/territoire/{id}', [\App\Http\Controllers\Api\V1\EvaluationCommuneController::class, 'territoireShow'])->whereNumber('id');
        Route::post('/evaluations-communes/territoire/{id}/publier', [\App\Http\Controllers\Api\V1\EvaluationCommuneController::class, 'territoirePublier']);
        Route::post('/evaluations-communes/territoire/{id}/corrige', [\App\Http\Controllers\Api\V1\EvaluationCommuneController::class, 'territoireCorrige']);
        Route::post('/evaluations-communes/territoire/{id}/annuler', [\App\Http\Controllers\Api\V1\EvaluationCommuneController::class, 'territoireAnnuler']);
        Route::get('/evaluations-communes/territoire/{id}/{piece}', [\App\Http\Controllers\Api\V1\EvaluationCommuneController::class, 'telechargerTerritoire'])->whereIn('piece', ['sujet', 'corrige']);
        Route::get('/evaluations-communes', [\App\Http\Controllers\Api\V1\EvaluationCommuneController::class, 'ecoleListe'])->middleware('profil:evaluations_communes');
        Route::get('/evaluations-communes/{id}/{piece}', [\App\Http\Controllers\Api\V1\EvaluationCommuneController::class, 'ecoleTelecharger'])->whereIn('piece', ['sujet', 'corrige'])->middleware('profil:evaluations_communes');
        // Espace DAE / DCAP (application mobile).
        Route::get('/territoire', [\App\Http\Controllers\Api\V1\TerritoireController::class, 'resume']);
        Route::get('/territoire/effectifs', [\App\Http\Controllers\Api\V1\TerritoireController::class, 'effectifsApi']);
        Route::get('/territoire/annonces', [\App\Http\Controllers\Api\V1\TerritoireController::class, 'annoncesApi']);
        Route::post('/territoire/annonces', [\App\Http\Controllers\Api\V1\TerritoireController::class, 'storeAnnonceApi']);
        Route::delete('/territoire/annonces/{id}', [\App\Http\Controllers\Api\V1\TerritoireController::class, 'destroyAnnonceApi']);
        Route::get('/enseignants', [EnseignantController::class, 'index']);
        Route::get('/enseignants/exporter', [EnseignantController::class, 'export']);
        Route::post('/enseignants', [EnseignantController::class, 'store']);
        Route::get('/enseignants/{id}', [EnseignantController::class, 'show']);
        Route::put('/enseignants/{id}', [EnseignantController::class, 'update']);
        Route::patch('/enseignants/{id}/archive', [EnseignantController::class, 'archive']);
        Route::patch('/enseignants/{id}/reactivate', [EnseignantController::class, 'reactivate']);

        Route::get('/classes', [ClasseController::class, 'index']);
        Route::get('/classes/form-options', [ClasseController::class, 'formOptions']);
        Route::post('/classes', [ClasseController::class, 'store']);
        Route::get('/classes/{id}', [ClasseController::class, 'show']);
        Route::put('/classes/{id}', [ClasseController::class, 'update']);
        Route::delete('/classes/{id}', [ClasseController::class, 'destroy']);

        Route::get('/matieres', [MatiereController::class, 'index'])->middleware('profil:matieres');
        Route::post('/matieres', [MatiereController::class, 'store'])->middleware('profil:matieres');
        Route::put('/matieres/{id}', [MatiereController::class, 'update'])->middleware('profil:matieres');
        Route::delete('/matieres/{id}', [MatiereController::class, 'destroy'])->middleware('profil:matieres');

        Route::get('/parents', [ParentController::class, 'index']);
        Route::post('/parents', [ParentController::class, 'store']);
        Route::get('/parents/form-options', [ParentController::class, 'formOptions']);
        Route::get('/parents/{id}', [ParentController::class, 'show']);
        Route::put('/parents/{id}', [ParentController::class, 'update']);
        Route::delete('/parents/{id}', [ParentController::class, 'destroy']);

        Route::get('/timetable', [TimetableController::class, 'index']);
        Route::get('/timetable/download-pdf', [TimetableController::class, 'downloadPDF']);
        Route::post('/timetable', [TimetableController::class, 'store']);
        Route::post('/timetable/save-grid', [TimetableController::class, 'saveGrid']);
        Route::put('/timetable/{id}', [TimetableController::class, 'update']);
        Route::delete('/timetable/{id}', [TimetableController::class, 'destroy']);

        Route::get('/evaluations', [EvaluationController::class, 'index'])->middleware('profil:evaluations');
        Route::post('/evaluations', [EvaluationController::class, 'store'])->middleware('profil:evaluations');
        Route::get('/evaluations/students', [EvaluationController::class, 'students'])->middleware('profil:evaluations');
        // Saisie rapide des notes : toutes les matières d'une classe à la suite (mêmes règles que sur le web).
        Route::get('/evaluations/saisie-rapide/options', [\App\Http\Controllers\SaisieRapideNotesController::class, 'options'])->middleware('profil:evaluations');
        Route::get('/evaluations/saisie-rapide/charger', [\App\Http\Controllers\SaisieRapideNotesController::class, 'charger'])->middleware('profil:evaluations');
        Route::post('/evaluations/saisie-rapide', [\App\Http\Controllers\SaisieRapideNotesController::class, 'enregistrer'])->middleware('profil:evaluations');
        Route::get('/evaluations/classes/{idClasse}/matieres', [EvaluationController::class, 'matieresByClasse'])->middleware('profil:evaluations');
        Route::post('/evaluations/{id}/note-classe', [EvaluationController::class, 'noteClasseApi'])->middleware('profil:evaluations');
        Route::get('/evaluations/{id}', [EvaluationController::class, 'show'])->middleware('profil:evaluations');
        Route::get('/evaluations/{id}/pdf', [EvaluationController::class, 'downloadNotesPdf'])->middleware('profil:evaluations');
        Route::put('/evaluations/{id}/programme', [EvaluationController::class, 'updateProgramme'])->middleware('profil:evaluations');
        Route::put('/evaluations/{id}/notes', [EvaluationController::class, 'update'])->middleware('profil:evaluations');
        Route::post('/evaluations/{id}/validate', [EvaluationController::class, 'validateNotes'])->middleware('profil:evaluations');
        Route::delete('/evaluations/{id}', [EvaluationController::class, 'destroy'])->middleware('profil:evaluations');

        Route::get('/emargements', [EmargementController::class, 'index']);
        Route::post('/emargements', [EmargementController::class, 'store']);
        Route::put('/emargements/{id}', [EmargementController::class, 'update']);
        Route::post('/emargements/{id}/validate', [EmargementController::class, 'validateEmargement']);
        Route::delete('/emargements/{id}', [EmargementController::class, 'destroy']);

        Route::get('/presences', [PresenceController::class, 'index'])->middleware('profil:presences');
        Route::post('/presences', [PresenceController::class, 'store'])->middleware('profil:presences');
        Route::put('/presences/{id}', [PresenceController::class, 'update'])->middleware('profil:presences');
        Route::post('/presences/{id}/validate', [PresenceController::class, 'validatePresence'])->middleware('profil:presences');
        Route::delete('/presences/{id}', [PresenceController::class, 'destroy'])->middleware('profil:presences');

        Route::get('/bulletins/classes', [BulletinController::class, 'classes'])->middleware('profil:bulletins');
        Route::get('/bulletins/classes/{idClasse}', [BulletinController::class, 'index'])->middleware('profil:bulletins');
        Route::get('/bulletins/classes/{idClasse}/data', [BulletinController::class, 'data'])->middleware('profil:bulletins');
        Route::post('/bulletins/classes/{idClasse}/reglages', [BulletinController::class, 'reglages'])->middleware('profil:bulletins');
        Route::get('/bulletins/classes/{idClasse}/students', [BulletinController::class, 'studentsForBulletin'])->middleware('profil:bulletins');
        Route::post('/bulletins/classes/{idClasse}/publish', [BulletinController::class, 'publishClassBulletins'])->middleware('profil:bulletins');
        Route::delete('/bulletins/classes/{idClasse}/publish', [BulletinController::class, 'unpublishClassBulletins'])->middleware('profil:bulletins');
        Route::post('/bulletins/classes/{idClasse}/pdf', [WebBulletinController::class, 'downloadClassBulletins'])->middleware('profil:bulletins');
        Route::get('/bulletins/{id}/telecharger', [WebBulletinController::class, 'downloadBulletin'])->middleware('profil:bulletins');
        Route::get('/parent/modulaire/{eleve}/releve/{type}', [\App\Http\Controllers\ParentModulaireController::class, 'releve'])
            ->whereNumber('eleve')->whereIn('type', ['notes', 'competences']);
        Route::get('/parent/licence/{eleve}/releve/{type}', [\App\Http\Controllers\ParentLicenceController::class, 'releve'])
            ->whereNumber('eleve')->where('type', 'S[1-6]|annee');

        Route::get('/programmes', [ProgrammeController::class, 'index'])->middleware('profil:programmes');
        Route::get('/programmes/create', [ProgrammeController::class, 'create'])->middleware('profil:programmes');
        Route::post('/programmes', [ProgrammeController::class, 'store'])->middleware('profil:programmes');
        Route::get('/programmes/pdf/download', [WebProgrammeController::class, 'downloadPDF'])->middleware('profil:programmes');
        Route::get('/programmes/{id}/edit', [ProgrammeController::class, 'edit'])->middleware('profil:programmes');
        Route::put('/programmes/{id}', [ProgrammeController::class, 'update'])->middleware('profil:programmes');
        Route::delete('/programmes/{id}', [ProgrammeController::class, 'destroy'])->middleware('profil:programmes');

        Route::get('/finances/planifications', [FinanceController::class, 'planifications']);
        Route::post('/finances/planifications', [FinanceController::class, 'storePlanification']);
        Route::put('/finances/planifications/{id}', [FinanceController::class, 'updatePlanification']);
        Route::delete('/finances/planifications/{id}', [FinanceController::class, 'destroyPlanification']);
        Route::get('/finances/paiements', [FinanceController::class, 'paiements']);
        Route::post('/finances/paiements', [FinanceController::class, 'storePaiement']);
        Route::post('/finances/paiements/groupes', [FinanceController::class, 'storePaiementsGroupes']);
        Route::put('/finances/paiements/{id}', [FinanceController::class, 'updatePaiement']);
        Route::post('/finances/paiements/{id}/cancel', [FinanceController::class, 'cancelPaiement']);
        Route::get('/finances/paiements/{id}/recu', [WebFinanceController::class, 'downloadRecu']);
        Route::get('/finances/paiements/{id}/thermique', [WebFinanceController::class, 'downloadRecuThermique']);
        Route::get('/finances/eleves/{id}/contexte', [FinanceController::class, 'contexteEleve']);

        Route::get('/finances/caisse', [FinanceController::class, 'caisse']);
        Route::post('/finances/encaissements', [FinanceController::class, 'storeEncaissement']);
        Route::post('/finances/decaissements', [FinanceController::class, 'storeDecaissement']);
        Route::post('/finances/decaissements/{id}/validate', [FinanceController::class, 'validateDecaissement']);

        Route::get('/salaires', [TeacherSalaryController::class, 'index']);
        Route::get('/salaires/etat', [TeacherSalaryController::class, 'etat']);
        Route::get('/salaires/etat/pdf', [WebTeacherSalaryController::class, 'etatPdf']);
        Route::get('/salaires/bulletin', [WebTeacherSalaryController::class, 'bulletin']);
        Route::post('/salaires/payer', [TeacherSalaryController::class, 'storePayment']);

        Route::get('/configuration/ecoles', [ConfigurationController::class, 'ecoles']);
        Route::post('/configuration/ecoles', [ConfigurationController::class, 'storeEcole']);
        Route::put('/configuration/ecoles/{id}', [ConfigurationController::class, 'updateEcole']);
        Route::delete('/configuration/ecoles/{id}', [ConfigurationController::class, 'destroyEcole']);
        Route::get('/pays', [ConfigurationController::class, 'pays']);

        Route::get('/configuration/filieres', [FiliereController::class, 'index']);
        Route::post('/configuration/filieres', [FiliereController::class, 'store']);
        Route::put('/configuration/filieres/{id}', [FiliereController::class, 'update']);
        Route::delete('/configuration/filieres/{id}', [FiliereController::class, 'destroy']);

        Route::get('/configuration/annees', [ConfigurationController::class, 'annees']);
        Route::post('/configuration/annees', [ConfigurationController::class, 'storeAnnee']);

        Route::get('/configuration/utilisateurs', [ConfigurationController::class, 'utilisateurs']);
        Route::post('/configuration/utilisateurs', [ConfigurationController::class, 'storeUtilisateur']);
        Route::put('/configuration/utilisateurs/{id}', [ConfigurationController::class, 'updateUtilisateur']);
        Route::post('/configuration/utilisateurs/{id}/mot-de-passe', [ConfigurationController::class, 'reinitialiserMotDePasse']);
        Route::patch('/configuration/utilisateurs/{id}/status', [ConfigurationController::class, 'updateUserStatus']);
        Route::delete('/configuration/utilisateurs/{id}', [ConfigurationController::class, 'destroyUtilisateur']);
        Route::get('/configuration/utilisateurs/{id}/permissions', [ConfigurationController::class, 'editUserPermissions']);
        Route::put('/configuration/utilisateurs/{id}/permissions', [ConfigurationController::class, 'updateUserPermissions']);

        Route::get('/configuration/permissions', [ConfigurationController::class, 'permissions']);
        Route::post('/configuration/permissions', [ConfigurationController::class, 'storePermission']);

        Route::get('/configuration/academies', [ConfigurationController::class, 'academies']);
        Route::post('/configuration/academies', [ConfigurationController::class, 'storeAcademie']);
        Route::put('/configuration/academies/{id}', [ConfigurationController::class, 'updateAcademie']);
        Route::delete('/configuration/academies/{id}', [ConfigurationController::class, 'destroyAcademie']);

        Route::get('/configuration/caps', [ConfigurationController::class, 'caps']);
        Route::post('/configuration/caps', [ConfigurationController::class, 'storeCap']);
        Route::put('/configuration/caps/{id}', [ConfigurationController::class, 'updateCap']);
        Route::delete('/configuration/caps/{id}', [ConfigurationController::class, 'destroyCap']);

        Route::get('/configuration/types-notes', [ConfigurationController::class, 'typesNotes'])->middleware('profil:types_notes');
        Route::post('/configuration/types-notes', [ConfigurationController::class, 'storeTypeNote'])->middleware('profil:types_notes');
        Route::put('/configuration/types-notes/{id}', [ConfigurationController::class, 'updateTypeNote'])->middleware('profil:types_notes');
        Route::delete('/configuration/types-notes/{id}', [ConfigurationController::class, 'destroyTypeNote'])->middleware('profil:types_notes');

        Route::get('/configuration/classes-officielles', [ConfigurationController::class, 'classesOfficielles'])->middleware('profil:classes_officielles');
        Route::post('/configuration/classes-officielles', [ConfigurationController::class, 'storeClasseOfficielle'])->middleware('profil:classes_officielles');
        Route::put('/configuration/classes-officielles/{id}', [ConfigurationController::class, 'updateClasseOfficielle'])->middleware('profil:classes_officielles');
        Route::delete('/configuration/classes-officielles/{id}', [ConfigurationController::class, 'destroyClasseOfficielle'])->middleware('profil:classes_officielles');

        Route::get('/configuration/status-controles', [ConfigurationController::class, 'statusControles'])->middleware('profil:statuts_controles');
        Route::post('/configuration/status-controles', [ConfigurationController::class, 'storeStatusControle'])->middleware('profil:statuts_controles');
        Route::put('/configuration/status-controles/{id}', [ConfigurationController::class, 'updateStatusControle'])->middleware('profil:statuts_controles');
        Route::delete('/configuration/status-controles/{id}', [ConfigurationController::class, 'destroyStatusControle'])->middleware('profil:statuts_controles');

        Route::get('/annonces', [AnnouncementController::class, 'index']);
        Route::post('/annonces', [AnnouncementController::class, 'store']);
        Route::get('/annonces/visibles', [AnnouncementController::class, 'visibleUnread']);
        Route::post('/annonces/marquer-lues', [AnnouncementController::class, 'markVisibleAsRead']);
        Route::post('/annonces/{id}/publier', [AnnouncementController::class, 'publish']);
        Route::post('/annonces/{id}/archiver', [AnnouncementController::class, 'archive']);
        Route::delete('/annonces/{id}', [AnnouncementController::class, 'destroy']);

        Route::get('/resultats-nationaux', [ResultatNationalController::class, 'index'])->middleware('profil:resultats_nationaux');
        Route::post('/resultats-nationaux', [ResultatNationalController::class, 'store'])->middleware('profil:resultats_nationaux');
        Route::post('/resultats-nationaux/import', [ResultatNationalController::class, 'import'])->middleware('profil:resultats_nationaux');

        // Billet d'entrée (retard) du secondaire général, comme sur le web.
        Route::get('/billets-entree', [\App\Http\Controllers\BilletEntreeController::class, 'apiIndex'])->middleware('profil:appels_epreuves');
        Route::post('/billets-entree', [\App\Http\Controllers\BilletEntreeController::class, 'apiStore'])->middleware('profil:appels_epreuves');
        Route::get('/billets-entree/{id}', [\App\Http\Controllers\BilletEntreeController::class, 'billet'])->whereNumber('id')->middleware('profil:appels_epreuves');
        Route::delete('/billets-entree/{id}', [\App\Http\Controllers\BilletEntreeController::class, 'apiDestroy'])->whereNumber('id')->middleware('profil:appels_epreuves');
        Route::get('/appels-epreuves', [AppelEpreuveController::class, 'index'])->middleware('profil:appels_epreuves');
        Route::get('/appels-epreuves/create', [AppelEpreuveController::class, 'create'])->middleware('profil:appels_epreuves');
        Route::post('/appels-epreuves', [AppelEpreuveController::class, 'store'])->middleware('profil:appels_epreuves');

        Route::get('/abonnements', [AbonnementController::class, 'index']);
        Route::post('/abonnements/payer', [AbonnementController::class, 'payer']);
        Route::post('/abonnements/manuel', [AbonnementController::class, 'manualSubmit']);
        Route::get('/abonnements/paiements/{reference}', [AbonnementController::class, 'paiement']);
        Route::post('/abonnements/paiements/{paiement}/approuver', [AbonnementController::class, 'approvePaiement']);
        Route::post('/abonnements/paiements/{paiement}/rejeter', [AbonnementController::class, 'rejectPaiement']);
        Route::post('/abonnements/offres', [AbonnementController::class, 'storeOffre']);
        Route::put('/abonnements/offres/{offre}', [AbonnementController::class, 'updateOffre']);
        Route::patch('/abonnements/offres/{offre}/toggle', [AbonnementController::class, 'toggleOffre']);

        Route::post('/assistant/chat', [AssistantController::class, 'chat']);
    });
});
