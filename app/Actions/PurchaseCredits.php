<?php

namespace App\Actions;

use App\Billing\IdempotencyKeyReused;
use App\Billing\Ledger;
use App\Enums\CreditPack;
use App\Models\LedgerEntry;
use App\Models\User;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Buy credits. There is no payment provider: the brief asks for a fake button, so a pack is simply granted.
 */
final readonly class PurchaseCredits
{
    public function __construct(private Ledger $ledger) {}

    /**
     * @param  string  $token  the form's one-time UUID, so a double click or a retried request buys once
     *
     * @throws IdempotencyKeyReused
     */
    public function handle(User $user, CreditPack $pack, string $token): LedgerEntry
    {
        if (! Str::isUuid($token)) {
            throw new InvalidArgumentException('The purchase token must be a UUID.');
        }

        return $this->ledger->purchase($user, $pack->amount(), $token);
    }
}
