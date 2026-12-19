<?php

use App\Http\Controllers\Api\ActeController;
use App\Http\Controllers\Api\AvisSoutenanceController;
use App\Http\Controllers\Api\CandidatController;
use App\Http\Controllers\Api\CarteDoctoratController;
use App\Http\Controllers\Api\DeclarationVersementController;
use App\Http\Controllers\Api\DemandeDerogationController;
use App\Http\Controllers\Api\DiffusionController;
use App\Http\Controllers\Api\DocumentEcoleController;
use App\Http\Controllers\Api\DocumentsNiveauController;
use App\Http\Controllers\Api\EncadrementController;
use App\Http\Controllers\Api\EvaluationController;
use App\Http\Controllers\Api\FicheInscriptionController;
use App\Http\Controllers\Api\FichePresenceController;
use App\Http\Controllers\Api\FormulaireComiteController;
use App\Http\Controllers\Api\ImportExportDoctorantsController;
use App\Http\Controllers\Api\ImportExportMembresEquipeController;
use App\Http\Controllers\Api\IndemniteSeanceController;
use App\Http\Controllers\Api\ListeDoctorantsController;
use App\Http\Controllers\Api\PaiementController;
use App\Http\Controllers\Api\PhotoDoctorantController;
use App\Http\Controllers\Api\PhotoUtilisateurController;
use App\Http\Controllers\Api\PieceJointeController;
use App\Http\Controllers\Api\ProcesVerbalController;
use App\Http\Controllers\Api\ProgrammeSeanceController;
use App\Http\Controllers\Api\ReglagesActesController;
use App\Http\Controllers\Api\ReglagesApplicationController;
use App\Http\Controllers\Api\SoutenanceController;
use App\Http\Controllers\InterfaceController;
use App\Http\Controllers\VerificationActeController;
use App\Http\Controllers\VerificationAvisController;
use App\Http\Controllers\VerificationCarteController;
use App\Http\Controllers\VerificationFicheInscriptionController;
use App\Http\Controllers\VerificationFicheResultatController;
use App\Http\Controllers\VerificationFormulaireComiteController;
use App\Http\Controllers\VerificationLettreAdmissionController;
use App\Http\Controllers\VerificationListeController;
use App\Http\Controllers\VerificationPresenceController;
use App\Http\Controllers\VerificationProgrammeController;
use App\Http\Middleware\AutoriserLienTelechargement;
use App\Http\Middleware\CompteActif;
use App\Http\Middleware\MasquerResultatsEnAttente;
use App\Models\TypeFrais;
use Illuminate\Support\Facades\Route;

/*
 * Téléchargements ouverts par de simples liens (nouvel onglet, favori) : session classique,
 * sans dépendre de l'en-tête Referer qu'utilise Sanctum pour l'API.
 * L'application mobile les ouvre dans le navigateur du téléphone avec un lien signé de quelques minutes.
 */
