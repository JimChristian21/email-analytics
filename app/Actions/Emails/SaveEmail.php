<?php

namespace App\Actions\Emails;

use App\Enums\EmailIntent;
use App\Enums\EmailStatus;
use App\Models\Email;
use App\Models\EmailAttachment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Creates or updates an editable email (draft or scheduled) including its
 * selected recipients and attachments.
 */
class SaveEmail
{
    public function handle(?Email $email, EmailIntent $intent, EmailData $data): Email
    {
        return DB::transaction(function () use ($email, $intent, $data): Email {
            $email ??= new Email;

            $email->fill([
                'email_template_id' => $data->templateId,
                'subject' => $data->subject,
                'html_body' => $data->htmlBody,
                // A name without an address would never be used.
                'from_email' => $data->fromEmail,
                'from_name' => $data->fromEmail !== null ? $data->fromName : null,
                'is_marketing' => $data->isMarketing,
                'track_opens' => $data->trackOpens,
                'track_clicks' => $data->trackClicks,
                'copy_to' => $data->copyTo,
                'scheduled_at' => $intent === EmailIntent::Schedule ? $data->scheduledAt : null,
            ]);
            $email->status = $intent === EmailIntent::Schedule ? EmailStatus::Scheduled : EmailStatus::Draft;
            $email->save();

            $email->contacts()->sync($data->contactIds);
            $email->groups()->sync($data->groupIds);

            $this->removeAttachments($email, $data->removeAttachmentIds);
            $this->storeAttachments($email, $data->attachments);

            return $email;
        });
    }

    /**
     * @param  array<int, int>  $ids
     */
    private function removeAttachments(Email $email, array $ids): void
    {
        if ($ids !== []) {
            // Deleted one by one so the model event removes the stored file.
            $email->attachments()->whereKey($ids)->get()->each->delete();
        }
    }

    /**
     * @param  array<int, UploadedFile>  $files
     */
    private function storeAttachments(Email $email, array $files): void
    {
        foreach ($files as $file) {
            $path = $file->store('attachments/'.$email->id, EmailAttachment::DISK);

            if ($path === false) {
                throw new \RuntimeException('The attachment could not be stored.');
            }

            $email->attachments()->create([
                'path' => $path,
                'original_name' => mb_substr(basename($file->getClientOriginalName()), 0, 255),
                'mime_type' => (string) $file->getMimeType(),
                'size' => (int) $file->getSize(),
            ]);
        }
    }
}
