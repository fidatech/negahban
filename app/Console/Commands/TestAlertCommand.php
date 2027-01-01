<?php

namespace App\Console\Commands;

use App\Services\Alerts\AlertService;
use Illuminate\Console\Command;

class TestAlertCommand extends Command
{
    protected $signature = 'negahban:test-alert';

    protected $description = 'Send a test Telegram alert to confirm alerting is wired up';

    public function handle(AlertService $alerts): int
    {
        $result = $alerts->sendTest();
        $this->info($result);

        return str_contains($result, 'successfully') ? self::SUCCESS : self::FAILURE;
    }
}
