<?php

namespace App\Billing;

use App\Accounts\AccountClosed;
use App\Enums\LedgerEntryType;
use App\Models\Generation;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Money\Usd;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use LogicException;

/**
 * The only writer of ledger_entries and users.balance_nano. Every method inserts its entries and moves the
 * balance by the same amount in one transaction, so the balance always equals the sum of the entries.
 *
 * The balance moves with a single relative UPDATE (balance = balance + delta), never read-modify-write in PHP,
 * so concurrent writers can't overwrite each other. A hold adds "WHERE balance >= hold" to that UPDATE: Postgres
 * re-checks the condition on the latest row after waiting for any other writer, so two submissions racing for
 * the same credit can't both pass.
 */
final class Ledger
{
    /**
     * Adds bought credit. Replaying the same key returns the original entry and adds nothing.
     *
     * @throws IdempotencyKeyReused when the key was used by another user or for another amount
     */
    public function purchase(User $user, Usd $amount, string $idempotencyKey): LedgerEntry
    {
        if (! $amount->greaterThan(Usd::zero())) {
            throw new InvalidArgumentException('A purchase must be a positive amount.');
        }

        $existing = LedgerEntry::query()->where('idempotency_key', $idempotencyKey)->first();

        if ($existing !== null) {
            return $this->replayedPurchase($existing, $user, $amount);
        }

        try {
            return DB::transaction(function () use ($user, $amount, $idempotencyKey): LedgerEntry {
                $entry = $this->record($user->id, null, LedgerEntryType::Purchase, $amount->nano, $idempotencyKey);
                $this->moveBalance($user->id, $amount->nano);

                return $entry;
            });
        } catch (UniqueConstraintViolationException $e) {
            // A double click raced us past the lookup above; the winner's entry is the purchase.
            $existing = LedgerEntry::query()->where('idempotency_key', $idempotencyKey)->first()
                ?? throw $e;

            return $this->replayedPurchase($existing, $user, $amount);
        }
    }

    /**
     * Reserves the generation's hold_nano (the estimate's maximum) from its owner's balance.
     *
     * @throws InsufficientCredits when the balance doesn't cover the hold; nothing is written
     * @throws AccountClosed when the owner deleted their account while this request was running
     */
    public function hold(Generation $generation): void
    {
        DB::transaction(function () use ($generation): void {
            $affordable = DB::table('users')
                ->where('id', $generation->user_id)
                ->whereNull('anonymised_at')
                ->where('balance_nano', '>=', $generation->hold_nano)
                ->decrement('balance_nano', $generation->hold_nano);

            if ($affordable === 0 && DB::table('users')->where('id', $generation->user_id)->whereNotNull('anonymised_at')->exists()) {
                throw new AccountClosed;
            }

            if ($affordable === 0) {
                throw new InsufficientCredits(Usd::nano($generation->hold_nano), $this->balanceOf($generation->user_id));
            }

            $this->record($generation->user_id, $generation->id, LedgerEntryType::Hold, -$generation->hold_nano);
        });
    }

    /**
     * A succeeded generation: gives the hold back and takes the actual charge, in one step.
     */
    public function settle(Generation $generation, Usd $charge): void
    {
        if ($charge->isNegative()) {
            throw new InvalidArgumentException('A charge cannot be negative.');
        }

        if ($charge->nano > $generation->hold_nano) {
            // The estimate's maximum should make this impossible. Record the true cost anyway rather than
            // leave the generation unsettled; the balance may go below zero and someone needs to look.
            Log::critical('Generation charge exceeds its hold.', [
                'generation_id' => $generation->id,
                'hold_nano' => $generation->hold_nano,
                'charge_nano' => $charge->nano,
            ]);
        }

        DB::transaction(function () use ($generation, $charge): void {
            $this->assertHeld($generation);
            $this->record($generation->user_id, $generation->id, LedgerEntryType::Release, $generation->hold_nano);
            $this->record($generation->user_id, $generation->id, LedgerEntryType::Charge, -$charge->nano);
            $this->moveBalance($generation->user_id, $generation->hold_nano - $charge->nano);
        });
    }

    /**
     * A failed generation is free: the whole hold goes back.
     */
    public function release(Generation $generation): void
    {
        DB::transaction(function () use ($generation): void {
            $this->assertHeld($generation);
            $this->record($generation->user_id, $generation->id, LedgerEntryType::Release, $generation->hold_nano);
            $this->moveBalance($generation->user_id, $generation->hold_nano);
        });
    }

    /**
     * Users whose cached balance differs from the sum of their entries. Always empty unless something
     * wrote to users.balance_nano behind the ledger's back.
     *
     * @return Collection<int, object{id: int, email: string, balance_nano: int, ledger_nano: int}>
     */
    public function drift(): Collection
    {
        /** @var Collection<int, object{id: int, email: string, balance_nano: int, ledger_nano: int}> */
        return DB::table('users')
            ->leftJoin('ledger_entries', 'ledger_entries.user_id', '=', 'users.id')
            ->groupBy('users.id', 'users.email', 'users.balance_nano')
            ->havingRaw('users.balance_nano <> COALESCE(SUM(ledger_entries.amount_nano), 0)')
            ->orderBy('users.id')
            ->get(['users.id', 'users.email', 'users.balance_nano', DB::raw('COALESCE(SUM(ledger_entries.amount_nano), 0) AS ledger_nano')])
            ->map(fn (object $row): object => (object) [
                'id' => (int) $row->id,
                'email' => (string) $row->email,
                'balance_nano' => (int) $row->balance_nano,
                'ledger_nano' => (int) $row->ledger_nano,
            ]);
    }

    private function replayedPurchase(LedgerEntry $existing, User $user, Usd $amount): LedgerEntry
    {
        if ($existing->type !== LedgerEntryType::Purchase || $existing->user_id !== $user->id || $existing->amount_nano !== $amount->nano) {
            throw new IdempotencyKeyReused('This purchase token was already used for a different purchase.');
        }

        return $existing;
    }

    /**
     * A release or charge without a hold would hand out credit nobody paid for.
     */
    private function assertHeld(Generation $generation): void
    {
        $held = LedgerEntry::query()
            ->where('generation_id', $generation->id)
            ->where('type', LedgerEntryType::Hold)
            ->exists();

        if (! $held) {
            throw new LogicException("Generation [{$generation->id}] has no hold to settle or release.");
        }
    }

    private function record(int $userId, ?int $generationId, LedgerEntryType $type, int $amountNano, ?string $idempotencyKey = null): LedgerEntry
    {
        return LedgerEntry::query()->create([
            'user_id' => $userId,
            'generation_id' => $generationId,
            'type' => $type,
            'amount_nano' => $amountNano,
            'idempotency_key' => $idempotencyKey,
        ]);
    }

    private function moveBalance(int $userId, int $deltaNano): void
    {
        DB::table('users')->where('id', $userId)->increment('balance_nano', $deltaNano);
    }

    private function balanceOf(int $userId): Usd
    {
        return Usd::nano((int) DB::table('users')->where('id', $userId)->value('balance_nano'));
    }
}
