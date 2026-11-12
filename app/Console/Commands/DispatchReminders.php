<?php

namespace App\Console\Commands;

use App\Services\Reminders\ReminderDispatcher;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('reminders:dispatch')]
#[Description('Send consented festival, family date and daily Panchangam reminders due today (IST), once per subscription per day')]
class DispatchReminders extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(ReminderDispatcher $dispatcher): int
    {
        $result = $dispatcher->dispatch();

        $this->info("Queued {$result['sent']} reminder(s); {$result['skipped']} not due today.");

        return self::SUCCESS;
    }
}
