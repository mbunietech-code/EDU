<?php

namespace App\Hub\Handlers;

use App\Models\HubInboxEvent;

/** `hub.ping` — connectivity check; receiving it is the whole point. */
class PingHandler
{
    public function __invoke(HubInboxEvent $event): void
    {
        //
    }
}
