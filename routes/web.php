<?php

use App\Http\Controllers\Admin\AuditLogExportController;
use App\Http\Controllers\Admin\HoaReportController;
use App\Http\Controllers\Admin\HouseholdExportController;
use App\Http\Controllers\Admin\PaymentExportController;
use App\Http\Controllers\BrandingLogoController;
use App\Http\Controllers\ButawReceiptController;
use App\Http\Controllers\CaseAttachmentController;
use App\Http\Controllers\CertificateDownloadController;
use App\Http\Controllers\CertificateDraftController;
use App\Http\Controllers\ContactMessageController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\HomeownerProfilePhotoController;
use App\Http\Controllers\HouseholdPdfController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\PaymentReceiptController;
use App\Http\Controllers\Portal\AddressAvailabilityController;
use App\Http\Controllers\Portal\AnnouncementController;
use App\Http\Controllers\Portal\AuthController;
use App\Http\Controllers\Portal\ComplaintAttachmentController;
use App\Http\Controllers\Portal\ComplaintController;
use App\Http\Controllers\Portal\ConcernController;
use App\Http\Controllers\Portal\DashboardController;
use App\Http\Controllers\Portal\EmailAvailabilityController;
use App\Http\Controllers\Portal\EmailVerificationController;
use App\Http\Controllers\Portal\LandlordAvailabilityController;
use App\Http\Controllers\Portal\PasswordResetController;
use App\Http\Controllers\Portal\PaymentProofController;
use App\Http\Controllers\Portal\ProfileAvailabilityController;
use App\Http\Controllers\Portal\ProfileController;
use App\Http\Controllers\Portal\RegisterController;
use App\Http\Controllers\Portal\RegistrationStatusController;
use App\Http\Controllers\Portal\ServiceRequestController;
use App\Http\Controllers\ProjectImageController;
use App\Http\Controllers\RbiPdfController;
use App\Http\Controllers\SmsVerificationController;
use App\Http\Controllers\UnifiedLoginController;
use App\Http\Controllers\VerificationDocumentController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::get('/projects/images/{image}', ProjectImageController::class)->middleware('throttle:120,1')->name('projects.image');
Route::post('/locale', LocaleController::class)->middleware('throttle:30,1')->name('locale.update');
Route::get('/login', [UnifiedLoginController::class, 'create'])->name('login');
Route::post('/login', [UnifiedLoginController::class, 'store'])->middleware('throttle:login')->name('login.store');
Route::post('/admin/login', [UnifiedLoginController::class, 'store'])->middleware('throttle:login');
Route::post('/staff/login', [UnifiedLoginController::class, 'store'])->middleware('throttle:login');
Route::get('/branding/logo', BrandingLogoController::class)->middleware('throttle:120,1')->name('branding.logo');
Route::post('/contact', ContactMessageController::class)->middleware(['auth:homeowner,web', 'account.active', 'throttle:5,1'])->name('contact.store');
Route::post('/sms/verification/request', [SmsVerificationController::class, 'request'])->middleware('throttle:20,1')->name('sms.verification.request');
Route::post('/sms/verification/confirm', [SmsVerificationController::class, 'confirm'])->middleware('throttle:30,1')->name('sms.verification.confirm');
Route::post('/sms/preferences', [SmsVerificationController::class, 'preferences'])->middleware('throttle:10,1')->name('sms.preferences');
Route::get('/certificates/sources/{template}/preview', [CertificateDraftController::class, 'template'])->middleware(['profile-photo.auth', 'throttle:20,1'])->name('certificates.source.preview');
Route::get('/certificates/sources/residency-reference', [CertificateDraftController::class, 'reference'])->middleware(['profile-photo.auth', 'throttle:20,1'])->name('certificates.residency-reference');
Route::get('/certificates/cohabitation-source/review', [CertificateDraftController::class, 'cohabitationReference'])->middleware(['profile-photo.auth', 'throttle:20,1'])->name('certificates.cohabitation-reference');
Route::get('/certificates/residency/previews/{token}', [CertificateDraftController::class, 'prepared'])->middleware(['profile-photo.auth', 'throttle:30,1'])->name('certificates.residency-preview');
Route::get('/service-requests/{serviceRequest}/draft', [CertificateDraftController::class, 'request'])->middleware(['profile-photo.auth', 'throttle:20,1'])->name('service-requests.draft');
Route::get('/households/{household}/summary.pdf', HouseholdPdfController::class)->middleware(['profile-photo.auth', 'throttle:20,1'])->name('households.pdf');

