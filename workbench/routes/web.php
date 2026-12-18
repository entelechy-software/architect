<?php

declare(strict_types=1);

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Workbench\App\Http\SignInTestPerson;
use Workbench\Database\Seeders\DatabaseSeeder;

/*
 * The host app the Playwright suite drives (`vendor/bin/testbench serve`). Every page signs the seeded person in,
 * since the lookup endpoint and the export downloads need a signed-in user.
 */
Route::middleware('web')->group(function (): void {
    // Serve the built assets straight from resources/dist, so a rebuild needs no re-publish.
    Route::get('/vendor/architect/{path}', function (string $path) {
        $file = realpath(__DIR__.'/../../resources/dist/'.$path);
        $root = realpath(__DIR__.'/../../resources/dist');
        abort_unless($file !== false && $root !== false && str_starts_with($file, $root.DIRECTORY_SEPARATOR) && is_file($file), 404);

        return response()->file($file, ['Cache-Control' => 'no-store', 'Content-Type' => match (pathinfo($file, PATHINFO_EXTENSION)) {
            'css' => 'text/css',
            'js' => 'text/javascript',
            'woff2' => 'font/woff2',
            default => 'application/octet-stream',
        }]);
    })->where('path', '.*');

    Route::middleware(SignInTestPerson::class)->group(function (): void {
        Route::view('/', 'workbench::pages.index');
        Route::view('/table', 'workbench::pages.table');
        Route::view('/table/slide-over', 'workbench::pages.table-slide-over');
        Route::view('/form', 'workbench::pages.form');
        Route::view('/form/suffix', 'workbench::pages.form-suffix');
        Route::view('/dashboard', 'workbench::pages.dashboard');
        Route::view('/toasts', 'workbench::pages.toasts');
        Route::view('/page-frame', 'workbench::pages.page-frame');
    });

    // Puts the seeded rows back, so a test that edits data does not change what the next one sees.
    Route::post('/_workbench/reset', function () {
        Artisan::call('migrate:fresh', ['--seed' => true, '--seeder' => DatabaseSeeder::class, '--force' => true]);

        return response()->noContent();
    })->withoutMiddleware(PreventRequestForgery::class);
});
