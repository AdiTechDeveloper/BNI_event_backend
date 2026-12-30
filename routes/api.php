<?php

use App\Http\Controllers\Api\Admin\AdminUserController;
use App\Http\Controllers\Api\Admin\CertificateController;
use App\Http\Controllers\Api\Admin\EventBrandingController;
use App\Http\Controllers\Api\Admin\CheckpointController;
use App\Http\Controllers\Api\Admin\EventController;
use App\Http\Controllers\Api\Admin\EventFormFieldController;
use App\Http\Controllers\Api\Admin\EventMediaController;
use App\Http\Controllers\Api\Admin\PaymentSettingsController;
use App\Http\Controllers\Api\Admin\PaymentAdminController;
use App\Http\Controllers\Api\Admin\RegistrationAdminController;
use App\Http\Controllers\Api\Admin\RegistrationCategoryController;
use App\Http\Controllers\Api\Admin\EventMemberController;
use App\Http\Controllers\Api\MemberLookupController;
use App\Http\Controllers\Api\Admin\ScanAdminController;
use App\Http\Controllers\Api\Admin\StaffController;
use App\Http\Controllers\Api\Attendee\AttendeeAuthController;
use App\Http\Controllers\Api\Attendee\AttendeePortalController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\EventRegistrationController;
use App\Http\Controllers\Api\MyCheckpointController;
use App\Http\Controllers\Api\PublicEventController;
use App\Http\Controllers\Api\RazorpayPaymentController;
use App\Http\Controllers\Api\RegistrationController;
use App\Http\Controllers\Api\ScanController;
use App\Http\Middleware\EnsureAttendee;
use App\Http\Middleware\EnsureStaffUser;
use Illuminate\Support\Facades\Route;

// Public routes
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:staff-login');

// Public event pages (the event is found by its slug)
Route::get('/events', [PublicEventController::class, 'index'])->middleware('throttle:public-read');
Route::get('/events/{event:slug}', [PublicEventController::class, 'show'])->middleware('throttle:public-read');

// Public registration form and submit (limits are in RateLimitServiceProvider)
Route::get('/events/{event:slug}/form', [EventRegistrationController::class, 'form'])->middleware('throttle:public-read');
Route::post('/events/{event:slug}/register', [EventRegistrationController::class, 'store'])->middleware('throttle:register');

// "Are you a member?" step: a member's mobile number fills in their details
Route::post('/events/{event:slug}/member-lookup', MemberLookupController::class)->middleware('throttle:member-lookup');

// Public registration lookup by QR token
Route::get('/registration/{token}', [RegistrationController::class, 'show'])->middleware('throttle:public-read');
Route::get('/registration/{token}/qr', [RegistrationController::class, 'qrImage'])->middleware('throttle:public-read');
Route::post('/registration/{token}/payment-screenshot', [RegistrationController::class, 'uploadPaymentScreenshot'])
    ->middleware('throttle:payment');

// Online payment with a Razorpay QR code (the attendee is found by the pass token)
Route::post('/registration/{token}/razorpay-qr', [RazorpayPaymentController::class, 'qr'])->middleware('throttle:payment');
Route::post('/registration/{token}/razorpay-status', [RazorpayPaymentController::class, 'status'])->middleware('throttle:payment');

// Razorpay calls this after a payment. Each event has its own webhook secret.
Route::post('/razorpay/webhook/{event}', [RazorpayPaymentController::class, 'webhook'])->middleware('throttle:webhook');

// Attendee portal (login with a WhatsApp code to the mobile number, or an email code)
Route::prefix('attendee')->group(function () {
    Route::post('/login-code', [AttendeeAuthController::class, 'requestCode'])->middleware('throttle:otp-send');
    Route::post('/verify-code', [AttendeeAuthController::class, 'verifyCode'])->middleware('throttle:otp-verify');

    Route::middleware(['auth:sanctum', EnsureAttendee::class])->group(function () {
        Route::get('/me', [AttendeeAuthController::class, 'me']);
        Route::post('/logout', [AttendeeAuthController::class, 'logout']);

        // Dashboard
        Route::get('/registrations', [AttendeePortalController::class, 'index']);
        Route::get('/registrations/{registration}', [AttendeePortalController::class, 'show']);

        // Certificate images are built on the fly, so downloads are limited
        Route::get('/registrations/{registration}/certificate', [AttendeePortalController::class, 'certificate'])
            ->middleware('throttle:certificate');
    });
});

