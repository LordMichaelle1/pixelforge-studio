<?php

namespace App\Console\Commands;

use App\Actions\FailGeneration;
use App\Enums\GenerationStatus;
use App\Jobs\SubmitGeneration;
use App\Jobs\SyncGeneration;
use App\Models\Generation;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Collection;

/**
 * The safety net behind webhooks and the submit job. Runs every minute:
 * - unfinished generations Pixelforge accepted but we haven't heard about for a minute are polled
 * - pending generations with no submit activity for 2 minutes are submitted again (same Idempotency-Key,
 *   so this finds what an earlier, lost attempt created instead of making a second one)
 * - pending generations Pixelforge never confirmed within an hour are failed and their hold returned
 */
#[Signature('generations:sync-stale')]
#[Description('Poll generations with no recent news, re-submit stuck ones and give up on unconfirmed ones')]
final class SyncStaleGenerations extends Command
{
    /** Polls per run, inside our 50 requests a minute, so a backlog can't starve new submissions. */
    public const int SYNC_LIMIT = 20;

    public const int RESUBMIT_LIMIT = 10;

    public function handle(FailGeneration $fail): int
    {
        $abandoned = $this->abandoned();

        // A plain loop: Collection::each() would stop at the first generation that was already finished.
        foreach ($abandoned as $generation) {
            $fail->handle($generation, 'submission_unconfirmed', 'Pixelforge never confirmed this generation. You were not charged.');
        }

        $stale = Generation::query()
            ->whereIn('status', GenerationStatus::unfinished())
            ->whereNotNull('provider_id')
            ->where(fn ($query) => $query->whereNull('last_synced_at')->orWhere('last_synced_at', '<', now()->subMinute()))
            ->orderByRaw('last_synced_at ASC NULLS FIRST')
            ->limit(self::SYNC_LIMIT)
            ->get();

        $stale->each(fn (Generation $generation) => SyncGeneration::dispatch($generation));

        $stuck = Generation::query()
            ->where('status', GenerationStatus::Pending)
            ->whereNull('provider_id')
            ->where('updated_at', '<', now()->subMinutes(2))
            ->orderBy('updated_at')
            ->limit(self::RESUBMIT_LIMIT)
            ->get();

        $stuck->each(fn (Generation $generation) => SubmitGeneration::dispatch($generation));

        $this->components->info("Polled {$stale->count()}, re-submitted {$stuck->count()}, gave up on {$abandoned->count()}.");

        return self::SUCCESS;
    }

    /**
     * @return Collection<int, Generation>
     */
    private function abandoned(): Collection
    {
        return Generation::query()
            ->where('status', GenerationStatus::Pending)
            ->whereNull('provider_id')
            ->where('created_at', '<', now()->subHour())
            ->orderBy('id')
            ->get();
    }
}
