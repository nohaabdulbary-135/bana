<?php

namespace App\Console\Commands;

use App\Services\StaffAlerts;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Run by the scheduler (routes/console.php). The waiting time comes from «الإعدادات العامة».
 */
#[Signature('bana:remind-pending-orders')]
#[Description('Remind staff about orders still waiting for confirmation')]
class RemindPendingOrders extends Command
{
    public function handle(StaffAlerts $alerts): int
    {
        $this->info('Reminded about '.$alerts->remindPendingOrders().' pending order(s).');

        return self::SUCCESS;
    }
}