Route::middleware([AutoriserLienTelechargement::class, 'auth', CompteActif::class, 'throttle:documents', MasquerResultatsEnAttente::class])->prefix('telechargements')->group(function (): void {
    Route::get('/doctorants.xlsx', [ImportExportDoctorantsController::class, 'exporterExcel'])->name('doctorants.export-excel');
    Route::get('/liste-ministere.xlsx', [ImportExportDoctorantsController::class, 'exporterMinistere'])->name('doctorants.export-ministere');
    Route::get('/doctorants.csv', [ImportExportDoctorantsController::class, 'exporter'])->name('doctorants.export');
    Route::get('/liste-imprimable.{format}', ListeDoctorantsController::class)->whereIn('format', ['pdf', 'docx', 'xlsx'])->name('listes.telecharger');
    Route::get('/fiche-de-presence.pdf', FichePresenceController::class)->name('presence.pdf');
    Route::get('/indemnites-seance.docx', [IndemniteSeanceController::class, 'exporter'])->name('indemnites-seance.word');
    Route::get('/liste-de-mon-niveau.pdf', [DocumentsNiveauController::class, 'liste'])->name('documents-niveau.liste');
    Route::get('/directeurs-de-these.{format}', [EncadrementController::class, 'exporter'])->whereIn('format', ['pdf', 'xlsx'])->name('encadrements.export');
    Route::get('/candidats.{format}', [CandidatController::class, 'exporter'])->whereIn('format', ['xlsx', 'csv'])->name('candidats.export');
    Route::get('/modele-import-candidats.csv', [ImportExportDoctorantsController::class, 'modeleCandidats'])->name('candidats.modele-import');
    Route::get('/modele-import-doctorants.csv', [ImportExportDoctorantsController::class, 'modele'])->name('doctorants.modele-import');
    Route::get('/membres-equipe.{format}', [ImportExportMembresEquipeController::class, 'exporter'])->whereIn('format', ['xlsx', 'csv'])->name('membres-equipe.export');
    Route::get('/modele-import-membres-equipe.csv', [ImportExportMembresEquipeController::class, 'modele'])->name('membres-equipe.modele-import');
    Route::get('/utilisateurs/{utilisateur}/photo', [PhotoUtilisateurController::class, 'afficher'])->withoutMiddleware('throttle:documents')->name('utilisateurs.photo');
    Route::get('/doctorants/{doctorant}/photo', [PhotoDoctorantController::class, 'afficher'])->withoutMiddleware('throttle:documents')->name('doctorants.photo');
    Route::get('/doctorants/{doctorant}/carte.pdf', [CarteDoctoratController::class, 'une'])->name('doctorants.carte');
    Route::get('/cartes-doctorat.pdf', [CarteDoctoratController::class, 'lot'])->name('doctorants.cartes');
    Route::get('/doctorants/{doctorant}/fiche-inscription.{format}', [FicheInscriptionController::class, 'une'])->whereIn('format', ['pdf', 'docx'])->name('fiches-inscription.une');
    Route::get('/fiches-inscription.{format}', [FicheInscriptionController::class, 'lot'])->whereIn('format', ['pdf', 'docx'])->name('fiches-inscription.lot');
    Route::get('/fiche-inscription-vierge/{niveau}.{format}', [FicheInscriptionController::class, 'vierge'])->whereIn('format', ['pdf', 'docx'])->whereIn('niveau', TypeFrais::NIVEAUX)->name('fiches-inscription.vierge');
    Route::get('/doctorants/{doctorant}/demande-derogation.{format}', [DemandeDerogationController::class, 'une'])->whereIn('format', ['pdf', 'docx'])->name('demandes-derogation.une');
    Route::get('/demande-derogation-vierge.{format}', [DemandeDerogationController::class, 'vierge'])->whereIn('format', ['pdf', 'docx'])->name('demandes-derogation.vierge');
    Route::get('/doctorants/{doctorant}/formulaire-comite.{format}', [FormulaireComiteController::class, 'un'])->whereIn('format', ['pdf', 'docx'])->name('formulaires-comite.un');
    Route::get('/formulaires-comite.{format}', [FormulaireComiteController::class, 'lot'])->whereIn('format', ['pdf', 'docx'])->name('formulaires-comite.lot');
    Route::get('/formulaire-comite-vierge/{type}.{format}', [FormulaireComiteController::class, 'vierge'])->whereIn('format', ['pdf', 'docx'])->name('formulaires-comite.vierge');
    Route::get('/pieces/{piece}', [PieceJointeController::class, 'telecharger'])->name('pieces.telecharger');
    Route::get('/documents-ecole/{document}', [DocumentEcoleController::class, 'telecharger'])->name('documents-ecole.telecharger');
    Route::get('/diffusions/pieces/{piece}', [DiffusionController::class, 'telechargerPiece'])->name('diffusions.piece');
    Route::get('/fiches-evaluation.pdf', [ProcesVerbalController::class, 'fichesDoctorants'])->name('doctorants.fiches-evaluation');
    Route::get('/evaluations/doctorants.{format}', [EvaluationController::class, 'exporterDoctorants'])->whereIn('format', ['pdf', 'docx'])->name('evaluations.export-doctorants');
    Route::get('/evaluations/candidats.{format}', [EvaluationController::class, 'exporterCandidats'])->whereIn('format', ['pdf', 'docx'])->name('evaluations.export-candidats');
    Route::get('/evaluations/liste-candidats.pdf', [EvaluationController::class, 'exporterListeCandidats'])->name('evaluations.export-liste-candidats');
    Route::get('/evaluations/lettres-admission.{format}', [EvaluationController::class, 'exporterLettresAdmission'])->whereIn('format', ['pdf', 'docx'])->name('evaluations.export-lettres-admission');
    Route::get('/passages/{passage}/pv-soutenance', [SoutenanceController::class, 'telechargerPv'])->name('passages.pv-soutenance');
    Route::get('/soutenances/{passage}/avis.pdf', [AvisSoutenanceController::class, 'public'])->name('soutenances.avis-public');
    Route::get('/avis-soutenance.pdf', [AvisSoutenanceController::class, 'pdf'])->name('soutenances.avis-pdf');
    Route::get('/seances/{seance}/programme.{format}', ProgrammeSeanceController::class)->whereIn('format', ['pdf', 'xlsx'])->name('seances.programme');
    Route::get('/seances/{seance}/fiches-evaluation.pdf', [ProcesVerbalController::class, 'fiches'])->name('seances.fiches-evaluation');
    Route::get('/seances/{seance}/fiches-candidature.pdf', [CandidatController::class, 'fiches'])->name('seances.fiches-candidature');
    Route::get('/fiches-candidature.pdf', [CandidatController::class, 'fichesEvaluation'])->name('candidats.fiches-evaluation');
    Route::get('/proces-verbaux/{procesVerbal}.pdf', [ProcesVerbalController::class, 'pdf'])->name('proces-verbaux.pdf');
    Route::get('/proces-verbaux/{procesVerbal}/fiche-signee', [ProcesVerbalController::class, 'telechargerFiche'])->name('proces-verbaux.fiche-signee');
    Route::get('/actes.pdf', [ActeController::class, 'pdfLot'])->name('actes.pdf-lot');
    Route::get('/actes/{acte}.pdf', [ActeController::class, 'pdf'])->name('actes.pdf');
    Route::get('/paiements/{paiement}/recu.pdf', [PaiementController::class, 'recu'])->name('paiements.recu');
    Route::get('/paiements/{paiement}/justificatif', [PaiementController::class, 'voirJustificatif'])->name('paiements.voir-justificatif');
    Route::get('/versements/{declaration}/justificatif', [DeclarationVersementController::class, 'voirJustificatif'])->name('declarations-versements.justificatif');
    Route::get('/paiements.csv', [PaiementController::class, 'exporter'])->name('paiements.export');
    Route::get('/paiements/recus.pdf', [PaiementController::class, 'recus'])->name('paiements.recus');
    Route::get('/situation-paiements.csv', [PaiementController::class, 'exporterSituation'])->name('paiements.export-situation');
    Route::get('/reglages-actes/{cle}', [ReglagesActesController::class, 'image'])->name('reglages-actes.image');
});