Route::middleware('guest')->prefix('portal')->name('portal.')->group(function (): void {
    Route::get('/register', fn () => redirect()->route('homeowner.register'))->name('register');
    Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:5,1')->name('register.store');
    Route::get('/login', fn () => redirect()->route('homeowner.login'))->name('login');
    Route::post('/login', [AuthController::class, 'store'])->middleware('throttle:login')->name('login.store');
});

Route::post('/homeowner/register', [RegisterController::class, 'store'])
    ->middleware('throttle:5,1')
    ->name('homeowner.register.store');

Route::middleware('guest')->prefix('homeowner')->name('homeowner.')->group(function (): void {
    Route::post('/login', [AuthController::class, 'store'])->middleware('throttle:login')->name('login.store');
    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'reset'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->middleware('throttle:5,1')->name('password.update');
});

Route::get('/homeowner/register', [RegisterController::class, 'create'])->name('homeowner.register');
Route::get('/homeowner/register/email-availability', EmailAvailabilityController::class)
    ->middleware('throttle:30,1')
    ->name('homeowner.register.email-availability');
Route::post('/homeowner/register/address-availability', AddressAvailabilityController::class)
    ->middleware('throttle:30,1')
    ->name('homeowner.register.address-availability');
Route::post('/homeowner/register/landlord-availability', LandlordAvailabilityController::class)
    ->middleware('throttle:30,1')
    ->name('homeowner.register.landlord-availability');

Route::get('/homeowner/register/submitted', [RegistrationStatusController::class, 'show'])
    ->middleware('registration.status.link')
    ->name('homeowner.register.submitted');

Route::get('/homeowner/login', fn () => redirect()->route('login'))->name('homeowner.login');

Route::post('/homeowner/my-profile/availability', ProfileAvailabilityController::class)
    ->middleware(['auth:homeowner', 'account.active', 'throttle:30,1'])
    ->name('homeowner.profile.availability');

// Filament's homeowner password-reset page still references its panel login name.
Route::redirect('/homeowner/login/filament', '/homeowner/login')
    ->middleware('guest')
    ->name('filament.homeowner.auth.login');

Route::post('/portal/status/resend-verification', [EmailVerificationController::class, 'resend'])
    ->middleware(['auth', 'throttle:3,1'])
    ->name('portal.verification.resend');

Route::middleware(['auth', 'portal.auth.session'])->prefix('portal')->name('portal.')->group(function (): void {
    Route::post('/logout', [AuthController::class, 'destroy'])->name('logout');
    Route::get('/status', [RegistrationStatusController::class, 'authenticated'])->name('status');

    Route::middleware('homeowner.approved')->group(function (): void {
        Route::get('/dashboard', DashboardController::class)->name('dashboard');
        Route::get('/concerns', [ConcernController::class, 'index'])->name('concerns.index');
        Route::post('/concerns', [ConcernController::class, 'store'])->middleware('throttle:5,1')->name('concerns.store');
        Route::resource('complaints', ComplaintController::class)->only(['index', 'create', 'store', 'show']);
        Route::get('/complaints/{complaint}/attachment', ComplaintAttachmentController::class)->name('complaints.attachment');
        Route::resource('requests', ServiceRequestController::class)->parameters(['requests' => 'serviceRequest'])->only(['index', 'create', 'store', 'show']);
        Route::resource('announcements', AnnouncementController::class)->only(['index', 'show']);
        Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::patch('/profile/password', [ProfileController::class, 'changePassword'])->middleware('throttle:5,1')->name('profile.password');
        Route::post('/dues-obligations/{duesObligation}/proof', [PaymentProofController::class, 'store'])->middleware('throttle:5,1')->name('dues-obligations.proof.store');
    });
});

