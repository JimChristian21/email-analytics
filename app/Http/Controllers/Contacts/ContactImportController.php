<?php

namespace App\Http\Controllers\Contacts;

use App\Actions\Contacts\ImportContacts;
use App\Http\Controllers\Controller;
use App\Http\Requests\Contacts\ContactImportRequest;
use App\Models\ContactGroup;
use Illuminate\Http\RedirectResponse;

class ContactImportController extends Controller
{
    public function __invoke(ContactImportRequest $request, ImportContacts $import): RedirectResponse
    {
        $group = $request->filled('group_id') ? ContactGroup::query()->find($request->integer('group_id')) : null;

        $result = $import->handle(
            (string) $request->file('file')?->getRealPath(),
            $group,
            $request->boolean('update_existing'),
            $request->filled('new_group_name') ? $request->string('new_group_name')->toString() : null,
        );

        $this->toast($result->summary());

        return to_route('contacts.index');
    }
}
