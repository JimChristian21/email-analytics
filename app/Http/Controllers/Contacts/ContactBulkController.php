<?php

namespace App\Http\Controllers\Contacts;

use App\Enums\ContactBulkAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Contacts\ContactBulkRequest;
use App\Models\Contact;
use App\Models\ContactGroup;
use Illuminate\Http\RedirectResponse;

class ContactBulkController extends Controller
{
    public function __invoke(ContactBulkRequest $request): RedirectResponse
    {
        $ids = $request->ids();

        $message = match ($request->action()) {
            ContactBulkAction::Delete => sprintf('%d contact(s) deleted.', Contact::query()->whereKey($ids)->delete()),
            ContactBulkAction::AddToGroup => $this->addToGroup($this->group($request), $ids),
            ContactBulkAction::RemoveFromGroup => sprintf(
                '%d contact(s) removed from group.',
                $this->group($request)->contacts()->detach($ids),
            ),
        };

        $this->toast($message);

        return back();
    }

    /**
     * @param  array<int, int>  $ids
     */
    private function addToGroup(ContactGroup $group, array $ids): string
    {
        // Only attach ids that exist, so stale selections can't break the FK.
        $existing = Contact::query()->whereKey($ids)->pluck('id');
        $changes = $group->contacts()->syncWithoutDetaching($existing);

        return sprintf('%d contact(s) added to "%s".', count($changes['attached']), $group->name);
    }

    private function group(ContactBulkRequest $request): ContactGroup
    {
        return ContactGroup::query()->findOrFail($request->integer('group_id'));
    }
}
