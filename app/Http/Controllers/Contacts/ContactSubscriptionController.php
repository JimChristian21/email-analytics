<?php

namespace App\Http\Controllers\Contacts;

use App\Enums\SubscriptionAction;
use App\Enums\SuppressionReason;
use App\Http\Controllers\Controller;
use App\Http\Requests\Contacts\ContactSubscriptionRequest;
use App\Models\Contact;
use Illuminate\Http\RedirectResponse;

class ContactSubscriptionController extends Controller
{
    public function __invoke(ContactSubscriptionRequest $request, Contact $contact): RedirectResponse
    {
        match ($request->action()) {
            SubscriptionAction::Unsubscribe => $contact->unsubscribe(),
            SubscriptionAction::Resubscribe => $contact->resubscribe(),
            SubscriptionAction::Suppress => $contact->suppress(SuppressionReason::Manual),
            SubscriptionAction::Unsuppress => $contact->unsuppress(),
        };

        $this->toast('Subscription status updated.');

        return back();
    }
}
