<?php

namespace App\Console\Commands;

use App\Services\AccountDeleter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Run by the scheduler (routes/console.php).
 */
#[Signature('bana:finish-account-deletions')]
#[Description('Delete the accounts whose owners asked for it while an order was open, once no order is open')]
class FinishAccountDeletions extends Command
{
    public function handle(AccountDeleter $deleter): int
    {
        $this->info('Deleted '.$deleter->finishRequested().' account(s).');

        return self::SUCCESS;
    }
}
