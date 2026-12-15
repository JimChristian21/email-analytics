<?php

use App\Enums\EmailEventType;
use App\Models\Contact;
use App\Models\Document;
use App\Models\EmailEvent;
use App\Models\EmailLink;
use App\Models\EmailRecipient;
use App\Services\TrackingInjector;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake(Document::DISK);
});

function storedDocument(string $name = 'Notice'): Document
{
    $document = Document::factory()->create(['name' => $name, 'original_name' => 'notice.pdf']);
    Storage::disk(Document::DISK)->put($document->path, '%PDF-1.4 test');

    return $document;
}

function documentRecipient(): EmailRecipient
{
    $contact = Contact::factory()->create();

    return EmailRecipient::factory()->sent()->for($contact)->create(['email' => $contact->email]);
}

test('guests cannot manage documents', function () {
    $this->get(route('documents.index'))->assertRedirect(route('login'));
    $this->post(route('documents.store'))->assertRedirect(route('login'));
});

test('a pdf can be uploaded and gets a public link', function () {
    signIn();

    $this->post(route('documents.store'), [
        'name' => '  EN - Notice  ',
        'file' => UploadedFile::fake()->create('EN - Notice.pdf', 500, 'application/pdf'),
    ])->assertRedirect();

    $document = Document::sole();
    expect($document->name)->toBe('EN - Notice')
        ->and($document->original_name)->toBe('EN - Notice.pdf')
        ->and($document->mime_type)->toBe('application/pdf')
        ->and(strlen($document->token))->toBe(40);
    Storage::disk(Document::DISK)->assertExists($document->path);

    $this->get(route('documents.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('documents/Index')
            ->where('documents.data.0.url', route('documents.view', $document->token))
            ->where('documents.data.0.views_count', 0));
});

test('only pdf files can be uploaded', function () {
    signIn();

    $this->post(route('documents.store'), [
        'name' => 'Sheet',
        'file' => UploadedFile::fake()->create('sheet.xlsx', 10, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'),
    ])->assertSessionHasErrors('file');

    $this->post(route('documents.store'), [
        'name' => 'Too big',
        'file' => UploadedFile::fake()->create('big.pdf', 26 * 1024, 'application/pdf'),
    ])->assertSessionHasErrors('file');

    expect(Document::count())->toBe(0);
});

test('the public link opens the pdf in the browser', function () {
    $document = storedDocument();

    $response = $this->get(route('documents.view', $document->token))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    expect($response->headers->get('Content-Disposition'))->toStartWith('inline')
        ->and($response->streamedContent())->toBe('%PDF-1.4 test');
});

test('unknown documents and missing files return 404', function () {
    $this->get('/f/'.str_repeat('x', 40))->assertNotFound();

    $document = Document::factory()->create();
    $this->get(route('documents.view', $document->token))->assertNotFound();
});

test('renaming keeps the link and deleting removes the file', function () {
    signIn();
    $document = storedDocument();
    $token = $document->token;

    $this->put(route('documents.update', $document), ['name' => 'Renamed'])->assertRedirect();
    expect($document->fresh()->name)->toBe('Renamed')
        ->and($document->fresh()->token)->toBe($token);

    $this->delete(route('documents.destroy', $document))->assertRedirect();
    expect(Document::count())->toBe(0);
    Storage::disk(Document::DISK)->assertMissing($document->path);
    $this->get(route('documents.view', $token))->assertNotFound();
});

test('document links in sent emails are tracked as views of that document', function () {
    $document = storedDocument('EN - Notice');
    $alice = documentRecipient();
    $email = $alice->message;
    $bob = EmailRecipient::factory()->sent()->for($email, 'message')->create();
    $html = '<p><a href="'.$document->publicUrl().'">Read the notice</a> <a href="https://example.com">Site</a></p>';

    $injector = app(TrackingInjector::class);
    $sentToAlice = $injector->inject($html, $alice, false, true);
    $injector->inject($html, $bob, false, true);

    $link = EmailLink::query()->where('document_id', $document->id)->sole();
    expect(EmailLink::query()->whereNull('document_id')->count())->toBe(1)
        ->and($sentToAlice)->toContain(route('tracking.click', [$alice->token, $link->token]))
        ->and($sentToAlice)->not->toContain($document->publicUrl());

    $this->get(route('tracking.click', [$alice->token, $link->token]))->assertRedirect($document->publicUrl());
    $this->get(route('tracking.click', [$alice->token, $link->token]))->assertRedirect($document->publicUrl());
    $this->get(route('tracking.click', [$bob->token, $link->token]))->assertRedirect($document->publicUrl());

    expect(EmailEvent::where('type', EmailEventType::Clicked)->count())->toBe(3);

    signIn();
    $this->get(route('emails.show', $email))
        ->assertInertia(fn ($page) => $page
            ->where('documentViews', [['name' => 'EN - Notice', 'views' => 3, 'recipients' => 2]])
            ->where('recipients.data.0.files_count', 2)
            ->where('recipients.data.0.link_clicks_count', 0));

    $this->get(route('emails.recipients.show', [$email, $alice]))
        ->assertInertia(fn ($page) => $page
            ->where('events.0.label', 'Viewed document')
            ->where('events.0.file', 'EN - Notice')
            ->where('events.0.url', null));

    $this->get(route('documents.index'))
        ->assertInertia(fn ($page) => $page
            ->where('documents.data.0.emails_count', 1)
            ->where('documents.data.0.views_count', 3)
            ->where('documents.data.0.viewers_count', 2));
});

test('deleting a document keeps the view history of sent emails', function () {
    signIn();
    $document = storedDocument();
    $recipient = documentRecipient();
    app(TrackingInjector::class)->inject('<a href="'.$document->publicUrl().'">x</a>', $recipient, false, true);
    $link = EmailLink::sole();
    $this->get(route('tracking.click', [$recipient->token, $link->token]));

    $this->delete(route('documents.destroy', $document));

    expect($link->fresh()->document_id)->toBeNull()
        ->and(EmailEvent::count())->toBe(1)
        ->and($recipient->fresh()->clicks_count)->toBe(1);
});
