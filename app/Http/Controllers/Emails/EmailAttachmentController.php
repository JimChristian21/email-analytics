<?php

namespace App\Http\Controllers\Emails;

use App\Http\Controllers\Controller;
use App\Models\Email;
use App\Models\EmailAttachment;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EmailAttachmentController extends Controller
{
    public function __invoke(Email $email, EmailAttachment $attachment): StreamedResponse
    {
        return Storage::disk(EmailAttachment::DISK)->download($attachment->path, $attachment->original_name);
    }
}
