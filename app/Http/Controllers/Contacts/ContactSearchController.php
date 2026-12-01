<?php

namespace App\Http\Controllers\Contacts;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Lightweight lookup used by the recipient picker.
 */
class ContactSearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $validated = $request->validate(['q' => ['nullable', 'string', 'max:100']]);

        $contacts = Contact::query()
            ->search($validated['q'] ?? null)
            ->orderBy('email')
            ->limit(20)
            ->get(['id', 'email', 'first_name', 'last_name', 'unsubscribed_at', 'suppressed_at']);

        return response()->json($contacts->map(fn (Contact $contact) => [
            'id' => $contact->id,
            'email' => $contact->email,
            'full_name' => $contact->full_name,
            'can_receive' => $contact->canReceiveEmail(),
        ]));
    }
}