Route::get('/portal/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
    ->middleware(['profile-photo.auth', 'signed', 'throttle:6,1'])
    ->name('verification.verify');

Route::get('/homeowner-profile-photos/{homeowner}', HomeownerProfilePhotoController::class)
    ->middleware(['profile-photo.auth', 'throttle:60,1'])
    ->name('homeowner.profile-photo');

Route::get('/homeowners/{homeowner}/verification-document', VerificationDocumentController::class)
    ->middleware(['auth:admin,staff,homeowner,web', 'account.active', 'throttle:60,1'])
    ->name('homeowners.verification-document');

Route::get('/payments/{payment}/proof', [PaymentProofController::class, 'download'])
    ->middleware(['profile-photo.auth', 'throttle:60,1'])
    ->name('portal.payments.proof.download');
Route::get('/payments/{payment}/receipt', PaymentReceiptController::class)
    ->middleware(['profile-photo.auth', 'throttle:30,1'])
    ->name('payments.receipt.download');
Route::get('/certificates/payment-previews/{token}', [ButawReceiptController::class, 'preview'])
    ->middleware(['profile-photo.auth', 'throttle:30,1'])->where('token', '[A-Za-z0-9]{64}')->name('certificates.butaw.preview');
Route::get('/certificates/payment-source/review', [ButawReceiptController::class, 'reference'])
    ->middleware(['profile-photo.auth', 'throttle:10,1'])->name('certificates.butaw.reference');
Route::get('/certificates/payment-documents/{paymentDocument}', [ButawReceiptController::class, 'download'])
    ->middleware(['profile-photo.auth', 'throttle:30,1'])->name('certificates.butaw.download');
Route::get('/certificates/{certificate}/download', CertificateDownloadController::class)
    ->middleware(['profile-photo.auth', 'signed', 'throttle:30,1'])
    ->name('certificates.download');
Route::get('/case-attachments/{caseAttachment}', CaseAttachmentController::class)
    ->middleware(['profile-photo.auth', 'throttle:60,1'])
    ->name('case-attachments.download');
Route::get('/case-attachments/{caseAttachment}/preview', [CaseAttachmentController::class, 'preview'])
    ->middleware(['profile-photo.auth', 'throttle:60,1'])
    ->name('case-attachments.preview');

Route::middleware('account.active')->group(function (): void {
    Route::get('/rbi/households/{household}/form-a.pdf', [RbiPdfController::class, 'formA'])
        ->middleware(['auth:admin,staff,web', 'throttle:20,1'])->name('rbi.form-a.pdf');
    Route::get('/admin/rbi/members/{member}/form-b.pdf', [RbiPdfController::class, 'formB'])
        ->middleware(['auth:admin', 'role:hoa_admin', 'permission:manage_homeowners', 'throttle:20,1'])->name('admin.rbi.form-b.pdf');
    Route::get('/admin/rbi/snapshots/{snapshot}/form-c.pdf', [RbiPdfController::class, 'formC'])
        ->middleware(['auth:admin', 'role:hoa_admin', 'permission:manage_homeowners', 'throttle:20,1'])->name('admin.rbi.form-c.pdf');
    Route::get('/admin/households/{household}/summary.{format}', HouseholdExportController::class)
        ->middleware(['auth:admin', 'role:hoa_admin', 'permission:manage_homeowners', 'throttle:20,1'])
        ->whereIn('format', ['pdf', 'xlsx'])->name('admin.households.export');
    Route::get('/admin/reports/payments.xlsx', PaymentExportController::class)->middleware(['auth:admin,staff,web', 'role:hoa_admin', 'permission:export_reports', 'throttle:5,1'])->name('admin.reports.payments');
    Route::get('/admin/reports/audit-logs.csv', AuditLogExportController::class)->middleware(['auth:admin,staff,web', 'role:hoa_admin', 'permission:view_audit_logs', 'throttle:5,1'])->name('admin.reports.audit-logs');
    Route::get('/admin/reports/{report}.{format}', HoaReportController::class)->middleware(['auth:admin,staff,web', 'role:hoa_admin', 'permission:export_reports', 'throttle:5,1'])->whereIn('format', ['csv', 'xlsx', 'pdf'])->name('admin.reports.download');
    Route::get('/admin/reports/{report}/preview', HoaReportController::class)->middleware(['auth:admin,staff,web', 'role:hoa_admin', 'permission:export_reports', 'throttle:10,1'])->name('admin.reports.preview');
    Route::get('/staff/reports/payments.xlsx', PaymentExportController::class)->middleware(['auth:staff,admin,web', 'role:hoa_staff', 'permission:export_reports', 'throttle:5,1'])->name('staff.reports.payments');
    Route::get('/staff/reports/{report}.{format}', HoaReportController::class)->middleware(['auth:staff,admin,web', 'role:hoa_staff', 'permission:export_reports', 'throttle:5,1'])->whereIn('format', ['csv', 'xlsx', 'pdf'])->name('staff.reports.download');
    Route::get('/staff/reports/{report}/preview', HoaReportController::class)->middleware(['auth:staff,admin,web', 'role:hoa_staff', 'permission:export_reports', 'throttle:10,1'])->name('staff.reports.preview');
});
