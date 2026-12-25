<?php

namespace App\Console\Commands;

use App\Services\OnlinePayments;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Run by the scheduler (routes/console.php).
 */
#[Signature('bana:check-payments')]
#[Description('Ask the payment provider about online payments that were never confirmed')]
class CheckPayments extends Command
{
    public function handle(OnlinePayments $payments): int
    {
        $this->info('Checked '.$payments->checkOpen().' open payment(s).');

        return self::SUCCESS;
    }
}
