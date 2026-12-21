<?php

namespace App\Http\Controllers\Contacts;

use App\Http\Controllers\Controller;
use App\Http\Requests\Contacts\ContactGroupIndexRequest;
use App\Http\Requests\Contacts\ContactGroupRequest;
use App\Http\Resources\ContactGroupResource;
use App\Models\ContactGroup;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class ContactGroupController extends Controller
{
    public function index(ContactGroupIndexRequest $request): Response
    {
        $groups = $request->sort()
            ->apply(ContactGroup::query()->withCount('contacts'), fn ($query) => $query->orderBy('name'))
            ->paginate(25)
            ->withQueryString();

        return Inertia::render('contacts/Groups', [
            'groups' => ContactGroupResource::collection($groups),
            'sort' => $request->sort()->toArray(),
        ]);
    }

    public function store(ContactGroupRequest $request): RedirectResponse
    {
        ContactGroup::create($request->validated());

        $this->toast('Group created.');

        return back();
    }

    public function update(ContactGroupRequest $request, ContactGroup $group): RedirectResponse
    {
        $group->update($request->validated());

        $this->toast('Group updated.');

        return back();
    }

    public function destroy(ContactGroup $group): RedirectResponse
    {
        $group->delete();

        $this->toast('Group deleted. Its contacts were kept.');

        return back();
    }
}
