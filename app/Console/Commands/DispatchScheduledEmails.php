<?php

namespace App\Console\Commands;

use App\Actions\Emails\DispatchEmail;
use App\Enums\EmailStatus;
use App\Models\Email;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('emails:dispatch-scheduled')]
#[Description('Queue scheduled emails whose send time has passed')]
class DispatchScheduledEmails extends Command
{
    public function handle(DispatchEmail $dispatch): int
    {
        $count = 0;

        Email::query()
            ->where('status', EmailStatus::Scheduled)
            ->where('scheduled_at', '<=', now())
            ->orderBy('scheduled_at')
            ->each(function (Email $email) use ($dispatch, &$count): void {
                if ($dispatch->handle($email)) {
                    $count++;
                }
            });

        $this->components->info("Dispatched {$count} scheduled email(s).");

        return self::SUCCESS;
    }
}
