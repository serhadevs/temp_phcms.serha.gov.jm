<?php

use App\Http\Controllers\AdvanceSearchController;
use App\Http\Controllers\AIReportGeneratorController;
use App\Http\Controllers\AnswersController;
use App\Http\Controllers\Api\EstablishmentsApi;
use App\Http\Controllers\Api\PermitApplicationApi;
use App\Http\Controllers\AppointmentController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BarberCosmetApplicationsController;
use App\Http\Controllers\BarberCosmetTestResultController;
use App\Http\Controllers\ClinicPermitApplicationController;
use App\Http\Controllers\CollectCardController;
use App\Http\Controllers\CouponController;
use App\Http\Controllers\Dashboard;
use App\Http\Controllers\DownloadsController;
use App\Http\Controllers\ExamController;
use App\Http\Controllers\ExamDateController;
use App\Http\Controllers\ExamSitesController;
use App\Http\Controllers\ExamStepController;
use App\Http\Controllers\FoodEstablishmentController;
use App\Http\Controllers\FoodEstTestResultController;
use App\Http\Controllers\FoodHandlersClinicController;
use App\Http\Controllers\HealthInterviewController;
use App\Http\Controllers\LicenseController;
use App\Http\Controllers\MailingListController;
use App\Http\Controllers\Messaging;
use App\Http\Controllers\OnlineApplicationController;
use App\Http\Controllers\OutstandingCardPrintController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PaymentReportController;
use App\Http\Controllers\PermitApplicationController;
use App\Http\Controllers\PermitTestResultsController;
use App\Http\Controllers\QuestionsController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SignOffController;
use App\Http\Controllers\SummaryReportController;
use App\Http\Controllers\SwimmingPoolsApplicationController;
use App\Http\Controllers\SwimmingPoolTestResultController;
use App\Http\Controllers\SwitchFacilityController;
use App\Http\Controllers\TestDownloads;
use App\Http\Controllers\TestNewJobs;
use App\Http\Controllers\TextMessagesController;
use App\Http\Controllers\TouristEstApplicationsController;
use App\Http\Controllers\TouristEstTestResultController;
use App\Http\Controllers\TrainingManualsController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VerificationController;
use App\Http\Controllers\WaiverApprovalController;
use App\Http\Middleware\printerAuthAttempt;
use App\Models\Payments;
use App\Models\PermitApplication;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;







/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

// Livewire::setScriptRoute([
//   'middleware' => ['web'],
// ]);

