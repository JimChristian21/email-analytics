<?php

use App\Enums\ContactStatus;
use App\Enums\SuppressionReason;
use App\Models\Contact;
use App\Models\ContactGroup;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(fn () => signIn());

test('guests cannot access contacts', function () {
    auth()->logout();

    $this->get(route('contacts.index'))->assertRedirect(route('login'));
});

test('contacts can be listed, searched and filtered', function () {
    $group = ContactGroup::factory()->create();
    $alice = Contact::factory()->create(['email' => 'alice@example.com', 'first_name' => 'Alice']);
    $alice->groups()->attach($group);
    Contact::factory()->create(['email' => 'bob@example.com', 'first_name' => 'Bob']);
    Contact::factory()->unsubscribed()->create(['email' => 'carol@example.com']);

    $this->get(route('contacts.index', ['search' => 'alice']))
        ->assertInertia(fn (Assert $page) => $page
            ->component('contacts/Index')
            ->has('contacts.data', 1)
            ->where('contacts.data.0.email', 'alice@example.com'));

    $this->get(route('contacts.index', ['status' => ContactStatus::Unsubscribed->value]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('contacts.data', 1)
            ->where('contacts.data.0.email', 'carol@example.com'));

    $this->get(route('contacts.index', ['group' => $group->id]))
        ->assertInertia(fn (Assert $page) => $page->has('contacts.data', 1));
});

test('contacts index passes group filter options as a plain list', function () {
    ContactGroup::factory()->create(['name' => 'Beta']);
    ContactGroup::factory()->create(['name' => 'Alpha']);

    $this->get(route('contacts.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('groups', 2)
            ->where('groups.0.name', 'Alpha')
            ->missing('groups.data'));
});

test('a contact can be created with groups and its email is normalised', function () {
    $group = ContactGroup::factory()->create();

    $this->post(route('contacts.store'), [
        'email' => '  Jane@Example.COM ',
        'first_name' => 'Jane',
        'group_ids' => [$group->id],
    ])->assertRedirect();

    $contact = Contact::sole();
    expect($contact->email)->toBe('jane@example.com')
        ->and($contact->groups->pluck('id')->all())->toBe([$group->id]);
});

test('duplicate email addresses are rejected regardless of case', function () {
    Contact::factory()->create(['email' => 'jane@example.com']);

    $this->post(route('contacts.store'), ['email' => 'JANE@example.com'])
        ->assertSessionHasErrors('email');

    expect(Contact::count())->toBe(1);
});

test('a contact can be updated and deleted', function () {
    $contact = Contact::factory()->create();

    $this->put(route('contacts.update', $contact), [
        'email' => $contact->email,
        'first_name' => 'Updated',
    ])->assertRedirect(route('contacts.show', $contact));

    expect($contact->fresh()?->first_name)->toBe('Updated');

    $this->delete(route('contacts.destroy', $contact))->assertRedirect(route('contacts.index'));
    expect(Contact::count())->toBe(0);
});

test('subscription and suppression can be managed', function () {
    $contact = Contact::factory()->create();

    $this->patch(route('contacts.subscription', $contact), ['action' => 'unsubscribe']);
    expect($contact->fresh()?->status())->toBe(ContactStatus::Unsubscribed);

    $this->patch(route('contacts.subscription', $contact), ['action' => 'resubscribe']);
    $this->patch(route('contacts.subscription', $contact), ['action' => 'suppress']);
    $contact->refresh();
    expect($contact->status())->toBe(ContactStatus::Suppressed)
        ->and($contact->suppression_reason)->toBe(SuppressionReason::Manual);

    $this->patch(route('contacts.subscription', $contact), ['action' => 'unsuppress']);
    expect($contact->fresh()?->canReceiveEmail())->toBeTrue();
});

test('bulk actions add to group, remove from group and delete', function () {
    $group = ContactGroup::factory()->create();
    $contacts = Contact::factory()->count(3)->create();
    $ids = $contacts->pluck('id')->all();

    $this->post(route('contacts.bulk'), ['action' => 'add_to_group', 'ids' => $ids, 'group_id' => $group->id]);
    expect($group->contacts()->count())->toBe(3);

    $this->post(route('contacts.bulk'), ['action' => 'remove_from_group', 'ids' => [$ids[0]], 'group_id' => $group->id]);
    expect($group->contacts()->count())->toBe(2);

    $this->post(route('contacts.bulk'), ['action' => 'delete', 'ids' => $ids]);
    expect(Contact::count())->toBe(0);
});

test('groups can be managed and deleting a group keeps its contacts', function () {
    $this->post(route('groups.store'), ['name' => 'Customers'])->assertSessionHasNoErrors();
    $group = ContactGroup::sole();

    $this->post(route('groups.store'), ['name' => 'Customers'])->assertSessionHasErrors('name');

    $this->put(route('groups.update', $group), ['name' => 'Clients'])->assertSessionHasNoErrors();
    expect($group->fresh()?->name)->toBe('Clients');

    $group->contacts()->attach(Contact::factory()->create());
    $this->delete(route('groups.destroy', $group));

    expect(ContactGroup::count())->toBe(0)->and(Contact::count())->toBe(1);
});

test('contact search returns lightweight results for the recipient picker', function () {
    Contact::factory()->create(['email' => 'match@example.com']);
    Contact::factory()->suppressed()->create(['email' => 'blocked-match@example.com']);
    Contact::factory()->create(['email' => 'other@example.com']);

    $this->getJson(route('contacts.search', ['q' => 'match']))
        ->assertOk()
        ->assertJsonCount(2)
        ->assertJsonFragment(['email' => 'blocked-match@example.com', 'can_receive' => false]);
});

test('the show and edit pages receive the contact\'s groups as a plain list', function () {
    $group = ContactGroup::factory()->create(['name' => 'Customers']);
    $contact = Contact::factory()->create();
    $contact->groups()->attach($group);

    foreach (['contacts.show', 'contacts.edit'] as $route) {
        // The edit form calls contact.groups.map(): a { data: [...] } wrapper crashes it.
        $this->get(route($route, $contact))
            ->assertInertia(fn (Assert $page) => $page
                ->has('contact.groups', 1)
                ->where('contact.groups.0.id', $group->id)
                ->where('contact.groups.0.name', 'Customers'));
    }
});
