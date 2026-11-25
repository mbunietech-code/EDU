<?php

namespace App\Console\Commands;

use App\Services\Ai\MessageTriage;
use Illuminate\Console\Command;

/** DeepSeek reads new customer messages and texts the admins about urgent ones (see MessageTriage). */
class AiTriageCommand extends Command
{
    protected $signature = 'ai:triage';

    protected $description = 'Let DeepSeek triage new customer messages and SMS the admins about urgent ones';

    public function handle(MessageTriage $triage): int
    {
        $r = $triage->run();
        $this->info("Triage: {$r['status']} · checked {$r['checked']} · urgent {$r['urgent']} · SMS {$r['sms']}");

        return self::SUCCESS;
    }
}