Route::get('/', [AuthController::class, 'index'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.post');
// Route::post('/login', [AuthController::class, 'login'])
//     ->middleware('throttle:authentication_attempts')
//     ->name('login.post');
Route::get('/check/establishment/job/{id}', [TestDownloads::class, 'checkFoodEstDownloads']);
Route::get("/test/sanitize-data/{old_date_id}/{new_date_id}", [TestDownloads::class, 'sanitizeAppointmentsParams']);

//Verification of Permits via QR Code
Route::get('/verify/{permit_no}', [VerificationController::class, 'show'])
  ->name('verify.permit');
Route::get('/verify-permit/home', [PermitApplicationApi::class, 'index']);
Route::get('/verify-permit/data-protection', [PermitApplicationApi::class, 'dataPage'])->name('data-protection');
Route::get('/verify-permit/terms', [PermitApplicationApi::class, 'termsPage'])->name('terms');
Route::post('/verify-permit/retrieve',[PermitApplicationApi::class, 'retrievePermit'])->middleware('throttle:permit-verify-retrieve')->name('verify.retrieval');
Route::get('/verify-permit/certificate/{token}', [PermitApplicationApi::class, 'showCertificate'])->name('verify.certificate')->middleware('signed');
Route::get('/verify-permit/download/{id}',[PermitApplicationApi::class, 'downloadCertificate'])->name('verify.download')->middleware(['signed', 'throttle:permit-verify-download']);
Route::get('/verify-permit/qr', [PermitApplicationApi::class, 'qrVerify']);


//Onsite Sign E Card Retrieval
Route::get('/verify-permit/company',[PermitApplicationApi::class, 'onsite']);
Route::post('/verify-permit/company/retreive',[PermitApplicationApi::class, 'onsiteRetrievel'])
    ->middleware('throttle:onsite-search')
    ->name('verify.onsite.submit');
Route::get('/verify-permit/company/show/{onsite}', [PermitApplicationApi::class, 'onsiteShow'])
    ->name('verify.onsite.show')
    ->middleware('signed');
Route::get('/onsite/{onsite}/permits/download', [PermitApplicationApi::class, 'downloadPermits'])
    ->middleware(['signed', 'throttle:onsite-permits-download'])
    ->name('onsite.permits.download');
Route::get('/verify-permit/company/download/{id}',[PermitApplicationApi::class, 'downloadCertificate'])
    ->middleware(['signed', 'throttle:onsite-certificate-download'])
    ->name('verify.onsite.download');


//Job to generate e-permits for establishments
Route::post('/onsite/{onsite}/permits/download/request', [PermitApplicationApi::class, 'requestPermitsDownload'])
    ->middleware(['signed', 'throttle:permits-download-request'])
    ->name('permits.download.request');

Route::get('/permits/download/status/{token}', [PermitApplicationApi::class, 'permitsDownloadStatus'])
    ->middleware(['signed', 'throttle:permits-download-status'])
    ->name('permits.download.status');

Route::get('/permits/download/file/{token}', [PermitApplicationApi::class, 'permitsDownloadFile'])
    ->middleware(['signed', 'throttle:permits-download-file'])
    ->name('permits.download.file');

//Food Establishment Licenses
Route::get('/verify-establishments', [EstablishmentsApi::class, 'index'])->name('verify.establishments');
Route::post('/verify-establishments/retreive', [EstablishmentsApi::class, 'viewLicense'])->name('verify.establishments.view');
Route::get('/verify-establishment/license/{token}', [EstablishmentsApi::class, 'showLicense'])->name('verify.license')->middleware('signed');

//Users routes for users not logged in

Route::get('/forget-password', [UserController::class, 'forgetPasswordPage'])->name('forget-password');
Route::post('/forget-password', [UserController::class, 'forgetpassword'])->name('forget.password');
Route::get('/reset/{token}', [UserController::class, 'reset']);
Route::post('/reset/{token}', [UserController::class, 'post_reset']);

//Send Text Message
Route::get('/send-message', [TextMessagesController::class, 'sendMessage']);

//Online Application for FOod Handlers Permit
Route::get("/permit/online/application", [OnlineApplicationController::class, 'index'])->name('permit.online.application');
Route::get("permit/online/application/get-started", [OnlineApplicationController::class, 'getStarted'])->name('permit.online.application.get-started');
Route::get('/permit/online/application/confirm', [OnlineApplicationController::class, 'createConfirm'])->name('permit.online.confirm');
Route::post('/online/application/verify', [OnlineApplicationController::class, 'verifyEmail'])->name('permit.online.application.verify');
Route::get('/permit/online/application/resend-link', [OnlineApplicationController::class, 'resendLink'])->name('permit.online.application.resend');
Route::post("/permit/online-application", [OnlineApplicationController::class, 'store'])->name("permit.online.application.store");
Route::get('/permit/online/application/payment/{id}', [OnlineApplicationController::class, 'payment'])
    ->middleware('signed')
    ->name('permit.online.application.payment');
Route::get('/permit/online/application/payment/coupon-redeem/{id}', [OnlineApplicationController::class, 'redeemCoupon'])
    ->middleware('signed')
    ->name('permit.online.application.payment.coupon');
Route::post('/permit/online/application/payment/confirm', [PaymentController::class, 'registerOnlinePayment'])
    ->middleware(['signed', 'throttle:online-payment'])
    ->name('permit.online.application.payment.process');
Route::get('/permit/online/application/complete/{id}', [OnlineApplicationController::class, 'completedApplication'])
    ->middleware('signed')
    ->name('permit.online.application.complete');

Route::post('/coupon/redeem', [CouponController::class, 'redeem'])->name('coupons.redeem');


Route::group(['middleware' => ['auth', 'prevent-back-history', 'check.default.password', 'check.password.expiry']], function () {

  //Dashboard Routes
  Route::get('/dashboard', [Dashboard::class, 'index'])->name('dashboard.dashboard');
  Route::get('/dashboard/expiry/{days}', [Dashboard::class, 'index'])->name('expiry.dashboard');

  //Expired Establishments
  Route::get('/establishments/expiry/{days}', [FoodEstablishmentController::class, 'expiredEstabtablishments'])->name('est.expiry');
  Route::get('/establishments/expired', [FoodEstablishmentController::class, 'createExpiredEstablishments'])->name('est.expired');
  Route::post('/establishments/expired/view', [FoodEstablishmentController::class, 'showAllExpiredEstablishments'])->name('est.expired.store');
  //Appointments

  Route::get('/appointments', [AppointmentController::class, 'index'])->name('appointments.index');
  Route::post('/appointments/show', [AppointmentController::class, 'show'])->name('appointments.show');
  ROute::get('/examdates/{id}/{day}', [AppointmentController::class, 'filterExamDates'])->name('filter.examdates');

  //Permit Application Route
  Route::get('/permit/application/create-with-appointment', [PermitApplicationController::class, 'newApplicationAppointmentFeature']);
  Route::post('/permit/application/appointment/create', [PermitApplicationController::class, 'addNewAppointment'])->name('permit.application.appointment.create');
  Route::get("/permit/application", [PermitApplicationController::class, 'newApplication'])->name('food_handlers_permit.newApplication');
  Route::post("/permit/application", [PermitApplicationController::class, 'store'])->name('food_handlers_permit.store');
  Route::get("/permit/filter/{id}", [PermitApplicationController::class, 'index'])->name('permit.index');
  Route::post("/permit/filter", [PermitApplicationController::class, 'customFilterApplications'])->name('permit.index.custom');
  Route::get('/permit/view/{id}', [PermitApplicationController::class, 'viewApplication'])->name('permit.application.view');
  Route::put('/permit/application/update/appointment/{id}', [PermitApplicationController::class, 'updatePermitAppointment'])->name('permit.application.update.appointment');
  Route::put('/permit/application/update/{id}', [PermitApplicationController::class, 'updateApplication'])->name('permit.application.update');
  Route::get('/permit/application/edit/{id}', [PermitApplicationController::class, 'editView'])->name('permit.application.view.edit');
  Route::delete('/permit/application/delete/{id}', [PermitApplicationController::class, 'destroy'])->name('permit.application.delete');

  //Permit Application View - Lazy Loaded Tab Data
  Route::get('/permit/view/{id}/tab/permit', [PermitApplicationController::class, 'viewPermitTab'])->name('permit.application.view.tab.permit');
  Route::get('/permit/view/{id}/tab/appointment', [PermitApplicationController::class, 'viewAppointmentTab'])->name('permit.application.view.tab.appointment');
  Route::get('/permit/view/{id}/tab/test-results', [PermitApplicationController::class, 'viewTestResultsTab'])->name('permit.application.view.tab.test');
  Route::get('/permit/view/{id}/tab/health-interview', [PermitApplicationController::class, 'viewHealthInterviewTab'])->name('permit.application.view.tab.health');
  Route::get('/permit/view/{id}/tab/messages', [PermitApplicationController::class, 'viewMessagesTab'])->name('permit.application.view.tab.messages');
  Route::get('/permit/view/{id}/tab/card-info', [PermitApplicationController::class, 'viewCardInfoTab'])->name('permit.application.view.tab.card');
  Route::get('/permit/view/{id}/tab/transactions', [PermitApplicationController::class, 'viewTransactionsTab'])->name('permit.application.view.tab.transactions');


  //Barber Cosmetics Routes
  Route::get('/barber-cosmet/create', [BarberCosmetApplicationsController::class, 'create'])->name('barber-cosmet.create');
  Route::post('/barber-cosmet/store', [BarberCosmetApplicationsController::class, 'store'])->name('barber-cosmet.store');
  Route::get('/barber-cosmet/filter/{id}', [BarberCosmetApplicationsController::class, 'index'])->name('barber-cosmet.index');
  Route::post('/barber-cosmet/filter', [BarberCosmetApplicationsController::class, 'customIndex'])->name('baber-cosmet.custom.filter');
  Route::get('/barber-cosmet/view/{id}', [BarberCosmetApplicationsController::class, 'show'])->name('barber-cosmet.view');


  //Edit Health Cert Applications
  Route::put('/barber-cosmet/update/applicant/{id}', [BarberCosmetApplicationsController::class, 'updateApplicant'])->name('barber-cosmet.update.applicant');
  Route::put('/barber-cosmet/update/employment/{id}', [BarberCosmetApplicationsController::class, 'updateEmp'])->name('barber-cosmet.update.employment');
  Route::put('/barber-cosmet/update/appointment/{id}', [BarberCosmetApplicationsController::class, 'updateAppointment'])->name('barber-cosmet.update.appointments');
  Route::get('/barber-cosmet/edit/{id}', [BarberCosmetApplicationsController::class, 'edit'])->name('barber-cosmet.edit');
  Route::delete('/barber-cosmet/delete/{id}', [BarberCosmetApplicationsController::class, 'destroy'])->name('barber-cosmet.delete');


  //Tourist Establishment Route
  Route::get('/tourist-establishments/create', [TouristEstApplicationsController::class, 'create'])->name('tourist-establishments.create');
  Route::get('/tourist-establishments/filter/{id}', [TouristEstApplicationsController::class, 'index'])->name('tourist-establishments.index.filter');
  Route::post('/tourist-establishments/filter', [TouristEstApplicationsController::class, 'customIndex'])->name('tourist-establishments.index.custom.filter');
  Route::post('/tourist-establishments/store', [TouristEstApplicationsController::class, 'store'])->name('tourist-establishments.store');
  Route::get('/tourist-establishments/view/{id}', [TouristEstApplicationsController::class, 'view'])->name('tourist-establishments.view');
  Route::put('/tourist-establishments/update/{id}', [TouristEstApplicationsController::class, 'update'])->name('tourist-establishments.update');
  Route::get('/tourist-establishments/edit/{id}', [TouristEstApplicationsController::class, 'edit'])->name('tourist-establishments.edit');
  Route::get('/tourist-establishments/managers/create/{tourist_est_id}', [TouristEstApplicationsController::class, 'createManager'])->name('tourist-establishments.manager.create');
  Route::post('/tourist-establishments/managers/store/{id}', [TouristEstApplicationsController::class, 'storeManager'])->name('tourist-establishment.managers.store');
  Route::get('/tourist-establishments/managers/edit/{id}', [TouristEstApplicationsController::class, 'editManager'])->name('tourist-establishments.managers.edit');
  Route::put('/tourist-establishments/managers/update/{id}', [TouristEstApplicationsController::class, 'updateManager'])->name('tourist-establishments.manager.update');
  Route::put('/tourist-establishments/services/update/{id}', [TouristEstApplicationsController::class, 'updateService'])->name('tourist-establishments.services.update');
  Route::delete('/tourist-establishments/services/delete/{id}', [TouristEstApplicationsController::class, 'deleteService'])->name('tourist-establishments.services.delete');
  Route::delete('/tourist-establishments/managers/delete/{id}', [TouristEstApplicationsController::class, 'deleteManager'])->name('tourist-establishments.managers.delete');
  Route::post('/tourist-establishments/services/add', [TouristEstApplicationsController::class, 'storeService'])->name('tourist-establishments.services.add');
  Route::delete('/tourist-establishments/delete/{id}', [TouristEstApplicationsController::class, 'destroy'])->name('tourist-establishments.delete');

  //Advance Search 

  Route::get("/advance-search/create", [AdvanceSearchController::class, 'create'])->name('advance-search');
  Route::post("/advance-search/show", [AdvanceSearchController::class, 'show'])->name('advance.search.show');
  Route::get('/permit/search', [AdvanceSearchController::class, 'search'])->name('permit.search');


  //Food Clinics Routes
  Route::get('/food-handlers-clinics/create', [FoodHandlersClinicController::class, 'create'])->name('food-handlers-clinic.create');
  Route::post('/food-handlers-clinics/create', [FoodHandlersClinicController::class, 'store'])->name('food-handlers-clinic.store');
  Route::get('/food-handlers-clinics/filter/{id}', [FoodHandlersClinicController::class, 'index'])->name('food-handlers-clinic.index');
  Route::post('/food-handlers-clinics/filter/custom', [FoodHandlersClinicController::class, 'customFilter'])->name('food-handlers-clinic.custom.filter');
  Route::get('/food-handlers-clinics/view/{id}', [FoodHandlersClinicController::class, 'show'])->name('food-handlers-clinics.view');
  Route::get('/food-handlers-clinics/edit/{id}', [FoodHandlersClinicController::class, 'edit'])->name('food-handlers-clinics.edit');
  Route::get('/food-handlers-clinics/permit/application/{clinic_app_id}', [ClinicPermitApplicationController::class, 'create'])->name('food-handlers-clinic.permit.application');
  Route::post('/food-handlers-clinics/update/{id}', [FoodHandlersClinicController::class, 'update'])->name('food-handlers-clinic.update');
  Route::get('/food-handlers-clinics/renewal/{id}', [FoodHandlersClinicController::class, 'renewal'])->name('food-handlers-clinic.renewal');
  Route::post('/food-handlers-clinics/renew', [FoodHandlersClinicController::class, 'renew'])->name('food-handlers-clinic.renew');
  Route::delete('/food-handlers-clinics/delete/{id}', [FoodHandlersClinicController::class, 'destroy'])->name('food-handlers-clinic.delete');
  Route::put('/food-handlers-clinics/request/employees/approve/{id}', [FoodHandlersClinicController::class, 'approveRequest'])->name('food-handlers-clinic.request.employees.approve');
  Route::post('/food-handlers-clinics/request/employees/{id}', [FoodHandlersClinicController::class, 'requestEmployeeEdit'])->name('food-handlers-clinic.request.employees');
  Route::get('/food-handlers-clinics/request/employees', [FoodHandlersClinicController::class, 'requestsIndex'])->name('food-handlers-clinic.request.index');


  //Swimming Pools Application
  Route::get('/swimming-pools/create', [SwimmingPoolsApplicationController::class, 'create'])->name('swimming-pools.create');
  Route::post('/swimming-pools/store', [SwimmingPoolsApplicationController::class, 'store'])->name('swimming-pools.store');
  Route::get('/swimming-pools/filter/{id}', [SwimmingPoolsApplicationController::class, 'index'])->name('swimming-pools.index.filter');
  Route::post('/swimming-pools/filter', [SwimmingPoolsApplicationController::class, 'customIndex'])->name('swimming-pools.custom.filter');
  Route::get('/swimming-pools/view/{id}', [SwimmingPoolsApplicationController::class, 'view'])->name('swimming-pools.view');
  Route::get('/swimming-pools/edit/{id}', [SwimmingPoolsApplicationController::class, 'edit'])->name('swimming-pools.edit');
  Route::put('/swimming-pools/update/{id}', [SwimmingPoolsApplicationController::class, 'update'])->name('swimming-pools.update');
  Route::delete('/swimming-pools/delete/{id}', [SwimmingPoolsApplicationController::class, 'destroy'])->name('swimming-pools.delete');

  //Payment Routes
  Route::get("/payments/create", [PaymentController::class, 'create'])->name('payments.create');
  Route::post("/payments/create", [PaymentController::class, 'registerNewPayment'])->name('payments.create.store');
  Route::get("/payments/search/{app_id}/{price_id}/", [PaymentController::class, 'searchApplication'])->name('payments.search');
  Route::get("/payments", [PaymentController::class, 'index'])->name('payments.index');
  Route::get("/payments/create/{app_id}/{app_t_id}", [PaymentController::class, 'createFromApplication'])->name('payments.create.application');
  Route::get("/payments/applications/filter/{id}", [PaymentController::class, 'filterOutstandingPayments'])->name('payment.application.filter');
  Route::post("/payments/applications/filter", [PaymentController::class, 'customFilterOutstandingPayments'])->name('payments.applications.filter.custom');
  Route::get("/payments/receipt/print/{id}", [PaymentController::class, 'printReceipt'])->name('payment.receipt.print');
  Route::get("/payments/index/filter/{id}", [PaymentController::class, 'filterProcessedPayments'])->name('payments.index.filter');
  Route::post("/payments/index/filter", [PaymentController::class, 'customFilterProcessedPayments'])->name('payments.index.filter.custom');
  Route::get("/payments/cancellations", [PaymentController::class, 'outstandingCancellations'])->name('payments.cancellation.outstanding');
  Route::post("/payments/cancellations/request", [PaymentController::class, 'requestCancelPayment'])->name('payments.cancellations.request');
  Route::post("/payments/cancellations/approve", [PaymentController::class, 'approveCancelPaymentRequest'])->name('payments.cancellations.approve');

  //Sign off Routes
  Route::middleware(['checkRole:1,5,7'])->group(function () {
    Route::get('/sign-off', [SignOffController::class, 'index'])->name('sign-off');
    Route::get('/sign-off/create/{id}', [SignOffController::class, 'create'])->name('sign-off.create');
    Route::post('/sign-off/show-applications/{id}', [SignOffController::class, 'fetchApplications'])->name('show-applications');
    Route::post('/sign-off/approve', [SignOffController::class, 'approve'])->name('sign-off.approve');
  });

  Route::get('/sign-off/food-establishments', [SignOffController::class, 'viewSignOffs'])->name('sign-off-establishments');
  Route::post('/sign-off/request/reversal', [SignOffController::class, 'requestSignoffReversal'])->name('sign-off.request.reversal');
  Route::get('/sign-off/reversal/requests', [SignOffController::class, 'viewReversalRequests']);
  Route::get('/sign-off/reversal/approve/{id}', [SignOffController::class, 'approveReversal']);

  //Test Results
  //Food Handlers Permit
  Route::get('/test-results/permits/{id}/create', [PermitTestResultsController::class, 'permitResults'])->name('test-results.permit');
  Route::post('/test-results/permits/create', [PermitTestResultsController::class, 'addPermitResults'])->name('test-results.permit.add');
  Route::get('/test-results/permit/filter/{id}', [PermitTestResultsController::class, 'index'])->name('test-results.permit.index');
  Route::post('/test-results/permit/filter', [PermitTestResultsController::class, 'customFilterProcessedResults'])->name('test-results.permit.filter.custom');
  Route::get('/test-results/permit/outstanding/filter/{id}', [PermitTestResultsController::class, 'outstanding'])->name('test-results.permit.outstanding');
  Route::post('/test-results/permit/outstanding/filter', [PermitTestResultsController::class, 'outstandingCustom'])->name('test-results.permit.outstanding.custom');
  Route::get('/test-results/permits/edit/{id}', [PermitTestResultsController::class, 'edit'])->name('test-results.permit.edit');
  Route::put('/test-results/permits/update/{id}', [PermitTestResultsController::class, 'update'])->name('test-results.permit.update');
  Route::get('/test-results/permits/view/{id}', [PermitTestResultsController::class, 'show'])->name('test-results.permits.view');
  Route::delete('/test-results/permits/delete/{id}', [PermitTestResultsController::class, 'destroy'])->name('test-results.permits.delete');

  //Food Establishment Results
  Route::get('/test-results/food-establishments/filter/{id}', [FoodEstTestResultController::class, 'index'])->name('test-results.food-est.index');
  Route::post('/test-results/food-establishments/filter', [FoodEstTestResultController::class, 'customIndex'])->name('test-results.food-est.custom.filter');
  Route::get('/test-results/food-establishments/create/{id}', [FoodEstTestResultController::class, 'create'])->name('test-results.food-est.create');
  Route::get('/test-results/food-establishments/outstanding/filter/{id}', [FoodEstTestResultController::class, 'outstanding'])->name('test-results.food-est.outstanding');
  Route::post('/test-results/food-establishments/outstanding', [FoodEstTestResultController::class, 'outstandingCustom'])->name('test-results.food-est.outstanding.custom.filter');
  Route::post('/test-results/food-establishments', [FoodEstTestResultController::class, 'store'])->name('test-results.food-est.store');
  Route::get('/test-results/food-establishments/edit/{id}', [FoodEstTestResultController::class, 'edit'])->name('test-results.food-est.edit');
  Route::get('/test-results/food-establishments/view/{id}', [FoodEstTestResultController::class, 'show'])->name('test-results.food-est.view');
  Route::post('/test-results/food-establishments/update/{id}', [FoodEstTestResultController::class, 'update'])->name('test-results.food-est.update');
  Route::delete('/test-results/food-establishments/delete/{id}', [FoodEstTestResultController::class, 'destroy'])->name('test-results.food-est.delete');

  //Baber/Cosmet Results
  Route::get('/test-results/barber-cosmet/filter/{id}', [BarberCosmetTestResultController::class, 'index'])->name('test-results.barber-cosmet.processed');
  Route::post('/test-results/barber-cosmet/filter', [BarberCosmetTestResultController::class, 'customIndex'])->name('test-results.barber-cosmet.processed.custom');
  Route::get('/test-results/barber-cosmet/outstanding/filter/{id}', [BarberCosmetTestResultController::class, 'outstanding'])->name('test-results.barber-cosmet.outstanding');
  Route::post('/test-results/barber-cosmet/outstanding/filter', [BarberCosmetTestResultController::class, 'customOutstanding'])->name('test-results.barber-cosmet.custom.outstanding');
  Route::get('/test-results/barber-cosmet/edit/{id}', [BarberCosmetTestResultController::class, 'edit'])->name('test-results.barber-cosmet.edit');
  Route::put('/test-results/barber-cosmet/update/{id}', [BarberCosmetTestResultController::class, 'update'])->name('test-results.barber-cosmet.update');
  Route::get('/test-results/barber-cosmet/create/{id}', [BarberCosmetTestResultController::class, 'create'])->name('test-results.barber-cosmet.create');
  Route::post('/test-results/barber-cosmet/store/{id}', [BarberCosmetTestResultController::class, 'store'])->name('test-results.barber-cosmet.store');
  Route::get('/test-results/barber-cosmet/view/{id}', [BarberCosmetTestResultController::class, 'show'])->name('test-results.barber-cosmet.view');
  Route::delete('/test-results/barber-cosmet/delete/{id}', [BarberCosmetTestResultController::class, 'destroy'])->name('test-results.barber-cosmet.delete');

  //Tourist Establishment Results
  Route::get('/test-results/tourist-establishments/filter/{id}', [TouristEstTestResultController::class, 'index'])->name('test-results.tourist-establishments.index.filter');
  Route::post('/test-results/tourist-establishments/filter', [TouristEstTestResultController::class, 'customIndex'])->name('test-results.tourist-establishments.custom.filter');
  Route::get('/test-results/tourist-establishments/create/{id}', [TouristEstTestResultController::class, 'create'])->name('test-results.tourist-establishments.create');
  Route::post('/test-results/tourist-establishments/store/{id}', [TouristEstTestResultController::class, 'store'])->name('test-results.tourist-establishments.store');
  Route::get('/test-results/tourist-establishments/edit/{id}', [TouristEstTestResultController::class, 'edit'])->name('test-results.tourist-establishments.edit');
  Route::put('/test-results/tourist-establishments/update/{id}', [TouristEstTestResultController::class, 'update'])->name('test-results.tourist-establishments.update');
  Route::get('/test-results/tourist-establishments/view/{id}', [TouristEstTestResultController::class, 'show'])->name('test-results.tourist-establishments.view');
  Route::get('/test-results/tourist-establishments/outstanding/filter/{id}', [TouristEstTestResultController::class, 'outstanding'])->name('test-results.tourist-establishments.outstanding.filter');
  Route::post('/test-results/tourist-establishments/outstanding/filter', [TouristEstTestResultController::class, 'outstandingCustom'])->name('test-results.test-establishments.outstanding.custom');
  Route::delete('/test-results/tourist-establishments/delete/{id}', [TouristEstTestResultController::class, 'destroy'])->name('test-results.tourist-establishments.delete');

  //Swimming Pool Results
  Route::get('/test-results/swimming-pools/filter/{id}', [SwimmingPoolTestResultController::class, 'index'])->name('test-results.swimming-pools.index');
  Route::post('/test-results/swimming-pools/filter', [SwimmingPoolTestResultController::class, 'customIndex'])->name('test-results.swimming-pools.custom.index');
  Route::get('/test-results/swimming-pools/outstanding/filter/{id}', [SwimmingPoolTestResultController::class, 'outstanding'])->name('test-results.swimming-pools.outstanding');
  Route::post('/test-results/swimming-pools/outstanding/filter', [SwimmingPoolTestResultController::class, 'customOutstanding'])->name('test-results.swimming-pools.custom.outstanding');
  Route::get('/test-results/swimming-pools/create/{id}', [SwimmingPoolTestResultController::class, 'create'])->name('test-results.swimming-pools.create');
  Route::post('/test-results/swimming-pools/store/{id}', [SwimmingPoolTestResultController::class, 'store'])->name('test-results.swimming-pools.store');
  Route::get('/test-results/swimming-pools/edit/{id}', [SwimmingPoolTestResultController::class, 'edit'])->name('test-results.swimming-pools.edit');
  Route::put('/test-results/swimming-pools/update/{id}', [SwimmingPoolTestResultController::class, 'update'])->name('test-results.swimming-pools.update');
  Route::get('/test-results/swimming-pools/view/{id}', [SwimmingPoolTestResultController::class, 'show'])->name('test-results.swimming-pools.view');
  Route::delete('/test-results/swimming-pools/delete/{id}', [SwimmingPoolTestResultController::class, 'destroy'])->name('test-results.swimming-pools.delete');

  //Report
  Route::get('/report/payment', [PaymentReportController::class, 'index'])->name('reports.payment.index');
  Route::post('/report/payment', [PaymentReportController::class, 'showReport'])->name('reports.payment.show');

  //Summary Report
  Route::get('/report/summary-report', [SummaryReportController::class, 'create'])->name('reports.summary.index');
  Route::post('/report/summary-report/show', [SummaryReportController::class, 'show'])->name('report.summary.show');

  //Transaction Report
  Route::get('/report/transactions', [ReportController::class, 'transactionReportIndex'])->name('report.transactions.index');
  Route::post('/report/transactions/show', [ReportController::class, 'generateTransactionReport'])->name('report.transaction.show');

  //Printed Cards Report
  Route::get('/reports/printed-cards', [ReportController::class, 'printedCardsIndex'])->name('reports.printed-cards.index');
  Route::post('/reports/printed-cards/show', [ReportController::class, 'generatePrintedCards'])->name('reports.printed-cards.show');

  Route::get('/reports/collected-cards', [ReportController::class, 'collectedCardsIndex'])->name('reports.collected-cards.index');
  Route::post('/reports/collected-cards/show', [ReportController::class, 'collectedCardsReport'])->name('reports.collected-cards.show');

  Route::get('/aireport', [ReportController::class, 'generateReport']);

  //Renewals
  Route::get('/permit/application/renewal/{id}', [PermitApplicationController::class, 'renewal'])->name('food_handlers_permit.renewal');
  Route::post('/permit/application/renewal', [PermitApplicationController::class, 'storeRenewal'])->name('food_handlers_permit.renew');
  Route::get('/food-establishments/renewal/{id}', [FoodEstablishmentController::class, 'renewal'])->name('food-establishment.renewal');
  Route::post('/food-establishments/renewal', [FoodEstablishmentController::class, 'storeRenewal'])->name('food-establishment.renew');
  Route::get('/barber-cosmet/renewal/{id}', [BarberCosmetApplicationsController::class, 'renewal'])->name('barber-cosmet.application.renewal');
  Route::post('/barber-cosmet/renew/{id}', [BarberCosmetApplicationsController::class, 'renew'])->name('barber-cosmet.application.renew');
  Route::get('/tourist-establishments/renewal/{id}', [TouristEstApplicationsController::class, 'renewal'])->name('tourist-establishments.renewal');
  Route::post('/tourist-establishments/renew/{id}', [TouristEstApplicationsController::class, 'renew'])->name('tourist-establishments.renew');
  Route::get('/swimming-pools/renewal/{id}', [SwimmingPoolsApplicationController::class, 'renewal'])->name('swimming-pools.renewal');
  Route::post('/swimming-pools/renew/{id}', [SwimmingPoolsApplicationController::class, 'renew'])->name('swimming-pools.renew');
  Route::get('/food-handlers-clinics/renewal/{id}', [FoodHandlersClinicController::class, 'renewal'])->name('food-handlers-clinics.renewal');
  Route::post('/food-handlers-clinics/renew/{id}', [FoodHandlersClinicController::class, 'renew'])->name('food-handlers-clinics.renew');

  Route::middleware(['checkRole:1,8'])->group(function () {
    Route::get('/settings/users', [UserController::class, 'index'])->name('users');
    Route::get('/settings/users/reset-password/{id}', [UserController::class, 'resetpassword']);
    Route::get('/settings/users/restore/{id}', [UserController::class, 'restore']);
    Route::get('/settings/user/create', [UserController::class, 'createuser'])->name('user.create');
    Route::post('/settings/user/add', [UserController::class, 'addUser'])->name('users.add');
    Route::get('/settings/users/online', [UserController::class, 'onlineUsers'])->name('users.online');
    Route::get('/settings/users/loginusers', [UserController::class, 'loginUsersLocations']);
    Route::put('/settings/users/loginusers', [UserController::class, 'loginUsersLocations']);
    Route::get('/settings/user/edit/{id}', [UserController::class, 'viewEditForm'])->name('users.edit');
    Route::post('/settings/user/update/{id}', [UserController::class, 'editUser'])->name('users.update');
    Route::put('/settings/user/deactivate/{id}', [UserController::class, 'deactivateUser'])->name('users.destroy');
    Route::post('settings/user/filter', [UserController::class, 'filterUsers'])->name('users.filter');
    Route::post('settings/reset-password/all', [UserController::class, 'resetAllPasswords'])->name('users.reset.all');
  });

  Route::get('/change-password', [UserController::class, 'changepasswordMe'])->name('user.changepassword');
  Route::post('/password-change', [UserController::class, 'store'])->name('user.password.change');



  //Health Interview Routes
  Route::get("/health-interview/create/{app_type_id}/{app_id}", [HealthInterviewController::class, 'create'])->name('health-interview.create');
  Route::post('/health-interview/store', [HealthInterviewController::class, 'store'])->name('health-interview.store');
  Route::get('/health-interview/filter/{id}', [HealthInterviewController::class, 'index'])->name('health-interview.index');
  Route::get("/health-interview/outstanding/filter/{app_type_id}/{filter_id}", [HealthInterviewController::class, 'outstandingApplications'])->name('health-interview.outstanding');
  Route::get('/health-interview/view/{id}', [HealthInterviewController::class, 'show'])->name('health-interview.view');
  Route::post("/health-interview/filter", [HealthInterviewController::class, 'customFilterIndex'])->name('health-interview.processed.custom');
  Route::post("/health-interview/outstanding/", [HealthInterviewController::class, 'customFilterOutstanding'])->name('health-interview.outstanding.custom');
  Route::put("/health-interview/update/{id}", [HealthInterviewController::class, 'update'])->name('health-interview.update');
  Route::get('/health-interview/edit/{id}', [HealthInterviewController::class, 'edit'])->name('health-interview.edit');
  Route::delete('/health-interview/delete/{id}', [HealthInterviewController::class, 'destroy'])->name('health-interview.delete');
  Route::delete('/health-interview/symptoms/delete/{id}', [HealthInterviewController::class, 'destroySymptom'])->name('health-interview.symptoms.delete');
  Route::delete('/health-interview/travel-history/delete/{id}', [HealthInterviewController::class, 'destroyTravelHistory'])->name('health-interview.travel-history.delete');
  Route::post('/health-interviews/travel-history/create/{id}', [HealthInterviewController::class, 'addTravelHistory'])->name('health-interview.travel-history.create');


  //Food Establishments Route
  Route::get('/food-establishments/filter/{id}', [FoodEstablishmentController::class, 'index'])->name('food-establishment.filter');
  Route::post('/food-establishments/filter', [FoodEstablishmentController::class, 'indexCustom'])->name('food-establishment.filter.custom');
  Route::get('/food-establishments/create', [FoodEstablishmentController::class, 'create'])->name('food-establishment.create');
  Route::post('/food-establishments/create', [FoodEstablishmentController::class, 'store'])->name('food-establishment.create.store');
  Route::get('/food-establishments/view/{id}', [FoodEstablishmentController::class, 'view'])->name('food-establishment.view');
  Route::post('/food-establishments/update/{id}', [FoodEstablishmentController::class, 'edit'])->name('food-establishment.update');
  Route::post('/food-establishments/edit/operators', [FoodEstablishmentController::class, 'editOperators'])->name('food-establishment.edit.operators');
  Route::post('/food-establishments/delete/operators', [FoodEstablishmentController::class, 'deleteOperator'])->name('food-establishment.delete.operators');
  Route::delete('/food-establishments/delete/{id}', [FoodEstablishmentController::class, 'destroy'])->name('food-establishment.destroy');
  Route::post('/food-establishments/operators/create', [FoodEstablishmentController::class, 'createOperator'])->name('food-establishments.operators.add');
  Route::get('/food-establishments/edit/{id}', [FoodEstablishmentController::class, 'getEdit']);

  Route::get('/food-establishments/expiry/{days}', [FoodEstablishmentController::class, 'expiredEstabtablishments'])->name('food-establishments.expiry');

  //Test Exports
  Route::middleware(['checkRole:1'])->group(function () {
    Route::get('/test/clinic/downloads/{clinic_id}', [TestNewJobs::class, 'printClinicPermits']);
    Route::get('/test/downloads', [TestDownloads::class, 'index']);
    Route::get('/manual-run/food-est-job', [TestDownloads::class, 'writeAllFoodEstablishments']);
    Route::get("/test/written", [TestDownloads::class, 'testCheckJob']);
    Route::get('/test/tourist-establishments', [TestDownloads::class, 'testTourist']);
    Route::get('/fix/stanmark', [PaymentController::class, 'fixStanMarkSTT']);
    // Route::get('/fix/downloads/payment', [PaymentController::class, 'fixDownloadsBasedOnPayment']);
    Route::get('/fix/establishment-clinics/{clinic_id}', [PaymentController::class, 'applyClinicPermitPayment']);
    Route::get('/check/downloads/{date}/{num}', [TestDownloads::class, 'checkDownloads']);
    Route::get('/check/downloads/{date}/{num_1}/{num_2}', [TestDownloads::class, 'customCheckDownloads']);
    Route::get('/permits/non-existent', [TestNewJobs::class, 'clearAllNonExistentFoodHandlers']);
    Route::get('/delete/unzipped/permits', [TestNewJobs::class, 'deleteAllUnzippedPermits']);
    Route::get('/jobs/food-establishment/clean', [TestDownloads::class, 'cleanUpDownloads']);
    Route::get('/manual/jobs/run', [TestNewJobs::class, 'manualJobs']);
    Route::get('/test/copy-downloads', [TestDownloads::class, 'copyDownloadsToBeChecked']);
  });


  //Download routes
  Route::middleware(['checkRole:1,6'])->group(function () {
    Route::post('/downloads/foodhandlers', [DownloadsController::class, 'customFilterFHand'])->name('downloads.foodhandlers.custom');
    Route::get('/downloads/foodhandlers/filter/{id}', [DownloadsController::class, 'food_handlers'])->name('downloads.foodhandlers.filter');
    Route::get('/downloads/food-establishments/filter/{id}', [DownloadsController::class, 'food_est'])->name('downloads.food_est.index');
    Route::post('/downloads/food-establishments/filter', [DownloadsController::class, 'customFilterFoodEst'])->name('downloads.food_est.custom');
    Route::get('/downloads/tourist-establishments/filter/{id}', [DownloadsController::class, 'tourist_est'])->name('downloads.tourist_est');
    Route::post('downloads/tourist-establishments/filter', [DownloadsController::class, 'customFilterTourEst'])->name('downloads.tourist_est.custom');
    Route::post('/downloads/package', [DownloadsController::class, 'downloadZip'])->middleware(printerAuthAttempt::class);
    Route::delete('/downloads/deleteAll', [DownloadsController::class, 'deleteAll'])->name('downloads.delete.multiple');
    Route::delete('/downloads/delete/{id}/{app_type}', [DownloadsController::class, 'destroyPrintable'])->name('downloads.delete.printable.applications');
    Route::delete('/downloads/{id}', [DownloadsController::class, 'destroy'])->name('downloads.delete.single');
  });

  //Reports 

  Route::get('/reports/general-report', [ReportController::class, 'index']);
  Route::post('/reports/general-report/view', [ReportController::class, 'generalReport'])->name('reports.general.generate');
  Route::post('/reports/general-report-count/view', [ReportController::class, 'generalReportCount'])->name('reports.general.count');
  Route::get('/reports/app-by-category/create', [ReportController::class, 'numberApplicationsByCategory'])->name('reports.appcount.create');
  Route::post('/reports/app-by-category', [ReportController::class, 'numberApplicationsByCategoryShow'])->name('reports.appcount');
  Route::get('/reports/onsite-app/create', [ReportController::class, 'numberOnsiteApplications'])->name('reports.onsite');
  Route::post('/reports/onsite-app', [ReportController::class, 'numberOnsiteApplicationsShow'])->name('reports.onsite.show');
  Route::get('/reports/sign-off/create', [ReportController::class, 'numberSignOffs'])->name('reports.signoffs');
  Route::post('/reports/sign-off', [ReportController::class, 'numberSignOffsShow'])->name('reports.signoffs.show');
  Route::get('/reports/backlog-report', [ReportController::class, 'backLogReport'])->name('reports.backlog');
  Route::get('/reports/productivity/create', [ReportController::class, 'productivityReportCreate'])->name('reports.productivity.create');
  Route::post('/reports/productivity', [ReportController::class, 'productivityReport'])->name('reports.productivity');
  Route::get('/reports/category-by-zone', [ReportController::class, 'countCategoriesByZone'])->name('reports.category.zone');
  Route::post('/reports/category-by-zone/show', [ReportController::class, 'viewCountCategoriesByZone'])->name('reports.category.show');

  Route::get('/reports/establishment-by-zone', [ReportController::class, 'allEstablishmentsByZone'])->name('reports.establishment.zone');
  Route::post('/reports/establishment-by-zone/show', [ReportController::class, 'viewAllEstablishmentsByZone'])->name('reports.establishment.show');

  //Inspections Report
  Route::get('/reports/inspections', [ReportController::class, 'createInspectionsReport'])->name('reports.inspections');
  Route::post('/reports/inspections/show', [ReportController::class, 'generateInspectionsReport'])->name('reports.inspections.show');

  Route::get('/reports/downloads/test', [ReportController::class, 'downloadsTest']);


  //Training Manual Page
  Route::get('/training-manuals', [TrainingManualsController::class, 'index'])->name("training.manuals");

  //Switch Location 
  Route::get('/switch-location', [SwitchFacilityController::class, 'index'])->name('switch.location');
  Route::post('/switch-location', [SwitchFacilityController::class, 'update'])->name('switch.update');

  //Inspections 

  Route::get('/inspections/filter/{id}', [FoodEstablishmentController::class, 'showInspections']);
  Route::get('/inspections/filter', [FoodEstablishmentController::class, 'showInspectionsCustom']);

  //Admin Settings
  Route::middleware(['checkRole:1'])->group(function () {
    Route::get('/admin/settings', [SettingsController::class, 'index'])->name('admin.index');
    Route::get('/admin/settings/stmp', [SettingsController::class, 'create'])->name('admin.create.stmp');
    Route::post('/admin/stmp/update', [SettingsController::class, 'store'])->name('admin.stmp.update');
    Route::get('/admin/create/role', [SettingsController::class, 'createRole'])->name('admin.create.role');
    Route::post('/admin/role', [SettingsController::class, 'storeRole'])->name('admin.store.role');
    Route::get('/admin/send-test-email', [SettingsController::class, 'TestEmail'])->name('admin.test-email');
    Route::get('/admin/establishment-categories', [FoodEstablishmentController::class, 'foodEstablishmentCategories']);
    Route::post('/admin/establishment-categories/create', [FoodEstablishmentController::class, 'addEstCategory']);
    Route::put('/admin/establishment-categories/update', [FoodEstablishmentController::class, 'updateEstCategory']);
    Route::delete('/admin/establishment-categories/delete', [FoodEstablishmentController::class, 'deleteEstCategory']);
    Route::get('/admin/custom-print', [SettingsController::class, 'customPrint']);
  });

  //Messging 

  Route::get('/messaging/resend/{id}', [Messaging::class, 'index'])->name('messages.resend');
  Route::post('/messaging/send/{id}', [Messaging::class, 'sendMessage'])->name('messages.send');
  Route::get('/messaging', [Messaging::class, 'showMessages'])->name('messages.view');

  //Exam Sites
  Route::get('/examsites', [ExamSitesController::class, 'index'])->name('examsites.index');
  Route::get('/examsite/create', [ExamSitesController::class, 'create'])->name('examsites.create');
  Route::get('/examsite/edit/{id}', [ExamSitesController::class, 'edit'])->name('examsites.edit');
  Route::get('/examsite/{id}', [ExamSitesController::class, 'filter'])->name('examsite.filter');
  Route::get('/examsite/delete/{id}', [ExamSitesController::class, 'delete'])->name('examsites.delete');
  Route::get('/examsite/update/{id}', [ExamSitesController::class, 'update'])->name('examsites.update');

  //Exam Dates
  Route::get('/examdates', [ExamDateController::class, 'index'])->name('examdates');
  Route::get('/examdate/create', [ExamDateController::class, 'create'])->name('examdate.create');
  Route::get('/examdate/edit/{id}', [ExamDateController::class, 'edit'])->name('examdate.edit');
  Route::post('/examdate/update/{id}', [ExamDateController::class, 'update'])->name('examdate.update');
  Route::get('/examdate/{id}', [ExamDateController::class, 'filter'])->name('examdate.filter');
  Route::get('/examdate/delete/{id}', [ExamDateController::class, 'delete'])->name('examdate.delete');
  Route::post('/examdate/store', [ExamDateController::class, 'store'])->name('examdate.store');

  //Ai Generated Reports
  Route::controller(AIReportGeneratorController::class)->group(function () {
    Route::get('/reports/create-generate-ai-report', 'index')->name('report.generate.ai');
    Route::post('/reports/ai-report', 'generateReport')->name('reports.generate.report');
  });

  //Collected Cards 
  Route::controller(CollectCardController::class)->group(function () {
    Route::get('/collected-card/create/{id}', 'create')->name('collectedcards.create');
    Route::post('/collected-card/store', 'store')->name('collectedcards.store');
    // Route::get('/collected-card/report', 'collectedCardReport')->name('collectedcards.report');
  });

  //Coupons
  Route::resource('coupons', CouponController::class);

  //Waiver Routes
  Route::get('/waivers', [WaiverApprovalController::class, 'index'])->name('waivers.index');
  Route::post('/waivers/approve/{id}', [WaiverApprovalController::class, 'approve'])->name('waivers.approve');
  Route::post('/waivers/store', [WaiverApprovalController::class, 'store'])->name('waivers.store');


  //Student Exam Routes
  Route::get('/exams', [ExamController::class, 'index'])->name('exams.index');
  Route::get('/exams/create', [ExamController::class, 'create'])->name('exams.create');
  Route::post('/exams', [ExamController::class, 'store'])->name('exams.store');
  Route::post('/exams/update/{id}', [ExamController::class, 'update'])->name('exams.update');
  Route::get('/exam/{examId}/step/{step}', [ExamStepController::class, 'showStep'])->name('exam.step');
  Route::post('/exam/{examId}/step/{step}', [ExamStepController::class, 'storeAnswer'])->name('exam.step.submit');
  Route::get('/exam/{examId}/review', [ExamController::class, 'review'])->name('exam.review');

  //Questions Routes
  Route::get('/questions', [QuestionsController::class, 'index'])->name('questions.index');
  Route::get('/questions/create/{id}', [QuestionsController::class, 'create'])->name('questions.create');
  Route::post('/questions/store/{id}', [QuestionsController::class, 'store'])->name('questions.store');
  Route::get('/questions/view/{id}', [QuestionsController::class, 'show'])->name('questions.view');
  Route::get('/questions/edit/{id}', [QuestionsController::class, 'edit'])->name('questions.edit');
  Route::post('/questions/update/{id}', [QuestionsController::class, 'update'])->name('questions.update');
  Route::get('/questions/take-exam/{id}', [ExamController::class, 'takeExam'])->name('questions.take-exam');
  Route::post('/questions/take-exam/start-exam', [ExamController::class, 'startExam'])->name('questions.start-exam');
  Route::post('/questions/take-exam/store', [ExamController::class, 'submitExam'])->name('questions.take-exam.store');
  Route::get('/questions/take-exam/exam', [ExamController::class, 'exams'])->name('questions.exam');


  //Answers Routes
  Route::get('/answers', [AnswersController::class, 'index'])->name('answers.index');
  Route::get('/answers/create/{id}/{exam_id}', [AnswersController::class, 'create'])->name('answers.create');
  Route::post('/answers/store/{id}/{exam_id}', [AnswersController::class, 'store'])->name('answers.store');

  //Printed Applications 

  Route::get('/print-application/{id}', [PermitApplicationController::class, 'printApplication'])->name('printed.applications');
  Route::resource('outstandingcardtxt', OutstandingCardPrintController::class);
  Route::get('zipped/{clinic_id}', [SignOffController::class, 'printClinicPermits'])->name('zipped');

  //Logout Routes
  Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

  Route::get('/apm', '\Done\LaravelAPM\ApmController@index')->name('apm');

  Route::get("/test/clear-appointments", [TestDownloads::class, 'clearAppointments']);
  Route::get("/test/sanitize-data", [TestDownloads::class, 'sanitizeAppointments']);

  Route::post('/booked/dates', [AppointmentController::class, 'getBookedDates'])->name('get.booked.dates');
  Route::post('/exam/sites/permit-cat', [ExamDateController::class, 'getExamSite'])->name('get.exam.sites.based.on.permit.category');
  Route::post('/filter/exam/times', [ExamDateController::class, 'getPossibleTime'])->name('get.exam.times');

  Route::get('/admin/payment/type/facilities', [SettingsController::class, 'allPaymentMethods'])->name('payment.type.facility');
  Route::get('/admin/payment/type/facilities/{payment_type_id}/{facility_id}', [SettingsController::class, 'changePMethodActiveStatus'])->name('change.active.stat.payment.type');

  // Route::resource('mailing-list', MailingListController::class);
  // Route::delete("/mailing-list/active/{mailingList}", [MailingListController::class, 'changeActiveStatus'])->name('update.activation.status');
  // Route::get("/morning-report", [ReportController::class, 'generateMorningReport']);
  // Route::get("/afternoon-report", [ReportController::class, 'generateAfternoonReport']);


  Route::get('/product-key', [LicenseController::class, 'index'])
    ->name('product.key');
});
