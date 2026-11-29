<?php

namespace App\Console\Commands;

use App\Billing\Ledger;
use App\Money\Usd;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('ledger:verify')]
#[Description('Check that every balance equals the sum of its ledger entries')]
final class VerifyLedger extends Command
{
    public function handle(Ledger $ledger): int
    {
        $drift = $ledger->drift();

        if ($drift->isEmpty()) {
            $this->components->info('Every balance matches its ledger.');

            return self::SUCCESS;
        }

        $this->components->error("{$drift->count()} balance(s) differ from their ledger.");
        $this->table(
            ['User', 'Email', 'Balance', 'Ledger sum'],
            $drift->map(fn (object $row): array => [
                $row->id,
                $row->email,
                Usd::nano($row->balance_nano)->toDecimalString(),
                Usd::nano($row->ledger_nano)->toDecimalString(),
            ])->all(),
        );

        return self::FAILURE;
    }
}
