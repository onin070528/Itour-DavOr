<?php

/**
 * iTOUR — Davao Oriental Tourism Information System
 *
 * Purpose: Web route definitions for the public site and the PTO, LGU and Establishment portals.
 * Programmer/s: iTOUR Development Team
 * Copyright (c) 2026 iTOUR Development Team. All rights reserved.
 */

use App\Http\Controllers\Auth\FirstLoginPasswordController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\SessionController;
use App\Http\Controllers\ChatbotController;
use App\Http\Controllers\CheckinController;
use App\Http\Controllers\Establishment\ActivityLogController as EstablishmentActivityLogController;
use App\Http\Controllers\Establishment\ArrivalsController as EstablishmentArrivalsController;
use App\Http\Controllers\Establishment\DashboardController as EstablishmentDashboardController;
use App\Http\Controllers\Establishment\FeedbackController as EstablishmentFeedbackController;
use App\Http\Controllers\Establishment\ImagesController as EstablishmentImagesController;
use App\Http\Controllers\Establishment\ProfileController as EstablishmentProfileController;
use App\Http\Controllers\Establishment\SettingsController as EstablishmentSettingsController;
use App\Http\Controllers\EstablishmentImageFileController;
use App\Http\Controllers\EventsController as PublicEventsController;
use App\Http\Controllers\ExploreController;
use App\Http\Controllers\FeedbackController as PublicFeedbackController;
use App\Http\Controllers\HotlinesController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\Lgu\AttractionsController as LguAttractionsController;
use App\Http\Controllers\Lgu\AuditLogsController as LguAuditLogsController;
use App\Http\Controllers\Lgu\DashboardController as LguDashboardController;
use App\Http\Controllers\Lgu\DirectoryController as LguDirectoryController;
use App\Http\Controllers\Lgu\EstablishmentAdoptionController as LguEstablishmentAdoptionController;
use App\Http\Controllers\Lgu\EstablishmentsController as LguEstablishmentsController;
use App\Http\Controllers\Lgu\EventsController as LguEventsController;
use App\Http\Controllers\Lgu\FeedbackController as LguFeedbackController;
use App\Http\Controllers\Lgu\ImagesController as LguImagesController;
use App\Http\Controllers\Lgu\MapController as LguMapController;
use App\Http\Controllers\Lgu\MonthlyReportsController as LguMonthlyReportsController;
use App\Http\Controllers\Lgu\SettingsController as LguSettingsController;
use App\Http\Controllers\Lgu\UsersController as LguUsersController;
use App\Http\Controllers\ListingDetailController;
use App\Http\Controllers\NotificationsController;
use App\Http\Controllers\OfflineDirectoryController;
use App\Http\Controllers\PrivacyController;
use App\Http\Controllers\Pto\ActivitiesController as PtoActivitiesController;
use App\Http\Controllers\Pto\AnnouncementsController as PtoAnnouncementsController;
use App\Http\Controllers\Pto\AuditLogsController as PtoAuditLogsController;
use App\Http\Controllers\Pto\DashboardController as PtoDashboardController;
use App\Http\Controllers\Pto\DestinationReviewsController as PtoDestinationReviewsController;
use App\Http\Controllers\Pto\DirectoryController as PtoDirectoryController;
use App\Http\Controllers\Pto\EventsController as PtoEventsController;
use App\Http\Controllers\Pto\FeedbackController as PtoFeedbackController;
use App\Http\Controllers\Pto\HotlinesController as PtoHotlinesController;
use App\Http\Controllers\Pto\ImagesController as PtoImagesController;
use App\Http\Controllers\Pto\MapController as PtoMapController;
use App\Http\Controllers\Pto\MonthlyReportsController as PtoMonthlyReportsController;
use App\Http\Controllers\Pto\MunicipalReportsController as PtoMunicipalReportsController;
use App\Http\Controllers\Pto\SettingsController as PtoSettingsController;
use App\Http\Controllers\Pto\TravelTipsController as PtoTravelTipsController;
use App\Http\Controllers\Pto\UsersController as PtoUsersController;
use App\Http\Controllers\QrCodeController;
use App\Http\Controllers\ReportVerificationController;
use App\Http\Controllers\TermsController;
use App\Http\Controllers\TouristFeedbackController;
use App\Http\Controllers\WeatherController;
use Illuminate\Support\Facades\Route;

