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
    ) {}

    public function summary(): string
    {
        return sprintf(
            'Import finished: %d created, %d updated, %d existing skipped, %d invalid, %d duplicate rows.',
            $this->created, $this->updated, $this->skippedExisting, $this->invalid, $this->duplicates,
        );
    }
}
