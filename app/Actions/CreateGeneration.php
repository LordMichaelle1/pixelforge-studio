<?php

namespace App\Actions;

use App\Billing\IdempotencyKeyReused;
use App\Billing\InsufficientCredits;
use App\Billing\Ledger;
use App\Enums\GenerationStatus;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Models\User;
use App\Pixelforge\PricingRepository;
use App\Pixelforge\PricingUnavailable;
use App\Pricing\CostEstimator;
use App\Pricing\GenerationSpec;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Saves a generation, reserves the most it can cost and queues it for Pixelforge. It stays pending until accepted.
 */
final readonly class CreateGeneration
{
    public function __construct(
        private PricingRepository $pricing,
        private CostEstimator $estimator,
        private Ledger $ledger,
    ) {}

    /**
     * @param  string  $uuid  the form's one-time UUID; submitting it twice returns the first generation
     * @param  list<string>  $referenceImages
     *
     * @throws InsufficientCredits when the balance can't cover the estimate's maximum; nothing is saved
     * @throws IdempotencyKeyReused when the UUID belongs to another user or a different request
     * @throws PricingUnavailable
     */
    public function handle(User $user, string $uuid, string $prompt, ImageSize $size, ImageQuality $quality, array $referenceImages = []): Generation
    {
        if (! Str::isUuid($uuid)) {
            throw new InvalidArgumentException('The submission token must be a UUID.');
        }

        $existing = Generation::query()->where('uuid', $uuid)->first();

        if ($existing !== null) {
            return $this->replayed($existing, $user, $prompt, $size, $quality, $referenceImages);
        }

        $markupBps = (int) config('pixelforge.markup_bps');
        $estimate = $this->estimator->estimate(
            new GenerationSpec($prompt, $size, $quality, count($referenceImages)),
            $this->pricing->current(),
            $markupBps,
        );

        try {
            return DB::transaction(function () use ($user, $uuid, $prompt, $size, $quality, $referenceImages, $markupBps, $estimate): Generation {
                $generation = $user->generations()->create([
                    'uuid' => $uuid,
                    'prompt' => $prompt,
                    'size' => $size,
                    'quality' => $quality,
                    'reference_images' => $referenceImages,
                    'status' => GenerationStatus::Pending,
                    'markup_bps' => $markupBps,
                    'estimated_charge_min_nano' => $estimate->chargeMin->nano,
                    'estimated_charge_max_nano' => $estimate->chargeMax->nano,
                    // Reserving the maximum means the real charge can never exceed what was held.
                    'hold_nano' => $estimate->chargeMax->nano,
                ]);

                $this->ledger->hold($generation);

                // Only once the generation and its hold are committed.
                SubmitGeneration::dispatch($generation)->afterCommit();

                return $generation;
            });
        } catch (UniqueConstraintViolationException $e) {
            // The same form was submitted twice at once and the other request saved first.
            $existing = Generation::query()->where('uuid', $uuid)->first() ?? throw $e;

            return $this->replayed($existing, $user, $prompt, $size, $quality, $referenceImages);
        }
    }

    /**
     * @param  list<string>  $referenceImages
     */
    private function replayed(Generation $existing, User $user, string $prompt, ImageSize $size, ImageQuality $quality, array $referenceImages): Generation
    {
        $sameRequest = $existing->user_id === $user->id
            && $existing->prompt === $prompt
            && $existing->size === $size
            && $existing->quality === $quality
            && $existing->reference_images === $referenceImages;

        if (! $sameRequest) {
            throw new IdempotencyKeyReused('This submission token was already used for a different generation.');
        }

        return $existing;
    }
}
