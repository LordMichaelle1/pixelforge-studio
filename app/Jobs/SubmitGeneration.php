<?php

namespace App\Jobs;

use App\Actions\ApplyProviderSnapshot;
use App\Actions\FailGeneration;
use App\Enums\GenerationStatus;
use App\Enums\SnapshotOutcome;
use App\Models\Generation;
use App\Pixelforge\ErrorCode;
use App\Pixelforge\PixelforgeApiException;
use App\Pixelforge\PixelforgeClient;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\RateLimited;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends a pending generation to Pixelforge. Every attempt carries the generation's uuid as the
 * Idempotency-Key, so retrying after a timeout returns the original generation instead of a second one.
 *
 * Only answers the docs say created nothing can fail a generation here. Timeouts, connection errors and
 * unexplained 5xx are ambiguous: the job throws, backs off and tries again, and if it runs out the
 * generation stays pending for the sweeper rather than being marked failed while Pixelforge works on it.
 */
final class SubmitGeneration implements ShouldQueue
{
    use Queueable;

    /** Waits, in seconds, while Pixelforge is overloaded. Still overloaded after six requests: give up. */
    public const array OVERLOADED_BACKOFF = [2, 5, 15, 30, 60];

    /** Ambiguous failures (timeouts, unexplained 5xx) allowed before leaving it to the sweeper. */
    public int $maxExceptions = 3;

    public function __construct(public Generation $generation)
    {
        $this->onQueue('provider');
    }

    /**
     * Rate limit and concurrency releases don't count against a fixed number of tries; time does.
     */
    public function retryUntil(): DateTimeInterface
    {
        return now()->addMinutes(15);
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [5, 15, 45];
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [new RateLimited('pixelforge')];
    }

    public function handle(PixelforgeClient $client, ApplyProviderSnapshot $apply, FailGeneration $fail): void
    {
        $generation = $this->generation->fresh();

        if ($generation === null || $generation->status !== GenerationStatus::Pending || $generation->provider_id !== null) {
            return; // Already accepted (a webhook or an earlier attempt got there first) or finished.
        }

        // Pixelforge runs at most 3 generations per account. Wait for a slot instead of spending a request
        // on a certain 429; the 429 still decides, since the limit counts generations we may not know about.
        if (Generation::query()->whereIn('status', [GenerationStatus::Queued, GenerationStatus::Processing])->count() >= 3) {
            $this->release(5);

            return;
        }

        $generation->increment('submit_attempts');

        try {
            $created = $client->createGeneration($generation);
        } catch (PixelforgeApiException $e) {
            if (! $e->createdNothing()) {
                throw $e; // Unexplained 5xx: ambiguous, retry with the same key.
            }

            $this->handleRejection($generation, $e, $fail);

            return;
        }

        if ($apply->handle($created->generation, 'create') === SnapshotOutcome::UnknownGeneration) {
            Log::error('Pixelforge accepted a generation but did not echo our metadata.', [
                'generation_id' => $generation->id,
                'provider_id' => $created->generation->id,
            ]);
        }
    }

    /**
     * Out of retries after ambiguous failures. Leave it pending: the sweeper re-submits it with the same
     * key, which either finds the generation Pixelforge created or creates it now.
     */
    public function failed(?Throwable $exception): void
    {
        Log::warning('Submitting a generation kept failing; leaving it pending for the sweeper.', [
            'generation_id' => $this->generation->id,
            'error' => $exception?->getMessage(),
        ]);
    }

    private function handleRejection(Generation $generation, PixelforgeApiException $e, FailGeneration $fail): void
    {
        match ($e->errorCode) {
            ErrorCode::RateLimitExceeded,
            ErrorCode::ConcurrencyLimitExceeded => $this->release($e->retryAfter ?? 5),

            ErrorCode::Overloaded => $this->retryOverloaded($generation, $e, $fail),

            ErrorCode::DailyLimitExceeded => $fail->handle($generation, 'daily_limit_reached',
                "Pixelforge's daily limit is used up. Try again after midnight UTC."),

            ErrorCode::ContentPolicyViolation,
            ErrorCode::ValidationFailed => $fail->handle($generation, $e->errorCode->value, $e->getMessage()),

            default => $this->failMisconfigured($generation, $e, $fail),
        };
    }

    private function retryOverloaded(Generation $generation, PixelforgeApiException $e, FailGeneration $fail): void
    {
        $attempt = $generation->submit_attempts;

        if ($attempt > count(self::OVERLOADED_BACKOFF)) {
            $fail->handle($generation, 'provider_unavailable', 'Pixelforge is overloaded right now. Please try again in a few minutes.');

            return;
        }

        $this->release(max($e->retryAfter ?? 0, self::OVERLOADED_BACKOFF[$attempt - 1]));
    }

    /**
     * 401 (bad key), 409 (key reused with other parameters) and other 4xx are our bug or our setup,
     * not the user's. Fail it so the hold comes back, and make noise.
     */
    private function failMisconfigured(Generation $generation, PixelforgeApiException $e, FailGeneration $fail): void
    {
        Log::critical('Pixelforge rejected a generation because of our configuration.', [
            'generation_id' => $generation->id,
            'status' => $e->status,
            'code' => $e->errorCode->value,
            'message' => $e->getMessage(),
        ]);

        $fail->handle($generation, 'configuration_error', 'We could not submit this generation. You were not charged.');
    }
}
