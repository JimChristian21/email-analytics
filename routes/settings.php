<?php

use App\Http\Controllers\Settings\MailSettingsController;
use App\Http\Controllers\Settings\MailSettingsTestController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/mail');

    Route::get('settings/mail', [MailSettingsController::class, 'edit'])->name('mail-settings.edit');
    Route::put('settings/mail', [MailSettingsController::class, 'update'])->name('mail-settings.update');
    Route::post('settings/mail/test-connection', [MailSettingsTestController::class, 'connection'])
        ->middleware('throttle:10,1')
        ->name('mail-settings.test-connection');
    Route::post('settings/mail/test-email', [MailSettingsTestController::class, 'email'])
        ->middleware('throttle:10,1')
        ->name('mail-settings.test-email');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/security', [SecurityController::class, 'edit'])->name('security.edit');
    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::inertia('settings/appearance', 'settings/Appearance')->name('appearance.edit');
});
