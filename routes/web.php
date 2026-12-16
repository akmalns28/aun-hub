<?php

use App\Http\Controllers\Auth\KeycloakAuthController;
use App\Http\Controllers\Auth\KeycloakLogoutController;
use App\Http\Middleware\EnsureKeycloakSession;
use Illuminate\Support\Facades\Route;

Route::get('/', [KeycloakLogoutController::class, 'home'])->name('home');

Route::get('/login', [KeycloakAuthController::class, 'login'])
    ->middleware('throttle:10,1,keycloak-login')->name('login');

Route::get('/auth/keycloak/callback', [KeycloakAuthController::class, 'callback'])
    ->middleware('throttle:20,1,keycloak-callback')->name('keycloak.callback');

Route::middleware(EnsureKeycloakSession::class)->group(function () {
    Route::view('/portal', 'portal')->can('portal.access')->name('portal');
    Route::view('/settings', 'settings')->can('settings.manage')->name('settings');
    Route::view('/admin', 'admin.dashboard')->can('admin.access')->name('admin.dashboard');
});

Route::post('/logout', [KeycloakLogoutController::class, 'logout'])->name('logout');

if (app()->environment('local')) {
    $previews = [
        'ui.preview' => ['/ui-preview', 'preview'],
        'ui.preview.public' => ['/ui-preview/public', 'previews.public'],
        'ui.preview.portal' => ['/ui-preview/portal', 'previews.portal'],
        'ui.preview.admin' => ['/ui-preview/admin', 'previews.admin'],
    ];

    foreach ($previews as $name => [$uri, $view]) {
        Route::get($uri, function () use ($view) {
            abort_unless(app()->environment('local'), 404);

            return view($view);
        })->name($name);
    }
}
