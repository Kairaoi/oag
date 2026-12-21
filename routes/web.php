<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Oag\Crime\CrimeBoardController;
use App\Http\Controllers\Oag\Crime\CriminalCaseController;
use App\Http\Controllers\Oag\Crime\CaseReviewController;
use App\Http\Controllers\Oag\Crime\OffenceController;
use App\Http\Controllers\Oag\Crime\OffenceCategoryController;
use App\Http\Controllers\Oag\Crime\AccusedController;
use App\Http\Controllers\Oag\Crime\IslandController;
// use App\Http\Controllers\Oag\Crime\CouncilController;
use App\Http\Controllers\Oag\Crime\VictimController;
use App\Http\Controllers\Oag\Crime\ReasonsForClosureController;
use App\Http\Controllers\Oag\Crime\IncidentController;
use App\Http\Controllers\Oag\Crime\ReportController;
use App\Http\Controllers\Oag\Crime\CourtHearingController;
use App\Http\Controllers\Oag\Crime\CourtCaseController;

use App\Http\Controllers\Oag\Crime\AppealDetailController;
use App\Http\Controllers\Oag\Crime\AgReviewController;
use App\Http\Controllers\Oag\Crime\RegistryDispatchController;
use App\Http\Controllers\Oag\Crime\CourtNoticeController;


use App\Http\Controllers\Oag\Civil\CivilBoardController;
use App\Http\Controllers\Oag\Civil\CourtCategoryController;
use App\Http\Controllers\Oag\Civil\CaseTypeController;
use App\Http\Controllers\Oag\Civil\CivilCaseController;
use App\Http\Controllers\Oag\Civil\CourtAttendanceController;


use App\Http\Controllers\Oag\Legal\LegalTaskController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

Route::get('/', function () {
    return view('welcome');
});

// Accounts are issued by the system administrator: no self-registration.
Auth::routes(['register' => false]);

Route::middleware('auth')->controller(App\Http\Controllers\Auth\OwnPasswordController::class)->group(function () {
    Route::get('own-password', 'edit')->name('own-password');
    Route::post('own-password', 'update')->name('own-password.save');
});

// Not named mfa.*, so that an administrator with MFA enters their own code first.
Route::middleware('auth')->controller(App\Http\Controllers\Auth\SetupSlipController::class)->group(function () {
    Route::get('setup-slips', 'show')->name('setup-slips');
    Route::post('setup-slips', 'done')->name('setup-slips.done');
});

// The code from an authenticator app (App\Support\Mfa, middleware RequireMfa).
Route::middleware('auth')->prefix('mfa')->name('mfa.')->controller(App\Http\Controllers\Auth\MfaController::class)->group(function () {
    Route::get('setup', 'setup')->name('setup');
    Route::post('setup', 'confirm')->name('confirm');
    Route::get('backup-codes', 'codes')->name('codes');
    Route::post('backup-codes', 'codesSaved')->name('codes.saved');
    Route::get('code', 'challenge')->name('challenge');
    Route::post('code', 'verify')->name('verify');
});

Route::get('/home', [App\Http\Controllers\HomeController::class, 'index'])->name('home');

Route::middleware(['auth'])->group(function () {
    Route::get('notifications', [App\Http\Controllers\NotificationController::class, 'index'])->name('notifications.index');
    Route::post('notifications/{id}/read', [App\Http\Controllers\NotificationController::class, 'markAsRead'])->name('notifications.read');
    Route::post('notifications/read-all', [App\Http\Controllers\NotificationController::class, 'markAllAsRead'])->name('notifications.readAll');
});


