<?php

namespace App\Actions;

use App\Billing\Ledger;
use App\Enums\GenerationStatus;
use App\Enums\SnapshotOutcome;
use App\Models\Generation;
use App\Money\Rates;
use App\Pixelforge\Data\GenerationData;
use App\Pricing\CostCalculator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The one place a generation's state changes because of Pixelforge. The create response, webhooks and
 * polling all call this, so duplicates and out-of-order updates are handled once, the same way.
 *
 * Updates are ordered by status rank, never by arrival: a status only moves forward, and a finished
 * generation never changes. Settlement happens in the same transaction as the status change, under the
 * generation's row lock, so a duplicate can't settle twice.
 */
final readonly class ApplyProviderSnapshot
{
    public function __construct(
        private Ledger $ledger,
        private CostCalculator $calculator,
    ) {}

    /**
     * @param  string  $source  where the snapshot came from (create, webhook, poll), for the logs
     */
    public function handle(GenerationData $snapshot, string $source): SnapshotOutcome
    {
        return DB::transaction(function () use ($snapshot, $source): SnapshotOutcome {
            $generation = $this->lockGeneration($snapshot);

            if ($generation === null) {
                Log::warning('Pixelforge snapshot for an unknown generation.', ['provider_id' => $snapshot->id, 'source' => $source]);

                return SnapshotOutcome::UnknownGeneration;
            }

            // Every answer from Pixelforge, even an old one, confirms the generation exists there.
            $generation->provider_id ??= $snapshot->id;
            $generation->rates ??= $snapshot->rates->toArray();
            $generation->last_synced_at = now();

            $outcome = $this->advance($generation, $snapshot, $source);
            $generation->save();

            return $outcome;
        });
    }

    private function advance(Generation $generation, GenerationData $snapshot, string $source): SnapshotOutcome
    {
        if ($generation->status->isTerminal()) {
            if ($snapshot->status->isTerminal() && $snapshot->status !== $generation->status) {
                Log::critical('Pixelforge reports a different outcome for a finished generation.', [
                    'generation_id' => $generation->id,
                    'local' => $generation->status->value,
                    'provider' => $snapshot->status->value,
                    'source' => $source,
                ]);
            }

            return SnapshotOutcome::Stale;
        }

        if ($snapshot->status->rank() <= $generation->status->rank()) {
            return SnapshotOutcome::Stale;
        }

        $generation->status = $snapshot->status;
        $generation->provider_created_at ??= $snapshot->createdAt;
        $generation->provider_started_at ??= $snapshot->startedAt;
        $generation->provider_completed_at ??= $snapshot->completedAt;

        match ($snapshot->status) {
            GenerationStatus::Succeeded => $this->succeed($generation, $snapshot),
            GenerationStatus::Failed => $this->fail($generation, $snapshot),
            default => null,
        };

        return SnapshotOutcome::Applied;
    }

    private function succeed(Generation $generation, GenerationData $snapshot): void
    {
        // GenerationData guarantees both for a succeeded snapshot.
        assert($snapshot->usage !== null && $snapshot->completedAt !== null);

        // Billed at the rates fixed on the generation when Pixelforge accepted it, never today's price list.
        $rates = Rates::fromProvider((array) $generation->rates);
        $providerCost = $this->calculator->providerCost($snapshot->usage, $rates);
        $charge = $this->calculator->charge($providerCost, $generation->markup_bps);

        $generation->forceFill([
            'input_text_tokens' => $snapshot->usage->inputText,
            'input_image_tokens' => $snapshot->usage->inputImage,
            'output_tokens' => $snapshot->usage->output,
            'reasoning_tokens' => $snapshot->usage->reasoning,
            'provider_cost_nano' => $providerCost->nano,
            'charge_nano' => $charge->nano,
            // GET /v1/usage groups by the UTC day the generation completed.
            'billed_on' => $snapshot->completedAt->utc()->toDateString(),
            'image_url' => $snapshot->imageUrl,
            'image_url_expires_at' => $snapshot->imageUrlExpiresAt,
        ]);

        $this->ledger->settle($generation, $charge);
    }

    private function fail(Generation $generation, GenerationData $snapshot): void
    {
        $generation->failure_code = $snapshot->errorCode;
        $generation->failure_message = $snapshot->errorMessage;

        $this->ledger->release($generation);
    }

    /**
     * By provider id, or by the uuid we put in metadata when a webhook beats the create response.
     */
    private function lockGeneration(GenerationData $snapshot): ?Generation
    {
        $generation = Generation::query()->where('provider_id', $snapshot->id)->lockForUpdate()->first();

        if ($generation !== null || $snapshot->localUuid() === null) {
            return $generation;
        }

        $generation = Generation::query()->where('uuid', $snapshot->localUuid())->lockForUpdate()->first();

        if ($generation?->provider_id !== null) {
            // Same uuid, different provider id: not ours to touch.
            Log::critical('Pixelforge snapshot metadata points at a generation with another provider id.', [
                'generation_id' => $generation->id,
                'provider_id' => $snapshot->id,
            ]);

            return null;
        }

        return $generation;
    }
}
