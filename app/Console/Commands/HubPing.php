<?php

namespace App\Console\Commands;

use App\Hub\Hub;
use App\Models\HubOutboxEvent;
use Illuminate\Console\Command;

class HubPing extends Command
{
    protected $signature = 'hub:ping {peer? : edu | mchat | vpn (default: every configured peer)}';

    protected $description = 'Send hub.ping to peer systems now and report whether they accepted it';

    public function handle(Hub $hub): int
    {
        $peer = $this->argument('peer');
        $targets = $hub->targets($peer ? [$peer] : null);

        if ($targets === []) {
            $this->error('No configured peer (set HUB_<PEER>_URL and HUB_<PEER>_SECRET).');

            return self::FAILURE;
        }

        $id = $hub->publish('hub.ping', ['from' => config('hub.system')], $targets);
        $ok = true;

        foreach (HubOutboxEvent::where('event_id', $id)->get() as $event) {
            if ($hub->deliver($event)) {
                $this->info("{$event->target}: ok");
            } else {
                $ok = false;
                $this->error("{$event->target}: {$event->fresh()->last_error}");
            }
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
