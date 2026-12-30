<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AdminFileController;
use App\Http\Controllers\PayController;
use App\Http\Controllers\TelegramAuthController;
use App\Http\Controllers\PaymentWebhookController;
use App\Http\Controllers\SiteController;
use App\Livewire\Admin;
use Illuminate\Support\Facades\Route;

// Public website (SEO landing page + legal pages required by the app stores)
Route::get('/', [SiteController::class, 'home'])->name('home');
Route::get('/pricing', [SiteController::class, 'pricing'])->name('pricing');
Route::get('/privacy', [SiteController::class, 'privacy'])->name('legal.privacy');
Route::get('/terms', [SiteController::class, 'terms'])->name('legal.terms');
Route::get('/delete-account', [SiteController::class, 'deleteAccount'])->name('legal.delete-account');
Route::post('/delete-account/code', [SiteController::class, 'deleteAccountCode'])->middleware('throttle:otp')->name('legal.delete-account.code');
Route::post('/delete-account', [SiteController::class, 'deleteAccountConfirm'])->middleware('throttle:auth')->name('legal.delete-account.confirm');
Route::get('/sitemap.xml', [SiteController::class, 'sitemap'])->name('sitemap');

// "Continue with Telegram" (website and mobile app)
Route::get('/auth/telegram/redirect', [TelegramAuthController::class, 'redirect'])->middleware('throttle:auth')->name('auth.telegram.redirect');
Route::get('/auth/telegram/callback', [TelegramAuthController::class, 'callback'])->name('auth.telegram.callback');
Route::post('/webhooks/telegram-gateway', [TelegramAuthController::class, 'gatewayReport'])->name('webhooks.telegram-gateway');
Route::post('/webhooks/telegram-bot', [App\Http\Controllers\TelegramBotController::class, 'webhook'])->middleware('throttle:120,1')->name('webhooks.telegram-bot');

// Student account: subscriptions are bought on the website, not inside the apps.
Route::middleware('guest')->group(function () {
    Route::get('/account/login', [AccountController::class, 'login'])->name('account.login');
    Route::post('/account/login/code', [AccountController::class, 'sendCode'])->middleware('throttle:otp')->name('account.login.code');
    Route::post('/account/login/verify', [AccountController::class, 'verifyCode'])->middleware('throttle:auth')->name('account.login.verify');
});
Route::middleware('auth')->group(function () {
    Route::get('/account', [AccountController::class, 'show'])->name('account');
    Route::get('/account/plans/{plan}', [AccountController::class, 'checkout'])->name('account.checkout');
    Route::post('/account/plans/{plan}', [AccountController::class, 'pay'])->middleware('throttle:posts')->name('account.pay');
    Route::get('/account/payments/{payment}/returned', [AccountController::class, 'paymentReturned'])->name('account.payment-returned');
    Route::post('/account/logout', [AccountController::class, 'logout'])->name('account.logout');
});

// Payment page (manual transfer, checked by an admin). Reached from the emailed personal
// link, or while signed in on the website. The apps never link here.
Route::prefix('pay')->name('pay.')->group(function () {
    Route::get('/', [PayController::class, 'show'])->name('show');
    Route::get('/u/{user}', [PayController::class, 'fromLink'])->whereNumber('user')->middleware('throttle:auth')->name('link');
    Route::post('/', [PayController::class, 'submit'])->middleware('throttle:payments')->name('submit');
    Route::get('/orders/{order}/screenshot', [PayController::class, 'screenshot'])->name('screenshot');
    Route::get('/new-link', [PayController::class, 'newLinkForm'])->name('new-link');
    Route::post('/new-link', [PayController::class, 'sendNewLink'])->middleware('throttle:pay-link')->name('new-link.send');
    Route::post('/leave', [PayController::class, 'leave'])->name('leave');
});