// Routes for admin, staff and super admin accounts.
// EnsureStaffUser blocks attendee tokens, which are also valid Sanctum tokens.
Route::middleware(['auth:sanctum', EnsureStaffUser::class])->group(function () {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);

    // Scanner (staff, admin and super admin)
    Route::get('/my-checkpoints', [MyCheckpointController::class, 'index']);
    Route::get('/my-scans', [ScanController::class, 'mine']);
    // Limit is per logged in user, so many staff can share the same Wi-Fi
    Route::post('/scan', [ScanController::class, 'scan'])->middleware('throttle:scan');

    // Admin area, every route is protected by a module permission
    Route::prefix('admin')->group(function () {

        // Event list (admins see only their assigned events)
        Route::get('/events', [EventController::class, 'index'])
            ->middleware('permission:events.manage');

        // Only the super admin can create events and manage admins
        Route::post('/events', [EventController::class, 'store'])
            ->middleware(['permission:events.manage', 'role:super_admin']);

        Route::middleware('role:super_admin')->group(function () {
            Route::get('/admins', [AdminUserController::class, 'index']);
            Route::post('/admins', [AdminUserController::class, 'store']);
            Route::get('/admins/{id}', [AdminUserController::class, 'show']);
            Route::put('/admins/{id}', [AdminUserController::class, 'update']);
            Route::delete('/admins/{id}', [AdminUserController::class, 'destroy']);
        });

        // Staff management. A super admin sees all staff, an admin only staff of their own events.
        Route::middleware('permission:staff.manage')->group(function () {
            Route::get('/permissions', [StaffController::class, 'permissions']);
            Route::get('/staff', [StaffController::class, 'index']);
            Route::post('/staff', [StaffController::class, 'store']);
            Route::get('/staff/{id}', [StaffController::class, 'show']);
            Route::put('/staff/{id}', [StaffController::class, 'update']);
            Route::delete('/staff/{id}', [StaffController::class, 'destroy']);
        });

        // Event settings and form builder.
        // The event.access middleware checks that the logged in user belongs to this event.
        Route::prefix('events/{event}')
            ->middleware(['permission:events.manage', 'event.access'])
            ->group(function () {
                Route::get('/', [EventController::class, 'show']);
                // POST, not PUT, because the form can contain files
                Route::post('/', [EventController::class, 'update']);
                Route::delete('/', [EventController::class, 'destroy'])->middleware('role:super_admin');
                Route::put('/admins', [EventController::class, 'assignAdmins'])->middleware('role:super_admin');

                // Registration form builder
                Route::get('/form-fields', [EventFormFieldController::class, 'index']);
                Route::post('/form-fields', [EventFormFieldController::class, 'store']);
                // The order route must stay above the {field} routes
                Route::put('/form-fields/order', [EventFormFieldController::class, 'reorder']);
                Route::put('/form-fields/{field}', [EventFormFieldController::class, 'update']);
                Route::delete('/form-fields/{field}', [EventFormFieldController::class, 'destroy']);

                // Payment settings (manual or Razorpay) and the payment QR image
                Route::get('/payment-settings', [PaymentSettingsController::class, 'show']);
                Route::post('/payment-settings', [PaymentSettingsController::class, 'update']);

                // Optional event logo
                Route::post('/logo', [EventMediaController::class, 'updateLogo']);
                Route::delete('/logo', [EventMediaController::class, 'removeLogo']);

                // Look of the public pages, second logo and the WhatsApp thank-you message
                Route::get('/branding', [EventBrandingController::class, 'show']);
                Route::put('/branding', [EventBrandingController::class, 'update']);
                Route::post('/partner-logo', [EventBrandingController::class, 'updatePartnerLogo']);
                Route::delete('/partner-logo', [EventBrandingController::class, 'removePartnerLogo']);

                // Member list and the "Are you a member?" step of the registration form
                Route::get('/member-check', [EventMemberController::class, 'settings']);
                Route::put('/member-check', [EventMemberController::class, 'updateSettings']);
                Route::get('/members', [EventMemberController::class, 'index']);
                Route::post('/members', [EventMemberController::class, 'store']);
                Route::post('/members/import', [EventMemberController::class, 'import']);
                Route::delete('/members', [EventMemberController::class, 'destroyAll']);
                Route::put('/members/{member}', [EventMemberController::class, 'update']);
                Route::delete('/members/{member}', [EventMemberController::class, 'destroy']);
            });

        // Dashboard, registrations, payments, checkpoints, scans and certificates of one event.
        // Each route has its own module permission, so these can be given to staff too.
        Route::prefix('events/{event}')
            ->middleware('event.access')
            ->group(function () {
                Route::get('/stats', [RegistrationAdminController::class, 'stats'])
                    ->middleware('permission:dashboard.view');

                Route::get('/checkpoint-stats', [CheckpointController::class, 'stats'])
                    ->middleware('permission:dashboard.view');

                // The export route must stay above the {registration} routes
                Route::get('/registrations/export', [RegistrationAdminController::class, 'export'])
                    ->middleware('permission:registrations.export');

                Route::get('/registrations', [RegistrationAdminController::class, 'index'])
                    ->middleware('permission:registrations.view');

                Route::get('/registrations/{registration}', [RegistrationAdminController::class, 'show'])
                    ->middleware('permission:registrations.view');

                Route::delete('/registrations/{registration}', [RegistrationAdminController::class, 'destroy'])
                    ->middleware('permission:registrations.delete');

                // Kind of registration: delegate, visitor, exhibitor...
                Route::get('/registration-categories', [RegistrationCategoryController::class, 'options'])
                    ->middleware('permission:registrations.view');
                Route::put('/registrations/{registration}/category', [RegistrationCategoryController::class, 'update'])
                    ->middleware('permission:registrations.delete');

                // Payment verification
                Route::get('/payments', [PaymentAdminController::class, 'index'])
                    ->middleware('permission:payments.verify');

                Route::post('/payments/bulk', [PaymentAdminController::class, 'bulk'])
                    ->middleware('permission:payments.verify');

                Route::put('/registrations/{registration}/payment', [PaymentAdminController::class, 'update'])
                    ->middleware('permission:payments.verify');

                // Checkpoints
                Route::middleware('permission:checkpoints.manage')->group(function () {
                    Route::get('/checkpoints', [CheckpointController::class, 'index']);
                    Route::post('/checkpoints', [CheckpointController::class, 'store']);
                    Route::get('/checkpoints/{checkpoint}', [CheckpointController::class, 'show']);
                    Route::put('/checkpoints/{checkpoint}', [CheckpointController::class, 'update']);
                    Route::delete('/checkpoints/{checkpoint}', [CheckpointController::class, 'destroy']);
                    Route::put('/checkpoints/{checkpoint}/staff', [CheckpointController::class, 'assignStaff']);
                });

                // Scan log. Staff with dashboard.view can read it,
                // but only an admin or the super admin can remove a scan.
                Route::get('/scans', [ScanAdminController::class, 'index'])
                    ->middleware('permission:dashboard.view');

                Route::delete('/scans/{scan}', [ScanAdminController::class, 'destroy'])
                    ->middleware(['role:super_admin|admin', 'permission:checkpoints.manage']);

                // Certificates
                Route::middleware('permission:certificates.manage')->group(function () {
                    Route::get('/certificate', [CertificateController::class, 'show']);
                    // POST, not PUT, because the template image is a file
                    Route::post('/certificate', [CertificateController::class, 'update']);
                    Route::get('/certificate/preview', [CertificateController::class, 'preview'])
                        ->middleware('throttle:certificate');
                    Route::put('/certificate/release', [CertificateController::class, 'release']);
                });
            });
    });
});