<?php

namespace App\Actions;

use App\Billing\Ledger;
use App\Enums\GenerationStatus;
use App\Models\Generation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Ends a generation that Pixelforge never accepted, and gives the whole hold back.
 * Only for outcomes where Pixelforge created nothing; anything it accepted is finished by ApplyProviderSnapshot.
 */
final readonly class FailGeneration
{
    public function __construct(private Ledger $ledger) {}

    /**
     * @return bool false when it was already finished or accepted, so nothing changed
     */
    public function handle(Generation $generation, string $code, string $message): bool
    {
        return DB::transaction(function () use ($generation, $code, $message): bool {
            $locked = Generation::query()->lockForUpdate()->findOrFail($generation->id);

            if ($locked->status !== GenerationStatus::Pending || $locked->provider_id !== null) {
                Log::info('Not failing a generation that is no longer pending.', ['generation_id' => $locked->id, 'code' => $code]);

                return false;
            }

            $locked->forceFill([
                'status' => GenerationStatus::Failed,
                'failure_code' => $code,
                'failure_message' => $message,
            ])->save();

            $this->ledger->release($locked);
            $generation->setRawAttributes($locked->getAttributes(), sync: true);

            return true;
        });
    }
}
