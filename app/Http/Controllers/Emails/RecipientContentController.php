<?php

namespace App\Http\Controllers\Emails;

use App\Http\Controllers\Controller;
use App\Http\Responses\SandboxedHtmlResponse;
use App\Models\Email;
use App\Models\EmailRecipient;

/**
 * Serves the exact personalised content stored at send time (without the
 * tracking pixel, so viewing it never records an open).
 */
class RecipientContentController extends Controller
{
    public function __invoke(Email $email, EmailRecipient $recipient): SandboxedHtmlResponse
    {
        abort_if($recipient->rendered_html === null, 404);

        return new SandboxedHtmlResponse($recipient->rendered_html);
    }
}
