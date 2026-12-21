<?php

use App\Enums\EmailEventType;
use App\Enums\RecipientStatus;
use App\Models\Contact;
use App\Models\ContactGroup;
use App\Models\Document;
use App\Models\Email;
use App\Models\EmailEvent;
use App\Models\EmailRecipient;
use App\Models\EmailTemplate;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => signIn());

/**
 * One field of each row of a paginated page prop, in the order shown.
 *
 * @return array<int, mixed>
 */
function column(TestResponse $response, string $rows, string $field): array
{
    $page = $response->assertOk()->viewData('page');

    return array_column(data_get($page['props'], $rows), $field);
}

test('contacts sort by the chosen column in either direction', function () {
    Contact::factory()->create(['email' => 'b@example.com', 'company' => 'Beta']);
    Contact::factory()->create(['email' => 'c@example.com', 'company' => 'Alpha']);
    Contact::factory()->create(['email' => 'a@example.com', 'company' => 'Gamma']);

    expect(column($this->get(route('contacts.index', ['sort' => 'company'])), 'contacts.data', 'company'))
        ->toBe(['Alpha', 'Beta', 'Gamma'])
        ->and(column($this->get(route('contacts.index', ['sort' => 'company', 'direction' => 'desc'])), 'contacts.data', 'company'))
        ->toBe(['Gamma', 'Beta', 'Alpha']);
});

test('contacts sort by name, falling back to the address', function () {
    Contact::factory()->create(['email' => 'zed@example.com', 'first_name' => null, 'last_name' => null]);
    Contact::factory()->create(['email' => 'x@example.com', 'first_name' => 'Anna', 'last_name' => 'Smith']);
    Contact::factory()->create(['email' => 'y@example.com', 'first_name' => 'Mark', 'last_name' => 'Lee']);

    expect(column($this->get(route('contacts.index', ['sort' => 'contact'])), 'contacts.data', 'email'))
        ->toBe(['x@example.com', 'y@example.com', 'zed@example.com']);
});

test('contacts sort by status in the order of the status filter', function () {
    Contact::factory()->create(['email' => 'suppressed@example.com', 'suppressed_at' => now()]);
    Contact::factory()->create(['email' => 'subscribed@example.com']);
    Contact::factory()->create(['email' => 'unsubscribed@example.com', 'unsubscribed_at' => now()]);

    expect(column($this->get(route('contacts.index', ['sort' => 'status'])), 'contacts.data', 'status'))
        ->toBe(['subscribed', 'unsubscribed', 'suppressed']);
});

test('without a sort lists keep their default order and report no sort', function () {
    $first = Contact::factory()->create();
    $second = Contact::factory()->create();

    $response = $this->get(route('contacts.index'));

    expect(column($response, 'contacts.data', 'id'))->toBe([$second->id, $first->id]);
    $response->assertInertia(fn (Assert $page) => $page
        ->where('sort', ['sort' => null, 'direction' => null]));
});