Route::group([
    'as' => 'crime.',
    'prefix' => 'crime',
    'middleware' => ['auth', 'criminal'],
], function () {
    Route::resource('boards', \App\Http\Controllers\Oag\Crime\CrimeBoardController::class, ['only' => ['index']]);
    Route::view('guide', 'oag.crime.guide.index')->name('guide');

    Route::get('criminal-case/{id}/allocate', [CriminalCaseController::class, 'showAllocationForm'])
        ->name('criminalCase.allocateForm');
    Route::post('criminal-case/{id}/allocate', [CriminalCaseController::class, 'allocateLawyer'])
        ->name('criminalCase.allocateLawyer');

    Route::match(['get', 'post'], 'CaseReview/datatables', [CaseReviewController::class, 'getDataTables'])->name('CaseReview.datatables');
    Route::get('CaseReview/{id}/create', [CaseReviewController::class, 'create'])->name('CaseReview.create');
    // Route to store case review data
Route::post('CaseReview/store', [CaseReviewController::class, 'store'])->name('CaseReview.store');

// You can also use a resource route if you want to handle all the standard actions:
Route::resource('CaseReview', CaseReviewController::class)->except(['create', 'store']);

    Route::get('crime/criminalCase/{id}/createAccused', [App\Http\Controllers\Oag\Crime\CriminalCaseController::class, 'createAccused'])
    ->name('criminalCase.createAccused');

    Route::match(['get', 'post'], 'criminalCase/datatables', [CriminalCaseController::class, 'getDataTables'])->name('criminalCase.datatables');
    Route::resource('criminalCase', CriminalCaseController::class);

    // Custody of the physical case file. The timeline is derived from the
    // workflow; this records the one manual check — that the paper folder
    // actually reached the current step. Shown on the case page.
    Route::post('criminalCase/{case}/file-receipts', [\App\Http\Controllers\Oag\Crime\CaseFileReceiptController::class, 'confirm'])->name('file-receipts.confirm');

    Route::match(['get', 'post'], 'offence/datatables', [OffenceController::class, 'getDataTables'])->name('offence.datatables');
    Route::resource('offence', OffenceController::class);

    Route::match(['get', 'post'], 'category/datatables', [OffenceCategoryController::class, 'getDataTables'])->name('category.datatables');
    Route::resource('category', OffenceCategoryController::class);

    Route::match(['get', 'post'], 'accused/datatables', [AccusedController::class, 'getDataTables'])->name('accused.datatables');
    Route::resource('accused', AccusedController::class);

    Route::match(['get', 'post'], 'island/datatables', [IslandController::class, 'getDataTables'])->name('island.datatables');
    Route::resource('island', IslandController::class);

    // Route::match(['get', 'post'], 'council/datatables', [CouncilController::class, 'getDataTables'])->name('council.datatables');
    // Route::resource('council', CouncilController::class);
    Route::get('criminalCase/{id}/create-victim', [App\Http\Controllers\Oag\Crime\CriminalCaseController::class, 'createVictim'])
    ->name('criminalCase.createVictim');
    Route::match(['get', 'post'], 'victim/datatables', [VictimController::class, 'getDataTables'])->name('victim.datatables');
    Route::resource('victim', VictimController::class);
    Route::get('crime/appealcase/{id}', [CriminalCaseController::class, 'showAppealCases'])->name('appealcase');
    Route::get('crime/courtcase/{id}', [CriminalCaseController::class, 'showCourtCases'])->name('courtcase');
    Route::get('crime/courtofappealcase/{id}', [CriminalCaseController::class, 'showcourtofappealcase'])->name('courtofappealcase');
    Route::get('crime/casereview/{id}', [CriminalCaseController::class, 'showReviewedCases'])->name('casereview.reviewed');
    Route::get('crime/relatedRecords/{id}', [CriminalCaseController::class, 'showRelatedRecords'])->name('relatedRecords');
    Route::get('crime/caseTimeline/{id}', [CriminalCaseController::class, 'showCaseTimeline'])->name('caseTimeline');
    Route::get('crime/criminalCase/{id}/create-incident', [CriminalCaseController::class, 'createIncident'])
        ->name('criminalCase.createIncident');
    Route::match(['get', 'post'], 'reason/datatables', [ReasonsForClosureController::class, 'getDataTables'])->name('reason.datatables');
    Route::resource('reason', ReasonsForClosureController::class);

    Route::get('appeal/create/{id?}', [AppealDetailController::class, 'create'])
->name('appeal.create');
    Route::match(['get', 'post'], 'appeal/datatables', [AppealDetailController::class, 'getDataTables'])->name('appeal.datatables');
    // 'create' is excluded: Route::resource() would otherwise register its
    // own unscoped GET appeal/create under the same 'appeal.create' name as
    // the explicit {id?} route above, silently winning the name and
    // dropping the case id from every route('crime.appeal.create', $id)
    // call in the app (including the "Allocate Appeal" workflow link) —
    // the {id?} route already covers the no-id case on its own.
    Route::resource('appeal', AppealDetailController::class)->except(['create']);

    // Incidents have no standalone list/edit page — they're only ever
    // created as part of the case intake wizard (see criminalCase.createIncident
    // above, which calls IncidentController::createForCase()), so only the
    // store endpoint that wizard form posts to is routed.
    Route::post('incident', [IncidentController::class, 'store'])->name('incident.store');

    // 🔍 Reports
    Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('reports/{id}', [ReportController::class, 'show'])->name('reports.show');




// A lawyer accepts an allocated case. Rejecting an allocation is not
// permitted — the DPP reassigns instead (see reallocate below).
Route::post('criminalCase/{id}/accept', [CriminalCaseController::class, 'accept'])->name('criminalCase.accept');

Route::post('criminalCase/{id}/reallocate', [CriminalCaseController::class, 'reallocateCase'])
->name('criminalCase.reallocate');
// Show reallocation form
Route::get('criminalCase/{id}/reallocate', [CriminalCaseController::class, 'showReallocationForm'])
    ->name('criminalCase.showReallocationForm');


// Court Hearings Routes
Route::post('court-hearings/{court_hearing}/result', [CourtHearingController::class, 'recordResult'])->name('court-hearings.result');
Route::resource('court-hearings', CourtHearingController::class);

// Court Case DataTables route
Route::match(['get', 'post'], 'court-cases/datatables', [CourtCaseController::class, 'getDataTables'])->name('court-cases.datatables');
Route::get('CourtCase/{id}/create', [CourtCaseController::class, 'create'])->name('CourtCase.create');

// Court Case CRUD routes — 'create' is excluded: a court case is always
// created in the context of a specific case via CourtCase.create above
// (CourtCaseController::create() requires that $id), so the resource's
// unscoped GET court-cases/create has no valid way to work.
Route::resource('court-cases', CourtCaseController::class)->except(['create']);

// AG Review routes
Route::match(['get', 'post'], 'ag-reviews/datatables', [AgReviewController::class, 'getDataTables'])->name('ag-reviews.datatables');
Route::get('AgReview/{id}/create', [AgReviewController::class, 'create'])->name('AgReview.create');
Route::resource('ag-reviews', AgReviewController::class)->except(['create']);
// DPP step of the submission (procedure 5-9) and attached documents.
Route::post('ag-reviews/{id}/dpp-decision', [AgReviewController::class, 'dppDecision'])->name('ag-reviews.dpp-decision');
Route::get('ag-reviews/{id}/documents/{document}', [AgReviewController::class, 'download'])->name('ag-reviews.download');
Route::get('ag-reviews/{id}/documents/{document}/preview', [AgReviewController::class, 'preview'])->name('ag-reviews.preview');
Route::get('ag-reviews/{id}/documents/{document}/comments', [AgReviewController::class, 'comments'])->name('ag-reviews.document-comments');
Route::post('ag-reviews/{id}/documents/{document}/comments', [AgReviewController::class, 'storeComment'])->name('ag-reviews.document-comments.store');
Route::delete('ag-reviews/{id}/documents/{document}/comments/{comment}', [AgReviewController::class, 'destroyComment'])->name('ag-reviews.document-comments.destroy');

// Registry record of files returned to the Police (procedure 11-12)
Route::get('PoliceReturn/{id}/create', [\App\Http\Controllers\Oag\Crime\PoliceReturnController::class, 'create'])->name('PoliceReturn.create');
Route::post('police-returns/{id}/received-by', [\App\Http\Controllers\Oag\Crime\PoliceReturnController::class, 'receivedBy'])->name('police-returns.received-by');
Route::post('police-returns/{id}/receive-back', [\App\Http\Controllers\Oag\Crime\PoliceReturnController::class, 'receiveBack'])->name('police-returns.receive-back');
Route::resource('police-returns', \App\Http\Controllers\Oag\Crime\PoliceReturnController::class)->only(['index', 'store', 'show']);

// Procedure 15(2): judgment copies to the AG and law librarian, recorded by the law clerk
Route::post('court-cases/{id}/judgment-copies', [\App\Http\Controllers\Oag\Crime\JudgmentCopyController::class, 'store'])->name('court-cases.judgment-copies');

// Procedure 15(3): appeals lodged by the accused, allocated by the AG or DPP
Route::get('AppealNotice/{id}/create', [\App\Http\Controllers\Oag\Crime\AppealNoticeController::class, 'create'])->name('AppealNotice.create');
Route::post('appeal-notices/{id}/cancel', [\App\Http\Controllers\Oag\Crime\AppealNoticeController::class, 'cancel'])->name('appeal-notices.cancel');
Route::post('appeal-notices/{id}/send-to-dpp', [\App\Http\Controllers\Oag\Crime\AppealNoticeController::class, 'sendToDpp'])->name('appeal-notices.send-to-dpp');
Route::post('appeal-notices/{id}/allocate', [\App\Http\Controllers\Oag\Crime\AppealNoticeController::class, 'allocate'])->name('appeal-notices.allocate');
Route::resource('appeal-notices', \App\Http\Controllers\Oag\Crime\AppealNoticeController::class)->only(['index', 'store', 'show']);

// Registry Dispatch routes (no edit/update — a dispatch is a one-time record)
Route::match(['get', 'post'], 'registry-dispatches/datatables', [RegistryDispatchController::class, 'getDataTables'])->name('registry-dispatches.datatables');
Route::get('RegistryDispatch/{id}/create', [RegistryDispatchController::class, 'create'])->name('RegistryDispatch.create');
Route::get('registry-dispatches/{id}/certificate', [RegistryDispatchController::class, 'certificate'])->name('registry-dispatches.certificate');
Route::post('registry-dispatches/{id}/copy-received', [RegistryDispatchController::class, 'recordCopyReceived'])->name('registry-dispatches.copyReceived');
Route::resource('registry-dispatches', RegistryDispatchController::class)->only(['index', 'store', 'show', 'destroy']);

// Court Notice routes (PTC / pigeon hole notices — Registry logs receipt,
// then hands off to the lawyer; no edit/update, only the handoff action).
Route::match(['get', 'post'], 'court-notices/datatables', [CourtNoticeController::class, 'getDataTables'])->name('court-notices.datatables');
Route::get('court-notices/{caseId}/create', [CourtNoticeController::class, 'create'])->name('court-notices.create');
Route::post('court-notices/{id}/given-to-lawyer', [CourtNoticeController::class, 'givenToLawyer'])->name('court-notices.givenToLawyer');
Route::resource('court-notices', CourtNoticeController::class)->only(['index', 'store', 'show']);


// Court of Appeal Routes
Route::get('courtOfAppeal/create/{caseId?}', [\App\Http\Controllers\Oag\Crime\CourtOfAppealController::class, 'create'])
    ->name('courtOfAppeal.create');

Route::resource('courtOfAppeal', \App\Http\Controllers\Oag\Crime\CourtOfAppealController::class)->except(['create']);

// Grounds for appeal (procedure 16): advised by the AG on a lost case
Route::resource('appeal-assessments', \App\Http\Controllers\Oag\Crime\AppealAssessmentController::class)
    ->only(['show']);
// Procedure 16: the AG advises an appeal on a lost case; the DPP passes it to the lawyer
Route::get('court-cases/{courtCase}/appeal-advice/create', [\App\Http\Controllers\Oag\Crime\AppealAssessmentController::class, 'adviseCreate'])
    ->name('appeal-assessments.advise');
Route::post('court-cases/{courtCase}/appeal-advice', [\App\Http\Controllers\Oag\Crime\AppealAssessmentController::class, 'adviseStore'])
    ->name('appeal-assessments.advise.store');
Route::post('appeal-assessments/{appeal_assessment}/dpp-pass', [\App\Http\Controllers\Oag\Crime\AppealAssessmentController::class, 'dppPass'])
    ->name('appeal-assessments.dpp-pass');
Route::get('appeal-assessments/{appeal_assessment}/outcome', [\App\Http\Controllers\Oag\Crime\AppealAssessmentController::class, 'editOutcome'])
    ->name('appeal-assessments.outcome.edit');
Route::put('appeal-assessments/{appeal_assessment}/outcome', [\App\Http\Controllers\Oag\Crime\AppealAssessmentController::class, 'updateOutcome'])
    ->name('appeal-assessments.outcome.update');
Route::get('appeal-assessments/{appeal_assessment}/documents/{document}', [\App\Http\Controllers\Oag\Crime\AppealAssessmentController::class, 'download'])
    ->whereIn('document', ['judgment', 'transcript'])
    ->name('appeal-assessments.document');

// HOD closes a finished matter (judgment in, nothing still running)
Route::get('criminalCase/{id}/close', [\App\Http\Controllers\Oag\Crime\CaseClosureController::class, 'create'])
    ->name('criminalCase.close');
Route::post('criminalCase/{id}/close', [\App\Http\Controllers\Oag\Crime\CaseClosureController::class, 'store'])
    ->name('criminalCase.close.store');


});

