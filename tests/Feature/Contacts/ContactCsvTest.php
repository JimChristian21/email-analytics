<?php

use App\Models\Contact;
use App\Models\ContactGroup;
use Illuminate\Http\UploadedFile;

beforeEach(fn () => signIn());

function csvUpload(string $content): UploadedFile
{
    return UploadedFile::fake()->createWithContent('contacts.csv', $content);
}

test('contacts are imported with header aliases, invalid rows and in-file duplicates skipped', function () {
    $csv = "\u{FEFF}Email,First Name,Surname,Company\n"
        ."ann@example.com,Ann,Lee,Acme\n"
        ."not-an-email,Bad,Row,\n"
        ."ANN@example.com,Ann,Duplicate,\n"
        ."ben@example.com,Ben,,\n";

    $this->post(route('contacts.import'), ['file' => csvUpload($csv)])
        ->assertRedirect(route('contacts.index'));

    expect(Contact::count())->toBe(2);
    expect(Contact::where('email', 'ann@example.com')->first()?->last_name)->toBe('Lee');
});

test('existing contacts are skipped unless updating is requested, and blanks never overwrite data', function () {
    Contact::factory()->create(['email' => 'ann@example.com', 'first_name' => 'Old', 'company' => 'Keep Me']);

    $this->post(route('contacts.import'), ['file' => csvUpload("email,first_name,company\nann@example.com,New,\n")]);
    expect(Contact::sole()->first_name)->toBe('Old');

    $this->post(route('contacts.import'), [
        'file' => csvUpload("email,first_name,company\nann@example.com,New,\n"),
        'update_existing' => 1,
    ]);

    $contact = Contact::sole();
    expect($contact->first_name)->toBe('New')->and($contact->company)->toBe('Keep Me');
});

test('imported contacts can be added to a group', function () {
    $group = ContactGroup::factory()->create();
    Contact::factory()->create(['email' => 'existing@example.com']);

    $this->post(route('contacts.import'), [
        'file' => csvUpload("email\nexisting@example.com\nnew@example.com\n"),
        'group_id' => $group->id,
    ]);

    expect($group->contacts()->count())->toBe(2);
});

test('a CSV without an email column is rejected', function () {
    $this->post(route('contacts.import'), ['file' => csvUpload("name\nAnn\n")])
        ->assertSessionHasErrors('file');
});

test('contacts are exported as CSV with formula injection neutralised', function () {
    Contact::factory()->create(['email' => 'ann@example.com', 'first_name' => '=HYPERLINK("http://evil")', 'company' => '+cmd']);

    $response = $this->get(route('contacts.export'))->assertOk();
    $content = $response->streamedContent();

    expect($content)
        ->toContain('email,first_name,last_name,company,status,groups,created_at')
        ->toContain('ann@example.com')
        ->toContain("'=HYPERLINK")
        ->toContain("'+cmd");
});

test('an import can create a new group and add every imported contact to it', function () {
    Contact::factory()->create(['email' => 'existing@example.com']);

    $this->post(route('contacts.import'), [
        'file' => csvUpload("email\nexisting@example.com\nnew@example.com\n"),
        'new_group_name' => '  Trade show leads ',
    ])->assertSessionHasNoErrors()->assertRedirect(route('contacts.index'));

    $group = ContactGroup::query()->sole();
    expect($group->name)->toBe('Trade show leads')
        ->and($group->contacts()->pluck('email')->sort()->values()->all())->toBe(['existing@example.com', 'new@example.com']);
});

test('a new group name must be unique and cannot be combined with an existing group', function () {
    $group = ContactGroup::factory()->create(['name' => 'Customers']);

    $this->post(route('contacts.import'), [
        'file' => csvUpload("email\na@example.com\n"),
        'new_group_name' => 'Customers',
    ])->assertSessionHasErrors('new_group_name');

    $this->post(route('contacts.import'), [
        'file' => csvUpload("email\na@example.com\n"),
        'group_id' => $group->id,
        'new_group_name' => 'Another',
    ])->assertSessionHasErrors('group_id');

    expect(ContactGroup::count())->toBe(1)->and(Contact::count())->toBe(0);
});

test('a rejected file does not leave an empty new group behind', function () {
    $this->post(route('contacts.import'), [
        'file' => csvUpload("name\nAnn\n"),
        'new_group_name' => 'Leads',
    ])->assertSessionHasErrors('file');

    expect(ContactGroup::count())->toBe(0);
});

test('a groups column adds each contact to its own groups, creating missing ones', function () {
    $customers = ContactGroup::factory()->create(['name' => 'Customers']);
    $existing = Contact::factory()->create(['email' => 'existing@example.com']);
    $existing->groups()->attach($customers);

    $csv = "email,first_name,Group\n"
        ."ann@example.com,Ann,customers; VIP\n"           // matches "Customers" case-insensitively
        ."bob@example.com,Bob,Trade show leads\n"
        ."cid@example.com,Cid,\n"                          // no group
        ."existing@example.com,,VIP | Customers\n";       // existing contact: groups are added, kept

    $this->post(route('contacts.import'), ['file' => csvUpload($csv)])
        ->assertSessionHasNoErrors();

    $groupsOf = fn (string $email) => Contact::where('email', $email)->sole()->groups()->pluck('name')->sort()->values()->all();

    expect(ContactGroup::pluck('name')->sort()->values()->all())->toBe(['Customers', 'Trade show leads', 'VIP'])
        ->and($groupsOf('ann@example.com'))->toBe(['Customers', 'VIP'])
        ->and($groupsOf('bob@example.com'))->toBe(['Trade show leads'])
        ->and($groupsOf('cid@example.com'))->toBe([])
        ->and($groupsOf('existing@example.com'))->toBe(['Customers', 'VIP']);
});

test('file groups and the group chosen in the dialog are combined', function () {
    $this->post(route('contacts.import'), [
        'file' => csvUpload("email,groups\nann@example.com,VIP\nbob@example.com,\n"),
        'new_group_name' => 'Expo 2026',
    ])->assertSessionHasNoErrors();

    expect(Contact::where('email', 'ann@example.com')->sole()->groups()->pluck('name')->sort()->values()->all())->toBe(['Expo 2026', 'VIP'])
        ->and(Contact::where('email', 'bob@example.com')->sole()->groups()->pluck('name')->all())->toBe(['Expo 2026']);
});

test('an exported file can be re-imported with its groups', function () {
    $group = ContactGroup::factory()->create(['name' => '=Leads']);
    $contact = Contact::factory()->create(['email' => 'ann@example.com']);
    $contact->groups()->attach([$group->id, ContactGroup::factory()->create(['name' => 'VIP'])->id]);

    $csv = $this->get(route('contacts.export'))->streamedContent();
    expect($csv)->toContain("'=Leads; VIP");

    Contact::query()->delete();
    $this->post(route('contacts.import'), ['file' => csvUpload($csv)])->assertSessionHasNoErrors();

    expect(ContactGroup::count())->toBe(2)
        ->and(Contact::where('email', 'ann@example.com')->sole()->groups()->pluck('name')->sort()->values()->all())->toBe(['=Leads', 'VIP']);
});

test('a row with an over-long group name is skipped as invalid', function () {
    $this->post(route('contacts.import'), [
        'file' => csvUpload("email,groups\nann@example.com,".str_repeat('x', 101)."\nbob@example.com,Fine\n"),
    ])->assertSessionHasNoErrors();

    expect(Contact::pluck('email')->all())->toBe(['bob@example.com'])
        ->and(ContactGroup::pluck('name')->all())->toBe(['Fine']);
});
