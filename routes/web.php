<?php

use Illuminate\Support\Facades\Route;

// Version en ligne, lue par les pages ouvertes pour se mettre à jour seules (sans session ni connexion requise).
Route::get('/version', fn () => response()->json(['version' => \App\Support\VersionApp::actuelle()])
    ->header('Cache-Control', 'no-store, no-cache, must-revalidate'))->name('version')
    // Hors du groupe « web » : ni session, ni maintenance, ni abonnement, et ce n'est pas une activité de l'utilisateur.
    ->withoutMiddleware('web');
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BulletinController;
use App\Http\Controllers\TimetableController;
use App\Http\Controllers\ParentController;
use App\Http\Controllers\DomaineController;
use App\Http\Controllers\MatiereController;
use App\Http\Controllers\FiliereController;
use App\Http\Controllers\FormationModulaireController;
use App\Http\Controllers\NotesModulairesController;
use App\Http\Controllers\DocumentsModulairesController;
use App\Http\Controllers\FraisCorrectionController;
use App\Http\Controllers\InscriptionController;
use App\Http\Controllers\PresenceController;
use App\Http\Controllers\ThemeController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EleveController;
use App\Http\Controllers\EmargementController;
use App\Http\Controllers\EnseignantController;
use App\Http\Controllers\ClasseController;
use App\Http\Controllers\EvaluationController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\ConfigurationController;
use App\Http\Controllers\ProgrammeController;
use App\Http\Controllers\TeacherSalaryController;
use App\Http\Controllers\AbonnementController;
use App\Http\Controllers\RevendeurController;
use App\Http\Controllers\MaintenanceController;
use App\Http\Controllers\AppelEpreuveController;
use App\Http\Controllers\ResultatNationalController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\AssistantController;

Route::get('/', function () {
    return redirect()->route('login');
});

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.post');
Route::post('/login/select-school', [AuthController::class, 'selectSchool'])->name('login.select-school');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

// Page publique requise par Play Console / App Store — jamais derriere l'auth
// ni bloquee par le mode maintenance (voir CheckMaintenanceMode).
Route::view('/politique-confidentialite', 'legal.confidentialite')->name('legal.confidentialite');

// Public payment-provider callback (server-to-server) — no auth, CSRF-exempt
// via bootstrap/app.php ('abonnements/webhook/*'). Signature verified for EVERY provider
// (AbonnementPaymentService::verifyWebhook) : no configured secret = rejected.
Route::post('/abonnements/webhook/{provider}', [AbonnementController::class, 'webhook'])->name('abonnements.webhook');
// Page publique « Reçu authentique », ouverte par le QR code d'un reçu d'abonnement (clé liée au numéro et au montant).
// Vérification publique d'un relevé ou d'une liste de la formation modulaire (QR code).
Route::get('/modulaire/verifier/{code}/{cle}', [DocumentsModulairesController::class, 'verifier'])
    ->where(['code' => '(RN|RC|LS|LA|CF)P?-[0-9]+-[0-9]+', 'cle' => '[0-9a-f]{16}'])->middleware('throttle:30,1')->name('modulaire.verifier');
Route::get('/abonnements/recu/{numero}/{cle}', [AbonnementController::class, 'verifierRecu'])
    ->where(['numero' => 'AB-[0-9]{4}-[0-9]+', 'cle' => '[0-9a-f]{20}'])->middleware('throttle:30,1')->name('abonnements.recu.verifier');
// Demande de compte d'un enseignant, par le lien (ou le QR code) de son école : rien n'est ouvert sans validation.
Route::get('/inscription-enseignant/{code}', [\App\Http\Controllers\ComptesEnseignantsController::class, 'formulaire'])
    ->where('code', '[a-z0-9]{10}')->middleware('throttle:30,1')->name('inscription-enseignant.formulaire');
Route::post('/inscription-enseignant/{code}', [\App\Http\Controllers\ComptesEnseignantsController::class, 'demander'])
    ->where('code', '[a-z0-9]{10}')->middleware('throttle:10,1')->name('inscription-enseignant.demander');
Route::get('/inscription-enseignant/{code}/envoyee', [\App\Http\Controllers\ComptesEnseignantsController::class, 'envoyee'])
    ->where('code', '[a-z0-9]{10}')->middleware('throttle:30,1')->name('inscription-enseignant.envoyee');

