<?php

namespace App\Actions\Emails;

use App\Enums\DeliveryMode;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;

/**
 * Validated compose-form input.
 */
final readonly class EmailData
{
    /**
     * To recipients, plus CC/BCC for shared emails (ignored when individual).
     *
     * @param  array<int, int>  $contactIds
     * @param  array<int, int>  $groupIds
     * @param  array<int, int>  $ccContactIds
     * @param  array<int, int>  $ccGroupIds
     * @param  array<int, int>  $bccContactIds
     * @param  array<int, int>  $bccGroupIds
     * @param  array<int, int>  $removeAttachmentIds
     * @param  array<int, UploadedFile>  $attachments
     */
    public function __construct(
        public string $subject,
        public string $htmlBody,
        public ?string $fromEmail = null,
        public ?string $fromName = null,
        public ?int $templateId = null,
        public bool $isMarketing = true,
        public bool $trackOpens = true,
        public bool $trackClicks = true,
        public ?string $copyTo = null,
        public ?CarbonImmutable $scheduledAt = null,
        public array $contactIds = [],
        public array $groupIds = [],
        public DeliveryMode $deliveryMode = DeliveryMode::Individual,
        public array $ccContactIds = [],
        public array $ccGroupIds = [],
        public array $bccContactIds = [],
        public array $bccGroupIds = [],
        public array $removeAttachmentIds = [],
        public array $attachments = [],
    ) {}
}
