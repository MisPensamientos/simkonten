<?php

use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\AdminDashboardController;
use App\Http\Controllers\AdminInvitationController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\ContentController;
use App\Http\Controllers\ContentFileController;
use App\Http\Controllers\ContentPublicationController;
use App\Http\Controllers\ContentReviewController;
use App\Http\Controllers\ContentScheduleController;
use App\Http\Controllers\InstagramAccountConnectionController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PublicationMetricController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\WorkspaceDashboardController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route('login'))->name('home');

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.store');

Route::middleware('guest')->group(function () {
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])
        ->middleware('throttle:10,1')
        ->name('register.store');

    Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])
        ->name('password.request');
    Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('password.email');
    Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])
        ->name('password.reset');
    Route::post('/reset-password', [NewPasswordController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('password.update');

    Route::get('/admin-invitations/{invitation}/{token}', [AdminInvitationController::class, 'showAccept'])
        ->middleware('signed')
        ->name('admin-invitations.accept');
    Route::post('/admin-invitations/{invitation}/{token}', [AdminInvitationController::class, 'accept'])
        ->middleware(['signed', 'throttle:10,1'])
        ->name('admin-invitations.accept.store');
});

Route::get('/media/signed/{contentFile}', [ContentFileController::class, 'serveSigned'])
    ->name('media.temporary-signed')
    ->middleware('signed');

Route::get('/media/signed-cover/{contentFile}', [ContentFileController::class, 'serveSignedCover'])
    ->name('media.temporary-signed-cover')
    ->middleware('signed');

Route::middleware(['auth', 'role:admin,user'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/dashboard', function () {
        return auth()->user()->isAdmin()
            ? redirect()->route('admin.dashboard')
            : redirect()->route('workspace.dashboard');
    })->name('dashboard');

    Route::prefix('admin')->name('admin.')->group(function () {
        Route::delete('contents/bulk-destroy', [ContentController::class, 'bulkDestroy'])->name('contents.bulk-destroy');
        Route::resource('contents', ContentController::class);

        Route::get('contents/{content}/files', [ContentFileController::class, 'index'])->name('contents.files.index');
        Route::post('contents/{content}/files', [ContentFileController::class, 'store'])->name('contents.files.store');
        Route::get('contents/{content}/files/{file}/preview', [ContentFileController::class, 'preview'])->name('contents.files.preview');
        Route::get('contents/{content}/files/{file}/cover', [ContentFileController::class, 'cover'])->name('contents.files.cover');
        Route::get('contents/{content}/files/{file}/download', [ContentFileController::class, 'download'])->name('contents.files.download');
        Route::delete('contents/{content}/files/{file}', [ContentFileController::class, 'destroy'])->name('contents.files.destroy');

        Route::get('contents/{content}/schedules', [ContentScheduleController::class, 'index'])->name('contents.schedules.index');
        Route::get('contents/{content}/publications/status', [ContentPublicationController::class, 'status'])->name('contents.publications.status');
        Route::post('contents/{content}/submit', [ContentController::class, 'submit'])->name('contents.submit');

        Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
        Route::get('notifications/unread-summary', [NotificationController::class, 'unreadSummary'])->name('notifications.unread-summary');
        Route::patch('notifications/{notification}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read');

        Route::post('push-subscriptions', [PushSubscriptionController::class, 'store'])->name('push-subscriptions.store');
        Route::delete('push-subscriptions/{pushSubscription}', [PushSubscriptionController::class, 'destroy'])->name('push-subscriptions.destroy');
    });
});

Route::middleware(['auth', 'role:user'])->group(function () {
    Route::get('/workspace/dashboard', [WorkspaceDashboardController::class, 'index'])->name('workspace.dashboard');
    Route::get('/workspace/schedules', [WorkspaceDashboardController::class, 'schedules'])->name('workspace.schedules');
});