Route::middleware(['auth'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/profil', [\App\Http\Controllers\ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('/profil', [\App\Http\Controllers\ProfileController::class, 'updateInfo'])->name('profile.update');
    Route::put('/profil/ecole-sur-csb', [\App\Http\Controllers\ProfileController::class, 'updateEcoleSurCsb'])->name('profile.ecole-csb');
    Route::put('/profil/mot-de-passe', [\App\Http\Controllers\ProfileController::class, 'updatePassword'])->name('profile.password.update');
    Route::get('/mot-de-passe/changer', [\App\Http\Controllers\ProfileController::class, 'forcePassword'])->name('password.force');
    Route::put('/mot-de-passe/changer', [\App\Http\Controllers\ProfileController::class, 'forcePasswordUpdate'])->name('password.force.update');
    Route::get('/documentation', function () {
        return view('documentation.index');
    })->name('documentation.index');
    Route::get('/documentation/download/{format}', [\App\Http\Controllers\DocumentationController::class, 'download'])->name('documentation.download');

    // Support CSB : tickets auprès de Computer Service Barry, pour chaque utilisateur.
    Route::get('/support-csb', [\App\Http\Controllers\SupportCsbController::class, 'index'])->name('support-csb.index');
    Route::get('/support-csb/nouveau', [\App\Http\Controllers\SupportCsbController::class, 'create'])->name('support-csb.create');
    Route::post('/support-csb', [\App\Http\Controllers\SupportCsbController::class, 'store'])->middleware('throttle:10,1')->name('support-csb.store');
    Route::get('/support-csb/{numero}', [\App\Http\Controllers\SupportCsbController::class, 'show'])->where('numero', 'TCK-\d{4}-\d+')->name('support-csb.show');
    Route::post('/support-csb/{numero}/messages', [\App\Http\Controllers\SupportCsbController::class, 'reply'])->where('numero', 'TCK-\d{4}-\d+')->middleware('throttle:20,1')->name('support-csb.reply');
    Route::get('/support-csb/{numero}/messages/{message}/piece-jointe', [\App\Http\Controllers\SupportCsbController::class, 'attachment'])->where('numero', 'TCK-\d{4}-\d+')->whereNumber('message')->name('support-csb.attachment');
    Route::post('/assistant/chat', [AssistantController::class, 'chat'])->name('assistant.chat');
    Route::post('/notifications/{id}/read', [DashboardController::class, 'markNotificationAsRead'])->name('notifications.read');
    // Notifications sur cet appareil (site installé ou navigateur), même KalanNet fermé.
    Route::post('/push/abonnement', [\App\Http\Controllers\PushController::class, 'abonnerWeb'])->middleware('throttle:20,1')->name('push.abonner');
    Route::delete('/push/abonnement', [\App\Http\Controllers\PushController::class, 'desabonnerWeb'])->middleware('throttle:20,1')->name('push.desabonner');
    Route::post('/bienvenue/vue', [\App\Http\Controllers\BienvenueController::class, 'vue'])->name('bienvenue.vue');
    Route::post('/dashboard/abonnements/{abonnement}/annuler', [DashboardController::class, 'annulerAbonnement'])->name('dashboard.abonnements.annuler');
    Route::delete('/dashboard/abonnements/{abonnement}', [DashboardController::class, 'supprimerAbonnement'])->name('dashboard.abonnements.supprimer');
    Route::put('/dashboard/abonnements/{abonnement}/dates', [DashboardController::class, 'updateSubscriptionDates'])->name('dashboard.abonnements.dates');

    // Élèves
    Route::match(['get', 'post'], '/eleves', [EleveController::class, 'index'])->name('eleves.index');
    Route::get('/eleves/dossiers', [EleveController::class, 'dossiers'])->name('eleves.dossiers');
    Route::match(['get', 'post'], '/eleves/cartes-scolaires', [EleveController::class, 'cartes'])->name('eleves.cartes');
    Route::post('/eleves/cartes-scolaires/pdf', [EleveController::class, 'downloadCartesPdf'])->name('eleves.cartes.pdf');
    Route::post('/eleves/cartes-scolaires/apercu', [EleveController::class, 'apercuCartes'])->name('eleves.cartes.apercu');
    Route::post('/eleves/bons-fournitures', [EleveController::class, 'bonsFournituresClasse'])->name('eleves.bons-fournitures')->middleware('profil:fournitures');
    // Remise des fournitures : vérification par le QR code du bon, enregistrement d'un clic, liste par classe.
    Route::get('/fournitures', [\App\Http\Controllers\FournituresController::class, 'classe'])->name('fournitures.classe')->middleware('profil:fournitures');
    Route::get('/fournitures/verifier/{eleve}', [\App\Http\Controllers\FournituresController::class, 'verifier'])->whereNumber('eleve')->name('fournitures.verifier')->middleware('profil:fournitures');
    Route::post('/fournitures/remise-globale', [\App\Http\Controllers\FournituresController::class, 'remiseGlobale'])->name('fournitures.remise-globale')->middleware('profil:fournitures');
    Route::get('/fournitures/recus', [\App\Http\Controllers\FournituresController::class, 'recus'])->name('fournitures.recus')->middleware('profil:fournitures');
    Route::post('/fournitures/montant-garantie', [\App\Http\Controllers\FournituresController::class, 'reglerMontant'])->name('fournitures.montant')->middleware('profil:fournitures');
    Route::post('/fournitures/{eleve}/remise', [\App\Http\Controllers\FournituresController::class, 'remettre'])->whereNumber('eleve')->name('fournitures.remettre')->middleware('profil:fournitures');
    Route::delete('/fournitures/{eleve}/remise', [\App\Http\Controllers\FournituresController::class, 'annuler'])->whereNumber('eleve')->name('fournitures.annuler')->middleware('profil:fournitures');
    // Tenue scolaire (établissements privés) : prix par classe, encaissements dans la caisse Tenue, reçus, versements vers la grande caisse.
    Route::middleware('profil:tenues')->prefix('tenues')->name('tenues.')->group(function () {
        Route::get('/ventes', [\App\Http\Controllers\TenueScolaireController::class, 'ventes'])->name('ventes');
        Route::post('/prix', [\App\Http\Controllers\TenueScolaireController::class, 'tarifs'])->name('tarifs');
        Route::post('/encaisser', [\App\Http\Controllers\TenueScolaireController::class, 'encaisser'])->name('encaisser');
        Route::get('/recus', [\App\Http\Controllers\TenueScolaireController::class, 'recus'])->name('recus');
        Route::get('/ventes/{id}', [\App\Http\Controllers\TenueScolaireController::class, 'vente'])->whereNumber('id')->name('vente');
        Route::post('/ventes/{id}/paiements', [\App\Http\Controllers\TenueScolaireController::class, 'payer'])->whereNumber('id')->name('payer');
        Route::post('/ventes/{id}/annuler', [\App\Http\Controllers\TenueScolaireController::class, 'annulerVente'])->whereNumber('id')->name('vente.annuler');
        Route::post('/paiements/{id}/annuler', [\App\Http\Controllers\TenueScolaireController::class, 'annulerPaiement'])->whereNumber('id')->name('paiement.annuler');
        Route::get('/paiements/{id}/recu', [\App\Http\Controllers\TenueScolaireController::class, 'recu'])->whereNumber('id')->name('recu');
        Route::get('/caisse', [\App\Http\Controllers\TenueScolaireController::class, 'caisse'])->name('caisse');
        Route::post('/versements', [\App\Http\Controllers\TenueScolaireController::class, 'verser'])->name('verser');
        Route::post('/versements/{id}', [\App\Http\Controllers\TenueScolaireController::class, 'traiterVersement'])->whereNumber('id')->name('versement.traiter');
    });
    Route::get('/eleves/{id}/certificat-frequentation', [EleveController::class, 'certificatFrequentation'])->whereNumber('id')->name('eleves.certificat-frequentation');
    Route::get('/eleves/{id}/bon-fournitures', [EleveController::class, 'bonFournitures'])->whereNumber('id')->name('eleves.bon-fournitures')->middleware('profil:fournitures');
    Route::post('/eleves/cartes-scolaires/cachet', [EleveController::class, 'enregistrerCachet'])->name('eleves.cartes.cachet');
    Route::delete('/eleves/cartes-scolaires/cachet', [EleveController::class, 'supprimerCachet'])->name('eleves.cartes.cachet.supprimer');
    Route::post('/eleves/liste/pdf', [EleveController::class, 'downloadListPdf'])->name('eleves.list.pdf');
    Route::post('/eleves/liste/excel', [EleveController::class, 'downloadListExcel'])->name('eleves.list.excel');
    Route::get('/eleves/transferts/{id}/fiche', [EleveController::class, 'transferCertificate'])->name('eleves.transfer.fiche');
    Route::get('/eleves/photos', [EleveController::class, 'photos'])->name('eleves.photos');
    Route::post('/eleves/date-inscription', [EleveController::class, 'dateInscriptionClasse'])->name('eleves.date-inscription');
    Route::post('/eleves/{id}/photo', [EleveController::class, 'updatePhoto'])->whereNumber('id')->middleware('throttle:60,1')->name('eleves.photo');
    Route::get('/eleves/{id}/edit', [EleveController::class, 'edit'])->name('eleves.edit');
    Route::put('/eleves/{id}', [EleveController::class, 'update'])->name('eleves.update');
    Route::post('/eleves/{id}/transfert', [EleveController::class, 'transfer'])->name('eleves.transfer');
    Route::post('/eleves/{id}/reintegrer', [EleveController::class, 'reintegrate'])->name('eleves.reintegrate');
    Route::delete('/eleves/{id}', [EleveController::class, 'destroy'])->name('eleves.destroy');
    Route::get('/eleves/{id}', [EleveController::class, 'show'])->name('eleves.show');

    // Enseignants
    Route::get('/enseignants', [EnseignantController::class, 'index'])->name('enseignants.index');
    Route::post('/enseignants/search', [EnseignantController::class, 'index'])->name('enseignants.search');
    Route::get('/enseignants/create', [EnseignantController::class, 'create'])->name('enseignants.create');
    Route::get('/enseignants/importer', [EnseignantController::class, 'importForm'])->name('enseignants.import');
    Route::post('/enseignants/importer', [EnseignantController::class, 'import'])->name('enseignants.import.store');
    Route::get('/enseignants/importer/modele', [EnseignantController::class, 'importTemplate'])->name('enseignants.import.template');
    Route::get('/enseignants/exporter', [EnseignantController::class, 'export'])->name('enseignants.export');
    // Comptes des enseignants : demandes à valider, lien d'inscription, création en groupe (Admin ou permission dédiée).
    Route::get('/enseignants/comptes', [\App\Http\Controllers\ComptesEnseignantsController::class, 'index'])->name('comptes-enseignants.index');
    Route::get('/enseignants/comptes/affiche', [\App\Http\Controllers\ComptesEnseignantsController::class, 'affiche'])->name('comptes-enseignants.affiche');
    Route::post('/enseignants/comptes/lien', [\App\Http\Controllers\ComptesEnseignantsController::class, 'lien'])->name('comptes-enseignants.lien');
    Route::post('/enseignants/comptes/traiter', [\App\Http\Controllers\ComptesEnseignantsController::class, 'traiter'])->name('comptes-enseignants.traiter');
    Route::post('/enseignants/comptes/groupe', [\App\Http\Controllers\ComptesEnseignantsController::class, 'creerEnGroupe'])->middleware('throttle:10,1')->name('comptes-enseignants.groupe');
    Route::post('/enseignants', [EnseignantController::class, 'store'])->name('enseignants.store');
    Route::get('/enseignants/emargements', [EmargementController::class, 'index'])->name('enseignants.emargements')->middleware('profil:emargements');
    Route::post('/enseignants/emargements/filter', [EmargementController::class, 'index'])->name('enseignants.emargements.filter')->middleware('profil:emargements');
    Route::post('/enseignants/emargements', [EmargementController::class, 'store'])->name('enseignants.emargements.store')->middleware('profil:emargements');
    Route::put('/enseignants/emargements/{id}', [EmargementController::class, 'update'])->name('enseignants.emargements.update')->middleware('profil:emargements');
    Route::patch('/enseignants/emargements/{id}/validate', [EmargementController::class, 'validateEmargement'])->name('enseignants.emargements.validate')->middleware('profil:emargements');
    Route::delete('/enseignants/emargements/{id}', [EmargementController::class, 'destroy'])->name('enseignants.emargements.destroy')->middleware('profil:emargements');
    Route::get('/enseignants/presences', [PresenceController::class, 'index'])->name('enseignants.presences')->middleware('profil:presences');
    Route::post('/enseignants/presences/filter', [PresenceController::class, 'index'])->name('enseignants.presences.filter')->middleware('profil:presences');
    Route::post('/enseignants/presences', [PresenceController::class, 'store'])->name('enseignants.presences.store')->middleware('profil:presences');
    Route::put('/enseignants/presences/{id}', [PresenceController::class, 'update'])->name('enseignants.presences.update')->middleware('profil:presences');
    Route::patch('/enseignants/presences/{id}/validate', [PresenceController::class, 'validatePresence'])->name('enseignants.presences.validate')->middleware('profil:presences');
    Route::delete('/enseignants/presences/{id}', [PresenceController::class, 'destroy'])->name('enseignants.presences.destroy')->middleware('profil:presences');
    Route::get('/enseignants/heures-supplementaires', [\App\Http\Controllers\HeuresSupplementairesController::class, 'index'])->name('enseignants.heures-sup');
    Route::get('/enseignants/heures-supplementaires/pdf', [\App\Http\Controllers\HeuresSupplementairesController::class, 'pdf'])->name('enseignants.heures-sup.pdf');
    Route::get('/enseignants/salaires', [TeacherSalaryController::class, 'index'])->name('enseignants.salaires');
    Route::get('/enseignants/salaires/etat', [TeacherSalaryController::class, 'etat'])->name('enseignants.salaires.etat');
    Route::get('/enseignants/salaires/etat/pdf', [TeacherSalaryController::class, 'etatPdf'])->name('enseignants.salaires.etat.pdf');
    Route::get('/enseignants/salaires/bulletin', [TeacherSalaryController::class, 'bulletin'])->name('enseignants.salaires.bulletin');
    Route::post('/enseignants/salaires/paiement', [TeacherSalaryController::class, 'storePayment'])->name('enseignants.salaires.pay');
    Route::get('/enseignants/{id}', [EnseignantController::class, 'show'])->name('enseignants.show');
    Route::get('/enseignants/{id}/edit', [EnseignantController::class, 'edit'])->name('enseignants.edit');
    Route::controller(\App\Http\Controllers\EnseignantExperienceController::class)->group(function () {
        Route::post('/enseignants/{id}/experiences', 'ajouter')->whereNumber('id')->name('enseignants.experiences.store');
        Route::delete('/enseignants/{id}/experiences/{experience}', 'retirer')->whereNumber(['id', 'experience'])->name('enseignants.experiences.destroy');
        Route::get('/enseignants/{id}/fiche-actualisation', 'fiche')->whereNumber('id')->name('enseignants.fiche-actualisation');
        Route::post('/enseignants/{id}/actualiser', 'actualiser')->whereNumber('id')->name('enseignants.actualiser');
    });
    Route::put('/enseignants/{id}', [EnseignantController::class, 'update'])->name('enseignants.update');
    Route::patch('/enseignants/{id}/archive', [EnseignantController::class, 'archive'])->name('enseignants.archive');
    Route::patch('/enseignants/{id}/reactivate', [EnseignantController::class, 'reactivate'])->name('enseignants.reactivate');
    Route::delete('/enseignants/{id}', [EnseignantController::class, 'destroy'])->name('enseignants.destroy');

    // Classes
    Route::get('/classes', [ClasseController::class, 'index'])->name('classes.index');
    Route::put('/classes/{id}/matieres-trimestre', [ClasseController::class, 'matieresTrimestre'])->whereNumber('id')->name('classes.matieres-trimestre');
    Route::get('/classes/associations/officielles', [ClasseController::class, 'associations'])->name('classes.associations');
    Route::put('/classes/associations/officielles', [ClasseController::class, 'updateAssociations'])->name('classes.associations.update');
    Route::get('/classes/create', [ClasseController::class, 'create'])->name('classes.create');
    Route::post('/classes', [ClasseController::class, 'store'])->name('classes.store');
    Route::get('/classes/{id}', [ClasseController::class, 'show'])->name('classes.show');
    Route::get('/classes/{id}/edit', [ClasseController::class, 'edit'])->name('classes.edit');
    Route::put('/classes/{id}', [ClasseController::class, 'update'])->name('classes.update');
    Route::delete('/classes/{id}/eleves/reinitialiser', [ClasseController::class, 'resetStudents'])->name('classes.students.reset');
    Route::delete('/classes/{id}', [ClasseController::class, 'destroy'])->name('classes.destroy');

    // Programmes officiels
    Route::get('/programmes', [ProgrammeController::class, 'index'])->name('programmes.index')->middleware('profil:programmes');
    Route::get('/programmes/create', [ProgrammeController::class, 'create'])->name('programmes.create')->middleware('profil:programmes');
    Route::post('/programmes', [ProgrammeController::class, 'store'])->name('programmes.store')->middleware('profil:programmes');
    Route::get('/programmes/pdf/download', [ProgrammeController::class, 'downloadPDF'])->name('programmes.pdf.download')->middleware('profil:programmes');
    Route::get('/programmes/{id}/edit', [ProgrammeController::class, 'edit'])->name('programmes.edit')->middleware('profil:programmes');
    Route::put('/programmes/{id}', [ProgrammeController::class, 'update'])->name('programmes.update')->middleware('profil:programmes');
    Route::delete('/programmes/{id}', [ProgrammeController::class, 'destroy'])->name('programmes.destroy')->middleware('profil:programmes');

    // Évaluations
    Route::get('/billets-entree', [\App\Http\Controllers\BilletEntreeController::class, 'index'])->name('billets-entree.index')->middleware('profil:appels_epreuves');
    Route::post('/billets-entree', [\App\Http\Controllers\BilletEntreeController::class, 'store'])->name('billets-entree.store')->middleware('profil:appels_epreuves');
    Route::get('/billets-entree/{id}', [\App\Http\Controllers\BilletEntreeController::class, 'billet'])->whereNumber('id')->name('billets-entree.billet')->middleware('profil:appels_epreuves');
    Route::delete('/billets-entree/{id}', [\App\Http\Controllers\BilletEntreeController::class, 'destroy'])->whereNumber('id')->name('billets-entree.destroy')->middleware('profil:appels_epreuves');
    Route::get('/appels-epreuves', [AppelEpreuveController::class, 'index'])->name('appels-epreuves.index')->middleware('profil:appels_epreuves');
    Route::get('/appels-epreuves/create', [AppelEpreuveController::class, 'create'])->name('appels-epreuves.create')->middleware('profil:appels_epreuves');
    Route::post('/appels-epreuves', [AppelEpreuveController::class, 'store'])->name('appels-epreuves.store')->middleware('profil:appels_epreuves');
    Route::get('/appels-epreuves/{id}/modifier', [AppelEpreuveController::class, 'edit'])->whereNumber('id')->name('appels-epreuves.edit')->middleware('profil:appels_epreuves');
    Route::put('/appels-epreuves/{id}', [AppelEpreuveController::class, 'update'])->whereNumber('id')->name('appels-epreuves.update')->middleware('profil:appels_epreuves');
    // Enseignement supérieur (LMD) : notes par élément constitutif et résultats des classes de licence
    Route::prefix('/universite/classes')->name('universite.')->controller(\App\Http\Controllers\UniversiteNotesController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{id}', 'classe')->whereNumber('id')->name('classe');
        Route::get('/{id}/elements/{ecue}', 'saisie')->whereNumber(['id', 'ecue'])->name('saisie');
        Route::post('/{id}/elements/{ecue}/notes', 'enregistrer')->whereNumber(['id', 'ecue'])->name('notes');
        Route::get('/{id}/resultats', 'resultats')->whereNumber('id')->name('resultats');
    });
    Route::prefix('/universite/classes')->name('universite.')->controller(\App\Http\Controllers\UniversiteDeliberationController::class)->group(function () {
        Route::get('/{id}/deliberation', 'show')->whereNumber('id')->name('deliberation');
        Route::post('/{id}/deliberation', 'enregistrer')->whereNumber('id')->name('deliberation.enregistrer');
        Route::post('/{id}/deliberation/arreter', 'arreter')->whereNumber('id')->name('deliberation.arreter');
        Route::post('/{id}/deliberation/rouvrir', 'rouvrir')->whereNumber('id')->name('deliberation.rouvrir');
        Route::get('/{id}/proces-verbal', 'pv')->whereNumber('id')->name('pv');
        Route::get('/{id}/releves', 'releves')->whereNumber('id')->name('releves');
    });
    Route::prefix('/universite')->name('universite.')->controller(\App\Http\Controllers\UniversiteEnseignantsController::class)->group(function () {
        Route::get('/enseignants', 'index')->name('enseignants');
        Route::post('/enseignants/grades', 'grades')->name('enseignants.grades');
        Route::get('/seances', 'seances')->name('seances');
        Route::post('/seances', 'enregistrer')->name('seances.enregistrer');
        Route::post('/seances/validation', 'valider')->name('seances.valider');
        Route::delete('/seances/{id}', 'supprimer')->whereNumber('id')->name('seances.supprimer');
    });

    // Formation modulaire : notes par module et par session
    Route::prefix('/modulaire/classes')->name('modulaire.')->controller(NotesModulairesController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{id}', 'classe')->whereNumber('id')->name('classe');
        Route::get('/{id}/modules/{module}', 'saisie')->whereNumber(['id', 'module'])->name('saisie');
        Route::post('/{id}/modules/{module}/notes', 'enregistrer')->whereNumber(['id', 'module'])->name('notes');
        Route::post('/{id}/modules/{module}/arreter', 'arreter')->whereNumber(['id', 'module'])->name('arreter');
        Route::post('/{id}/modules/{module}/session-suivante', 'sessionSuivante')->whereNumber(['id', 'module'])->name('session-suivante');
        Route::post('/{id}/changer-cohorte', 'changerCohorte')->whereNumber('id')->name('changer-cohorte');
    });
    // Formation modulaire, lot 8 : anciens apprenants (insertion) et listes finales transmises à l'Académie.
    Route::controller(\App\Http\Controllers\AnciensApprenantsController::class)->group(function () {
        Route::get('/modulaire/anciens', 'index')->name('modulaire.anciens');
        Route::post('/modulaire/classes/{id}/anciens', 'inscrire')->whereNumber('id')->name('modulaire.anciens.inscrire');
        Route::put('/modulaire/anciens/{id}', 'update')->whereNumber('id')->name('modulaire.anciens.update');
        Route::delete('/modulaire/anciens/{id}', 'destroy')->whereNumber('id')->name('modulaire.anciens.destroy');
    });
    Route::post('/modulaire/classes/{id}/transmettre', [\App\Http\Controllers\TransmissionsModulairesController::class, 'transmettre'])->whereNumber('id')->name('modulaire.transmettre');
    Route::get('/modulaire/rapport/{type}', [\App\Http\Controllers\RapportEtpController::class, 'telecharger'])->whereIn('type', ['rentree', 'fin', 'succinct'])->name('modulaire.rapport');
    Route::get('/territoire/listes-modulaires', [\App\Http\Controllers\TransmissionsModulairesController::class, 'territoire'])->name('territoire.listes-modulaires');
    Route::get('/territoire/listes-modulaires/{id}/pdf', [\App\Http\Controllers\TransmissionsModulairesController::class, 'pdf'])->whereNumber('id')->name('territoire.listes-modulaires.pdf');
    // Formation modulaire côté parents : relevé de l'enfant (sessions arrêtées seulement)
    Route::get('/parent/modulaire/{eleve}/releve/{type}', [\App\Http\Controllers\ParentModulaireController::class, 'releve'])
        ->whereNumber('eleve')->whereIn('type', ['notes', 'competences'])->name('parent.modulaire.releve');
    // Licence côté parents : relevé de l'enfant (délibération arrêtée seulement)
    Route::get('/parent/licence/{eleve}/releve/{type}', [\App\Http\Controllers\ParentLicenceController::class, 'releve'])
        ->whereNumber('eleve')->where('type', 'S[1-6]|annee')->name('parent.licence.releve');
    Route::controller(FraisCorrectionController::class)->group(function () {
        Route::get('/modulaire/classes/{id}/formateurs', 'formateurs')->whereNumber('id')->name('modulaire.formateurs');
        Route::post('/modulaire/classes/{id}/formateurs', 'enregistrerFormateurs')->whereNumber('id')->name('modulaire.formateurs.enregistrer');
        Route::get('/modulaire/frais-correction', 'index')->name('modulaire.frais');
        Route::get('/modulaire/frais-correction/pdf', 'pdf')->name('modulaire.frais.pdf');
        Route::post('/modulaire/frais-correction/paiements', 'payer')->name('modulaire.frais.payer');
        Route::put('/configuration/modulaire/frais-correction', 'reglage')->name('configuration.modulaire.frais');
        Route::put('/configuration/modulaire/regles-calcul', 'regles')->name('configuration.modulaire.regles');
        Route::put('/configuration/modulaire/signataire', 'signataire')->name('configuration.modulaire.signataire');
    });
    Route::prefix('/modulaire/classes/{id}/documents')->whereNumber('id')->name('modulaire.documents.')->controller(DocumentsModulairesController::class)->group(function () {
        Route::get('/liste', 'liste')->name('liste');
        Route::get('/modules/{module}', 'resultatModule')->whereNumber('module')->name('module');
        Route::get('/releves/{type}', 'releves')->whereIn('type', ['notes', 'competences'])->name('releves');
        Route::get('/releves/{type}/apprenants', 'apprenants')->whereIn('type', ['notes', 'competences'])->name('apprenants');
        Route::get('/releves/{type}/{eleve}', 'releve')->whereIn('type', ['notes', 'competences'])->whereNumber('eleve')->name('releve');
        Route::get('/frequentation/{eleve}', 'frequentation')->whereNumber('eleve')->name('frequentation');
        Route::get('/resultats', 'resultats')->name('resultats');
        Route::get('/dettes/{sorte}', 'dettes')->whereIn('sorte', ['sans', 'avec'])->name('dettes');
        Route::post('/maquette', 'maquette')->name('maquette');
        Route::post('/attestations/recues', 'attestationsRecues')->name('attestations.recues');
        Route::post('/attestations/{eleve}/remettre', 'remettreAttestation')->whereNumber('eleve')->name('attestations.remettre');
    });

    Route::match(['get', 'post'], '/evaluations', [EvaluationController::class, 'index'])->name('evaluations.index')->middleware('profil:evaluations');
    Route::get('/evaluations/create', [EvaluationController::class, 'create'])->name('evaluations.create')->middleware('profil:evaluations');
    Route::post('/evaluations/store', [EvaluationController::class, 'store'])->name('evaluations.store')->middleware('profil:evaluations');
    Route::get('/evaluations/classes/{idClasse}/matieres', [EvaluationController::class, 'matieresByClasse'])->name('evaluations.classes.matieres')->middleware('profil:evaluations');
    Route::post('/evaluations/eleves', [EvaluationController::class, 'students'])->name('evaluations.eleves')->middleware('profil:evaluations');
    Route::get('/evaluations/{id}/programme', [EvaluationController::class, 'editProgramme'])->name('evaluations.programme.edit')->middleware('profil:evaluations');
    Route::put('/evaluations/{id}/programme', [EvaluationController::class, 'updateProgramme'])->name('evaluations.programme.update')->middleware('profil:evaluations');
    Route::get('/evaluations/{id}/edit', [EvaluationController::class, 'edit'])->name('evaluations.edit')->middleware('profil:evaluations');
    Route::put('/evaluations/{id}', [EvaluationController::class, 'update'])->name('evaluations.update')->middleware('profil:evaluations');
    Route::patch('/evaluations/{id}/validate-notes', [EvaluationController::class, 'validateNotes'])->name('evaluations.validate-notes')->middleware('profil:evaluations');
    Route::post('/evaluations/{id}/note-classe', [EvaluationController::class, 'noteClasse'])->name('evaluations.note-classe')->middleware('profil:evaluations');
    Route::delete('/evaluations/{id}', [EvaluationController::class, 'destroy'])->name('evaluations.destroy')->middleware('profil:evaluations');
    Route::get('/evaluations/fiches-vierges', [EvaluationController::class, 'fichesVierges'])->name('evaluations.fiches-vierges')->middleware('profil:evaluations');
    Route::get('/evaluations/saisie-rapide/charger', [\App\Http\Controllers\SaisieRapideNotesController::class, 'charger'])->name('evaluations.saisie-rapide.charger')->middleware('profil:evaluations');
    Route::post('/evaluations/saisie-rapide', [\App\Http\Controllers\SaisieRapideNotesController::class, 'enregistrer'])->name('evaluations.saisie-rapide.enregistrer')->middleware('profil:evaluations');
    Route::get('/evaluations/saisie-conduite/charger', [\App\Http\Controllers\SaisieConduiteController::class, 'charger'])->name('evaluations.saisie-conduite.charger')->middleware('profil:evaluations');
    Route::post('/evaluations/saisie-conduite', [\App\Http\Controllers\SaisieConduiteController::class, 'enregistrer'])->name('evaluations.saisie-conduite.enregistrer')->middleware('profil:evaluations');
    Route::get('/evaluations/fiches-vierges/pdf', [EvaluationController::class, 'fichesViergesPdf'])->name('evaluations.fiches-vierges.pdf')->middleware('profil:evaluations');
    Route::get('/evaluations/{id}/pdf', [EvaluationController::class, 'downloadNotesPdf'])->name('evaluations.pdf')->middleware('profil:evaluations');
    Route::get('/evaluations/{id}', [EvaluationController::class, 'show'])->name('evaluations.show')->middleware('profil:evaluations');

    // Finances
    Route::get('/finances', [FinanceController::class, 'index'])->name('finances.index');
    Route::get('/finances/planifications', [FinanceController::class, 'listeLegacyPlanifications'])->name('finances.planifications');
    Route::post('/finances/planifications/filter', [FinanceController::class, 'listeLegacyPlanifications'])->name('finances.planifications.filter');
    Route::get('/finances/planifications/ajouter', [FinanceController::class, 'createLegacyPlanification'])->name('finances.planifications.create');
    Route::post('/finances/planifications', [FinanceController::class, 'storeLegacyPlanification'])->name('finances.planifications.store');
    Route::get('/finances/planifications/eleves', [FinanceController::class, 'formuleEleves'])->name('finances.planifications.eleves');
    Route::put('/finances/planifications/eleves', [FinanceController::class, 'changerFormuleEleves'])->name('finances.planifications.eleves.update');
    Route::get('/finances/planifications/modifier', [FinanceController::class, 'editGroupePlanifications'])->name('finances.planifications.groupe.edit');
    Route::put('/finances/planifications/modifier', [FinanceController::class, 'updateGroupePlanifications'])->name('finances.planifications.groupe.update');
    Route::put('/finances/planifications/{id}', [FinanceController::class, 'updateLegacyPlanification'])->name('finances.planifications.update');
    Route::delete('/finances/planifications/{id}', [FinanceController::class, 'deleteLegacyPlanification'])->name('finances.planifications.destroy');
    Route::get('/finances/paiements', [FinanceController::class, 'listePaiements'])->name('finances.paiements');
    Route::post('/finances/paiements/filter', [FinanceController::class, 'filterPaiements'])->name('finances.paiements.filter');
    Route::match(['get', 'post'], '/finances/paiements/historique', [FinanceController::class, 'historiquePaiements'])->name('finances.paiements.historique');
    Route::get('/finances/paiements/historique/export', [FinanceController::class, 'exportHistoriquePaiements'])->name('finances.paiements.historique.export');
    Route::get('/finances/paiements/eleves/{id}/contexte', [FinanceController::class, 'contexteEleve'])->name('finances.paiements.eleves.contexte');
    Route::post('/finances/paiements/frais', [FinanceController::class, 'storeFraisScolaire'])->name('finances.paiements.frais.store');
    Route::post('/finances/paiements/reductions', [FinanceController::class, 'storeReductionConfig'])->name('finances.paiements.reductions.store');
    Route::post('/finances/paiements/plans', [FinanceController::class, 'generatePlanPaiement'])->name('finances.paiements.plans.store');
    Route::get('/finances/subventions-etat', [FinanceController::class, 'subventionsEtat'])->name('finances.subventions-etat')->middleware('profil:subventions');
    Route::post('/finances/subventions-etat', [FinanceController::class, 'storeSubventionEtat'])->name('finances.subventions-etat.store')->middleware('profil:subventions');
    Route::post('/finances/paiements/groupes', [FinanceController::class, 'storePaiementsGroupes'])->name('finances.paiements.groupes.store');
    Route::post('/finances/paiements', [FinanceController::class, 'storePaiement'])->name('finances.paiements.store');
    Route::put('/finances/paiements/{id}', [FinanceController::class, 'updatePaiement'])->name('finances.paiements.update');
    Route::delete('/finances/paiements/{id}', [FinanceController::class, 'cancelPaiement'])->name('finances.paiements.cancel');
    Route::get('/finances/caisse', [FinanceController::class, 'showCaisse'])->name('finances.caisse');
    Route::post('/finances/caisse', [FinanceController::class, 'storeCaisse'])->name('finances.caisse.store');
    Route::get('/finances/depenses', [FinanceController::class, 'depenses'])->name('finances.depenses');
    Route::post('/finances/caisse/encaissements', [FinanceController::class, 'storeEncaissement'])->name('finances.encaissements.store');
    Route::post('/finances/caisse/decaissements', [FinanceController::class, 'storeDecaissement'])->name('finances.decaissements.store');
    Route::patch('/finances/caisse/decaissements/{id}/validate', [FinanceController::class, 'validateDecaissement'])->name('finances.decaissements.validate');
    Route::get('/finances/banques', [FinanceController::class, 'banques'])->name('finances.banques');
    Route::post('/finances/banques', [FinanceController::class, 'storeBanque'])->name('finances.banques.store');
    Route::put('/finances/banques/{id}', [FinanceController::class, 'updateBanque'])->name('finances.banques.update');
    Route::get('/finances/versements', [FinanceController::class, 'versements'])->name('finances.versements');
    Route::post('/finances/versements', [FinanceController::class, 'storeVersement'])->name('finances.versements.store');
    Route::get('/finances/retraits', [FinanceController::class, 'retraits'])->name('finances.retraits');
    Route::post('/finances/retraits', [FinanceController::class, 'storeRetrait'])->name('finances.retraits.store');
    Route::patch('/finances/retraits/{id}/validate', [FinanceController::class, 'validateRetrait'])->name('finances.retraits.validate');
    Route::get('/finances/paiements/recus', [FinanceController::class, 'imprimerRecus'])->name('finances.paiements.recus');
    Route::get('/finances/paiements/{id}/thermique', [FinanceController::class, 'downloadRecuThermique'])->name('finances.paiements.thermique');
    Route::get('/finances/paiements/{id}/download', [FinanceController::class, 'downloadRecu'])->name('finances.paiements.download');
    Route::get('/abonnements', [AbonnementController::class, 'index'])->name('abonnements.index');
    Route::post('/abonnements/payer', [AbonnementController::class, 'payer'])->name('abonnements.payer');
    Route::post('/abonnements/paiements/manual-submit', [AbonnementController::class, 'manualSubmit'])->name('abonnements.paiements.manual');
    Route::post('/abonnements/paiements/{paiement}/approve', [AbonnementController::class, 'approvePaiement'])->name('abonnements.paiements.approve');
    Route::post('/abonnements/paiements/{paiement}/reject', [AbonnementController::class, 'rejectPaiement'])->name('abonnements.paiements.reject');
    Route::post('/abonnements/paiements/{paiement}/annuler', [AbonnementController::class, 'annulerPaiement'])->whereNumber('paiement')->name('abonnements.paiements.annuler');
    Route::delete('/abonnements/paiements/{paiement}', [AbonnementController::class, 'supprimerPaiement'])->whereNumber('paiement')->name('abonnements.paiements.supprimer');
    Route::post('/abonnements/offres', [AbonnementController::class, 'storeOffre'])->name('abonnements.offres.store');
    Route::put('/abonnements/offres/{offre}', [AbonnementController::class, 'updateOffre'])->name('abonnements.offres.update');
    Route::patch('/abonnements/offres/{offre}/statut', [AbonnementController::class, 'toggleOffre'])->name('abonnements.offres.toggle');
    Route::put('/abonnements/frais-adhesion', [AbonnementController::class, 'updateFraisAdhesion'])->name('abonnements.frais_adhesion.update');
    Route::post('/abonnements/numeros-depot', [AbonnementController::class, 'updateNumerosDepot'])->name('abonnements.numeros_depot.update');
    Route::get('/abonnements/paiements/{paiement}/recu', [AbonnementController::class, 'recu'])->whereNumber('paiement')->name('abonnements.paiements.recu');
    Route::post('/abonnements/paiements/{paiement}/recu/renvoyer', [AbonnementController::class, 'renvoyerRecu'])->whereNumber('paiement')->name('abonnements.paiements.recu.renvoyer');
    Route::get('/abonnements/paiements/{reference}', [AbonnementController::class, 'paiement'])->name('abonnements.paiements.show');
    Route::get('/pedagogie/bulletins', [BulletinController::class, 'classes'])->name('pedagogie.bulletins.classes')->middleware('profil:bulletins');
    Route::get('/pedagogie/resultats-trimestriels', [\App\Http\Controllers\ResultatsTrimestrielsController::class, 'index'])->name('pedagogie.resultats-trimestriels')->middleware('profil:bulletins');
    Route::get('/pedagogie/resultats-trimestriels/pdf', [\App\Http\Controllers\ResultatsTrimestrielsController::class, 'pdf'])->name('pedagogie.resultats-trimestriels.pdf')->middleware('profil:bulletins');
    Route::get('/pedagogie/classes/{idClasse}/bulletins', [BulletinController::class, 'index'])->name('pedagogie.bulletins.index')->middleware('profil:bulletins');
    Route::get('/pedagogie/classes/{idClasse}/bulletins/tableau', [BulletinController::class, 'tableauNotes'])->name('pedagogie.bulletins.tableau')->middleware('profil:bulletins');
    Route::get('/pedagogie/classes/{idClasse}/bulletins/data', [BulletinController::class, 'data'])->name('pedagogie.bulletins.data')->middleware('profil:bulletins');
    Route::post('/pedagogie/classes/{idClasse}/bulletins/publish', [BulletinController::class, 'publishClassBulletins'])->name('pedagogie.bulletins.publish')->middleware('profil:bulletins');
    Route::delete('/pedagogie/classes/{idClasse}/bulletins/publish', [BulletinController::class, 'unpublishClassBulletins'])->name('pedagogie.bulletins.unpublish')->middleware('profil:bulletins');
    Route::post('/pedagogie/classes/{idClasse}/bulletins/pdf', [BulletinController::class, 'downloadClassBulletins'])->name('pedagogie.bulletins.classe.pdf')->middleware('profil:bulletins');
    Route::get('/pedagogie/bulletins/{id}/download', [BulletinController::class, 'downloadBulletin'])->name('pedagogie.bulletins.download')->middleware('profil:bulletins');
    Route::get('/pedagogie/classes/{idClasse}/bulletin-generator', [BulletinController::class, 'generatorPage'])->name('pedagogie.bulletins.generator')->middleware('profil:bulletins');
    Route::post('/pedagogie/classes/{idClasse}/bulletins/reglages', [BulletinController::class, 'reglages'])->name('pedagogie.bulletins.reglages')->middleware('profil:bulletins');
    Route::get('/pedagogie/classes/{idClasse}/bulletins/students', [BulletinController::class, 'studentsForBulletin'])->name('pedagogie.bulletins.students')->middleware('profil:bulletins');

    Route::get('/annonces', [AnnouncementController::class, 'index'])->name('annonces.index');
    Route::post('/annonces', [AnnouncementController::class, 'store'])->name('annonces.store');
    Route::post('/annonces/read-visible', [AnnouncementController::class, 'markVisibleAsRead'])->name('annonces.read-visible');
    Route::get('/proposition-passage', [\App\Http\Controllers\PropositionPassageController::class, 'index'])->name('proposition-passage.index');
    Route::post('/proposition-passage', [\App\Http\Controllers\PropositionPassageController::class, 'store'])->name('proposition-passage.store');
    Route::get('/proposition-passage/pdf', [\App\Http\Controllers\PropositionPassageController::class, 'pdf'])->name('proposition-passage.pdf');
    // Liste des candidats au DEF (modèle des CAP) : écoles qui ont une classe d'examen du fondamental.
    Route::get('/candidats-def', [\App\Http\Controllers\CandidatsDefController::class, 'index'])->name('candidats-def.index');
    Route::post('/candidats-def', [\App\Http\Controllers\CandidatsDefController::class, 'store'])->name('candidats-def.store');
    Route::get('/candidats-def/fichier', [\App\Http\Controllers\CandidatsDefController::class, 'fichier'])->name('candidats-def.fichier');
    Route::get('/candidats-bac', [\App\Http\Controllers\CandidatsBacController::class, 'index'])->name('candidats-bac.index');
    Route::post('/candidats-bac', [\App\Http\Controllers\CandidatsBacController::class, 'store'])->name('candidats-bac.store');
    Route::get('/candidats-bac/fichier', [\App\Http\Controllers\CandidatsBacController::class, 'fichier'])->name('candidats-bac.fichier');
    Route::get('/territoire/propositions-passage', [\App\Http\Controllers\PropositionPassageController::class, 'territoire'])->name('territoire.propositions-passage');
    Route::get('/territoire/propositions-passage/{id}', [\App\Http\Controllers\PropositionPassageController::class, 'show'])->whereNumber('id')->name('territoire.propositions-passage.show');
    Route::post('/territoire/propositions-passage/{id}/decision', [\App\Http\Controllers\PropositionPassageController::class, 'decider'])->whereNumber('id')->name('territoire.propositions-passage.decider');
    Route::get('/territoire/propositions-passage/{id}/pdf', [\App\Http\Controllers\PropositionPassageController::class, 'pdfTerritoire'])->whereNumber('id')->name('territoire.propositions-passage.pdf');
    Route::get('/cahier-bord', [\App\Http\Controllers\CahierBordController::class, 'index'])->name('cahier-bord.index');
    Route::post('/cahier-bord', [\App\Http\Controllers\CahierBordController::class, 'store'])->name('cahier-bord.store');
    Route::get('/cahier-bord/pdf', [\App\Http\Controllers\CahierBordController::class, 'pdf'])->name('cahier-bord.pdf');
    Route::get('/territoire/cahiers-bord', [\App\Http\Controllers\CahierBordController::class, 'territoire'])->name('territoire.cahiers-bord');
    Route::get('/territoire/cahiers-bord/{id}/pdf', [\App\Http\Controllers\CahierBordController::class, 'pdfTerritoire'])->whereNumber('id')->name('territoire.cahiers-bord.pdf');
    // SupAdmin : séries des classes du général de tous les établissements, réglées en une fois.
    Route::get('/series-lycees', [\App\Http\Controllers\SeriesLyceesController::class, 'index'])->name('series-lycees.index');
    Route::post('/series-lycees', [\App\Http\Controllers\SeriesLyceesController::class, 'enregistrer'])->name('series-lycees.enregistrer');
    Route::post('/series-lycees/propositions', [\App\Http\Controllers\SeriesLyceesController::class, 'appliquerPropositions'])->name('series-lycees.propositions');
    Route::get('/rapport-secondaire-series', [\App\Http\Controllers\RapportSecondaireController::class, 'seriesClasses'])->name('rapport-secondaire.series');
    Route::post('/rapport-secondaire-series', [\App\Http\Controllers\RapportSecondaireController::class, 'enregistrerSeries'])->name('rapport-secondaire.series.store');
    Route::get('/rapport-secondaire-def', [\App\Http\Controllers\RapportSecondaireController::class, 'anneesDef'])->name('rapport-secondaire.def');
    Route::post('/rapport-secondaire-def', [\App\Http\Controllers\RapportSecondaireController::class, 'enregistrerAnneesDef'])->name('rapport-secondaire.def.store');
    Route::get('/rapport-secondaire/{type}', [\App\Http\Controllers\RapportSecondaireController::class, 'index'])->whereIn('type', ['rentree', 'fin'])->name('rapport-secondaire.index');
    Route::post('/rapport-secondaire/{type}', [\App\Http\Controllers\RapportSecondaireController::class, 'store'])->whereIn('type', ['rentree', 'fin'])->name('rapport-secondaire.store');
    Route::post('/rapport-secondaire/{type}/kalanbot', [\App\Http\Controllers\RapportSecondaireController::class, 'kalanbot'])->whereIn('type', ['rentree', 'fin'])->middleware('throttle:10,1')->name('rapport-secondaire.kalanbot');
    Route::get('/rapport-secondaire/{type}/canevas', [\App\Http\Controllers\RapportSecondaireController::class, 'canevas'])->whereIn('type', ['rentree', 'fin'])->name('rapport-secondaire.canevas');
    Route::post('/rapport-secondaire-maquette', [\App\Http\Controllers\RapportSecondaireController::class, 'maquette'])->name('rapport-secondaire.maquette');
    Route::get('/territoire/rapports-secondaire/{id}/canevas', [\App\Http\Controllers\RapportSecondaireController::class, 'canevasTerritoire'])->whereNumber('id')->name('territoire.rapports-secondaire.canevas');
    Route::get('/rapport-secondaire/{type}/pdf', [\App\Http\Controllers\RapportSecondaireController::class, 'pdf'])->whereIn('type', ['rentree', 'fin'])->name('rapport-secondaire.pdf');
    Route::get('/territoire/rapports-secondaire', [\App\Http\Controllers\RapportSecondaireController::class, 'territoire'])->name('territoire.rapports-secondaire');
    Route::get('/territoire/rapports-secondaire/{id}/pdf', [\App\Http\Controllers\RapportSecondaireController::class, 'pdfTerritoire'])->whereNumber('id')->name('territoire.rapports-secondaire.pdf');
    Route::get('/rapport-succinct', [\App\Http\Controllers\RapportSuccinctController::class, 'index'])->name('rapport-succinct.index');
    Route::post('/rapport-succinct', [\App\Http\Controllers\RapportSuccinctController::class, 'store'])->name('rapport-succinct.store');
    Route::get('/rapport-succinct/pdf', [\App\Http\Controllers\RapportSuccinctController::class, 'pdf'])->name('rapport-succinct.pdf');
    Route::get('/territoire/rapports-succincts', [\App\Http\Controllers\RapportSuccinctController::class, 'territoire'])->name('territoire.rapports-succincts');
    Route::get('/territoire/rapports-succincts/{id}/pdf', [\App\Http\Controllers\RapportSuccinctController::class, 'pdfTerritoire'])->whereNumber('id')->name('territoire.rapports-succincts.pdf');
    Route::get('/territoire/effectifs', [\App\Http\Controllers\TerritoireController::class, 'effectifs'])->name('territoire.effectifs');
    Route::get('/territoire/annonces', [\App\Http\Controllers\TerritoireController::class, 'annonces'])->name('territoire.annonces.index');
    Route::post('/territoire/annonces', [\App\Http\Controllers\TerritoireController::class, 'storeAnnonce'])->name('territoire.annonces.store');
    Route::delete('/territoire/annonces/{id}', [\App\Http\Controllers\TerritoireController::class, 'destroyAnnonce'])->name('territoire.annonces.destroy');
    // Évaluations communes : DAE / DCAP (création, suivi) et écoles (sujet, corrigé).
    Route::get('/territoire/evaluations', [\App\Http\Controllers\EvaluationCommuneController::class, 'index'])->name('territoire.evaluations.index');
    Route::post('/territoire/evaluations', [\App\Http\Controllers\EvaluationCommuneController::class, 'store'])->name('territoire.evaluations.store');
    Route::get('/territoire/evaluations/{id}', [\App\Http\Controllers\EvaluationCommuneController::class, 'show'])->name('territoire.evaluations.show');
    Route::post('/territoire/evaluations/{id}/corrige', [\App\Http\Controllers\EvaluationCommuneController::class, 'storeCorrige'])->name('territoire.evaluations.corrige');
    Route::post('/territoire/evaluations/{id}/annuler', [\App\Http\Controllers\EvaluationCommuneController::class, 'annuler'])->name('territoire.evaluations.annuler');
    Route::post('/territoire/evaluations/{id}/publier', [\App\Http\Controllers\EvaluationCommuneController::class, 'publierAuxEcoles'])->name('territoire.evaluations.publier');
    Route::get('/territoire/evaluations/{id}/{piece}', [\App\Http\Controllers\EvaluationCommuneController::class, 'telechargerTerritoire'])->whereIn('piece', ['sujet', 'corrige'])->name('territoire.evaluations.fichier');
    Route::get('/evaluations-communes', [\App\Http\Controllers\EvaluationCommuneController::class, 'ecoleIndex'])->name('evaluations-communes.index')->middleware('profil:evaluations_communes');
    Route::get('/evaluations-communes/{id}/{piece}', [\App\Http\Controllers\EvaluationCommuneController::class, 'telechargerEcole'])->whereIn('piece', ['sujet', 'corrige'])->name('evaluations-communes.fichier')->middleware('profil:evaluations_communes');
    Route::get('/annonces/{id}/lecteurs', [AnnouncementController::class, 'readers'])->name('annonces.readers');
    Route::patch('/annonces/{id}/publish', [AnnouncementController::class, 'publish'])->name('annonces.publish');
    Route::patch('/annonces/{id}/archive', [AnnouncementController::class, 'archive'])->name('annonces.archive');
    Route::delete('/annonces/{id}', [AnnouncementController::class, 'destroy'])->name('annonces.destroy');
    Route::get('/pedagogie/timetable', [TimetableController::class, 'index'])->name('pedagogie.timetable')->middleware('profil:emplois_du_temps');
    Route::get('/pedagogie/timetable/download-pdf', [TimetableController::class, 'downloadPDF'])->name('pedagogie.timetable.download_pdf')->middleware('profil:emplois_du_temps');
    // Emplois du temps faits sous Word : import avec vérification ; copie d'une classe vers d'autres.
    Route::get('/pedagogie/timetable/import', [\App\Http\Controllers\EmploiDuTempsImportController::class, 'formulaire'])->name('pedagogie.timetable.import')->middleware('profil:emplois_du_temps');
    Route::post('/pedagogie/timetable/import', [\App\Http\Controllers\EmploiDuTempsImportController::class, 'analyser'])->name('pedagogie.timetable.import.analyser')->middleware(['profil:emplois_du_temps', 'throttle:20,1']);
    Route::get('/pedagogie/timetable/import/apercu', [\App\Http\Controllers\EmploiDuTempsImportController::class, 'apercu'])->name('pedagogie.timetable.import.apercu')->middleware('profil:emplois_du_temps');
    Route::post('/pedagogie/timetable/import/enregistrer', [\App\Http\Controllers\EmploiDuTempsImportController::class, 'enregistrer'])->name('pedagogie.timetable.import.enregistrer')->middleware('profil:emplois_du_temps');
    Route::post('/pedagogie/timetable/copier', [\App\Http\Controllers\EmploiDuTempsImportController::class, 'copier'])->name('pedagogie.timetable.copier')->middleware('profil:emplois_du_temps');
    Route::post('/pedagogie/timetable/enseignants', [\App\Http\Controllers\EmploiDuTempsImportController::class, 'enseignants'])->name('pedagogie.timetable.enseignants')->middleware('profil:emplois_du_temps');
    Route::get('/pedagogie/timetable/filiere', [TimetableController::class, 'filiere'])->name('pedagogie.timetable.filiere')->middleware('profil:emplois_du_temps');
    Route::get('/pedagogie/timetable/individuels', [TimetableController::class, 'individuels'])->name('pedagogie.timetable.individuels')->middleware('profil:emplois_du_temps');
    Route::get('/pedagogie/timetable/enseignant/{id}', [TimetableController::class, 'individuel'])->whereNumber('id')->name('pedagogie.timetable.individuel')->middleware('profil:emplois_du_temps');
    Route::post('/pedagogie/timetable/filter', [TimetableController::class, 'index'])->name('pedagogie.timetable.filter')->middleware('profil:emplois_du_temps');
    Route::post('/pedagogie/timetable', [TimetableController::class, 'store'])->name('pedagogie.timetable.store')->middleware('profil:emplois_du_temps');
    Route::put('/pedagogie/timetable/{id}', [TimetableController::class, 'update'])->name('pedagogie.timetable.update')->middleware('profil:emplois_du_temps');
    Route::delete('/pedagogie/timetable/{id}', [TimetableController::class, 'destroy'])->name('pedagogie.timetable.destroy')->middleware('profil:emplois_du_temps');
    Route::post('/pedagogie/timetable/save-grid', [TimetableController::class, 'saveGrid'])->name('pedagogie.timetable.save_grid')->middleware('profil:emplois_du_temps');
    Route::get('/pedagogie/resultats-nationaux', [ResultatNationalController::class, 'index'])->name('pedagogie.resultats-nationaux.index')->middleware('profil:resultats_nationaux');
    Route::post('/pedagogie/resultats-nationaux', [ResultatNationalController::class, 'store'])->name('pedagogie.resultats-nationaux.store')->middleware('profil:resultats_nationaux');
    Route::post('/pedagogie/resultats-nationaux/import', [ResultatNationalController::class, 'import'])->name('pedagogie.resultats-nationaux.import')->middleware('profil:resultats_nationaux');
    Route::get('/pedagogie/parents', [ParentController::class, 'index'])->name('pedagogie.parents');
    Route::post('/pedagogie/parents/filter', [ParentController::class, 'index'])->name('pedagogie.parents.filter');
    Route::get('/pedagogie/parents/create', [ParentController::class, 'create'])->name('pedagogie.parents.create');
    Route::post('/pedagogie/parents', [ParentController::class, 'store'])->name('pedagogie.parents.store');
    Route::get('/pedagogie/parents/{id}/edit', [ParentController::class, 'edit'])->name('pedagogie.parents.edit');
    Route::put('/pedagogie/parents/{id}', [ParentController::class, 'update'])->name('pedagogie.parents.update');
    Route::delete('/pedagogie/parents/{id}', [ParentController::class, 'destroy'])->name('pedagogie.parents.destroy');
    Route::get('/pedagogie/series', [\App\Http\Controllers\SerieController::class, 'index'])->name('pedagogie.series');
    Route::post('/pedagogie/series', [\App\Http\Controllers\SerieController::class, 'update'])->name('pedagogie.series.update');
    Route::get('/pedagogie/domaines', [DomaineController::class, 'index'])->name('pedagogie.domaines');
    Route::post('/pedagogie/domaines', [DomaineController::class, 'store'])->name('pedagogie.domaines.store');
    Route::put('/pedagogie/domaines/{id}', [DomaineController::class, 'update'])->name('pedagogie.domaines.update');
    Route::post('/pedagogie/domaines/{id}/deplacer', [DomaineController::class, 'deplacer'])->name('pedagogie.domaines.deplacer');
    Route::delete('/pedagogie/domaines/{id}', [DomaineController::class, 'destroy'])->name('pedagogie.domaines.destroy');
    Route::get('/pedagogie/matieres', [MatiereController::class, 'index'])->name('pedagogie.matieres')->middleware('profil:matieres');
    Route::post('/pedagogie/matieres', [MatiereController::class, 'store'])->name('pedagogie.matieres.store')->middleware('profil:matieres');
    Route::put('/pedagogie/matieres/{id}', [MatiereController::class, 'update'])->name('pedagogie.matieres.update')->middleware('profil:matieres');
    Route::delete('/pedagogie/matieres/{id}', [MatiereController::class, 'destroy'])->name('pedagogie.matieres.destroy')->middleware('profil:matieres');

    Route::get('/pedagogie/inscriptions', [InscriptionController::class, 'index'])->name('inscriptions.index');
    Route::get('/pedagogie/inscriptions/create', [InscriptionController::class, 'create'])->name('inscriptions.create');
    Route::post('/pedagogie/inscriptions', [InscriptionController::class, 'store'])->name('inscriptions.store');
    Route::get('/pedagogie/inscriptions/groupe', [InscriptionController::class, 'createGroup'])->name('inscriptions.group.create');
    Route::post('/pedagogie/inscriptions/groupe', [InscriptionController::class, 'storeGroup'])->name('inscriptions.group.store');
    Route::post('/pedagogie/inscriptions/groupe/import', [InscriptionController::class, 'importGroup'])->name('inscriptions.group.import');
    Route::get('/pedagogie/inscriptions/groupe/template', [InscriptionController::class, 'downloadGroupTemplate'])->name('inscriptions.group.template');
    Route::get('/pedagogie/inscriptions/reinscription', [InscriptionController::class, 'createReinscription'])->name('inscriptions.reinscription');
    Route::post('/pedagogie/inscriptions/reinscription/apercu', [InscriptionController::class, 'previewReinscription'])->name('inscriptions.reinscription.preview');
    Route::post('/pedagogie/inscriptions/reinscription', [InscriptionController::class, 'storeReinscription'])->name('inscriptions.reinscription.store');

    // Configuration
    Route::get('/configuration', [ConfigurationController::class, 'index'])->name('configuration.index');
    Route::get('/configuration/ecoles', [ConfigurationController::class, 'ecoles'])->name('configuration.ecoles');
    Route::post('/configuration/ecoles', [ConfigurationController::class, 'storeEcole'])->name('configuration.ecoles.store');
    Route::put('/configuration/ecoles/{id}', [ConfigurationController::class, 'updateEcole'])->name('configuration.ecoles.update');
    Route::get('/configuration/ecoles/{id}/suppression', [ConfigurationController::class, 'confirmerSuppressionEcole'])->name('configuration.ecoles.suppression');
    Route::delete('/configuration/ecoles/{id}', [ConfigurationController::class, 'destroyEcole'])->name('configuration.ecoles.destroy');
    // Réinitialisation des élèves (après une formation) : SupAdmin seulement.
    Route::get('/configuration/ecoles/{id}/reinitialisation', [ConfigurationController::class, 'confirmerReinitialisationEleves'])->whereNumber('id')->name('configuration.ecoles.reinitialisation');
    Route::post('/configuration/ecoles/{id}/reinitialiser-eleves', [ConfigurationController::class, 'reinitialiserEleves'])->whereNumber('id')->name('configuration.ecoles.reinitialiser');

    // Config pays (examens nationaux) — Admin limité à son propre pays, SupAdmin à tous
    Route::get('/configuration/pays', [ConfigurationController::class, 'paysConfig'])->name('configuration.pays');
    Route::put('/configuration/pays/{id}', [ConfigurationController::class, 'updatePaysConfig'])->name('configuration.pays.update');

    // Filières — propre aux Écoles de Santé, même principe que Pays pour les autres pays
    Route::get('/configuration/filieres', [FiliereController::class, 'index'])->name('configuration.filieres');
    Route::post('/configuration/filieres', [FiliereController::class, 'store'])->name('configuration.filieres.store');
    Route::put('/configuration/filieres/{id}', [FiliereController::class, 'update'])->name('configuration.filieres.update');
    Route::delete('/configuration/filieres/{id}', [FiliereController::class, 'destroy'])->name('configuration.filieres.destroy');

    // Formation modulaire (ETP) — écoles ouvertes au modulaire par le SupAdmin
    Route::prefix('/configuration/modulaire')->name('configuration.modulaire')->controller(FormationModulaireController::class)->group(function () {
        Route::get('/', 'index');
        Route::post('/cycles/par-defaut', 'cyclesParDefaut')->name('.cycles.defaut');
        Route::post('/cycles', 'cycleStore')->name('.cycles.store');
        Route::put('/cycles/{id}', 'cycleUpdate')->whereNumber('id')->name('.cycles.update');
        Route::delete('/cycles/{id}', 'cycleDestroy')->whereNumber('id')->name('.cycles.destroy');
        Route::post('/filieres', 'filiereStore')->name('.filieres.store');
        Route::get('/filieres/{id}', 'modules')->whereNumber('id')->name('.filieres.show');
        Route::put('/filieres/{id}', 'filiereUpdate')->whereNumber('id')->name('.filieres.update');
        Route::delete('/filieres/{id}', 'filiereDestroy')->whereNumber('id')->name('.filieres.destroy');
        Route::post('/filieres/{id}/modules', 'moduleStore')->whereNumber('id')->name('.modules.store');
        Route::post('/filieres/{id}/import', 'importExcel')->whereNumber('id')->name('.modules.import');
        Route::put('/modules/{id}', 'moduleUpdate')->whereNumber('id')->name('.modules.update');
        Route::delete('/modules/{id}', 'moduleDestroy')->whereNumber('id')->name('.modules.destroy');
        Route::get('/modules/modele', 'modeleExcel')->name('.modules.modele');
        Route::post('/referentiel', 'chargerReferentiel')->name('.referentiel');
        Route::post('/cohortes', 'cohorteStore')->name('.cohortes.store');
        Route::put('/cohortes/{id}', 'cohorteUpdate')->whereNumber('id')->name('.cohortes.update');
    });

    // Enseignement supérieur (LMD, licence) — écoles ouvertes par le SupAdmin
    Route::prefix('/configuration/universite')->name('configuration.universite')->controller(\App\Http\Controllers\UniversiteController::class)->group(function () {
        Route::get('/', 'index');
        Route::post('/parcours', 'parcoursStore')->name('.parcours.store');
        Route::get('/parcours/{id}', 'maquette')->whereNumber('id')->name('.maquette');
        Route::put('/parcours/{id}', 'parcoursUpdate')->whereNumber('id')->name('.parcours.update');
        Route::delete('/parcours/{id}', 'parcoursDestroy')->whereNumber('id')->name('.parcours.destroy');
        Route::get('/parcours/{id}/excel', 'maquetteExcel')->whereNumber('id')->name('.maquette.excel');
        Route::post('/parcours/{id}/import', 'maquetteImport')->whereNumber('id')->name('.maquette.import');
        Route::post('/parcours/{id}/ue', 'ueStore')->whereNumber('id')->name('.ue.store');
        Route::put('/ue/{id}', 'ueUpdate')->whereNumber('id')->name('.ue.update');
        Route::delete('/ue/{id}', 'ueDestroy')->whereNumber('id')->name('.ue.destroy');
        Route::post('/ue/{id}/elements', 'ecueStore')->whereNumber('id')->name('.ecue.store');
        Route::put('/elements/{id}', 'ecueUpdate')->whereNumber('id')->name('.ecue.update');
        Route::delete('/elements/{id}', 'ecueDestroy')->whereNumber('id')->name('.ecue.destroy');
        Route::put('/regles', 'regles')->name('.regles');
        Route::put('/remuneration', 'remuneration')->name('.remuneration');
        Route::post('/classes', 'classeStore')->name('.classes.store');
        Route::put('/classes/{id}', 'classeUpdate')->whereNumber('id')->name('.classes.update');
    });

    // Revendeurs — gestion par le SupAdmin
    Route::get('/configuration/revendeurs', [RevendeurController::class, 'index'])->name('configuration.revendeurs');
    Route::post('/configuration/revendeurs', [RevendeurController::class, 'store'])->name('configuration.revendeurs.store');
    Route::put('/configuration/revendeurs/{revendeur}', [RevendeurController::class, 'update'])->name('configuration.revendeurs.update');
    Route::patch('/configuration/revendeurs/{revendeur}/toggle', [RevendeurController::class, 'toggle'])->name('configuration.revendeurs.toggle');
    Route::post('/configuration/revendeurs/{revendeur}/offres', [RevendeurController::class, 'storeOffre'])->name('configuration.revendeurs.offres.store');
    Route::patch('/configuration/revendeurs-offres/{revendeurOffre}/toggle', [RevendeurController::class, 'toggleOffre'])->name('configuration.revendeurs.offres.toggle');
    Route::patch('/configuration/reversements/{paiement}/recu', [RevendeurController::class, 'markReversementRecu'])->name('configuration.reversements.recu');
    Route::patch('/configuration/commissions/{paiement}/versee', [RevendeurController::class, 'markCommissionVersee'])->name('configuration.commissions.versee');

    Route::post('/configuration/maintenance', [MaintenanceController::class, 'toggle'])->name('configuration.maintenance.toggle');
    // Sauvegarde de la base en SQL (SupAdmin, mot de passe redemandé, téléchargements notés dans un journal)
    Route::get('/configuration/sauvegarde', [\App\Http\Controllers\SauvegardeBaseController::class, 'index'])->name('configuration.sauvegarde');
    Route::post('/configuration/sauvegarde/confirmer', [\App\Http\Controllers\SauvegardeBaseController::class, 'confirmer'])->middleware('throttle:5,1')->name('configuration.sauvegarde.confirmer');
    Route::get('/configuration/sauvegarde/telecharger', [\App\Http\Controllers\SauvegardeBaseController::class, 'telecharger'])->middleware('throttle:30,1')->name('configuration.sauvegarde.telecharger');
    Route::post('/configuration/campagne-paiement', [\App\Http\Controllers\CampagnePaiementController::class, 'enregistrer'])->name('configuration.campagne-paiement');

    // Revendeurs — espace en libre-service
    Route::get('/revendeur', [RevendeurController::class, 'dashboard'])->name('revendeur.dashboard');
    Route::put('/revendeur/numeros', [RevendeurController::class, 'updateNumeros'])->name('revendeur.numeros.update');
    Route::get('/revendeur/tarifs', [RevendeurController::class, 'tarifs'])->name('revendeur.tarifs');
    Route::put('/revendeur/tarifs/{revendeurOffre}', [RevendeurController::class, 'updateTarif'])->name('revendeur.tarifs.update');
    Route::get('/configuration/academies', [ConfigurationController::class, 'academies'])->name('configuration.academies');
    Route::post('/configuration/academies', [ConfigurationController::class, 'storeAcademie'])->name('configuration.academies.store');
    Route::put('/configuration/academies/{id}', [ConfigurationController::class, 'updateAcademie'])->name('configuration.academies.update');
    Route::delete('/configuration/academies/{id}', [ConfigurationController::class, 'destroyAcademie'])->name('configuration.academies.destroy');
    Route::get('/configuration/caps', [ConfigurationController::class, 'caps'])->name('configuration.caps');
    Route::post('/configuration/caps', [ConfigurationController::class, 'storeCap'])->name('configuration.caps.store');
    Route::put('/configuration/caps/{id}', [ConfigurationController::class, 'updateCap'])->name('configuration.caps.update');
    Route::delete('/configuration/caps/{id}', [ConfigurationController::class, 'destroyCap'])->name('configuration.caps.destroy');
    Route::get('/configuration/annees', [ConfigurationController::class, 'annees'])->name('configuration.annees');
    Route::post('/configuration/annees', [ConfigurationController::class, 'storeAnnee'])->name('configuration.annees.store');
    Route::delete('/configuration/annees/{id}', [ConfigurationController::class, 'destroyAnnee'])->name('configuration.annees.destroy');
    Route::get('/configuration/utilisateurs', [ConfigurationController::class, 'utilisateurs'])->name('configuration.utilisateurs');
    Route::get('/configuration/utilisateurs/create', [ConfigurationController::class, 'createUtilisateur'])->name('configuration.utilisateurs.create');
    Route::get('/configuration/utilisateurs/recherche-personnes', [ConfigurationController::class, 'rechercherPersonnes'])->name('configuration.utilisateurs.recherche-personnes');
    Route::post('/configuration/utilisateurs', [ConfigurationController::class, 'storeUtilisateur'])->name('configuration.utilisateurs.store');
    Route::get('/configuration/utilisateurs/permissions/assigner', [ConfigurationController::class, 'assignUserPermissions'])->name('configuration.utilisateurs.permissions.assigner');
    Route::get('/configuration/utilisateurs/{id}/edit', [ConfigurationController::class, 'editUtilisateur'])->name('configuration.utilisateurs.edit');
    Route::post('/configuration/utilisateurs/{id}/mot-de-passe', [ConfigurationController::class, 'reinitialiserMotDePasse'])->name('configuration.utilisateurs.mot-de-passe');
    Route::put('/configuration/utilisateurs/{id}', [ConfigurationController::class, 'updateUtilisateur'])->name('configuration.utilisateurs.update');
    Route::patch('/configuration/utilisateurs/{id}/status', [ConfigurationController::class, 'updateUserStatus'])->name('configuration.utilisateurs.status');
    Route::delete('/configuration/utilisateurs/{id}', [ConfigurationController::class, 'destroyUtilisateur'])->name('configuration.utilisateurs.destroy');
    Route::get('/configuration/utilisateurs/{id}/permissions', [ConfigurationController::class, 'editUserPermissions'])->name('configuration.utilisateurs.permissions');
    Route::put('/configuration/utilisateurs/{id}/permissions', [ConfigurationController::class, 'updateUserPermissions'])->name('configuration.utilisateurs.permissions.update');
    // Accès d'assistance (SupAdmin) au compte d'un client, et son journal.
    Route::post('/configuration/utilisateurs/{id}/assistance', [\App\Http\Controllers\AssistanceController::class, 'demander'])->name('assistance.demander');
    Route::get('/assistance/{id}/attente', [\App\Http\Controllers\AssistanceController::class, 'attente'])->whereNumber('id')->name('assistance.attente');
    Route::get('/assistance/{id}/statut', [\App\Http\Controllers\AssistanceController::class, 'statut'])->whereNumber('id')->name('assistance.statut');
    Route::post('/assistance/{id}/ouvrir', [\App\Http\Controllers\AssistanceController::class, 'ouvrir'])->whereNumber('id')->name('assistance.ouvrir');
    Route::get('/assistance/demande', [\App\Http\Controllers\AssistanceController::class, 'demandeEnAttente'])->name('assistance.demande');
    Route::post('/assistance/{id}/repondre', [\App\Http\Controllers\AssistanceController::class, 'repondre'])->whereNumber('id')->name('assistance.repondre');
    Route::post('/assistance/terminer', [\App\Http\Controllers\AssistanceController::class, 'fermer'])->name('assistance.terminer');
    Route::get('/assistance/journal', [\App\Http\Controllers\AssistanceController::class, 'journal'])->name('assistance.journal');
    // Avis de satisfaction : réponse au modal (tous les rôles concernés) ; rapport et publication sur le site de CSB (SupAdmin).
    Route::post('/satisfaction', [\App\Http\Controllers\SatisfactionController::class, 'store'])->middleware('throttle:10,1')->name('satisfaction.store');
    Route::get('/satisfaction', [\App\Http\Controllers\SatisfactionController::class, 'index'])->name('satisfaction.index');
    Route::get('/satisfaction/rapport.pdf', [\App\Http\Controllers\SatisfactionController::class, 'pdf'])->name('satisfaction.pdf');
    Route::post('/satisfaction/rapport/publier', [\App\Http\Controllers\SatisfactionController::class, 'publierRapport'])->name('satisfaction.rapport.publier');
    Route::post('/satisfaction/{id}/publier', [\App\Http\Controllers\SatisfactionController::class, 'publierAvis'])->whereNumber('id')->name('satisfaction.avis.publier');
    Route::get('/configuration/permissions', [ConfigurationController::class, 'permissions'])->name('configuration.permissions');
    Route::post('/configuration/permissions', [ConfigurationController::class, 'storePermission'])->name('configuration.permissions.store');

    // Types de notes
    Route::get('/configuration/types-notes', [ConfigurationController::class, 'typesNotes'])->name('configuration.types-notes')->middleware('profil:types_notes');
    Route::post('/configuration/types-notes', [ConfigurationController::class, 'storeTypeNote'])->name('configuration.types-notes.store')->middleware('profil:types_notes');
    Route::put('/configuration/types-notes/{id}', [ConfigurationController::class, 'updateTypeNote'])->name('configuration.types-notes.update')->middleware('profil:types_notes');
    Route::delete('/configuration/types-notes/{id}', [ConfigurationController::class, 'destroyTypeNote'])->name('configuration.types-notes.destroy')->middleware('profil:types_notes');

    // Classes officielles
    Route::get('/configuration/classes-officielles', [ConfigurationController::class, 'classesOfficielles'])->name('configuration.classes-officielles')->middleware('profil:classes_officielles');
    Route::post('/configuration/classes-officielles', [ConfigurationController::class, 'storeClasseOfficielle'])->name('configuration.classes-officielles.store')->middleware('profil:classes_officielles');
    Route::put('/configuration/classes-officielles/{id}', [ConfigurationController::class, 'updateClasseOfficielle'])->name('configuration.classes-officielles.update')->middleware('profil:classes_officielles');
    Route::delete('/configuration/classes-officielles/{id}', [ConfigurationController::class, 'destroyClasseOfficielle'])->name('configuration.classes-officielles.destroy')->middleware('profil:classes_officielles');

    // Status Controles
    Route::get('/configuration/status-controles', [ConfigurationController::class, 'statusControles'])->name('configuration.status-controles')->middleware('profil:statuts_controles');
    Route::post('/configuration/status-controles', [ConfigurationController::class, 'storeStatusControle'])->name('configuration.status-controles.store')->middleware('profil:statuts_controles');
    Route::put('/configuration/status-controles/{id}', [ConfigurationController::class, 'updateStatusControle'])->name('configuration.status-controles.update')->middleware('profil:statuts_controles');
    Route::delete('/configuration/status-controles/{id}', [ConfigurationController::class, 'destroyStatusControle'])->name('configuration.status-controles.destroy')->middleware('profil:statuts_controles');
});

Route::post('/annee-affichee', [\App\Http\Controllers\AnneeAfficheeController::class, 'update'])->middleware('auth')->name('annee-affichee');
Route::post('/theme/store', [ThemeController::class, 'store'])->name('theme.store');
Route::post('/language/{locale}', [LocaleController::class, 'update'])->name('language.update');