Route::get('/', [LandingController::class, 'index'])->name('home');
Route::get('/explore', [ExploreController::class, 'index'])->middleware('throttle:public-directory')->name('explore');
// Public festival/event pages: reached from Explore, not from the main navigation.
Route::get('/events', [PublicEventsController::class, 'index'])->middleware('throttle:public-directory')->name('events.index');
Route::get('/events/{slug}', [PublicEventsController::class, 'show'])->middleware('throttle:public-directory')->name('events.show');
Route::get('/weather', [WeatherController::class, 'index'])->middleware('throttle:weather')->name('weather.index');
Route::get('/nearby', [LandingController::class, 'nearby'])->middleware('throttle:public-directory')->name('nearby');
// Find Near Me: POST + JSON body so the visitor's coordinates never appear in a URL.
Route::post('/chatbot', [ChatbotController::class, 'ask'])->middleware('throttle:chatbot')->name('chatbot.ask');
Route::post('/find-near-me', [ExploreController::class, 'nearMe'])->middleware('throttle:find-near-me')->name('findNearMe');
Route::get('/listings/{listing}', [ListingDetailController::class, 'show'])->middleware('throttle:public-directory')->name('listings.show');
Route::get('/listings/{listing}/nearby', [ListingDetailController::class, 'nearby'])->middleware('throttle:public-directory')->name('listings.nearby');
Route::post('/listings/{listing}/feedback', [PublicFeedbackController::class, 'store'])->middleware('throttle:5,1')->name('listings.feedback.store');
Route::get('/hotlines', [HotlinesController::class, 'index'])->name('hotlines');
// Offline directory snapshot: outside the whole web group, so it has no
// session or cookies and cannot differ between visitors.
Route::get('/offline-directory.json', [OfflineDirectoryController::class, 'show'])
    ->withoutMiddleware('web')
    ->middleware('throttle:offline-directory')
    ->name('offlineDirectory');
Route::get('/verify-report', [ReportVerificationController::class, 'show'])->name('reports.verify');
Route::get('/privacy', [PrivacyController::class, 'show'])->name('privacy');
Route::get('/terms', [TermsController::class, 'show'])->name('terms');

// Public tourist feedback (Objective 4): no account; Turnstile, CSRF,
// honeypot, duplicate protection, and the 'tourist-feedback' rate limit.
// A listing is preselected by its public slug (?listing={slug}).
Route::get('/feedback', [TouristFeedbackController::class, 'create'])->middleware('throttle:public-directory')->name('feedback.create');
Route::post('/feedback', [TouristFeedbackController::class, 'store'])->middleware('throttle:tourist-feedback')->name('feedback.store');
Route::get('/feedback/thank-you', [TouristFeedbackController::class, 'thankYou'])->name('feedback.thankYou');

// The only route that ever serves an establishment image file — public for
// a Published image, authorized-only otherwise. See
// App\Http\Controllers\EstablishmentImageFileController.
Route::get('/establishment-images/{image}/{variant}', [EstablishmentImageFileController::class, 'show'])->name('establishmentImages.file');

// Visitor self-registration form, reached by scanning the QR code posted at
// an establishment — deliberately public (no auth), since guests filling
// it in are never logged in. {establishment} is the listing's id slug, so
// every establishment has its own unique, scannable check-in URL/QR code.
Route::get('/checkin/{establishment}', [CheckinController::class, 'show'])->name('lgu.establishmentQr');
Route::post('/checkin/{establishment}', [CheckinController::class, 'store'])->middleware('throttle:qr-checkin')->name('checkin.store');

// Separate from the check-in QR: each destination/establishment also has its
// own feedback QR, scanned after the visit, opening a formal feedback form.
Route::get('/feedback/{listing}', [PublicFeedbackController::class, 'show'])->name('feedback.form');
Route::post('/feedback/{listing}', [PublicFeedbackController::class, 'submit'])->middleware('throttle:5,1')->name('feedback.submit');

Route::middleware('guest')->group(function () {
    Route::get('/login', [SessionController::class, 'create'])->name('login');
    Route::post('/login', [SessionController::class, 'store'])->middleware('throttle:login')->name('login.store');

    Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])->middleware('throttle:6,1')->name('password.email');
    Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('/reset-password', [NewPasswordController::class, 'store'])->middleware('throttle:6,1')->name('password.store');
});

Route::middleware('auth')->prefix('notifications')->name('notifications.')->group(function () {
    // POST: opening a notification marks it read (a state change).
    Route::post('/{notificationId}/open', [NotificationsController::class, 'open'])->name('open');
    Route::post('/read-all', [NotificationsController::class, 'readAll'])->name('readAll');
});

