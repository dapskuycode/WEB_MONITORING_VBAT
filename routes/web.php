<?php

use App\Http\Controllers\AnalyticsExportController;
use App\Http\Controllers\Api\LmsAssignmentController;
use App\Http\Controllers\AssetLinksController;
use App\Http\Controllers\LmsPreviewController;
use App\Http\Controllers\PublicVerificationController;
use App\Livewire\AnalyticsDashboard;
use App\Livewire\ContentCms;
use App\Livewire\FeedManager;
use App\Livewire\GradeReview;
use App\Livewire\QuizManager;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    if (auth()->check()) {
        return redirect()->route('home.redirect');
    }

    return response()
        ->view('pages.auth.login')
        ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
        ->header('Pragma', 'no-cache');
})->name('home');

Route::get('/home', function () {
    $user = auth()->user();
    if ($user && $user->isSponsor()) {
        return redirect()->route('sponsor.dashboard');
    }
    if ($user && $user->isInstructor()) {
        return redirect()->route('admin.content');
    }
    // App users (students, teknisi, ...) have no web panel.
    if ($user && ! $user->isSuperAdmin()) {
        session()->forget('url.intended');

        return redirect()->route('student.app');
    }

    return redirect()->route('dashboard');
})->middleware('auth')->name('home.redirect');

Route::middleware(['auth'])->group(function () {
    Route::view('student-app', 'pages.student-app')->name('student.app');

    Route::middleware(['role:super_admin,instructor'])->group(function () {
        Route::get('admin/lms/reviews', GradeReview::class)->name('admin.lms.reviews');
        Route::get('admin/lms/preview/{id}', [LmsPreviewController::class, 'show'])->name('admin.lms.preview');
        Route::get('admin/lms/preview-media/{id}', [LmsPreviewController::class, 'media'])->name('admin.lms.preview-media');
        Route::get('admin/lms/submissions/{id}/files/{uploadId}', [LmsAssignmentController::class, 'downloadFile'])->whereNumber('id')->whereUuid('uploadId')->name('admin.lms.submission-file');
        Route::get('admin/content', ContentCms::class)->name('admin.content');
        Route::get('admin/quizzes', QuizManager::class)->name('admin.quizzes');
    });

    // 1. Dashboard & Modul Admin/Owner (Hanya Super Admin & Owner)
    Route::middleware(['role:super_admin'])->group(function () {
        Route::view('dashboard', 'dashboard')->name('dashboard');

        Route::view('admin/sponsors', 'pages.admin.sponsors')->name('admin.sponsors');
        Route::view('admin/products', 'pages.admin.products')->name('admin.products');
        Route::view('admin/campaigns', 'pages.admin.campaigns')->name('admin.campaigns');
        Route::view('admin/events', 'pages.admin.events')->name('admin.events');
        Route::view('admin/best-deals', 'pages.admin.best-deals')->name('admin.best-deals');
        Route::view('admin/classes', 'pages.admin.classes')->name('admin.classes');
        Route::view('admin/classes/create', 'pages.admin.class-detail')->name('admin.classes.create');
        Route::get('admin/classes/{course}', fn (int $course) => view('pages.admin.class-detail', ['course' => $course]))->whereNumber('course')->name('admin.classes.show');
        Route::view('admin/sales', 'pages.admin.sales')->name('admin.sales');
        Route::view('admin/bulk-upload', 'pages.admin.bulk-upload')->name('admin.bulk-upload');
        Route::view('admin/notifications', 'pages.admin.notifications')->name('admin.notifications');
        Route::view('admin/users', 'pages.admin.users')->name('admin.users');
        Route::view('admin/transactions', 'pages.admin.transactions')->name('admin.transactions');
        Route::view('admin/info', 'pages.admin.info')->name('admin.info');
        Route::view('admin/legal', 'pages.admin.legal')->name('admin.legal');
        Route::view('admin/faqs', 'pages.admin.faqs')->name('admin.faqs');
        Route::view('admin/devices', 'pages.admin.devices')->name('admin.devices');
        Route::view('admin/alumni-shops', 'pages.admin.alumni-shops')->name('admin.alumni-shops');
        Route::view('admin/official-store', 'pages.admin.official-store')->name('admin.official-store');
        Route::view('admin/memberships', 'pages.admin.memberships')->name('admin.memberships');
        Route::view('admin/certificates', 'pages.admin.certificates')->name('admin.certificates');
        Route::get('admin/feed', FeedManager::class)->name('admin.feed');
        Route::view('admin/rules', 'pages.admin.rules')->name('admin.rules');
        Route::get('admin/analytics', AnalyticsDashboard::class)->name('admin.analytics');
        Route::get('admin/export/analytics', [AnalyticsExportController::class, 'export'])->name('admin.export.analytics');
        Route::view('admin/audit', 'pages.admin.audit')->name('admin.audit');

        // Links stored in admin notifications; these records have no page of their own.
        Route::redirect('admin/products/{product}', '/admin/products')->whereNumber('product');
        Route::redirect('admin/campaigns/{campaign}', '/admin/campaigns')->whereNumber('campaign');
        Route::get('admin/sponsors/{sponsor}/benefits', fn (int $sponsor) => redirect('/admin/sponsors?sponsor_id='.$sponsor))->whereNumber('sponsor');
    });

    // 2. Modul Sponsor (Mitra Sponsor, Super Admin, & Owner)
    Route::middleware(['role:sponsor,super_admin'])->group(function () {
        Route::view('sponsor/dashboard', 'pages.sponsor.dashboard')->name('sponsor.dashboard');
        Route::view('sponsor/products', 'pages.sponsor.products')->name('sponsor.products');
        Route::view('sponsor/campaigns/hero', 'pages.sponsor.hero-slider')->name('sponsor.campaigns.hero');
        Route::view('sponsor/campaigns/horizontal', 'pages.sponsor.horizontal-slider')->name('sponsor.campaigns.horizontal');
        Route::view('sponsor/campaigns/card', 'pages.sponsor.card-slider')->name('sponsor.campaigns.card');
        Route::view('sponsor/campaigns/popup', 'pages.sponsor.popup-ad')->name('sponsor.campaigns.popup');
        Route::view('sponsor/notifications', 'pages.sponsor.notifications')->name('sponsor.notifications');

        // Backward compatibility
        Route::get('sponsor/campaigns', function () {
            return redirect()->route('sponsor.campaigns.hero');
        })->name('sponsor.campaigns');
    });
});

Route::get('/.well-known/assetlinks.json', AssetLinksController::class)->name('assetlinks');

Route::get('/verify/{code}', [PublicVerificationController::class, 'verifyCertificate'])
    ->middleware('throttle:public-pages')
    ->name('public.verify.certificate');
Route::get('/membership/verify/{membershipNumber}', [PublicVerificationController::class, 'verifyMembership'])
    ->middleware('throttle:public-pages')
    ->name('public.verify.membership');

Route::get('/courses/{course}', [PublicVerificationController::class, 'course'])
    ->whereNumber('course')
    ->middleware('throttle:public-pages')
    ->name('public.course');

// Midtrans opens this page after payment; the app reads the real status from the server.
Route::view('/payment/finish', 'pages.payment-finish')->name('payment.finish');

require __DIR__.'/settings.php';
