<?php

namespace App\Console\Commands;

use App\Services\BulkEmailSender;
use Illuminate\Console\Command;

class BulkMailSendCommand extends Command
{
    protected $signature = 'bulkmail:send';

    protected $description = 'Send the next few emails of the running bulk campaigns';

    public function handle(BulkEmailSender $sender): int
    {
        $sent = $sender->tick(max(1, (int) config('bulkmail.per_minute', 2)));
        $this->info("Sent {$sent}.");

        return self::SUCCESS;
    }
}
