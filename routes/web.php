<?php

use App\Http\Controllers\Auth\DiscordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\HasPrimaryDivision;
use App\Http\Middleware\IsBanned;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Inertia\Inertia;

Route::withoutMiddleware([
    EncryptCookies::class,
    AddQueuedCookiesToResponse::class,
    StartSession::class,
    ShareErrorsFromSession::class,
    PreventRequestForgery::class,
    HasPrimaryDivision::class,
    IsBanned::class,
    HandleInertiaRequests::class,
])->group(function () {
    require 'extra/requests.php';
    require 'extra/awards.php';
});

Route::get('unauthorized', fn () => Inertia::render('errors/show', ['status' => 403])->toResponse(request())->setStatusCode(403))
    ->name('errors.unauthorized');

if (app()->environment('local')) {
    Route::get('_dev/gallery', fn () => Inertia::render('dev/gallery'))->name('dev.gallery');
}
Route::get('login', [LoginController::class, 'showLoginForm'])->name('login');
Route::post('login', [LoginController::class, 'login']);
Route::post('logout', [LoginController::class, 'logout'])->name('logout');

Route::get('auth/discord', [DiscordController::class, 'redirect'])->name('auth.discord');
Route::get('auth/discord/callback', [DiscordController::class, 'callback'])->name('auth.discord.callback');
Route::get('auth/discord/pending', [DiscordController::class, 'pending'])->name('auth.discord.pending')->middleware('auth');
Route::post('auth/discord/register', [DiscordController::class, 'register'])->name('auth.discord.register')->middleware('auth');
Route::post('auth/discord/application', [DiscordController::class, 'submitApplication'])->name('auth.discord.application')->middleware('auth');

require 'partials/application.php';
require 'partials/tools.php';
require 'partials/tickets.php';
require 'partials/ajax.php';
require 'partials/members.php';
require 'partials/divisions.php';
require 'partials/reports.php';
require 'partials/clan.php';
require 'partials/documentation.php';
