<?php

namespace App\Actions\Contacts;

final readonly class ContactImportResult
{
    public function __construct(
        public int $created = 0,
        public int $updated = 0,
        public int $skippedExisting = 0,
        public int $invalid = 0,
        public int $duplicates = 0,
        public ?string $groupName = null,
        public int $groupsCreated = 0,
    ) {}

    public function summary(): string
    {
        $summary = sprintf(
            'Import finished: %d created, %d updated, %d existing skipped, %d invalid, %d duplicate rows.',
            $this->created, $this->updated, $this->skippedExisting, $this->invalid, $this->duplicates,
        );

        if ($this->groupName !== null) {
            $summary .= ' Added to group "'.$this->groupName.'".';
        }

        if ($this->groupsCreated > 0) {
            $summary .= ' '.$this->groupsCreated.' new '.($this->groupsCreated === 1 ? 'group' : 'groups').' created from the file.';
        }

        return $summary;
    }
}