Route::get('/marque/{cle}', [ReglagesApplicationController::class, 'logo'])->name('marque.logo');
Route::get('/robots.txt', [ReglagesApplicationController::class, 'robots'])->name('robots');

// Vérification publique d'un document (QR code imprimé)
Route::get('/verifier/soutenance/{code}/{passage}', VerificationAvisController::class)->whereNumber('passage')->middleware('throttle:30,1')->name('soutenances.verifier');
Route::get('/verifier/programme/{code}', VerificationProgrammeController::class)->middleware('throttle:30,1')->name('programmes.verifier');
Route::get('/verifier/evaluation/{code}', VerificationFicheResultatController::class)->middleware('throttle:30,1')->name('evaluations.verifier');
Route::get('/verifier/admission/{code}', VerificationLettreAdmissionController::class)->middleware('throttle:30,1')->name('lettres-admission.verifier');
Route::get('/verifier/liste/{code}', VerificationListeController::class)->middleware('throttle:30,1')->name('listes.verifier');
Route::get('/verifier/inscription/{code}', VerificationFicheInscriptionController::class)->middleware('throttle:30,1')->name('fiches-inscription.verifier');
Route::get('/verifier/comite/{code}', VerificationFormulaireComiteController::class)->middleware('throttle:30,1')->name('formulaires-comite.verifier');
Route::get('/verifier/presence/{code}', VerificationPresenceController::class)->middleware('throttle:30,1')->name('presence.verifier');
Route::get('/verifier/carte/{code}', VerificationCarteController::class)->middleware('throttle:30,1')->name('cartes.verifier');
Route::get('/verifier/{code}', VerificationActeController::class)->middleware('throttle:30,1')->name('actes.verifier');

// L'interface Nuxt gère toutes les pages ; l'API est dans routes/api.php.
Route::get('/', InterfaceController::class)->name('interface');
Route::fallback(InterfaceController::class);