// Unauthenticated, signature-verified route so the High Court Registry can
// open a specific dispatch certificate from a shared link without an OAG
// account. Deliberately outside the 'auth' group above — the 'signed'
// middleware is what protects it instead.
Route::get('crime/registry-dispatches/{id}/certificate/public', [\App\Http\Controllers\Oag\Crime\RegistryDispatchController::class, 'publicCertificate'])
    ->name('crime.registry-dispatches.public-certificate')
    ->middleware('signed');

Route::group([
    'as' => 'civil.',
    'prefix' => 'civil',
    'middleware' => ['auth'],
], function () {
    Route::resource('boards', \App\Http\Controllers\Oag\Civil\CivilBoardController::class, ['only' => ['index']]);

  
    Route::match(['get', 'post'], 'courtcategory/datatables', [CourtCategoryController::class, 'getDataTables'])->name('courtcategory.datatables');
    Route::resource('courtcategory', CourtCategoryController::class);

    Route::match(['get', 'post'], 'casetype/datatables', [CaseTypeController::class, 'getDataTables'])->name('casetype.datatables');
    Route::resource('casetype', CaseTypeController::class);

    Route::match(['get', 'post'], 'civilcase/datatables', [CivilCaseController::class, 'getDataTables'])->name('civilcase.datatables');
    Route::resource('civilcase', CivilCaseController::class);

    Route::match(['get', 'post'], 'courtattendance/datatables', [CourtAttendanceController::class, 'getDataTables'])->name('courtattendance.datatables');
    Route::resource('courtattendance', CourtAttendanceController::class);
    
    

 
});



