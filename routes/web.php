<?php

use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\Contacts\ContactBulkController;
use App\Http\Controllers\Contacts\ContactController;
use App\Http\Controllers\Contacts\ContactExportController;
use App\Http\Controllers\Contacts\ContactGroupController;
use App\Http\Controllers\Contacts\ContactImportController;
use App\Http\Controllers\Contacts\ContactSearchController;
use App\Http\Controllers\Contacts\ContactSubscriptionController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Documents\DocumentController;
use App\Http\Controllers\Documents\DocumentShareController;
use App\Http\Controllers\Documents\DocumentViewController;
use App\Http\Controllers\Emails\CancelScheduledEmailController;
use App\Http\Controllers\Emails\EmailAttachmentController;
use App\Http\Controllers\Emails\EmailController;
use App\Http\Controllers\Emails\EmailRecipientController;
use App\Http\Controllers\Emails\RecipientContentController;
use App\Http\Controllers\Templates\DuplicateTemplateController;
use App\Http\Controllers\Templates\EmailTemplateController;
use App\Http\Controllers\Templates\SendTemplateTestController;
use App\Http\Controllers\Templates\TemplatePreviewController;
use App\Http\Controllers\Tracking\TrackingController;
use App\Http\Controllers\Tracking\UnsubscribeController;
use App\Http\Controllers\Webhooks\ResendWebhookController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

/*
| Public endpoints (no session auth). Tokens are opaque 64-char random strings.
*/
Route::middleware('throttle:tracking')->group(function () {
    Route::get('t/o/{token}', [TrackingController::class, 'open'])->name('tracking.open');
    Route::get('t/c/{token}/{link}', [TrackingController::class, 'click'])->name('tracking.click');
    Route::get('t/so/{token}', [TrackingController::class, 'sharedOpen'])->name('tracking.shared.open');
    Route::get('t/sc/{token}/{link}', [TrackingController::class, 'sharedClick'])->name('tracking.shared.click');
    Route::get('t/d/{token}/{attachment}', [TrackingController::class, 'download'])->whereNumber('attachment')->name('tracking.download');
    Route::get('f/{token}', DocumentViewController::class)->where('token', '[A-Za-z0-9]{40}')->name('documents.view');
    Route::get('s/{token}', DocumentShareController::class)->where('token', '[A-Za-z0-9]{40}')->name('documents.share');
    Route::get('unsubscribe/{token}', [UnsubscribeController::class, 'show'])->name('unsubscribe.show');
    Route::post('unsubscribe/{token}', [UnsubscribeController::class, 'store'])->name('unsubscribe.store');
});

Route::post('webhooks/resend', ResendWebhookController::class)
    ->middleware('throttle:webhooks')
    ->name('webhooks.resend');

Route::middleware('auth')->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');
    Route::get('analytics', AnalyticsController::class)->name('analytics.index');

    // Contacts
    Route::get('contacts/export', ContactExportController::class)->name('contacts.export');
    Route::get('contacts/search', ContactSearchController::class)->name('contacts.search');
    Route::post('contacts/import', ContactImportController::class)->middleware('throttle:10,1')->name('contacts.import');
    Route::post('contacts/bulk', ContactBulkController::class)->name('contacts.bulk');
    Route::patch('contacts/{contact}/subscription', ContactSubscriptionController::class)->name('contacts.subscription');
    Route::resource('contacts', ContactController::class);
    Route::resource('contact-groups', ContactGroupController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->parameters(['contact-groups' => 'group'])
        ->names('groups');

    // Templates
    Route::post('templates/{template}/duplicate', DuplicateTemplateController::class)->name('templates.duplicate');
    Route::get('templates/{template}/preview', TemplatePreviewController::class)->name('templates.preview');
    Route::post('templates/{template}/test', SendTemplateTestController::class)->middleware('throttle:10,1')->name('templates.test');
    Route::resource('templates', EmailTemplateController::class)->except('show');

    // Documents
    Route::resource('documents', DocumentController::class)->only(['index', 'store', 'update', 'destroy']);

    // Emails
    Route::post('emails/{email}/cancel', CancelScheduledEmailController::class)->name('emails.cancel');
    Route::scopeBindings()->group(function () {
        Route::get('emails/{email}/recipients/{recipient}', [EmailRecipientController::class, 'show'])->name('emails.recipients.show');
        Route::get('emails/{email}/recipients/{recipient}/content', RecipientContentController::class)->name('emails.recipients.content');
        Route::get('emails/{email}/attachments/{attachment}', EmailAttachmentController::class)->name('emails.attachments.show');
    });
    Route::resource('emails', EmailController::class);
});

require __DIR__.'/settings.php';
