<?php

namespace App\Console\Commands;

use App\Services\Content\ContentPublisher;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('content:publish-due')]
#[Description('Publish approved content versions whose scheduled time has arrived')]
class PublishDueContent extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(ContentPublisher $publisher): int
    {
        $count = $publisher->publishDue();
        $this->info("Published {$count} scheduled version(s).");

        return self::SUCCESS;
    }
}
