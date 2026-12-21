<?php

namespace App\Http\Controllers\Contacts;

use App\Enums\ContactStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Contacts\ContactHistoryRequest;
use App\Http\Requests\Contacts\ContactIndexRequest;
use App\Http\Requests\Contacts\ContactRequest;
use App\Http\Resources\ContactResource;
use App\Models\Contact;
use App\Models\ContactGroup;
use App\Models\EmailRecipient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ContactController extends Controller
{
    public function index(ContactIndexRequest $request): Response
    {
        $filters = $request->filters();

        $contacts = Contact::query()
            ->with('groups:id,name')
            ->search($filters['search'])
            ->withStatus($request->status())
            ->inGroup($filters['group'])
            ->tap(fn ($query) => $request->sort()->apply($query, fn ($query) => $query->latest('id')))
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('contacts/Index', [
            'contacts' => ContactResource::collection($contacts),
            'groups' => $this->groupOptions(),
            'filters' => $filters,
            'sort' => $request->sort()->toArray(),
            'statuses' => $this->statusOptions(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('contacts/Form', [
            'contact' => null,
            'groups' => $this->groupOptions(),
        ]);
    }

    public function store(ContactRequest $request): RedirectResponse
    {
        $contact = DB::transaction(function () use ($request): Contact {
            $contact = Contact::create($request->safe()->except('group_ids'));
            $contact->groups()->sync($request->validated('group_ids', []));

            return $contact;
        });

        $this->toast('Contact created.');

        return to_route('contacts.show', $contact);
    }

    public function show(ContactHistoryRequest $request, Contact $contact): Response
    {
        $contact->load('groups:id,name');

        $history = $request->sort()
            ->apply($contact->emailRecipients()->with('message:id,subject'), fn ($query) => $query->latest('id'))
            ->paginate(15)
            ->withQueryString()
            ->through(fn (EmailRecipient $recipient) => [
                'id' => $recipient->id,
                'email_id' => $recipient->email_id,
                'subject' => $recipient->rendered_subject ?? $recipient->message->subject,
                'status' => $recipient->status,
                'status_label' => $recipient->status->label(),
                'opens_count' => $recipient->opens_count,
                'clicks_count' => $recipient->clicks_count,
                'sent_at' => $recipient->sent_at?->toIso8601String(),
            ]);

        return Inertia::render('contacts/Show', [
            'contact' => ContactResource::make($contact)->resolve(),
            'history' => $history,
            'sort' => $request->sort()->toArray(),
        ]);
    }

    public function edit(Contact $contact): Response
    {
        $contact->load('groups:id,name');

        return Inertia::render('contacts/Form', [
            'contact' => ContactResource::make($contact)->resolve(),
            'groups' => $this->groupOptions(),
        ]);
    }

    public function update(ContactRequest $request, Contact $contact): RedirectResponse
    {
        DB::transaction(function () use ($request, $contact): void {
            $contact->update($request->safe()->except('group_ids'));
            $contact->groups()->sync($request->validated('group_ids', []));
        });

        $this->toast('Contact updated.');

        return to_route('contacts.show', $contact);
    }

    public function destroy(Contact $contact): RedirectResponse
    {
        $contact->delete();

        $this->toast('Contact deleted.');

        return to_route('contacts.index');
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    private function statusOptions(): array
    {
        return array_map(
            fn (ContactStatus $status) => ['value' => $status->value, 'label' => $status->label()],
            ContactStatus::cases(),
        );
    }

    /**
     * @return array<int, array{id: int, name: string}>
     */
    private function groupOptions(): array
    {
        return ContactGroup::query()->orderBy('name')->get(['id', 'name'])
            ->map(fn (ContactGroup $group) => ['id' => $group->id, 'name' => $group->name])
            ->all();
    }
}
