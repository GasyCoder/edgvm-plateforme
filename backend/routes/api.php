<?php

use App\Http\Controllers\Api\ActeController;
use App\Http\Controllers\Api\ActivationCompteController;
use App\Http\Controllers\Api\AnneeUniversitaireController;
use App\Http\Controllers\Api\AnomalieController;
use App\Http\Controllers\Api\ApiPubliqueController;
use App\Http\Controllers\Api\AuthentificationController;
use App\Http\Controllers\Api\AvisSoutenanceController;
use App\Http\Controllers\Api\CandidatController;
use App\Http\Controllers\Api\ComiteSuiviController;
use App\Http\Controllers\Api\CommissionLectureController;
use App\Http\Controllers\Api\CompteController;
use App\Http\Controllers\Api\DeclarationVersementController;
use App\Http\Controllers\Api\DemandeDocumentController;
use App\Http\Controllers\Api\DeuxFacteursController;
use App\Http\Controllers\Api\DiffusionController;
use App\Http\Controllers\Api\DoctorantController;
use App\Http\Controllers\Api\DocumentEcoleController;
use App\Http\Controllers\Api\DocumentsNiveauController;
use App\Http\Controllers\Api\DossierTheseController;
use App\Http\Controllers\Api\EncadrementController;
use App\Http\Controllers\Api\EquipeAccueilController;
use App\Http\Controllers\Api\EvaluationController;
use App\Http\Controllers\Api\FicheInscriptionController;
use App\Http\Controllers\Api\FormulaireComiteController;
use App\Http\Controllers\Api\FraisController;
use App\Http\Controllers\Api\ImportExportDoctorantsController;
use App\Http\Controllers\Api\ImportExportMembresEquipeController;
use App\Http\Controllers\Api\IndemniteSeanceController;
use App\Http\Controllers\Api\InscriptionController;
use App\Http\Controllers\Api\LienTelechargementController;
use App\Http\Controllers\Api\LotController;
use App\Http\Controllers\Api\MembreEquipeController;
use App\Http\Controllers\Api\ModeleActeController;
use App\Http\Controllers\Api\MonEspaceController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PaiementController;
use App\Http\Controllers\Api\PhotoDoctorantController;
use App\Http\Controllers\Api\PhotoUtilisateurController;
use App\Http\Controllers\Api\PieceJointeController;
use App\Http\Controllers\Api\ProcesVerbalController;
use App\Http\Controllers\Api\ProgrammeDoctoralController;
use App\Http\Controllers\Api\ProgrammeSeanceController;
use App\Http\Controllers\Api\ReglagesActesController;
use App\Http\Controllers\Api\ReglagesApplicationController;
use App\Http\Controllers\Api\ReglagesMatriculeController;
use App\Http\Controllers\Api\SeanceController;
use App\Http\Controllers\Api\SmsController;
use App\Http\Controllers\Api\SoutenanceController;
use App\Http\Controllers\Api\TableauDeBordController;
use App\Http\Controllers\Api\TypeFraisController;
use App\Http\Controllers\ApiPublique\DoctorantController as DoctorantPublicController;
use App\Http\Controllers\ApiPublique\EquipeController as EquipePublicController;
use App\Http\Controllers\ApiPublique\TheseController as ThesePublicController;
use App\Http\Middleware\CompteActif;
use App\Http\Middleware\MasquerResultatsEnAttente;
use App\Http\Middleware\ModeMaintenance;
use App\Http\Middleware\VerifierJetonApiPublique;
use App\Http\Middleware\VerifierTurnstile;
use Illuminate\Support\Facades\Route;

/*
 * API de l'interface Nuxt (session Sanctum). Les droits sont vérifiés par les policies.
 */
Route::post('/connexion', [AuthentificationController::class, 'connexion'])
    ->middleware(['throttle:connexion', VerifierTurnstile::class.':connexion,apres-echecs'])->name('connexion');
Route::post('/connexion/deux-facteurs', [AuthentificationController::class, 'deuxFacteurs'])
    ->middleware('throttle:deux-facteurs')->name('connexion.deux-facteurs');