// Web app for computers (medalbumin.com/app) — the account's one "web" device. Installable as a PWA.
Route::prefix('app')->name('webapp.')->group(function () {
    Route::get('/manifest.webmanifest', fn () => response()->json([
        'name' => 'MedAlbumin',
        'short_name' => 'MedAlbumin',
        'description' => 'Questions, notes and past exams for residents, medical students and high school students.',
        'start_url' => '/app',
        'scope' => '/app',
        'display' => 'standalone',
        'background_color' => '#F3F6FA',
        'theme_color' => '#062A5E',
        'icons' => [
            ['src' => asset('images/app-icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any maskable'],
            ['src' => asset('images/app-icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any maskable'],
        ],
    ], 200, ['Content-Type' => 'application/manifest+json']))->name('manifest');
    Route::get('/offline', fn () => response()->view('webapp-offline'))->name('offline');

    Route::get('/welcome', App\Livewire\Web\Welcome::class)->name('welcome');
    Route::get('/login', App\Livewire\Web\Login::class)->name('login');
    Route::get('/register', fn () => redirect()->route('webapp.login', ['mode' => 'signup']))->name('register');
    Route::redirect('/signup', '/app/register');
    Route::middleware('webapp')->group(function () {
        Route::get('/', App\Livewire\Web\Home::class)->name('home');
        Route::get('/categories', App\Livewire\Web\Hub::class)->name('hub');
        Route::get('/match', App\Livewire\Web\Matching::class)->name('match');
        Route::get('/study', App\Livewire\Web\Study::class)->name('study');
        Route::get('/departments/{department}', App\Livewire\Web\Department::class)->name('department');
        Route::get('/papers', App\Livewire\Web\Papers::class)->name('papers');
        Route::get('/quiz/{session}', App\Livewire\Web\Quiz::class)->whereNumber('session')->name('quiz');
        Route::get('/notes', App\Livewire\Web\Notes::class)->name('notes');
        Route::get('/notes/{note}', App\Livewire\Web\Note::class)->name('note');
        Route::get('/flashcards', App\Livewire\Web\Flashcards::class)->name('flashcards');
        Route::get('/progress', App\Livewire\Web\Progress::class)->name('progress');
        Route::get('/profile', App\Livewire\Web\Profile::class)->name('profile');
        Route::get('/telegram/connect', [App\Http\Controllers\TelegramBotController::class, 'connect'])->middleware('throttle:10,1')->name('telegram.connect');
        Route::post('/push', [App\Http\Controllers\WebPushController::class, 'store'])->middleware('throttle:20,1')->name('push.store');
        Route::post('/push/remove', [App\Http\Controllers\WebPushController::class, 'destroy'])->middleware('throttle:20,1')->name('push.destroy');
    });
});

// Payments
Route::post('/webhooks/chapa', [PaymentWebhookController::class, 'chapa'])->name('webhooks.chapa');
Route::get('/payments/return', [PaymentWebhookController::class, 'return'])->name('payments.return');

// Admin console (sign-in routes come from Fortify under /admin)
Route::prefix('admin')->name('admin.')->middleware(['auth', 'staff'])->group(function () {
    Route::get('/', Admin\Dashboard::class)->name('dashboard');
    Route::get('/questions', Admin\Questions::class)->name('questions');
    Route::get('/exams', Admin\Exams::class)->name('exams');
    Route::get('/videos', Admin\Videos::class)->name('videos');
    Route::get('/notes', Admin\Notes::class)->name('notes');
    Route::get('/library', Admin\Library::class)->name('library');
    Route::get('/match', Admin\MatchData::class)->name('match');
    Route::get('/users', Admin\Users::class)->name('users');
    Route::get('/payments', Admin\Payments::class)->name('payments');
    Route::get('/orders', Admin\Orders::class)->name('orders');
    Route::get('/reports', Admin\Reports::class)->name('reports');
    Route::get('/push', Admin\Push::class)->name('push');
    Route::get('/announcements', Admin\Announcements::class)->name('announcements');
    Route::get('/community', Admin\Community::class)->name('community');
    Route::get('/analytics', Admin\Analytics::class)->name('analytics');
    Route::get('/languages', Admin\Languages::class)->name('languages');
    Route::get('/languages/{code}', Admin\LanguageStrings::class)->where('code', '[a-z]{2,3}')->name('languages.strings');
    Route::get('/settings', Admin\Settings::class)->name('settings');
    Route::get('/security', Admin\Security::class)->name('security');

    // Private uploads, streamed only to staff with the right permission
    Route::get('/payments/{payment}/receipt', [AdminFileController::class, 'receipt'])->name('payments.receipt');
    Route::get('/orders/{order}/screenshot', [AdminFileController::class, 'orderScreenshot'])->name('orders.screenshot');
    Route::get('/verifications/{verification}/image', [AdminFileController::class, 'verification'])->name('verifications.image');
});
