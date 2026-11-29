<?php

namespace App\Pixelforge\Data;

use App\Enums\GenerationStatus;
use App\Money\Rates;
use App\Pixelforge\InvalidProviderResponse;
use App\Pricing\TokenUsage;
use Carbon\CarbonImmutable;
use InvalidArgumentException;
use Throwable;
use UnexpectedValueException;

/**
 * Pixelforge's generation object, as returned by POST and GET /v1/generations and inside webhooks.
 * Parsed strictly: a succeeded generation without usage, or a failed one without an error, is rejected.
 */
final readonly class GenerationData
{
    /**
     * @param  array<string, string>  $metadata
     */
    private function __construct(
        public string $id,
        public GenerationStatus $status,
        public array $metadata,
        public Rates $rates,
        public ?TokenUsage $usage,
        public ?string $imageUrl,
        public ?CarbonImmutable $imageUrlExpiresAt,
        public ?string $errorCode,
        public ?string $errorMessage,
        public ?CarbonImmutable $createdAt,
        public ?CarbonImmutable $startedAt,
        public ?CarbonImmutable $completedAt,
    ) {}

    /**
     * @param  array<mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $id = $data['id'] ?? null;

        if (! is_string($id) || ! str_starts_with($id, 'gen_')) {
            throw new InvalidProviderResponse('Generation id is missing or not a gen_ id.');
        }

        $status = is_string($data['status'] ?? null) ? GenerationStatus::tryFrom($data['status']) : null;

        // "pending" is ours (saved, not yet accepted); Pixelforge never reports it.
        if ($status === null || $status === GenerationStatus::Pending) {
            throw new InvalidProviderResponse("Generation [{$id}] has an unknown status.");
        }

        try {
            $rates = Rates::fromProvider(self::object($data, 'rates'));
            $usage = is_array($data['usage'] ?? null) ? TokenUsage::fromProvider($data['usage']) : null;
        } catch (InvalidArgumentException|UnexpectedValueException $e) {
            throw new InvalidProviderResponse("Generation [{$id}] has invalid rates or usage: {$e->getMessage()}", previous: $e);
        }

        $error = is_array($data['error'] ?? null) ? $data['error'] : null;
        $completedAt = self::time($data, 'completed_at');

        if ($status === GenerationStatus::Succeeded && ($usage === null || $completedAt === null)) {
            throw new InvalidProviderResponse("Succeeded generation [{$id}] has no usage or completion time.");
        }

        if ($status === GenerationStatus::Failed && ! is_string($error['code'] ?? null)) {
            throw new InvalidProviderResponse("Failed generation [{$id}] has no error code.");
        }

        return new self(
            $id,
            $status,
            self::metadata($data),
            $rates,
            $usage,
            is_string($data['image_url'] ?? null) ? $data['image_url'] : null,
            self::time($data, 'image_url_expires_at'),
            is_string($error['code'] ?? null) ? $error['code'] : null,
            is_string($error['message'] ?? null) ? $error['message'] : null,
            self::time($data, 'created_at'),
            self::time($data, 'started_at'),
            $completedAt,
        );
    }

    /**
     * Our generation uuid, echoed back from the metadata we send on create.
     */
    public function localUuid(): ?string
    {
        return $this->metadata['generation_id'] ?? null;
    }

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    private static function object(array $data, string $key): array
    {
        if (! is_array($data[$key] ?? null)) {
            throw new InvalidArgumentException("Field [{$key}] is missing or not an object.");
        }

        return $data[$key];
    }

    /**
     * @param  array<mixed>  $data
     * @return array<string, string>
     */
    private static function metadata(array $data): array
    {
        $metadata = $data['metadata'] ?? [];

        if (! is_array($metadata)) {
            throw new InvalidProviderResponse('Generation metadata is not an object.');
        }

        return array_filter($metadata, fn (mixed $value, mixed $key): bool => is_string($key) && is_string($value), ARRAY_FILTER_USE_BOTH);
    }

    /**
     * @param  array<mixed>  $data
     */
    private static function time(array $data, string $key): ?CarbonImmutable
    {
        $value = $data[$key] ?? null;

        if ($value === null) {
            return null;
        }

        try {
            return is_string($value) ? CarbonImmutable::parse($value)->utc() : throw new InvalidArgumentException;
        } catch (Throwable $e) {
            throw new InvalidProviderResponse("Timestamp [{$key}] is not an ISO 8601 string.", previous: $e);
        }
    }
}