Route::middleware(['auth', 'role:admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');
    Route::get('/calendar', [CalendarController::class, 'index'])->name('calendar');
    Route::get('/calendar/status', [CalendarController::class, 'status'])->name('calendar.status');
    Route::post('/calendar/schedule', [CalendarController::class, 'scheduleBatch'])->name('calendar.schedule');

    Route::get('review', [ContentReviewController::class, 'index'])->name('review.index');
    Route::post('review/{content}/approve', [ContentReviewController::class, 'approve'])->name('review.approve');
    Route::post('review/{content}/revision', [ContentReviewController::class, 'revision'])->name('review.revision');

    Route::resource('users', UserController::class)->except(['create', 'store']);
    Route::post('users/invitations', [AdminInvitationController::class, 'store'])->name('users.invitations.store');
    Route::delete('users/invitations/{invitation}', [AdminInvitationController::class, 'destroy'])->name('users.invitations.destroy');
    Route::post('users/{user}/approve', [UserController::class, 'approve'])->name('users.approve');
    Route::post('users/{user}/deactivate', [UserController::class, 'deactivate'])->name('users.deactivate');

    Route::post('publications/batch', [ContentPublicationController::class, 'publishBatch'])->name('contents.publish.batch');
    Route::get('publications/batch-status', [ContentPublicationController::class, 'batchStatus'])->name('contents.publications.batch-status');
    Route::post('contents/{content}/schedules', [ContentScheduleController::class, 'store'])->name('contents.schedules.store');

    Route::get('contents/{content}/publications', [ContentPublicationController::class, 'index'])->name('contents.publications.index');
    Route::post('contents/{content}/publications', [ContentPublicationController::class, 'store'])->name('contents.publications.store');
    Route::post('contents/{content}/publications/publish', [ContentPublicationController::class, 'publish'])->name('contents.publications.publish');
    Route::get('contents/{content}/publications/{publication}/metrics', [PublicationMetricController::class, 'index'])->name('contents.publications.metrics.index');
    Route::post('contents/{content}/publications/{publication}/metrics', [PublicationMetricController::class, 'store'])->name('contents.publications.metrics.store');

    Route::get('activity-logs', [ActivityLogController::class, 'index'])->name('activity-logs.index');

    Route::prefix('reports')->name('reports.')->group(function () {
        Route::get('/', [ReportController::class, 'index'])->name('index');
        Route::get('/contents', [ReportController::class, 'contents'])->name('contents');
        Route::get('/activity-logs', [ReportController::class, 'activityLogs'])->name('activity-logs');
        Route::get('/schedules', [ReportController::class, 'schedules'])->name('schedules');
        Route::get('/publications', [ReportController::class, 'publications'])->name('publications');
        Route::get('/performance', [ReportController::class, 'performance'])->name('performance');
        Route::post('/performance/refresh', [ReportController::class, 'refreshPerformance'])->name('performance.refresh');
        Route::get('/{type}/pdf', [ReportController::class, 'pdf'])
            ->whereIn('type', ['contents', 'activity-logs', 'schedules', 'publications', 'performance'])
            ->name('pdf');
    });

    Route::prefix('instagram-accounts')->name('instagram-accounts.')->group(function () {
        Route::get('/', [InstagramAccountConnectionController::class, 'index'])->name('index');
        Route::get('/callback', [InstagramAccountConnectionController::class, 'callback'])->name('callback');
        Route::post('/', [InstagramAccountConnectionController::class, 'connect'])->name('connect');
        Route::post('/complete', [InstagramAccountConnectionController::class, 'complete'])->name('complete');
        Route::get('/{instagramAccount}', [InstagramAccountConnectionController::class, 'show'])->name('show');
        Route::post('/{instagramAccount}/verify', [InstagramAccountConnectionController::class, 'verify'])->name('verify');
        Route::post('/{instagramAccount}/reconnect', [InstagramAccountConnectionController::class, 'reconnect'])->name('reconnect');
        Route::post('/{instagramAccount}/disconnect', [InstagramAccountConnectionController::class, 'disconnect'])->name('disconnect');
    });
});
