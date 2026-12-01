<?php

namespace App\Http\Controllers\Emails;

use App\Enums\EmailStatus;
use App\Http\Controllers\Controller;
use App\Models\Email;
use Illuminate\Http\RedirectResponse;

class CancelScheduledEmailController extends Controller
{
    public function __invoke(Email $email): RedirectResponse
    {
        // Conditional update: loses gracefully if the scheduler already picked it up.
        $cancelled = Email::query()
            ->whereKey($email->id)
            ->where('status', EmailStatus::Scheduled)
            ->update(['status' => EmailStatus::Draft, 'scheduled_at' => null]);

        $cancelled
            ? $this->toast('Schedule cancelled. The email is a draft again.')
            : $this->toast('This email is no longer scheduled.', 'warning');

        return to_route('emails.show', $email);
    }
}
