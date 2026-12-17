<?php

namespace App\Http\Requests\Emails;

use App\Actions\Emails\EmailData;
use App\Enums\EmailIntent;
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
                    $validator->errors()->add('recipients', 'Choose at least one contact or group.');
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
            removeAttachmentIds: $this->integers('remove_attachment_ids'),
            attachments: $this->uploadedAttachments(),
        );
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
