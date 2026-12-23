<?php

namespace App\Console\Commands;

use App\Hub\Hub;
use Illuminate\Console\Command;

class HubDeliver extends Command
{
    protected $signature = 'hub:deliver {--limit=50}';

    protected $description = 'Send due hub events to EDU / MChat / VPN (retries with backoff)';

    public function handle(Hub $hub): int
    {
        $result = $hub->deliverDue((int) $this->option('limit'));
        $this->info("delivered {$result['delivered']}, failed {$result['failed']}");

        return self::SUCCESS;
    }
}
