<?php

namespace App\Console\Commands;

use App\Enums\PaymentStatus;
use App\Models\PaymentAttempt;
use App\Services\Payments\PaymentService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('payments:reconcile')]
#[Description('Reconcile pending payment attempts with the gateway and expire abandoned ones')]
class ReconcilePayments extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(PaymentService $payments): int
    {
        $attempts = PaymentAttempt::query()
            ->whereIn('status', [PaymentStatus::Created, PaymentStatus::Pending])
            ->where('created_at', '<', now()->subMinutes(2))
            ->get();

        foreach ($attempts as $attempt) {
            $payments->reconcile($attempt);
        }

        $this->info("Reconciled {$attempts->count()} attempt(s).");

        return self::SUCCESS;
    }
}