Route::post('/mot-de-passe/oublie', [AuthentificationController::class, 'motDePasseOublie'])
    ->middleware(['throttle:mot-de-passe', VerifierTurnstile::class.':mot-de-passe'])->name('mot-de-passe.oublie');
Route::post('/mot-de-passe/reinitialiser', [AuthentificationController::class, 'reinitialiserMotDePasse'])
    ->middleware(['throttle:mot-de-passe', VerifierTurnstile::class.':mot-de-passe'])->name('mot-de-passe.reinitialiser');

/* « Créer mon accès » : code à 4 chiffres par e-mail ou WhatsApp, puis mot de passe (comptes déjà enregistrés par la scolarité) */
Route::prefix('activation')->name('activation.')->group(function (): void {
    Route::middleware('throttle:activation-demande')->group(function (): void {
        Route::post('/demande', [ActivationCompteController::class, 'demander'])->middleware(VerifierTurnstile::class.':activation')->name('demande');
        Route::post('/renvoyer', [ActivationCompteController::class, 'renvoyer'])->name('renvoyer');
    });
    Route::middleware('throttle:activation-code')->group(function (): void {
        Route::post('/verifier', [ActivationCompteController::class, 'verifier'])->name('verifier');
        Route::post('/terminer', [ActivationCompteController::class, 'terminer'])->name('terminer');
    });
});

/* Nom, logos, maintenance et apparence : lus par l'interface avant la connexion */
Route::get('/application', [ReglagesApplicationController::class, 'public'])->name('application');

