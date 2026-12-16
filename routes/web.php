<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
})->name('home');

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
