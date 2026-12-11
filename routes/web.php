<?php

use App\Http\Controllers\AlertChannelController;
use App\Http\Controllers\AlertSettingsController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\MonitorController;
use App\Http\Controllers\PublicStatusController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => auth()->check() ? redirect()->route('dashboard') : redirect()->route('login'));
Route::get('/status/{slug}', [PublicStatusController::class, 'show'])->name('status.public');

Route::match(['get', 'post'], '/cron/dispatch', function (Request $request) {
    $expected = (string) config('app.cron_secret');
    $provided = (string) ($request->bearerToken() ?: $request->header('X-Cron-Secret') ?: $request->query('secret'));

    abort_if($expected === '' || ! hash_equals($expected, $provided), 403);

    Artisan::call('monitors:dispatch-due');

    return response()->json([
        'ok' => true,
        'output' => trim(Artisan::output()),
    ]);
})->name('cron.dispatch');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:5,1')->name('login.store');
    Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('/register', [RegisteredUserController::class, 'store'])->middleware('throttle:10,1')->name('register.store');
});

Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

Route::middleware('auth')->group(function (): void {
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/dashboard/live', [DashboardController::class, 'live'])->name('dashboard.live');

    Route::resource('monitors', MonitorController::class);
    Route::post('/monitors/{monitor}/toggle', [MonitorController::class, 'toggle'])->name('monitors.toggle');
    Route::post('/monitors/{monitor}/check', [MonitorController::class, 'checkNow'])->name('monitors.check');
    Route::post('/monitors/{monitor}/report', [MonitorController::class, 'sendReport'])->name('monitors.report');
    Route::get('/monitors/{monitor}/export-checks', [MonitorController::class, 'exportChecksCsv'])->name('monitors.export-checks');
    Route::get('/monitors/{monitor}/export-incidents', [MonitorController::class, 'exportIncidentsCsv'])->name('monitors.export-incidents');

    Route::post('/monitors/{monitor}/channels', [AlertChannelController::class, 'store'])->name('channels.store');
    Route::post('/monitors/{monitor}/channels/{channel}/test', [AlertChannelController::class, 'test'])->name('channels.test');
    Route::patch('/monitors/{monitor}/channels/{channel}/toggle', [AlertChannelController::class, 'toggle'])->name('channels.toggle');
    Route::delete('/monitors/{monitor}/channels/{channel}', [AlertChannelController::class, 'destroy'])->name('channels.destroy');

    Route::get('/alert-settings', [AlertSettingsController::class, 'index'])->name('alert-settings.index');
    Route::post('/alert-settings', [AlertSettingsController::class, 'store'])->name('alert-settings.store');
    Route::post('/alert-settings/preferences', [AlertSettingsController::class, 'updatePreferences'])->name('alert-settings.preferences');
    Route::post('/alert-settings/send-summary', [AlertSettingsController::class, 'sendSummary'])->name('alert-settings.summary');
});