Route::middleware(['auth:sanctum', CompteActif::class, 'throttle:api', ModeMaintenance::class, MasquerResultatsEnAttente::class])->group(function (): void {
    Route::post('/deconnexion', [AuthentificationController::class, 'deconnexion'])->name('deconnexion');
    Route::get('/moi', [AuthentificationController::class, 'moi'])->name('moi');
    Route::post('/moi/guide', [MonEspaceController::class, 'guideVu'])->name('moi.guide');
    /* Plusieurs lectures en un seul appel (démarrage et écrans préparés d'avance) */
    Route::get('/lot', LotController::class)->name('lot');
    Route::get('/mon-espace', [MonEspaceController::class, 'show'])->name('mon-espace');
    Route::post('/moi/photo', [PhotoUtilisateurController::class, 'enregistrerMienne'])->name('moi.photo');
    Route::delete('/moi/photo', [PhotoUtilisateurController::class, 'supprimerMienne'])->name('moi.photo.supprimer');
    Route::get('/moi/deux-facteurs', [DeuxFacteursController::class, 'etat'])->name('deux-facteurs.etat');
    Route::post('/moi/deux-facteurs/preparer', [DeuxFacteursController::class, 'preparer'])->name('deux-facteurs.preparer');
    Route::post('/moi/deux-facteurs/confirmer', [DeuxFacteursController::class, 'confirmer'])->name('deux-facteurs.confirmer');
    Route::post('/moi/deux-facteurs/codes-secours', [DeuxFacteursController::class, 'regenererCodes'])->middleware('throttle:mot-de-passe-actuel')->name('deux-facteurs.codes');
    Route::delete('/moi/deux-facteurs', [DeuxFacteursController::class, 'desactiver'])->middleware('throttle:mot-de-passe-actuel')->name('deux-facteurs.desactiver');
    Route::delete('/comptes/{compte}/deux-facteurs', [DeuxFacteursController::class, 'reinitialiserCompte'])->name('comptes.deux-facteurs');
    Route::post('/liens-telechargement', LienTelechargementController::class)->middleware('throttle:60,1')->name('liens-telechargement');
    Route::put('/moi/mot-de-passe', [AuthentificationController::class, 'modifierMotDePasse'])->middleware('throttle:mot-de-passe-actuel')->name('moi.mot-de-passe');

    Route::get('/tableau-de-bord', TableauDeBordController::class)->name('tableau-de-bord');

    Route::get('/anomalies', [AnomalieController::class, 'index'])->name('anomalies.index');
    Route::get('/anomalies/compte', [AnomalieController::class, 'compte'])->name('anomalies.compte');
    Route::post('/anomalies/reparer-tout', [AnomalieController::class, 'reparerTout'])->name('anomalies.reparer-tout');
    Route::post('/anomalies/{anomalie}/reparer', [AnomalieController::class, 'reparer'])->name('anomalies.reparer');
    Route::post('/anomalies/{anomalie}/choisir', [AnomalieController::class, 'choisir'])->name('anomalies.choisir');
    Route::post('/anomalies/{anomalie}/ignorer', [AnomalieController::class, 'ignorer'])->name('anomalies.ignorer');
    Route::get('/anomalies/{anomalie}/fusion', [AnomalieController::class, 'fusion'])->name('anomalies.fusion');
    Route::post('/anomalies/{anomalie}/fusionner', [AnomalieController::class, 'fusionner'])->name('anomalies.fusionner');

    Route::post('/doctorants/import', [ImportExportDoctorantsController::class, 'importer'])->name('doctorants.import');
    Route::post('/doctorants/retardataires', [DoctorantController::class, 'retardataires'])->name('doctorants.retardataires');
    Route::get('/doctorants/compteurs', [DoctorantController::class, 'compteurs'])->name('doctorants.compteurs');
    Route::get('/doctorants/suggestions-diplome', [DoctorantController::class, 'suggestionsDiplome'])->name('doctorants.suggestions-diplome');
    Route::post('/doctorants/supprimer', [DoctorantController::class, 'supprimerLot'])->name('doctorants.supprimer-lot');
    Route::apiResource('doctorants', DoctorantController::class);
    Route::post('/doctorants/{doctorant}/inscriptions', [InscriptionController::class, 'store'])->name('inscriptions.store');
    Route::post('/doctorants/{doctorant}/photo', [PhotoDoctorantController::class, 'store'])->name('doctorants.photo.store');
    Route::put('/doctorants/{doctorant}/these', [DossierTheseController::class, 'update'])->name('doctorants.these');
    Route::put('/doctorants/{doctorant}/comite-suivi', [ComiteSuiviController::class, 'update'])->name('doctorants.comite-suivi');
    Route::put('/doctorants/{doctorant}/commission-lecture', [CommissionLectureController::class, 'update'])->name('doctorants.commission');
    Route::post('/doctorants/{doctorant}/commission-lecture/informer', [CommissionLectureController::class, 'informer'])->name('doctorants.commission.informer');
    Route::post('/doctorants/{doctorant}/rappel-livre', [DossierTheseController::class, 'rappeler'])->name('doctorants.rappel-livre');
    Route::delete('/doctorants/{doctorant}/photo', [PhotoDoctorantController::class, 'destroy'])->name('doctorants.photo.destroy');
    Route::get('/doctorants/{doctorant}/pieces', [PieceJointeController::class, 'index'])->name('pieces.index');
    Route::post('/doctorants/{doctorant}/pieces', [PieceJointeController::class, 'store'])->name('pieces.store');
    Route::delete('/pieces/{piece}', [PieceJointeController::class, 'destroy'])->name('pieces.destroy');
    Route::put('/inscriptions/{inscription}', [InscriptionController::class, 'update'])->name('inscriptions.update');
    Route::post('/inscriptions/derogations', [InscriptionController::class, 'basculerDerogations'])->name('inscriptions.derogations');
    Route::post('/inscriptions/{inscription}/derogation', [InscriptionController::class, 'basculerDerogation'])->name('inscriptions.derogation');
    Route::post('/inscriptions/{inscription}/demande-derogation', [InscriptionController::class, 'completerDerogation'])->name('inscriptions.demande-derogation');
    Route::delete('/inscriptions/{inscription}', [InscriptionController::class, 'destroy'])->name('inscriptions.destroy');

    Route::apiResource('equipes', EquipeAccueilController::class)
        ->parameters(['equipes' => 'equipe']);
    Route::post('/equipes/{equipe}/programmes', [ProgrammeDoctoralController::class, 'store'])->name('programmes.store');
    Route::put('/programmes/{programme}', [ProgrammeDoctoralController::class, 'update'])->name('programmes.update');
    Route::delete('/programmes/{programme}', [ProgrammeDoctoralController::class, 'destroy'])->name('programmes.destroy');
    Route::get('/membres-equipe', [MembreEquipeController::class, 'index'])->name('membres-equipe.index');
    Route::post('/membres-equipe', [MembreEquipeController::class, 'store'])->name('membres-equipe.creer');
    Route::post('/membres-equipe/import', [ImportExportMembresEquipeController::class, 'importer'])->name('membres-equipe.import');
    Route::post('/membres-equipe/modifier-lot', [MembreEquipeController::class, 'modifierLot'])->name('membres-equipe.modifier-lot');
    Route::post('/membres-equipe/changer-equipe', [MembreEquipeController::class, 'changerEquipe'])->name('membres-equipe.changer-equipe');
    Route::post('/membres-equipe/supprimer-lot', [MembreEquipeController::class, 'supprimerLot'])->name('membres-equipe.supprimer-lot');
    Route::post('/equipes/{equipe}/membres', [MembreEquipeController::class, 'store'])->name('membres-equipe.store');
    Route::put('/membres-equipe/{membre}', [MembreEquipeController::class, 'update'])->name('membres-equipe.update');
    Route::delete('/membres-equipe/{membre}', [MembreEquipeController::class, 'destroy'])->name('membres-equipe.destroy');
    Route::apiResource('annees', AnneeUniversitaireController::class)->only(['index', 'store', 'update']);

    // Actes administratifs
    Route::get('/modeles-actes/disponibles', [ModeleActeController::class, 'disponibles'])->name('modeles-actes.disponibles');
    Route::post('/modeles-actes/apercu', [ModeleActeController::class, 'apercu'])->name('modeles-actes.apercu');
    Route::apiResource('modeles-actes', ModeleActeController::class)->parameters(['modeles-actes' => 'modele']);
    Route::get('/encadrements', [EncadrementController::class, 'index'])->name('encadrements.index');
    Route::get('/indemnites-seance', [IndemniteSeanceController::class, 'index'])->name('indemnites-seance.index');
    Route::get('/indemnites-seance/personnes', [IndemniteSeanceController::class, 'personnes'])->name('indemnites-seance.personnes');
    Route::get('/encadrements/verifier', [EncadrementController::class, 'verifier'])->name('encadrements.verifier');
    Route::put('/encadrements/reglages', [EncadrementController::class, 'reglages'])->name('encadrements.reglages');
    Route::get('/candidats', [CandidatController::class, 'index'])->name('candidats.index');
    Route::get('/candidats/compteurs', [CandidatController::class, 'compteurs'])->name('candidats.compteurs');
    Route::post('/candidats/admettre', [CandidatController::class, 'admettreLot'])->name('candidats.admettre-lot');
    Route::post('/candidats/informer', [CandidatController::class, 'informerLot'])->name('candidats.informer-lot');
    Route::post('/candidats/supprimer', [CandidatController::class, 'supprimerLot'])->name('candidats.supprimer-lot');
    Route::delete('/candidats/{doctorant}', [CandidatController::class, 'destroy'])->name('candidats.destroy');
    Route::post('/doctorants/{doctorant}/admettre', [CandidatController::class, 'admettre'])->name('candidats.admettre');
    Route::post('/doctorants/{doctorant}/essai-admission', [CandidatController::class, 'essaiAdmission'])->middleware('throttle:10,1')->name('candidats.essai-admission');
    Route::put('/passages/{passage}/decision', [SeanceController::class, 'decider'])->name('passages.decision');
    Route::patch('/passages/{passage}/decision', [SeanceController::class, 'completerDecision'])->name('passages.decision.champs');
    Route::post('/passages/{passage}/informer', [CandidatController::class, 'informer'])->name('passages.informer');
    Route::get('/seances/meme-jour', [SeanceController::class, 'memeJour'])->name('seances.meme-jour');
    Route::apiResource('seances', SeanceController::class);
    Route::post('/seances/{seance}/annuler', [SeanceController::class, 'annuler'])->name('seances.annuler');
    Route::get('/seances/{seance}/candidats', [SeanceController::class, 'candidats'])->name('seances.candidats');
    Route::post('/seances/{seance}/passages', [SeanceController::class, 'ajouterPassages'])->name('seances.passages');
    Route::post('/seances/{seance}/replanifier', [SeanceController::class, 'replanifierPassages'])->name('seances.replanifier');
    Route::get('/seances/{seance}/destinations', [SeanceController::class, 'destinations'])->name('seances.destinations');
    Route::post('/seances/{seance}/deplacer', [SeanceController::class, 'deplacerPassages'])->name('seances.deplacer');
    Route::get('/seances/{seance}/disponibilites', [SeanceController::class, 'disponibilites'])->name('seances.disponibilites');
    Route::post('/seances/{seance}/intervenants', [SeanceController::class, 'affecter'])->name('seances.affecter');
    Route::post('/seances/{seance}/ordre-intervenants', [SeanceController::class, 'ordonnerIntervenants'])->name('seances.ordre-intervenants');
    Route::post('/seances/{seance}/remplacer', [SeanceController::class, 'remplacerIntervenant'])->name('seances.remplacer');
    Route::post('/seances/{seance}/retirer-intervenant', [SeanceController::class, 'retirerDePassages'])->name('seances.retirer-intervenant');
    Route::post('/seances/{seance}/convoquer', [SeanceController::class, 'convoquer'])->name('seances.convoquer');
    Route::post('/seances/{seance}/envoyer-programme', [ProgrammeSeanceController::class, 'envoyer'])->middleware('throttle:envoi-programme')->name('seances.envoyer-programme');
    Route::get('/soutenances/avis', [AvisSoutenanceController::class, 'index'])->name('soutenances.avis');
    Route::post('/seances/{seance}/annoncer', [SoutenanceController::class, 'annoncer'])->name('seances.annoncer');
    Route::post('/passages/{passage}/pv-soutenance', [SoutenanceController::class, 'deposerPv'])->name('passages.pv-soutenance.deposer');
    Route::delete('/passages/{passage}/pv-soutenance', [SoutenanceController::class, 'retirerPv'])->name('passages.pv-soutenance.retirer');
    Route::put('/passages/{passage}/resultat', [SoutenanceController::class, 'resultat'])->name('passages.resultat');
    Route::put('/passages/{passage}/pause', [SeanceController::class, 'pause'])->name('passages.pause');
    Route::put('/passages/{passage}', [SeanceController::class, 'modifierPassage'])->name('passages.update');
    Route::delete('/passages/{passage}', [SeanceController::class, 'supprimerPassage'])->name('passages.destroy');
    Route::delete('/passages/{passage}/intervenants/{membre}', [SeanceController::class, 'retirerIntervenant'])->name('passages.retirer-intervenant');

    // PV d'évaluation (séminaires, états d'avancement)
    Route::get('/passages/{passage}/proces-verbal', [ProcesVerbalController::class, 'show'])->name('passages.proces-verbal');
    Route::put('/passages/{passage}/proces-verbal', [ProcesVerbalController::class, 'enregistrer'])->name('passages.proces-verbal.enregistrer');
    Route::post('/proces-verbaux/{procesVerbal}/fiche-signee', [ProcesVerbalController::class, 'deposerFiche'])->name('proces-verbaux.fiche-signee.deposer');
    Route::delete('/proces-verbaux/{procesVerbal}/fiche-signee', [ProcesVerbalController::class, 'retirerFiche'])->name('proces-verbaux.fiche-signee.retirer');
    Route::get('/doctorants/{doctorant}/proces-verbaux', [ProcesVerbalController::class, 'duDoctorant'])->name('doctorants.proces-verbaux');
    Route::get('/doctorants/{doctorant}/proces-verbaux/nouveau', [ProcesVerbalController::class, 'nouveau'])->name('doctorants.proces-verbaux.nouveau');
    Route::post('/doctorants/{doctorant}/proces-verbaux', [ProcesVerbalController::class, 'creer'])->name('doctorants.proces-verbaux.creer');
    Route::put('/proces-verbaux/{procesVerbal}', [ProcesVerbalController::class, 'modifier'])->name('proces-verbaux.modifier');
    Route::patch('/proces-verbaux/{procesVerbal}', [ProcesVerbalController::class, 'enregistrerChamps'])->name('proces-verbaux.champs');
    Route::delete('/proces-verbaux/{procesVerbal}', [ProcesVerbalController::class, 'annulerSaisie'])->name('proces-verbaux.annuler-saisie');
    Route::get('/demandes-documents/catalogue', [DemandeDocumentController::class, 'catalogue'])->name('demandes-documents.catalogue');
    Route::get('/demandes-documents/compte', [DemandeDocumentController::class, 'compte'])->name('demandes-documents.compte');
    Route::get('/demandes-documents', [DemandeDocumentController::class, 'index'])->name('demandes-documents.index');
    Route::post('/demandes-documents', [DemandeDocumentController::class, 'store'])->name('demandes-documents.store');
    Route::post('/demandes-documents/{demande}/annuler', [DemandeDocumentController::class, 'annuler'])->name('demandes-documents.annuler');
    Route::post('/demandes-documents/{demande}/delivrer', [DemandeDocumentController::class, 'delivrer'])->name('demandes-documents.delivrer');
    Route::post('/demandes-documents/{demande}/prete', [DemandeDocumentController::class, 'prete'])->name('demandes-documents.prete');
    Route::post('/demandes-documents/{demande}/remise', [DemandeDocumentController::class, 'remise'])->name('demandes-documents.remise');
    Route::post('/demandes-documents/{demande}/refuser', [DemandeDocumentController::class, 'refuser'])->name('demandes-documents.refuser');
    Route::get('/documents-niveau', [DocumentsNiveauController::class, 'index'])->name('documents-niveau.index');
    Route::get('/fiches-inscription', [FicheInscriptionController::class, 'index'])->name('fiches-inscription.index');
    Route::put('/fiches-inscription/reglages', [FicheInscriptionController::class, 'regler'])->name('fiches-inscription.regler');
    Route::get('/formulaires-comite', [FormulaireComiteController::class, 'index'])->name('formulaires-comite.index');
    Route::put('/formulaires-comite/reglages', [FormulaireComiteController::class, 'regler'])->name('formulaires-comite.regler');
    Route::get('/documents-ecole', [DocumentEcoleController::class, 'index'])->name('documents-ecole.index');
    Route::post('/documents-ecole', [DocumentEcoleController::class, 'store'])->name('documents-ecole.store');
    Route::put('/documents-ecole/{document}', [DocumentEcoleController::class, 'update'])->name('documents-ecole.update');
    Route::delete('/documents-ecole/{document}', [DocumentEcoleController::class, 'destroy'])->name('documents-ecole.destroy');
    Route::get('/evaluations', [EvaluationController::class, 'index'])->name('evaluations.index');
    Route::get('/evaluations/compte', [EvaluationController::class, 'compte'])->name('evaluations.compte');
    Route::get('/evaluations/seances', [EvaluationController::class, 'seances'])->name('evaluations.seances');
    Route::get('/evaluations/soutenances', [EvaluationController::class, 'soutenances'])->name('evaluations.soutenances');
    Route::get('/evaluations/candidatures', [EvaluationController::class, 'candidatures'])->name('evaluations.candidatures');
    Route::post('/evaluations/candidatures/renvoyer', [EvaluationController::class, 'renvoyerCandidatures'])->name('evaluations.candidatures.renvoyer');
    Route::get('/evaluations/destinataires', [EvaluationController::class, 'destinataires'])->name('evaluations.destinataires');
    Route::put('/evaluations/envoi', [EvaluationController::class, 'reglerEnvoi'])->name('evaluations.envoi');
    Route::post('/evaluations/notifier', [EvaluationController::class, 'notifier'])->name('evaluations.notifier');
    Route::post('/evaluations/essai', [EvaluationController::class, 'essai'])->middleware('throttle:10,1')->name('evaluations.essai');
    Route::get('/reglages-matricule', [ReglagesMatriculeController::class, 'show'])->name('reglages-matricule.show');
    Route::post('/reglages-matricule', [ReglagesMatriculeController::class, 'update'])->name('reglages-matricule.update');
    Route::post('/reglages-matricule/apercu', [ReglagesMatriculeController::class, 'apercu'])->name('reglages-matricule.apercu');
    // SMS (mAPI) : état du compte, envois automatiques, essai
    Route::get('/sms', [SmsController::class, 'show'])->name('sms.show');
    Route::put('/sms', [SmsController::class, 'update'])->name('sms.update');
    Route::post('/sms/essai', [SmsController::class, 'essai'])->middleware('throttle:5,1')->name('sms.essai');
    Route::get('/reglages-application', [ReglagesApplicationController::class, 'show'])->name('reglages-application.show');
    Route::post('/reglages-application', [ReglagesApplicationController::class, 'update'])->name('reglages-application.update');
    Route::get('/api-publique', [ApiPubliqueController::class, 'show'])->name('api-publique.show');
    Route::post('/api-publique/jeton', [ApiPubliqueController::class, 'generer'])->name('api-publique.generer');
    Route::delete('/api-publique/jeton', [ApiPubliqueController::class, 'revoquer'])->name('api-publique.revoquer');
    Route::get('/reglages-actes', [ReglagesActesController::class, 'show'])->name('reglages-actes.show');
    Route::post('/reglages-actes', [ReglagesActesController::class, 'update'])->name('reglages-actes.update');
    Route::get('/actes', [ActeController::class, 'index'])->name('actes.index');
    Route::post('/actes', [ActeController::class, 'store'])->name('actes.store');
    Route::post('/actes/lot', [ActeController::class, 'lot'])->name('actes.lot');
    Route::post('/actes/{acte}/annuler', [ActeController::class, 'annuler'])->name('actes.annuler');

    // Paiements et frais
    Route::get('/types-frais', [TypeFraisController::class, 'index'])->name('types-frais.index');
    Route::post('/types-frais', [TypeFraisController::class, 'store'])->name('types-frais.store');
    Route::put('/types-frais/{type}', [TypeFraisController::class, 'update'])->name('types-frais.update');
    Route::patch('/types-frais/{type}/visibilite', [TypeFraisController::class, 'visibilite'])->name('types-frais.visibilite');
    Route::delete('/types-frais/{type}', [TypeFraisController::class, 'destroy'])->name('types-frais.destroy');
    Route::get('/doctorants/{doctorant}/finances', [FraisController::class, 'finances'])->name('doctorants.finances');
    Route::post('/doctorants/{doctorant}/paiements', [PaiementController::class, 'store'])->name('paiements.store');
    Route::post('/frais', [FraisController::class, 'store'])->name('frais.store');
    Route::put('/frais/{frais}', [FraisController::class, 'update'])->name('frais.update');
    Route::post('/frais/{frais}/annuler', [FraisController::class, 'annuler'])->name('frais.annuler');
    Route::get('/paiements', [PaiementController::class, 'index'])->name('paiements.index');
    Route::get('/paiements/situation', [PaiementController::class, 'situation'])->name('paiements.situation');
    Route::post('/paiements/rappels', [PaiementController::class, 'rappeler'])->name('paiements.rappels');
    Route::get('/paiements/statistiques', [PaiementController::class, 'statistiques'])->name('paiements.statistiques');
    Route::post('/paiements/{paiement}/annuler', [PaiementController::class, 'annuler'])->name('paiements.annuler');
    Route::post('/paiements/{paiement}/justificatif', [PaiementController::class, 'justificatif'])->name('paiements.justificatif');

    // Versements déclarés par les doctorants, à vérifier par la scolarité
    Route::get('/declarations-versements', [DeclarationVersementController::class, 'index'])->name('declarations-versements.index');
    Route::get('/declarations-versements/compte', [DeclarationVersementController::class, 'compte'])->name('declarations-versements.compte');
    Route::post('/declarations-versements', [DeclarationVersementController::class, 'store'])->middleware('throttle:versements')->name('declarations-versements.store');
    Route::post('/declarations-versements/{declaration}/annuler', [DeclarationVersementController::class, 'annuler'])->name('declarations-versements.annuler');
    Route::post('/declarations-versements/{declaration}/valider', [DeclarationVersementController::class, 'valider'])->name('declarations-versements.valider');
    Route::post('/declarations-versements/{declaration}/refuser', [DeclarationVersementController::class, 'refuser'])->name('declarations-versements.refuser');

    // E-mails de l'École aux doctorants et aux membres d'équipe (modification en POST : elle peut porter des fichiers)
    Route::get('/diffusions', [DiffusionController::class, 'index'])->name('diffusions.index');
    Route::get('/diffusions/personnes', [DiffusionController::class, 'personnes'])->name('diffusions.personnes');
    Route::post('/diffusions/personnes/coller', [DiffusionController::class, 'coller'])->name('diffusions.personnes.coller');
    Route::get('/diffusions/destinataires', [DiffusionController::class, 'destinataires'])->name('diffusions.destinataires');
    Route::post('/diffusions', [DiffusionController::class, 'store'])->name('diffusions.store');
    Route::post('/diffusions/supprimer', [DiffusionController::class, 'supprimer'])->name('diffusions.supprimer');
    Route::get('/diffusions/{diffusion}', [DiffusionController::class, 'show'])->name('diffusions.show');
    Route::post('/diffusions/{diffusion}', [DiffusionController::class, 'update'])->name('diffusions.update');
    Route::delete('/diffusions/{diffusion}', [DiffusionController::class, 'destroy'])->name('diffusions.destroy');
    Route::post('/diffusions/{diffusion}/essai', [DiffusionController::class, 'essai'])->middleware('throttle:10,1')->name('diffusions.essai');
    Route::post('/diffusions/{diffusion}/envoyer', [DiffusionController::class, 'envoyer'])->middleware('throttle:10,1')->name('diffusions.envoyer');
    Route::post('/diffusions/{diffusion}/dupliquer', [DiffusionController::class, 'dupliquer'])->name('diffusions.dupliquer');
    Route::post('/diffusions/{diffusion}/relancer', [DiffusionController::class, 'relancer'])->middleware('throttle:10,1')->name('diffusions.relancer');

    // Cloche
    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/tout-lu', [NotificationController::class, 'toutLu'])->name('notifications.tout-lu');
    Route::post('/notifications/{id}/lue', [NotificationController::class, 'lue'])->name('notifications.lue');

    Route::apiResource('comptes', CompteController::class)->only(['index', 'store', 'update']);
    Route::post('/comptes/{compte}/photo', [PhotoUtilisateurController::class, 'enregistrerCompte'])->name('comptes.photo');
    Route::delete('/comptes/{compte}/photo', [PhotoUtilisateurController::class, 'supprimerCompte'])->name('comptes.photo.supprimer');
    Route::post('/comptes/{compte}/lien-acces', [CompteController::class, 'lienAcces'])->name('comptes.lien-acces');
});

/*
 * API publique en lecture pour le site vitrine (jeton « Bearer » créé dans les paramètres).
 * Contrat : .agents/skills/edgvm-api-publique/SKILL.md
 */
Route::prefix('public/v1')->name('public.')->middleware([VerifierJetonApiPublique::class, 'throttle:120,1', MasquerResultatsEnAttente::class])->group(function (): void {
    Route::get('/equipes', [EquipePublicController::class, 'index'])->name('equipes.index');
    Route::get('/equipes/{sigle}', [EquipePublicController::class, 'show'])->name('equipes.show');
    Route::get('/doctorants', [DoctorantPublicController::class, 'index'])->name('doctorants.index');
    Route::get('/theses', [ThesePublicController::class, 'index'])->name('theses.index');
    Route::get('/theses/{id}', [ThesePublicController::class, 'show'])->name('theses.show');
});