test('the sort is passed to the page and kept in pagination links', function () {
    Contact::factory()->count(30)->create();

    $this->get(route('contacts.index', ['sort' => 'company', 'direction' => 'desc', 'search' => 'example']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('sort', ['sort' => 'company', 'direction' => 'desc'])
            ->where('contacts.meta.links.2.url', fn (?string $url) => str_contains((string) $url, 'sort=company')
                && str_contains((string) $url, 'direction=desc')));
});

test('a sort key that is not allowed is rejected', function (string $route, array $query) {
    $this->from(route('dashboard'))
        ->get(route($route, $query))
        ->assertSessionHasErrors(array_keys($query));
})->with([
    'unknown column' => ['contacts.index', ['sort' => 'password']],
    'raw sql' => ['emails.index', ['sort' => 'id; drop table emails']],
    'bad direction' => ['templates.index', ['direction' => 'sideways']],
]);

test('groups sort by contact count', function () {
    ContactGroup::factory()->hasContacts(1)->create(['name' => 'Small']);
    ContactGroup::factory()->hasContacts(3)->create(['name' => 'Large']);
    ContactGroup::factory()->create(['name' => 'Empty']);

    expect(column($this->get(route('groups.index', ['sort' => 'contacts', 'direction' => 'desc'])), 'groups.data', 'name'))
        ->toBe(['Large', 'Small', 'Empty']);
});

test('templates sort by name and keep the search', function () {
    EmailTemplate::factory()->create(['name' => 'Offer B']);
    EmailTemplate::factory()->create(['name' => 'Offer A']);
    EmailTemplate::factory()->create(['name' => 'Newsletter']);

    expect(column($this->get(route('templates.index', ['sort' => 'name', 'search' => 'Offer'])), 'templates.data', 'name'))
        ->toBe(['Offer A', 'Offer B']);
});

test('documents sort by name', function () {
    Document::factory()->create(['name' => 'Price list']);
    Document::factory()->create(['name' => 'Brochure']);

    expect(column($this->get(route('documents.index', ['sort' => 'name'])), 'documents.data', 'name'))
        ->toBe(['Brochure', 'Price list']);
});

/**
 * A sent email whose recipients opened it as given (true = opened).
 *
 * @param  array<int, bool>  $opened
 */
function emailWithOpens(string $subject, array $opened): Email
{
    $email = Email::factory()->sent()->create(['subject' => $subject]);

    foreach ($opened as $open) {
        EmailRecipient::factory()->sent()->for($email, 'message')->create(['opens_count' => $open ? 1 : 0]);
    }

    return $email;
}

test('emails sort by open rate across their recipients', function () {
    emailWithOpens('Half', [true, false]);
    emailWithOpens('All', [true]);
    emailWithOpens('None', [false, false, false]);

    expect(column($this->get(route('emails.index', ['sort' => 'open_rate', 'direction' => 'desc'])), 'emails.data', 'subject'))
        ->toBe(['All', 'Half', 'None'])
        ->and(column($this->get(route('emails.index', ['sort' => 'recipients'])), 'emails.data', 'subject'))
        ->toBe(['All', 'Half', 'None']);
});

test('emails keep their filters while sorted', function () {
    emailWithOpens('Offer one', [true]);
    emailWithOpens('Offer two', [true, true]);
    Email::factory()->create(['subject' => 'Offer draft']);

    expect(column($this->get(route('emails.index', ['sort' => 'subject', 'status' => 'sent'])), 'emails.data', 'subject'))
        ->toBe(['Offer one', 'Offer two']);
});

test('analytics sorts the email performance table', function () {
    emailWithOpens('Small', [true]);
    emailWithOpens('Big', [true, true, true]);

    expect(column($this->get(route('analytics.index', ['sort' => 'sent', 'direction' => 'desc'])), 'emails.data', 'subject'))
        ->toBe(['Big', 'Small']);
});

test('recipients sort by link clicks, which exclude files opened', function () {
    $email = Email::factory()->sent()->create();
    $make = fn (string $address, int $clicks) => EmailRecipient::factory()->sent()->for($email, 'message')
        ->create(['email' => $address, 'clicks_count' => $clicks]);

    $make('links@example.com', 2);
    $files = $make('files@example.com', 4);
    $make('none@example.com', 0);

    // Three of its four clicks were attachment downloads.
    $attachment = $email->attachments()->create(['path' => 'a.pdf', 'original_name' => 'a.pdf', 'mime_type' => 'application/pdf', 'size' => 1]);
    foreach (range(1, 3) as $i) {
        EmailEvent::create([
            'email_recipient_id' => $files->id,
            'type' => EmailEventType::Clicked,
            'email_attachment_id' => $attachment->id,
            'occurred_at' => now(),
        ]);
    }

    expect(column($this->get(route('emails.show', [$email, 'sort' => 'link_clicks', 'direction' => 'desc'])), 'recipients.data', 'email'))
        ->toBe(['links@example.com', 'files@example.com', 'none@example.com'])
        ->and(column($this->get(route('emails.show', [$email, 'sort' => 'files', 'direction' => 'desc'])), 'recipients.data', 'email'))
        ->{'0'}->toBe('files@example.com');
});

test('a contact history sorts by opens', function () {
    $contact = Contact::factory()->create();
    foreach ([2, 5, 0] as $opens) {
        EmailRecipient::factory()->sent()->create(['contact_id' => $contact->id, 'opens_count' => $opens, 'status' => RecipientStatus::Delivered]);
    }

    expect(column($this->get(route('contacts.show', [$contact, 'sort' => 'opens', 'direction' => 'desc'])), 'history.data', 'opens_count'))
        ->toBe([5, 2, 0]);
});
