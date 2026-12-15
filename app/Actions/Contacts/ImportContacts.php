<?php

namespace App\Actions\Contacts;

use App\Models\Contact;
use App\Models\ContactGroup;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use SplFileObject;

/**
 * @phpstan-type ContactRow array{email: string, first_name: string|null, last_name: string|null, company: string|null, groups: list<string>}
 *
 * Imports contacts from a CSV file with a header row. Recognised columns:
 * email (required), first_name, last_name, company, groups.
 *
 * "groups" holds one or more group names separated by ";" (the format the
 * export writes). Missing groups are created; membership is only ever
 * added, never removed.
 */
class ImportContacts
{
    public const int MAX_ROWS = 10_000;

    private const array COLUMNS = ['email', 'first_name', 'last_name', 'company'];

    private const array LIMITS = ['first_name' => 100, 'last_name' => 100, 'company' => 150];

    /** Matches ContactGroupRequest's name rule. */
    private const int GROUP_NAME_MAX = 100;

    private const array ALIASES = [
        'e-mail' => 'email', 'email_address' => 'email', 'e-mail_address' => 'email',
        'firstname' => 'first_name', 'first' => 'first_name', 'given_name' => 'first_name',
        'lastname' => 'last_name', 'last' => 'last_name', 'surname' => 'last_name', 'family_name' => 'last_name',
        'organization' => 'company', 'organisation' => 'company', 'company_name' => 'company',
        'group' => 'groups', 'group_name' => 'groups', 'group_names' => 'groups',
        'contact_group' => 'groups', 'contact_groups' => 'groups', 'list' => 'groups', 'lists' => 'groups',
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

            [$fileGroups, $groupsCreated] = $this->resolveFileGroups($rows);

            foreach ($rows->chunk(500) as $chunk) {
                /** @var Collection<string, Contact> $existing */
                $existing = Contact::query()->whereIn('email', $chunk->keys())->get()->keyBy('email');
                $now = now();

                $new = $chunk->reject(fn (array $row, string $email) => $existing->has($email))
                    ->map(fn (array $row) => [
                        'email' => $row['email'],
                        'first_name' => $row['first_name'],
                        'last_name' => $row['last_name'],
                        'company' => $row['company'],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ])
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

                $this->attachToGroups($chunk, $group, $fileGroups);
            }

            return new ContactImportResult($created, $updated, $skipped, $invalid, $duplicates, $group?->name, $groupsCreated);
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
        $groups = [];

        foreach ($header as $index => $column) {
            if ($column === 'groups') {
                $groups = [...$groups, ...$this->splitGroups((string) ($line[$index] ?? ''))];

                continue;
            }

            if (in_array($column, self::COLUMNS, true)) {
                $value = trim($line[$index] ?? '');
                $values[$column] = $value === '' ? null : mb_substr($value, 0, self::LIMITS[$column] ?? 255);
            }
        }

        $email = mb_strtolower($values['email'] ?? '');

        if (mb_strlen($email) > 255 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return null;
        }

        foreach ($groups as $name) {
            if (mb_strlen($name) > self::GROUP_NAME_MAX) {
                return null;
            }
        }

        return [
            'email' => $email,
            'first_name' => $values['first_name'] ?? null,
            'last_name' => $values['last_name'] ?? null,
            'company' => $values['company'] ?? null,
            'groups' => array_values(array_unique($groups)),
        ];
    }

    /**
     * Splits "Customers; VIP" into names, ignoring blanks and repeats
     * (case-insensitive). Undoes the export's formula guard ("'=Leads").
     *
     * @return list<string>
     */
    private function splitGroups(string $cell): array
    {
        $names = [];

        foreach (preg_split('/[;|]/', $cell) ?: [] as $name) {
            $name = trim((string) preg_replace('/\s+/u', ' ', $name));

            if (preg_match("/^'[=+\-@]/", $name) === 1) {
                $name = substr($name, 1);
            }

            if ($name !== '') {
                $names[mb_strtolower($name)] ??= $name;
            }
        }

        return array_values($names);
    }

    /**
     * Finds or creates every group named in the file. Names match existing
     * groups case-insensitively, so "customers" joins "Customers".
     *
     * @param  Collection<string, ContactRow>  $rows
     * @return array{0: array<string, int>, 1: int} group id by lower-cased name, number created
     */
    private function resolveFileGroups(Collection $rows): array
    {
        /** @var array<string, string> $wanted */
        $wanted = [];

        foreach ($rows as $row) {
            foreach ($row['groups'] as $name) {
                $wanted[mb_strtolower($name)] ??= $name;
            }
        }

        if ($wanted === []) {
            return [[], 0];
        }

        $ids = ContactGroup::query()->get(['id', 'name'])
            ->mapWithKeys(fn (ContactGroup $group) => [mb_strtolower($group->name) => $group->id])
            ->all();

        $created = 0;

        foreach ($wanted as $key => $name) {
            if (! isset($ids[$key])) {
                $ids[$key] = ContactGroup::query()->create(['name' => $name])->id;
                $created++;
            }
        }

        return [array_intersect_key($ids, $wanted), $created];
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
     * Adds each contact in the chunk to the group chosen in the dialog and
     * to the groups named on its own row. Existing memberships are kept.
     *
     * @param  Collection<string, ContactRow>  $chunk
     * @param  array<string, int>  $fileGroups
     */
    private function attachToGroups(Collection $chunk, ?ContactGroup $group, array $fileGroups): void
    {
        if ($group === null && $fileGroups === []) {
            return;
        }

        $ids = Contact::query()->whereIn('email', $chunk->keys())->pluck('id', 'email');
        $pivot = [];

        foreach ($chunk as $email => $row) {
            $contactId = $ids[$email] ?? null;

            if ($contactId === null) {
                continue;
            }

            $groupIds = array_map(fn (string $name): int => $fileGroups[mb_strtolower($name)], $row['groups']);

            if ($group !== null) {
                $groupIds[] = $group->id;
            }

            foreach (array_unique($groupIds) as $groupId) {
                $pivot[] = ['contact_id' => $contactId, 'contact_group_id' => $groupId];
            }
        }

        if ($pivot !== []) {
            DB::table('contact_contact_group')->insertOrIgnore($pivot);
        }
    }
}
