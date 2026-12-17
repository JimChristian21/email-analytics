<?php

namespace App\Http\Requests\Emails;

use App\Actions\Emails\EmailData;
use App\Enums\DeliveryMode;
use App\Enums\EmailIntent;
use App\Models\Contact;
use App\Models\Email;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class EmailRequest extends FormRequest
{
    public const int MAX_ATTACHMENT_KB = 10_240;

    public const int MAX_TOTAL_ATTACHMENT_BYTES = 25 * 1024 * 1024;

    /** Resend accepts at most 50 addresses (To + CC + BCC) on one email. */
    public const int MAX_SHARED_RECIPIENTS = 50;

    /** @var array<int, string> */
    public const array ATTACHMENT_EXTENSIONS = [
        'pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods',
        'txt', 'csv', 'rtf', 'ics', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'zip',
    ];

    /**
     * Only drafts and scheduled emails can be changed.
     */
    public function authorize(): bool
    {
        $email = $this->route('email');

        return ! $email instanceof Email || $email->status->isEditable();
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $extensions = implode(',', self::ATTACHMENT_EXTENSIONS);

        return [
            'intent' => ['required', Rule::enum(EmailIntent::class)],
            'subject' => ['required', 'string', 'max:255', 'not_regex:/[\r\n]/'],
            'html_body' => ['required', 'string', 'max:512000'],
            'from_name' => ['nullable', 'string', 'max:100', 'not_regex:/[\r\n]/'],
            'from_email' => ['nullable', 'email:rfc', 'max:255'],
            'email_template_id' => ['nullable', 'integer', 'exists:email_templates,id'],
            'is_marketing' => ['boolean'],
            'track_opens' => ['boolean'],
            'track_clicks' => ['boolean'],
            'send_copy' => ['boolean'],
            'scheduled_at' => ['exclude_unless:intent,schedule', 'required', 'date', 'after:now'],
            'contact_ids' => ['array', 'max:5000'],
            'contact_ids.*' => ['integer', 'distinct', 'exists:contacts,id'],
            'group_ids' => ['array'],
            'group_ids.*' => ['integer', 'distinct', 'exists:contact_groups,id'],
            'delivery_mode' => ['nullable', Rule::enum(DeliveryMode::class)],
            'cc_contact_ids' => ['array', 'max:'.self::MAX_SHARED_RECIPIENTS],
            'cc_contact_ids.*' => ['integer', 'distinct', 'exists:contacts,id'],
            'cc_group_ids' => ['array'],
            'cc_group_ids.*' => ['integer', 'distinct', 'exists:contact_groups,id'],
            'bcc_contact_ids' => ['array', 'max:'.self::MAX_SHARED_RECIPIENTS],
            'bcc_contact_ids.*' => ['integer', 'distinct', 'exists:contacts,id'],
            'bcc_group_ids' => ['array'],
            'bcc_group_ids.*' => ['integer', 'distinct', 'exists:contact_groups,id'],
            'attachments' => ['array', 'max:10'],
            'attachments.*' => ['file', 'max:'.self::MAX_ATTACHMENT_KB, 'extensions:'.$extensions, 'mimes:'.$extensions],
            'remove_attachment_ids' => ['array'],
            'remove_attachment_ids.*' => ['integer'],
        ];
    }

    /**
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->intent() !== EmailIntent::Draft && empty($this->input('contact_ids')) && empty($this->input('group_ids'))) {
                    $validator->errors()->add('recipients', $this->isShared()
                        ? 'Choose at least one To contact or group.'
                        : 'Choose at least one contact or group.');
                }

                if ($this->isShared()) {
                    $this->validateShared($validator);
                }

                if ($this->totalAttachmentBytes() > self::MAX_TOTAL_ATTACHMENT_BYTES) {
                    $validator->errors()->add('attachments', 'Attachments may not exceed 25 MB in total.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'subject.not_regex' => 'The subject may not contain line breaks.',
            'from_name.not_regex' => 'The sender name may not contain line breaks.',
            'scheduled_at.after' => 'The scheduled time must be in the future.',
        ];
    }

    public function deliveryMode(): DeliveryMode
    {
        return DeliveryMode::tryFrom($this->string('delivery_mode')->toString()) ?? DeliveryMode::Individual;
    }

    public function isShared(): bool
    {
        return $this->deliveryMode() === DeliveryMode::Shared;
    }

    public function intent(): EmailIntent
    {
        return EmailIntent::tryFrom($this->string('intent')->toString()) ?? EmailIntent::Draft;
    }

    public function toData(): EmailData
    {
        $scheduledAt = $this->validated('scheduled_at');

        return new EmailData(
            subject: $this->string('subject')->toString(),
            htmlBody: $this->string('html_body')->toString(),
            fromEmail: $this->filled('from_email') ? $this->string('from_email')->trim()->toString() : null,
            fromName: $this->filled('from_name') ? $this->string('from_name')->trim()->toString() : null,
            templateId: $this->filled('email_template_id') ? $this->integer('email_template_id') : null,
            isMarketing: $this->boolean('is_marketing', true),
            trackOpens: $this->boolean('track_opens', true),
            trackClicks: $this->boolean('track_clicks', true),
            // The copy always goes to the signed-in user, never to an address from the form.
            copyTo: $this->boolean('send_copy') ? $this->user()?->email : null,
            scheduledAt: is_string($scheduledAt) ? CarbonImmutable::parse($scheduledAt) : null,
            contactIds: $this->integers('contact_ids'),
            groupIds: $this->integers('group_ids'),
            deliveryMode: $this->deliveryMode(),
            ccContactIds: $this->integers('cc_contact_ids'),
            ccGroupIds: $this->integers('cc_group_ids'),
            bccContactIds: $this->integers('bcc_contact_ids'),
            bccGroupIds: $this->integers('bcc_group_ids'),
            removeAttachmentIds: $this->integers('remove_attachment_ids'),
            attachments: $this->uploadedAttachments(),
        );
    }

    /**
     * A shared email is one message: files can't be tracked downloads for a
     * single recipient, and the provider caps the number of addresses.
     */
    private function validateShared(Validator $validator): void
    {
        if ($this->uploadedAttachments() !== [] || $this->keptAttachmentCount() > 0) {
            $validator->errors()->add('attachments', 'Emails where recipients see each other cannot have attachments. Link a document from the Documents library instead.');
        }

        $contactIds = [...$this->integers('contact_ids'), ...$this->integers('cc_contact_ids'), ...$this->integers('bcc_contact_ids')];
        $groupIds = [...$this->integers('group_ids'), ...$this->integers('cc_group_ids'), ...$this->integers('bcc_group_ids')];

        if ($contactIds === [] && $groupIds === []) {
            return;
        }

        $total = Contact::query()
            ->where(fn ($query) => $query
                ->whereKey($contactIds)
                ->orWhereHas('groups', fn ($groups) => $groups->whereKey($groupIds)))
            ->count();

        if ($total > self::MAX_SHARED_RECIPIENTS) {
            $validator->errors()->add('recipients', 'An email where recipients see each other can have at most '.self::MAX_SHARED_RECIPIENTS." addresses in To, CC and BCC together ({$total} selected).");
        }
    }

    private function keptAttachmentCount(): int
    {
        $email = $this->route('email');

        return $email instanceof Email
            ? $email->attachments()->whereKeyNot((array) $this->input('remove_attachment_ids', []))->count()
            : 0;
    }

    /**
     * @return array<int, UploadedFile>
     */
    private function uploadedAttachments(): array
    {
        $files = $this->file('attachments');

        return is_array($files) ? array_values($files) : [];
    }

    /**
     * @return array<int, int>
     */
    private function integers(string $key): array
    {
        return array_values(array_map(intval(...), (array) $this->input($key, [])));
    }

    private function totalAttachmentBytes(): int
    {
        $new = array_sum(array_map(fn (UploadedFile $file): int => (int) $file->getSize(), $this->uploadedAttachments()));

        $email = $this->route('email');
        $existing = $email instanceof Email
            ? (int) $email->attachments()->whereKeyNot((array) $this->input('remove_attachment_ids', []))->sum('size')
            : 0;

        return $new + $existing;
    }
}
