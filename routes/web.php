<?php

use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\ContactMessageController;
use App\Http\Controllers\Admin\ContentBlockController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\MailboxController;
use App\Http\Controllers\Admin\MediaAssetController;
use App\Http\Controllers\Admin\NewsPostController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\ProductionFacilityController;
use App\Http\Controllers\Admin\SiteSettingController;
use App\Http\Controllers\Admin\TeamMemberController;
use App\Http\Controllers\AnalyticsConsentController;
use App\Http\Controllers\AssistantController;
use App\Http\Controllers\CaptchaController;
use App\Http\Controllers\Mail\WebmailAuthController;
use App\Http\Controllers\Mail\WebmailController;
use App\Http\Controllers\SiteController;
use Illuminate\Support\Facades\Route;

Route::get('/admin/login', [AuthController::class, 'create'])->middleware(['guest', 'secure-admin'])->name('admin.login');
Route::post('/admin/login', [AuthController::class, 'store'])->middleware(['guest', 'secure-admin', 'throttle:5,1'])->name('admin.authenticate');
Route::post('/admin/logout', [AuthController::class, 'destroy'])->middleware(['auth', 'secure-admin'])->name('admin.logout');

Route::prefix('admin')->name('admin.')->middleware(['secure-admin', 'auth', 'admin'])->group(function (): void {
    Route::get('/', DashboardController::class)->name('dashboard');
    Route::get('/content', [ContentBlockController::class, 'index'])->name('content.index');
    Route::put('/content', [ContentBlockController::class, 'update'])->name('content.update');
    Route::resource('products', ProductController::class)->except('show');
    Route::resource('production', ProductionFacilityController::class)->except('show');
    Route::resource('news', NewsPostController::class)->except('show');
    Route::resource('team', TeamMemberController::class)->except('show');
    Route::resource('media', MediaAssetController::class)->only(['index', 'update']);
    Route::get('/settings', [SiteSettingController::class, 'edit'])->name('settings.edit');
    Route::put('/settings', [SiteSettingController::class, 'update'])->name('settings.update');
    Route::get('/messages', [ContactMessageController::class, 'index'])->name('messages.index');
    Route::patch('/messages/{contactMessage}/read', [ContactMessageController::class, 'markRead'])->name('messages.read');
    Route::delete('/messages/{contactMessage}', [ContactMessageController::class, 'destroy'])->name('messages.destroy');

    Route::get('/mail', [MailboxController::class, 'index'])->name('mail.index');
    Route::get('/mail/create', [MailboxController::class, 'create'])->name('mail.create');
    Route::post('/mail', [MailboxController::class, 'store'])->name('mail.store');
    Route::post('/mail/sync', [MailboxController::class, 'sync'])->name('mail.sync');
    Route::post('/mail/imap', [MailboxController::class, 'enableImapForAll'])->name('mail.imap-all');
    Route::patch('/mail/{mailbox}/imap', [MailboxController::class, 'enableImap'])->name('mail.imap');
    Route::post('/mail/zoho/connect', [MailboxController::class, 'connect'])->name('mail.zoho.connect');
    Route::get('/mail/zoho/callback', [MailboxController::class, 'callback'])->name('mail.zoho.callback');
    Route::delete('/mail/zoho', [MailboxController::class, 'disconnect'])->name('mail.zoho.disconnect');
    Route::put('/mail/{mailbox}/password', [MailboxController::class, 'resetPassword'])->name('mail.password');
    Route::patch('/mail/{mailbox}/status', [MailboxController::class, 'updateStatus'])->name('mail.status');
    Route::delete('/mail/{mailbox}', [MailboxController::class, 'destroy'])->name('mail.destroy');
});

Route::prefix('mail')->name('webmail.')->middleware(['secure-admin', 'webmail-locale'])->group(function (): void {
    Route::get('/login', [WebmailAuthController::class, 'create'])->name('login');
    Route::post('/login', [WebmailAuthController::class, 'store'])->middleware('throttle:8,1')->name('authenticate');
    Route::post('/logout', [WebmailAuthController::class, 'destroy'])->name('logout');

    Route::middleware('webmail')->group(function (): void {
        Route::get('/', [WebmailController::class, 'index'])->name('index');
        Route::get('/folders/{folder}/messages/{uid}/attachments/{index}', [WebmailController::class, 'attachment'])
            ->whereNumber('uid')->whereNumber('index')->name('attachment');

        Route::prefix('api')->name('api.')->group(function (): void {
            Route::get('/bootstrap', [WebmailController::class, 'bootstrap'])->name('bootstrap');
            Route::get('/folders', [WebmailController::class, 'folders'])->name('folders');
            Route::get('/folders/{folder}/messages', [WebmailController::class, 'messages'])->name('messages');
            Route::get('/folders/{folder}/messages/{uid}', [WebmailController::class, 'show'])->whereNumber('uid')->name('message');
            Route::post('/folders/{folder}/flags', [WebmailController::class, 'flags'])->name('flags');
            Route::post('/folders/{folder}/move', [WebmailController::class, 'move'])->name('move');
            Route::delete('/folders/{folder}/messages', [WebmailController::class, 'destroy'])->name('destroy');
            Route::post('/send', [WebmailController::class, 'send'])->middleware('throttle:30,1')->name('send');
            Route::post('/draft', [WebmailController::class, 'draft'])->name('draft');
        });
    });
});

Route::redirect('/', '/ru')->name('site.root');

Route::post('/analytics/consent', AnalyticsConsentController::class)
    ->middleware('throttle:20,1')
    ->name('site.analytics.consent');

Route::post('/{locale}/assistant', AssistantController::class)
    ->where('locale', 'ru|en|uz')
    ->middleware('throttle:12,1')
    ->name('site.assistant.store');

Route::get('/contact-captcha', CaptchaController::class)
    ->middleware('throttle:60,1')
    ->name('site.captcha');

Route::post('/{locale}/contact', [SiteController::class, 'storeContact'])
    ->where('locale', 'ru|en|uz')
    ->middleware('throttle:6,1')
    ->name('site.contact.store');

Route::get('/{locale}/{page?}', [SiteController::class, 'show'])
    ->where([
        'locale' => 'ru|en|uz',
        'page' => 'about|production|products|contact|news',
    ])
    ->middleware('site-analytics')
    ->name('site.page');
