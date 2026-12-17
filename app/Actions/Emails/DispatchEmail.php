<?php

namespace App\Actions\Emails;

use App\Enums\EmailStatus;
use App\Enums\RecipientRole;
use App\Enums\RecipientStatus;
use App\Jobs\SendEmailCopy;
use App\Jobs\SendRecipientEmail;
use App\Jobs\SendSharedEmail;
use App\Models\Contact;
use App\Models\Email;
use App\Models\EmailRecipient;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Resolves the recipients of a draft/scheduled email and queues one send job
 * per recipient, or a single job for a shared (To/CC/BCC) email. Safe against
 * double-dispatch: the email row is locked and its status re-checked inside
 * the transaction.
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

            $this->createRecipients($locked, $this->resolveRecipients($locked));

            $locked->forceFill(['status' => EmailStatus::Sending, 'sent_at' => now()])->save();

            return $locked->recipients()->where('status', RecipientStatus::Pending)->pluck('id');
        });

        if ($pendingIds === null) {
            return false;
        }

        // Dispatched after commit so workers always see the recipient rows.
        if ($email->isShared()) {
            if ($pendingIds->isNotEmpty()) {
                SendSharedEmail::dispatch($email->id);
            }
        } else {
            $pendingIds->each(fn (int $id) => SendRecipientEmail::dispatch($id));
        }

        if (filled($email->copy_to)) {
            SendEmailCopy::dispatch($email->id, $pendingIds->count());
        }

        $email->refresh()->markSentIfComplete();

        return true;
    }

    /**
     * Selected contacts plus members of selected groups, deduplicated, each
     * with its header role. In a shared email a contact chosen for several
     * roles keeps the most visible one (To, then CC, then BCC).
     *
     * @return Collection<int, array{contact: Contact, role: RecipientRole}>
     */
    private function resolveRecipients(Email $email): Collection
    {
        if (! $email->isShared()) {
            return $this->contactsFor($email)
                ->map(fn (Contact $contact) => ['contact' => $contact, 'role' => RecipientRole::To]);
        }

        $resolved = collect();
        $seen = [];

        foreach (RecipientRole::cases() as $role) {
            foreach ($this->contactsFor($email, $role) as $contact) {
                if (! isset($seen[$contact->id])) {
                    $seen[$contact->id] = true;
                    $resolved->push(['contact' => $contact, 'role' => $role]);
                }
            }
        }

        return $resolved;
    }

    /**
     * @return Collection<int, Contact>
     */
    private function contactsFor(Email $email, ?RecipientRole $role = null): Collection
    {
        $contacts = $email->contacts();
        $groups = $email->groups();

        if ($role !== null) {
            $contacts->wherePivot('role', $role->value);
            $groups->wherePivot('role', $role->value);
        }

        $contactIds = $contacts->pluck('contacts.id');
        $groupIds = $groups->pluck('contact_groups.id');

        if ($contactIds->isEmpty() && $groupIds->isEmpty()) {
            return new Collection;
        }

        return Contact::query()
            ->where(fn (Builder $query) => $query
                ->whereKey($contactIds)
                ->orWhereHas('groups', fn (Builder $groups) => $groups->whereKey($groupIds)))
            ->orderBy('id')
            ->get(['id', 'email', 'first_name', 'last_name', 'unsubscribed_at', 'suppressed_at'])
            ->collect();
    }

    /**
     * @param  Collection<int, array{contact: Contact, role: RecipientRole}>  $recipients
     */
    private function createRecipients(Email $email, Collection $recipients): void
    {
        $now = now();

        $recipients
            ->map(fn (array $recipient) => [
                'role' => $recipient['role']->value,
                ...$this->recipientRow($email, $recipient['contact']),
                'created_at' => $now,
                'updated_at' => $now,
            ])
            ->chunk(500)
            ->each(fn (Collection $chunk) => EmailRecipient::query()->insert($chunk->values()->all()));
    }

    /**
     * @return array<string, mixed>
     */
    private function recipientRow(Email $email, Contact $contact): array
    {
        return [
            'email_id' => $email->id,
            'contact_id' => $contact->id,
            'email' => $contact->email,
            'name' => $contact->full_name !== '' ? $contact->full_name : null,
            'token' => EmailRecipient::newToken(),
            // Unsubscribed or suppressed contacts are recorded but never sent to.
            'status' => $contact->canReceiveEmail() ? RecipientStatus::Pending->value : RecipientStatus::Suppressed->value,
        ];
    }
}