Route::group([
    'as' => 'legal.',
    'prefix' => 'legal',
    'middleware' => ['auth'],
], function () {

    Route::resource('boards', \App\Http\Controllers\Oag\Legal\LegalBoardController::class, ['only' => ['index']]);
    Route::match(['get', 'post'], 'legal_tasks/datatables', [LegalTaskController::class, 'getDataTables'])->name('legal_tasks.datatables');
    Route::resource('legal_tasks', LegalTaskController::class);
});


Route::group([
    'as' => 'draft.',  // Prefix for the draft-related routes
    'prefix' => 'draft',  // URL will start with '/draft'
    'middleware' => ['auth'],  // Ensures that only authenticated users can access these routes
], function () {

    // Draft Boards Route (assuming the controller is 'DraftBoardController')
    Route::resource('boards', \App\Http\Controllers\Oag\Draft\DraftBoardController::class, ['only' => ['index']]);

    // Ministry Routes (assuming the controller is 'MinistryController')
    Route::match(['get', 'post'], 'ministry/datatables', [\App\Http\Controllers\Oag\Draft\MinistryController::class, 'getDataTables'])->name('ministry.datatables');
    Route::resource('ministry', \App\Http\Controllers\Oag\Draft\MinistryController::class);

    Route::match(['get', 'post'], 'bills/datatables', [\App\Http\Controllers\Oag\Draft\BillController::class, 'getDataTables'])->name('bills.datatables');

    // Bill Routes (assuming the controller is 'BillController')
    Route::resource('bills', \App\Http\Controllers\Oag\Draft\BillController::class);

    // Bill Counsel Routes (assuming the controller is 'BillCounselController')
    Route::resource('bill_counsels', \App\Http\Controllers\Oag\Draft\BillCounselController::class);

    Route::match(['get', 'post'], 'counsels/datatables', [\App\Http\Controllers\Oag\Draft\CounselController::class, 'getDataTables'])->name('counsels.datatables');

    // Counsel Routes (assuming the controller is 'CounselController')
    Route::resource('counsels', \App\Http\Controllers\Oag\Draft\CounselController::class);

    Route::match(['get', 'post'], 'regulations/datatables', [\App\Http\Controllers\Oag\Draft\CounselController::class, 'getDataTables'])->name('regulations.datatables');

    // Regulation Routes (assuming the controller is 'RegulationController')
    Route::resource('regulations', \App\Http\Controllers\Oag\Draft\RegulationController::class);

    // Regulation Counsel Routes (assuming the controller is 'RegulationCounselController')
    Route::resource('regulation_counsels', \App\Http\Controllers\Oag\Draft\RegulationCounselController::class);
});







