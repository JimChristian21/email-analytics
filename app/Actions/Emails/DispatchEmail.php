<?php

namespace App\Actions\Emails;

use App\Enums\EmailStatus;
use App\Enums\RecipientStatus;
use App\Jobs\SendEmailCopy;
use App\Jobs\SendRecipientEmail;
use App\Models\Contact;
use App\Models\Email;
use App\Models\EmailRecipient;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Resolves the recipients of a draft/scheduled email and queues one send job
 * per recipient. Safe against double-dispatch: the email row is locked and
 * its status re-checked inside the transaction.
 */
class DispatchEmail
{
    /**
     * @return bool false when the email was already dispatched by another process
     */
    public function handle(Email $email): bool
    {
        /** @var Collection<int, int>|null $pendingIds */
        $pendingIds = DB::transaction(function () use ($email): ?Collection {
            $locked = Email::query()->lockForUpdate()->find($email->id);

            if ($locked === null || ! $locked->status->isEditable()) {
                return null;
            }

            $this->createRecipients($locked, $this->resolveContacts($locked));

            $locked->forceFill(['status' => EmailStatus::Sending, 'sent_at' => now()])->save();

            return $locked->recipients()->where('status', RecipientStatus::Pending)->pluck('id');
        });

        if ($pendingIds === null) {
            return false;
        }

        // Dispatched after commit so workers always see the recipient rows.
        $pendingIds->each(fn (int $id) => SendRecipientEmail::dispatch($id));

        if (filled($email->copy_to)) {
            SendEmailCopy::dispatch($email->id, $pendingIds->count());
        }

        $email->refresh()->markSentIfComplete();

        return true;
    }

    /**
     * Selected contacts plus members of selected groups, deduplicated.
     *
     * @return Collection<int, Contact>
     */
    private function resolveContacts(Email $email): Collection
    {
        $contactIds = $email->contacts()->pluck('contacts.id');
        $groupIds = $email->groups()->pluck('contact_groups.id');

        return Contact::query()
            ->where(fn (Builder $query) => $query
                ->whereKey($contactIds)
                ->orWhereHas('groups', fn (Builder $groups) => $groups->whereKey($groupIds)))
            ->get(['id', 'email', 'first_name', 'last_name', 'unsubscribed_at', 'suppressed_at']);
    }

    /**
     * @param  Collection<int, Contact>  $contacts
     */
    private function createRecipients(Email $email, Collection $contacts): void
    {
        $now = now();

        $contacts
            ->map(fn (Contact $contact) => [
                'email_id' => $email->id,
                'contact_id' => $contact->id,
                'email' => $contact->email,
                'name' => $contact->full_name !== '' ? $contact->full_name : null,
                'token' => EmailRecipient::newToken(),
                // Unsubscribed or suppressed contacts are recorded but never sent to.
                'status' => $contact->canReceiveEmail() ? RecipientStatus::Pending->value : RecipientStatus::Suppressed->value,
                'created_at' => $now,
                'updated_at' => $now,
            ])
            ->chunk(500)
            ->each(fn (Collection $chunk) => EmailRecipient::query()->insert($chunk->values()->all()));
    }
}
