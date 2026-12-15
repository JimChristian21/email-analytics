<?php

namespace App\Actions\Contacts;

use App\Models\Contact;
use App\Models\ContactGroup;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use SplFileObject;

/**
 * @phpstan-type ContactRow array{email: string, first_name: string|null, last_name: string|null, company: string|null}
 *
 * Imports contacts from a CSV file with a header row. Recognised columns:
 * email (required), first_name, last_name, company.
 */
class ImportContacts
{
    public const int MAX_ROWS = 10_000;

    private const array COLUMNS = ['email', 'first_name', 'last_name', 'company'];

    private const array LIMITS = ['first_name' => 100, 'last_name' => 100, 'company' => 150];

    private const array ALIASES = [
        'e-mail' => 'email', 'email_address' => 'email', 'e-mail_address' => 'email',
        'firstname' => 'first_name', 'first' => 'first_name', 'given_name' => 'first_name',
        'lastname' => 'last_name', 'last' => 'last_name', 'surname' => 'last_name', 'family_name' => 'last_name',
        'organization' => 'company', 'organisation' => 'company', 'company_name' => 'company',
    ];

    /**
     * $newGroupName creates a group in the same transaction, so a rejected
     * or failed import never leaves an empty group behind.
     */
    public function handle(
        string $path,
        ?ContactGroup $group = null,
        bool $updateExisting = false,
        ?string $newGroupName = null,
    ): ContactImportResult {
        [$rows, $invalid, $duplicates] = $this->parse($path);

        return DB::transaction(function () use ($rows, $group, $updateExisting, $newGroupName, $invalid, $duplicates): ContactImportResult {
            $created = $updated = $skipped = 0;

            if ($group === null && filled($newGroupName)) {
                $group = ContactGroup::query()->create(['name' => $newGroupName]);
            }

            foreach ($rows->chunk(500) as $chunk) {
                /** @var Collection<string, Contact> $existing */
                $existing = Contact::query()->whereIn('email', $chunk->keys())->get()->keyBy('email');
                $now = now();

                $new = $chunk->reject(fn (array $row, string $email) => $existing->has($email))
                    ->map(fn (array $row) => [...$row, 'created_at' => $now, 'updated_at' => $now])
                    ->values();

                if ($new->isNotEmpty()) {
                    Contact::query()->insert($new->all());
                    $created += $new->count();
                }

                if ($updateExisting) {
                    $updated += $this->updateExisting($chunk, $existing);
                } else {
                    $skipped += $chunk->count() - $new->count();
                }

                if ($group !== null) {
                    $this->attachToGroup($group, $chunk->keys()->all());
                }
            }

            return new ContactImportResult($created, $updated, $skipped, $invalid, $duplicates, $group?->name);
        });
    }

    /**
     * @return array{0: Collection<string, ContactRow>, 1: int, 2: int}
     */
    private function parse(string $path): array
    {
        $file = new SplFileObject($path);
        $file->setFlags(SplFileObject::READ_CSV | SplFileObject::SKIP_EMPTY | SplFileObject::READ_AHEAD | SplFileObject::DROP_NEW_LINE);

        $header = null;
        $rows = [];
        $invalid = $duplicates = 0;

        foreach ($file as $line) {
            if (! is_array($line) || $line === [null]) {
                continue;
            }

            if ($header === null) {
                $header = $this->normaliseHeader($line);

                continue;
            }

            if (count($rows) + $invalid + $duplicates >= self::MAX_ROWS) {
                throw ValidationException::withMessages(['file' => 'The file may not contain more than '.self::MAX_ROWS.' rows.']);
            }

            $row = $this->mapRow($header, $line);

            if ($row === null) {
                $invalid++;

                continue;
            }

            if (isset($rows[$row['email']])) {
                $duplicates++;

                continue;
            }

            $rows[$row['email']] = $row;
        }

        return [new Collection($rows), $invalid, $duplicates];
    }

    /**
     * @param  array<int, string|null>  $line
     * @return array<int, string>
     */
    private function normaliseHeader(array $line): array
    {
        $header = array_map(function (?string $column): string {
            $column = str_replace("\u{FEFF}", '', (string) $column);
            $column = str_replace(' ', '_', strtolower(trim($column)));

            return self::ALIASES[$column] ?? $column;
        }, $line);

        if (! in_array('email', $header, true)) {
            throw ValidationException::withMessages(['file' => 'The CSV must have a header row with an "email" column.']);
        }

        return $header;
    }

    /**
     * @param  array<int, string>  $header
     * @param  array<int, string|null>  $line
     * @return ContactRow|null
     */
    private function mapRow(array $header, array $line): ?array
    {
        $values = [];

        foreach ($header as $index => $column) {
            if (in_array($column, self::COLUMNS, true)) {
                $value = trim($line[$index] ?? '');
                $values[$column] = $value === '' ? null : mb_substr($value, 0, self::LIMITS[$column] ?? 255);
            }
        }

        $email = mb_strtolower($values['email'] ?? '');

        if (mb_strlen($email) > 255 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }

        return [
            'email' => $email,
            'first_name' => $values['first_name'] ?? null,
            'last_name' => $values['last_name'] ?? null,
            'company' => $values['company'] ?? null,
        ];
    }

    /**
     * Updates existing contacts, keeping stored values where the CSV cell is empty.
     *
     * @param  Collection<string, ContactRow>  $chunk
     * @param  Collection<string, Contact>  $existing
     */
    private function updateExisting(Collection $chunk, Collection $existing): int
    {
        $updated = 0;

        foreach ($existing as $email => $contact) {
            $row = $chunk->get($email, []);

            $contact->fill(array_filter(
                ['first_name' => $row['first_name'] ?? null, 'last_name' => $row['last_name'] ?? null, 'company' => $row['company'] ?? null],
                fn (?string $value): bool => $value !== null,
            ));

            if ($contact->isDirty()) {
                $contact->save();
                $updated++;
            }
        }

        return $updated;
    }

    /**
     * @param  array<int, string>  $emails
     */
    private function attachToGroup(ContactGroup $group, array $emails): void
    {
        $ids = Contact::query()->whereIn('email', $emails)->pluck('id');

        DB::table('contact_contact_group')->insertOrIgnore(
            $ids->map(fn (int $id) => ['contact_id' => $id, 'contact_group_id' => $group->id])->all(),
        );
    }
}
