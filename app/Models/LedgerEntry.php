<?php

namespace App\Models;

use App\Enums\LedgerEntryType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One movement of a user's credit. Rows are only ever inserted (a database trigger rejects updates and deletes);
 * write them through App\Billing\Ledger so users.balance_nano moves in the same transaction.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $generation_id
 * @property LedgerEntryType $type
 * @property int $amount_nano
 * @property string|null $idempotency_key
 * @property CarbonImmutable $created_at
 */
class LedgerEntry extends Model
{
    public const null UPDATED_AT = null;

    /** @var list<string> */
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => LedgerEntryType::class,
            'amount_nano' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // Fail in PHP with a clear message before the trigger fails in SQL.
        static::updating(fn (): never => throw new LogicException('Ledger entries are append-only.'));
        static::deleting(fn (): never => throw new LogicException('Ledger entries are append-only.'));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Generation, $this>
     */
    public function generation(): BelongsTo
    {
        return $this->belongsTo(Generation::class);
    }
}