use App\Http\Controllers\Oag\Civil2\{
    DashboardController,
    // CounselController,
    CaseController,
    // CasePartyController,
    CaseActivityController,
    CaseStatusController,
    CaseClosureController,
    QuarterlyReportController,
    ReportsController
};

Route::group([
    'as' => 'civil2.',
    'prefix' => 'civil2',
    'middleware' => ['auth'],
], function () {
    // Dashboard
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    // Counsel management
    // Route::resource('counsels', CounselController::class);

    Route::get('cases/{case}/review', [CaseController::class, 'review'])->name('cases.review');
    
    // Case management
    Route::match(['get', 'post'], 'cases/datatables', [CaseController::class, 'getDataTables'])->name('case.datatables');
    Route::resource('cases', CaseController::class);
    Route::get('cases/{case}/timeline', [CaseController::class, 'timeline'])->name('cases.timeline');
    
    // Case parties
    // Route::resource('cases.parties', CasePartyController::class);
    
    // Case activities
    Route::resource('cases.activities', CaseActivityController::class);
    
    // Case status updates
    Route::post('cases/{case}/status', [CaseStatusController::class, 'update'])->name('cases.status.update');
    
    // Case closures
    // Show the closure form
    Route::get('cases/{case}/close', [CaseClosureController::class, 'create'])->name('close.create');

    // Handle form submission to create a closure
    Route::post('cases/{case}/close', [CaseClosureController::class, 'store'])->name('close.store');

    // Show a specific closure record
    Route::get('cases/{case}/closure/{closure}', [CaseClosureController::class, 'show'])->name('closures.show');

    // Reopen a previously closed case
    Route::post('cases/{case}/reopen', [CaseClosureController::class, 'reopen'])->name('close.reopen');

    // Explicit route for closing a case directly (not via form)
    Route::post('cases/{case}/force-close', [CaseClosureController::class, 'close'])->name('close.force');

    // Optional: Resource routes (for RESTful closure operations if needed)
    Route::resource('cases.closures', CaseClosureController::class)->only(['index', 'destroy', 'update']);

    
    // Quarterly reports
    Route::resource('quarterly-reports', QuarterlyReportController::class);
    Route::post('quarterly-reports/{quarterlyReport}/submit', [QuarterlyReportController::class, 'submit'])->name('quarterly-reports.submit');
    
    // Reports and analytics
    Route::get('reports/case-status', [ReportsController::class, 'caseStatus'])->name('reports.case-status');
    Route::get('reports/counsel-workload', [ReportsController::class, 'counselWorkload'])->name('reports.counsel-workload');
    Route::get('reports/case-types', [ReportsController::class, 'caseTypes'])->name('reports.case-types');
});