Route::post('/logout', [SessionController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

// First-login password change — the only page (besides sign-out) an account
// with a temporary password can reach; see App\Http\Middleware\ForcePasswordChange.
Route::middleware('auth')->group(function () {
    Route::get('/change-password', [FirstLoginPasswordController::class, 'create'])->name('password.change');
    Route::put('/change-password', [FirstLoginPasswordController::class, 'store'])->middleware('throttle:6,1')->name('password.change.store');
});

Route::middleware(['auth', 'role:pto_administrator,lgu,establishment'])->prefix('qr-codes')->name('qrCodes.')->group(function () {
    Route::get('/{listing}', [QrCodeController::class, 'show'])->name('show');
    Route::get('/{listing}/download', [QrCodeController::class, 'download'])->name('download');
    Route::get('/{listing}/poster', [QrCodeController::class, 'poster'])->name('poster');
    Route::patch('/{listing}/status', [QrCodeController::class, 'updateStatus'])->name('updateStatus');
});

Route::middleware(['auth', 'role:pto_administrator'])->prefix('pto')->name('pto.')->group(function () {
    Route::get('/', [PtoDashboardController::class, 'index'])->name('dashboard');
    Route::get('/map', [PtoMapController::class, 'index'])->name('map');

    Route::prefix('municipal-reports')->name('municipalReports.')->group(function () {
        Route::get('/', [PtoMunicipalReportsController::class, 'index'])->name('index');
        Route::get('/{municipalReport}', [PtoMunicipalReportsController::class, 'show'])->name('show');
        Route::patch('/{municipalReport}/approve', [PtoMunicipalReportsController::class, 'approve'])->name('approve');
        Route::patch('/{municipalReport}/return', [PtoMunicipalReportsController::class, 'return'])->name('return');
        Route::get('/{municipalReport}/official-report', [PtoMunicipalReportsController::class, 'officialReport'])->middleware('throttle:report-export')->name('officialReport');
        Route::get('/{municipalReport}/official-report.pdf', [PtoMunicipalReportsController::class, 'officialReportPdf'])->middleware('throttle:report-export')->name('officialReport.pdf');
        Route::get('/{municipalReport}/official-report.xlsx', [PtoMunicipalReportsController::class, 'officialReportExcel'])->middleware('throttle:report-export')->name('officialReport.excel');
        Route::get('/{municipalReport}/dta-2m.xlsx', [PtoMunicipalReportsController::class, 'dta'])->middleware('throttle:report-export')->name('dta');
    });

    Route::prefix('monthly-reports')->name('monthlyReports.')->group(function () {
        Route::get('/', [PtoMonthlyReportsController::class, 'index'])->name('index');
        Route::get('/official-report', [PtoMonthlyReportsController::class, 'officialReport'])->middleware('throttle:report-export')->name('officialReport');
        Route::get('/official-report.pdf', [PtoMonthlyReportsController::class, 'officialReportPdf'])->middleware('throttle:report-export')->name('officialReport.pdf');
        Route::get('/official-report.xlsx', [PtoMonthlyReportsController::class, 'officialReportExcel'])->middleware('throttle:report-export')->name('officialReport.excel');
        Route::get('/dta-2p.xlsx', [PtoMonthlyReportsController::class, 'dtaProvincial'])->middleware('throttle:report-export')->name('dtaProvincial');
        Route::get('/official-dot-reports', [PtoMonthlyReportsController::class, 'officialReports'])->name('officialReports');
        Route::get('/dta-2p/preview', [PtoMonthlyReportsController::class, 'dtaProvincialPreview'])->middleware('throttle:report-export')->name('dtaProvincial.preview');
        Route::get('/dta-2p.pdf', [PtoMonthlyReportsController::class, 'dtaProvincialPdf'])->middleware('throttle:report-export')->name('dtaProvincial.pdf');
        Route::get('/{monthlyArrivalReport}', [PtoMonthlyReportsController::class, 'show'])->name('show');
        Route::get('/{monthlyArrivalReport}/dta-1.xlsx', [PtoMonthlyReportsController::class, 'dtaOne'])->middleware('throttle:report-export')->name('dtaOne');
    });

    Route::prefix('directory')->name('directory.')->group(function () {
        Route::get('/', [PtoDirectoryController::class, 'index'])->name('index');
        Route::post('/', [PtoDirectoryController::class, 'store'])->name('store');
        Route::put('/{listing}', [PtoDirectoryController::class, 'update'])->name('update');
        Route::put('/{listing}/status', [PtoDirectoryController::class, 'updateStatus'])->name('updateStatus');
        Route::patch('/{listing}/submit', [PtoDirectoryController::class, 'submitForReview'])->name('submit');
        Route::patch('/{listing}/publish', [PtoDirectoryController::class, 'publish'])->name('publish');
        Route::patch('/{listing}/return', [PtoDirectoryController::class, 'returnToLgu'])->name('returnToLgu');
        Route::patch('/{listing}/unpublish', [PtoDirectoryController::class, 'unpublish'])->name('unpublish');
    });

    Route::prefix('destination-reviews')->name('destinationReviews.')->group(function () {
        Route::get('/', [PtoDestinationReviewsController::class, 'index'])->name('index');
        Route::get('/{listing}', [PtoDestinationReviewsController::class, 'show'])->name('show');
    });

    Route::prefix('feedback')->name('feedback.')->group(function () {
        Route::get('/', [PtoFeedbackController::class, 'index'])->name('index');
        Route::get('/analytics', [PtoFeedbackController::class, 'analytics'])->name('analytics');
        Route::get('/listings/{listing}', [PtoFeedbackController::class, 'listing'])->name('listing');
    });

    Route::prefix('hotlines')->name('hotlines.')->group(function () {
        Route::get('/', [PtoHotlinesController::class, 'index'])->name('index');
        Route::post('/', [PtoHotlinesController::class, 'store'])->name('store');
        Route::put('/{hotline}', [PtoHotlinesController::class, 'update'])->name('update');
        Route::put('/{hotline}/deactivate', [PtoHotlinesController::class, 'deactivate'])->name('deactivate');
        Route::put('/{hotline}/reorder', [PtoHotlinesController::class, 'reorder'])->name('reorder');
    });

    Route::prefix('announcements')->name('announcements.')->group(function () {
        Route::get('/', [PtoAnnouncementsController::class, 'index'])->name('index');
        Route::post('/', [PtoAnnouncementsController::class, 'store'])->name('store');
        Route::put('/{announcement}', [PtoAnnouncementsController::class, 'update'])->name('update');
        Route::put('/{announcement}/publish', [PtoAnnouncementsController::class, 'togglePublish'])->name('togglePublish');
    });

    // Landing page "Things to do" activities (PTO only).
    Route::prefix('activities')->name('activities.')->group(function () {
        Route::get('/', [PtoActivitiesController::class, 'index'])->name('index');
        Route::get('/create', [PtoActivitiesController::class, 'create'])->name('create');
        Route::post('/', [PtoActivitiesController::class, 'store'])->name('store');
        Route::get('/{activity}/edit', [PtoActivitiesController::class, 'edit'])->name('edit');
        Route::put('/{activity}', [PtoActivitiesController::class, 'update'])->name('update');
        Route::delete('/{activity}', [PtoActivitiesController::class, 'destroy'])->name('destroy');
    });

    // Festivals and events of every municipality (Explore "Upcoming festivals and events").
    Route::prefix('events')->name('events.')->group(function () {
        Route::get('/', [PtoEventsController::class, 'index'])->name('index');
        Route::get('/create', [PtoEventsController::class, 'create'])->name('create');
        Route::post('/', [PtoEventsController::class, 'store'])->middleware('throttle:establishment-image-upload')->name('store');
        Route::get('/{event}', [PtoEventsController::class, 'show'])->name('show');
        Route::get('/{event}/edit', [PtoEventsController::class, 'edit'])->name('edit');
        Route::put('/{event}', [PtoEventsController::class, 'update'])->middleware('throttle:establishment-image-upload')->name('update');
        Route::patch('/{event}/publish', [PtoEventsController::class, 'publish'])->name('publish');
        Route::patch('/{event}/return', [PtoEventsController::class, 'returnForCorrection'])->name('return');
        Route::patch('/{event}/archive', [PtoEventsController::class, 'archive'])->name('archive');
        Route::patch('/{event}/restore', [PtoEventsController::class, 'restore'])->name('restore');
        Route::delete('/{event}', [PtoEventsController::class, 'destroy'])->name('destroy');
    });

    // Explore "Know before you go" travel tips (PTO only).
    Route::prefix('travel-tips')->name('travelTips.')->group(function () {
        Route::get('/', [PtoTravelTipsController::class, 'index'])->name('index');
        Route::get('/create', [PtoTravelTipsController::class, 'create'])->name('create');
        Route::post('/', [PtoTravelTipsController::class, 'store'])->name('store');
        Route::get('/{travelTip}/edit', [PtoTravelTipsController::class, 'edit'])->name('edit');
        Route::put('/{travelTip}', [PtoTravelTipsController::class, 'update'])->name('update');
        Route::put('/{travelTip}/publish', [PtoTravelTipsController::class, 'togglePublish'])->name('togglePublish');
        Route::delete('/{travelTip}', [PtoTravelTipsController::class, 'destroy'])->name('destroy');
    });

    Route::get('/users', [PtoUsersController::class, 'index'])->name('users');
    Route::get('/users/establishments', [PtoUsersController::class, 'availableEstablishments'])->name('users.availableEstablishments');
    Route::post('/users/resend-welcome-email', [PtoUsersController::class, 'resendWelcomeEmail'])->middleware('throttle:welcome-email-resend')->name('users.resendWelcomeEmail');
    Route::post('/users', [PtoUsersController::class, 'store'])->name('users.store');
    Route::put('/users/{user}', [PtoUsersController::class, 'update'])->name('users.update');
    Route::patch('/users/{user}/toggle-status', [PtoUsersController::class, 'toggleStatus'])->name('users.toggleStatus');

    Route::get('/audit-logs', [PtoAuditLogsController::class, 'index'])->name('auditLogs');
    Route::get('/audit-logs/export', [PtoAuditLogsController::class, 'export'])->name('auditLogs.export');

    Route::get('/settings', [PtoSettingsController::class, 'index'])->name('settings');
    Route::post('/settings/profile', [PtoSettingsController::class, 'updateProfile'])->name('settings.profile');
    Route::post('/settings/password', [PtoSettingsController::class, 'updatePassword'])->name('settings.password');
    Route::post('/settings/preferences', [PtoSettingsController::class, 'updatePreferences'])->name('settings.preferences');
    Route::put('/settings/categories/{category}/qr', [PtoSettingsController::class, 'toggleCategoryQr'])->name('settings.categories.toggleQr');
    Route::put('/settings/footer-attribution', [PtoSettingsController::class, 'updateFooterAttribution'])->name('settings.footerAttribution');
    Route::put('/settings/about', [PtoSettingsController::class, 'updateAbout'])->name('settings.about');

    Route::prefix('images')->name('images.')->group(function () {
        Route::get('/', [PtoImagesController::class, 'index'])->name('index');
        Route::post('/', [PtoImagesController::class, 'store'])->middleware('throttle:establishment-image-upload')->name('store');
        Route::get('/queue', [PtoImagesController::class, 'queue'])->name('queue');
        Route::get('/{listing}/manage', [PtoImagesController::class, 'manage'])->name('manage');
        Route::patch('/{image}/approve', [PtoImagesController::class, 'approve'])->name('approve');
        Route::patch('/{image}/return', [PtoImagesController::class, 'return'])->name('return');
        Route::patch('/{listing}/approve-batch', [PtoImagesController::class, 'approveBatch'])->name('approveBatch');
        Route::patch('/{listing}/return-batch', [PtoImagesController::class, 'returnBatch'])->name('returnBatch');
        Route::post('/{image}/replace', [PtoImagesController::class, 'replaceImage'])->middleware('throttle:establishment-image-upload')->name('replace');
        Route::patch('/{image}/remove', [PtoImagesController::class, 'removeImage'])->name('remove');
        Route::patch('/{image}/cover', [PtoImagesController::class, 'setCoverImage'])->name('cover');
        Route::patch('/{image}/credit', [PtoImagesController::class, 'updateImageCredit'])->name('credit');
        Route::patch('/{listing}/photo-credit', [PtoImagesController::class, 'updateListingPhotoCredit'])->name('listingCredit');
        Route::put('/{listing}/reorder', [PtoImagesController::class, 'reorderImages'])->name('reorder');
    });
});

Route::middleware(['auth', 'role:lgu', 'lgu.municipality'])->prefix('lgu')->name('lgu.')->group(function () {
    Route::get('/', [LguDashboardController::class, 'index'])->name('dashboard');
    Route::get('/map', [LguMapController::class, 'index'])->name('map');

    Route::prefix('directory')->name('directory.')->group(function () {
        // The old Destinations page: destinations are managed on the Attractions view (decision R3, 2026-12-08).
        Route::get('/destinations', fn () => redirect()->route('lgu.directory.establishments', ['view' => 'attractions']))->name('destinations');
        Route::post('/destinations', [LguDirectoryController::class, 'storeDestination'])->name('destinations.store');
        Route::put('/destinations/{listing}', [LguDirectoryController::class, 'updateDestination'])->name('destinations.update');
        Route::patch('/destinations/{listing}/archive', [LguDirectoryController::class, 'archiveDestination'])->name('destinations.archive');
        Route::get('/establishments', [LguEstablishmentsController::class, 'index'])->name('establishments');
        Route::get('/establishments/create', [LguEstablishmentsController::class, 'create'])->name('establishments.create');
        Route::post('/establishments', [LguEstablishmentsController::class, 'store'])->middleware('throttle:establishment-image-upload')->name('establishments.store');
        Route::get('/establishments/{listing}', [LguEstablishmentsController::class, 'show'])->name('establishments.show');
        Route::get('/establishments/{listing}/edit', [LguEstablishmentsController::class, 'edit'])->name('establishments.edit');
        Route::put('/establishments/{listing}', [LguEstablishmentsController::class, 'update'])->name('establishments.update');
        Route::post('/establishments/{listing}/online-reporting', [LguEstablishmentAdoptionController::class, 'switchToOnline'])->name('establishments.switchToOnline');
        Route::patch('/establishments/{listing}/manual-reporting', [LguEstablishmentAdoptionController::class, 'switchToManual'])->name('establishments.switchToManual');
        Route::patch('/establishments/{listing}/submit', [LguDirectoryController::class, 'submitToPto'])->name('establishments.submit');
        Route::patch('/establishments/{listing}/return', [LguDirectoryController::class, 'returnToEstablishment'])->name('establishments.return');
        // An establishment's change request to its published profile (QA D2).
        Route::patch('/establishments/{listing}/changes/forward', [LguDirectoryController::class, 'forwardChanges'])->name('establishments.forwardChanges');
        Route::patch('/establishments/{listing}/changes/return', [LguDirectoryController::class, 'returnChanges'])->name('establishments.returnChanges');
        // Tourist attractions (destination-only records): listed on the Establishments page (Attractions view).
        Route::get('/attractions/create', [LguAttractionsController::class, 'create'])->name('attractions.create');
        Route::post('/attractions', [LguAttractionsController::class, 'store'])->middleware('throttle:establishment-image-upload')->name('attractions.store');
        Route::get('/attractions/{listing}', [LguAttractionsController::class, 'show'])->name('attractions.show');
        Route::get('/attractions/{listing}/edit', [LguAttractionsController::class, 'edit'])->name('attractions.edit');
        Route::put('/attractions/{listing}', [LguAttractionsController::class, 'update'])->name('attractions.update');
        Route::patch('/attractions/{listing}/submit', [LguDirectoryController::class, 'submitToPto'])->name('attractions.submit');
    });

    // The municipality's festivals and events (reviewed and published by the PTO).
    Route::prefix('events')->name('events.')->group(function () {
        Route::get('/', [LguEventsController::class, 'index'])->name('index');
        Route::get('/create', [LguEventsController::class, 'create'])->name('create');
        Route::post('/', [LguEventsController::class, 'store'])->middleware('throttle:establishment-image-upload')->name('store');
        Route::get('/{event}', [LguEventsController::class, 'show'])->name('show');
        Route::get('/{event}/edit', [LguEventsController::class, 'edit'])->name('edit');
        Route::put('/{event}', [LguEventsController::class, 'update'])->middleware('throttle:establishment-image-upload')->name('update');
        Route::patch('/{event}/submit', [LguEventsController::class, 'submit'])->name('submit');
        Route::patch('/{event}/withdraw', [LguEventsController::class, 'withdraw'])->name('withdraw');
        // Always refused (the LGU may not archive) — kept so a direct attempt is logged.
        Route::patch('/{event}/archive', [LguEventsController::class, 'archive'])->name('archive');
    });

    Route::prefix('monthly-reports')->name('monthlyReports.')->group(function () {
        Route::get('/', [LguMonthlyReportsController::class, 'index'])->name('index');
        Route::get('/manual-entry', [LguMonthlyReportsController::class, 'manualEntryIndex'])->name('manualEntry.index');
        Route::get('/{listing}/manual-entry', [LguMonthlyReportsController::class, 'showManualEntry'])->name('manualEntry');
        Route::post('/{listing}/manual-entry', [LguMonthlyReportsController::class, 'storeManualEntry'])->name('manualEntry.store');
        Route::post('/consolidate', [LguMonthlyReportsController::class, 'consolidate'])->name('consolidate');
        Route::get('/municipal', [LguMonthlyReportsController::class, 'municipalIndex'])->name('municipal');
        Route::get('/municipal/{period}', [LguMonthlyReportsController::class, 'municipalShow'])->where('period', '[0-9]{4}-(0[1-9]|1[0-2])')->name('municipal.show');
        Route::get('/municipal/{period}/preview', [LguMonthlyReportsController::class, 'municipalPreview'])->where('period', '[0-9]{4}-(0[1-9]|1[0-2])')->name('municipal.preview');
        Route::get('/municipal/{period}/report.pdf', [LguMonthlyReportsController::class, 'municipalPdf'])->where('period', '[0-9]{4}-(0[1-9]|1[0-2])')->middleware('throttle:report-export')->name('municipal.pdf');
        Route::get('/municipal/{period}/dta-2m.xlsx', [LguMonthlyReportsController::class, 'municipalDta'])->where('period', '[0-9]{4}-(0[1-9]|1[0-2])')->middleware('throttle:report-export')->name('municipal.dta');
        Route::get('/municipal/{period}/dta-2m/preview', [LguMonthlyReportsController::class, 'municipalDtaPreview'])->where('period', '[0-9]{4}-(0[1-9]|1[0-2])')->middleware('throttle:report-export')->name('municipal.dta.preview');
        Route::get('/municipal/{period}/dta-2m.pdf', [LguMonthlyReportsController::class, 'municipalDtaPdf'])->where('period', '[0-9]{4}-(0[1-9]|1[0-2])')->middleware('throttle:report-export')->name('municipal.dta.pdf');
        Route::get('/official-dot-reports', [LguMonthlyReportsController::class, 'officialReports'])->name('officialReports');
        Route::get('/{monthlyArrivalReport}', [LguMonthlyReportsController::class, 'show'])->name('show');
        Route::patch('/{monthlyArrivalReport}/verify', [LguMonthlyReportsController::class, 'verify'])->name('verify');
        Route::patch('/{monthlyArrivalReport}/submit', [LguMonthlyReportsController::class, 'submit'])->name('submit');
        Route::patch('/{monthlyArrivalReport}/review', [LguMonthlyReportsController::class, 'startReview'])->name('review');
        Route::get('/{monthlyArrivalReport}/preview', [LguMonthlyReportsController::class, 'preview'])->name('preview');
        Route::get('/{monthlyArrivalReport}/report.pdf', [LguMonthlyReportsController::class, 'pdf'])->middleware('throttle:report-export')->name('pdf');
        Route::get('/{monthlyArrivalReport}/dta-1.xlsx', [LguMonthlyReportsController::class, 'dtaOne'])->middleware('throttle:report-export')->name('dtaOne');
        Route::patch('/{monthlyArrivalReport}/return', [LguMonthlyReportsController::class, 'returnForCorrection'])->name('return');
        Route::get('/{monthlyArrivalReport}/edit', [LguMonthlyReportsController::class, 'edit'])->name('edit');
        Route::put('/{monthlyArrivalReport}', [LguMonthlyReportsController::class, 'update'])->name('update');
    });

    Route::prefix('feedback')->name('feedback.')->group(function () {
        Route::get('/', [LguFeedbackController::class, 'index'])->name('index');
        Route::get('/analytics', [LguFeedbackController::class, 'analytics'])->name('analytics');
        Route::get('/listings/{listing}', [LguFeedbackController::class, 'listing'])->name('listing');
    });

    Route::get('/users', [LguUsersController::class, 'index'])->name('users');
    Route::post('/users/resend-welcome-email', [LguUsersController::class, 'resendWelcomeEmail'])->middleware('throttle:welcome-email-resend')->name('users.resendWelcomeEmail');
    Route::post('/users', [LguUsersController::class, 'store'])->name('users.store');
    Route::put('/users/{user}', [LguUsersController::class, 'update'])->name('users.update');
    Route::patch('/users/{user}/toggle-status', [LguUsersController::class, 'toggleStatus'])->name('users.toggleStatus');

    Route::get('/audit-logs', [LguAuditLogsController::class, 'index'])->name('auditLogs');
    Route::get('/audit-logs/export', [LguAuditLogsController::class, 'export'])->name('auditLogs.export');

    Route::get('/settings', [LguSettingsController::class, 'index'])->name('settings');
    Route::post('/settings/profile', [LguSettingsController::class, 'updateProfile'])->name('settings.profile');
    Route::post('/settings/password', [LguSettingsController::class, 'updatePassword'])->name('settings.password');
    Route::post('/settings/preferences', [LguSettingsController::class, 'updatePreferences'])->name('settings.preferences');

    Route::prefix('images')->name('images.')->group(function () {
        Route::get('/', [LguImagesController::class, 'index'])->name('index');
        Route::post('/', [LguImagesController::class, 'store'])->middleware('throttle:establishment-image-upload')->name('store');
        Route::get('/queue', [LguImagesController::class, 'queue'])->name('queue');
        Route::get('/{listing}/manage', [LguImagesController::class, 'manage'])->name('manage');
        Route::patch('/{image}/approve', [LguImagesController::class, 'approve'])->name('approve');
        Route::patch('/{image}/return', [LguImagesController::class, 'return'])->name('return');
        Route::patch('/{listing}/approve-batch', [LguImagesController::class, 'approveBatch'])->name('approveBatch');
        Route::patch('/{listing}/return-batch', [LguImagesController::class, 'returnBatch'])->name('returnBatch');
        Route::post('/{image}/replace', [LguImagesController::class, 'replaceImage'])->middleware('throttle:establishment-image-upload')->name('replace');
        Route::patch('/{image}/remove', [LguImagesController::class, 'removeImage'])->name('remove');
        Route::patch('/{image}/cover', [LguImagesController::class, 'setCoverImage'])->name('cover');
        Route::patch('/{image}/credit', [LguImagesController::class, 'updateImageCredit'])->name('credit');
        Route::patch('/{listing}/photo-credit', [LguImagesController::class, 'updateListingPhotoCredit'])->name('listingCredit');
        Route::put('/{listing}/reorder', [LguImagesController::class, 'reorderImages'])->name('reorder');
    });
});

Route::middleware(['auth', 'role:establishment'])->prefix('establishment')->name('establishment.')->group(function () {
    Route::get('/', [EstablishmentDashboardController::class, 'index'])->name('dashboard');

    Route::get('/profile', [EstablishmentProfileController::class, 'edit'])->name('profile');
    Route::put('/profile', [EstablishmentProfileController::class, 'update'])->name('profile.update');
    Route::patch('/profile/submit', [EstablishmentProfileController::class, 'submit'])->name('profile.submit');
    Route::get('/qr-code', [EstablishmentProfileController::class, 'qr'])->name('qr');
    Route::get('/photos', [EstablishmentProfileController::class, 'photos'])->name('photos');

    Route::prefix('arrivals')->name('arrivals.')->group(function () {
        Route::get('/record', [EstablishmentArrivalsController::class, 'record'])->name('record');
        Route::post('/', [EstablishmentArrivalsController::class, 'store'])->name('store');
        Route::get('/', [EstablishmentArrivalsController::class, 'index'])->name('index');
        Route::get('/{arrival}/edit', [EstablishmentArrivalsController::class, 'edit'])->whereNumber('arrival')->name('edit');
        Route::put('/{arrival}', [EstablishmentArrivalsController::class, 'update'])->whereNumber('arrival')->name('update');
        Route::post('/{arrival}/approve', [EstablishmentArrivalsController::class, 'approve'])->whereNumber('arrival')->name('approve');
        Route::post('/{arrival}/return', [EstablishmentArrivalsController::class, 'returnForCorrection'])->whereNumber('arrival')->name('return');
        Route::post('/{arrival}/resubmit', [EstablishmentArrivalsController::class, 'resubmit'])->whereNumber('arrival')->name('resubmit');
        Route::get('/monthly', [EstablishmentArrivalsController::class, 'monthlyReports'])->name('monthly');
        Route::post('/monthly/draft', [EstablishmentArrivalsController::class, 'saveMonthlyDraft'])->name('monthly.draft');
        Route::post('/monthly/submit', [EstablishmentArrivalsController::class, 'submitMonthlyReport'])->name('monthly.submit');
        Route::get('/monthly/{monthlyArrivalReport}', [EstablishmentArrivalsController::class, 'showMonthlyReport'])->whereNumber('monthlyArrivalReport')->name('monthly.show');
        Route::get('/monthly/{monthlyArrivalReport}/preview', [EstablishmentArrivalsController::class, 'previewMonthlyReport'])->whereNumber('monthlyArrivalReport')->name('monthly.preview');
        Route::get('/monthly/{monthlyArrivalReport}/report.pdf', [EstablishmentArrivalsController::class, 'downloadMonthlyReportPdf'])->whereNumber('monthlyArrivalReport')->middleware('throttle:report-export')->name('monthly.pdf');
        Route::get('/monthly/{monthlyArrivalReport}/dta-1.xlsx', [EstablishmentArrivalsController::class, 'downloadMonthlyReportDtaOne'])->whereNumber('monthlyArrivalReport')->middleware('throttle:report-export')->name('monthly.dtaOne');
        Route::get('/monthly/{monthlyArrivalReport}/dta-1/preview', [EstablishmentArrivalsController::class, 'previewMonthlyReportDtaOne'])->whereNumber('monthlyArrivalReport')->middleware('throttle:report-export')->name('monthly.dtaOne.preview');
        Route::get('/monthly/{monthlyArrivalReport}/dta-1.pdf', [EstablishmentArrivalsController::class, 'downloadMonthlyReportDtaOnePdf'])->whereNumber('monthlyArrivalReport')->middleware('throttle:report-export')->name('monthly.dtaOne.pdf');
        Route::get('/official-dot-reports', [EstablishmentArrivalsController::class, 'officialReports'])->name('officialReports');
    });

    Route::prefix('feedback')->name('feedback.')->group(function () {
        Route::get('/', [EstablishmentFeedbackController::class, 'index'])->name('index');
        Route::get('/analytics', [EstablishmentFeedbackController::class, 'analytics'])->name('analytics');
    });

    Route::get('/activity-log', [EstablishmentActivityLogController::class, 'index'])->name('activityLog');

    Route::get('/settings', [EstablishmentSettingsController::class, 'index'])->name('settings');
    Route::post('/settings/profile', [EstablishmentSettingsController::class, 'updateProfile'])->name('settings.profile');
    Route::post('/settings/password', [EstablishmentSettingsController::class, 'updatePassword'])->name('settings.password');
    Route::post('/settings/preferences', [EstablishmentSettingsController::class, 'updatePreferences'])->name('settings.preferences');

    Route::prefix('images')->name('images.')->group(function () {
        // Photos merged into the Establishment Profile page — any direct
        // link to the old page permanently redirects there, scrolled to
        // the photos section. GET-only: Route::redirect() answers every
        // HTTP method and would swallow the upload POST to the same URL.
        Route::get('/', fn () => redirect('/establishment/profile#photos', 301))->name('index');
        Route::post('/', [EstablishmentImagesController::class, 'store'])->middleware('throttle:establishment-image-upload')->name('store');
        Route::post('/{image}/replace', [EstablishmentImagesController::class, 'replaceImage'])->middleware('throttle:establishment-image-upload')->name('replace');
        Route::patch('/{image}/remove', [EstablishmentImagesController::class, 'removeImage'])->name('remove');
        Route::patch('/{image}/cover', [EstablishmentImagesController::class, 'setCoverImage'])->name('cover');
        Route::patch('/{image}/credit', [EstablishmentImagesController::class, 'updateImageCredit'])->name('credit');
        Route::put('/{listing}/reorder', [EstablishmentImagesController::class, 'reorderImages'])->name('reorder');
    });
});
