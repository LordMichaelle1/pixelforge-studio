<?php

namespace App\Pixelforge\Data;

use App\Pixelforge\InvalidProviderResponse;

/**
 * GET /v1/usage: Pixelforge's per-day bill for this API key. The source of truth for provider costs.
 */
final readonly class UsageReport
{
    /**
     * @param  array<string, UsageDay>  $days  keyed by date
     * @param  array<mixed>  $payload
     */
    private function __construct(
        public array $days,
        public UsageDay $total,
        private array $payload,
    ) {}

    /**
     * @param  array<mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        if (! is_array($data['data'] ?? null) || ! is_array($data['total'] ?? null)) {
            throw new InvalidProviderResponse('Usage response has no data or total.');
        }

        $days = [];

        foreach ($data['data'] as $day) {
            $parsed = UsageDay::fromArray(is_array($day) ? $day : []);
            $days[(string) $parsed->date] = $parsed;
        }

        return new self($days, UsageDay::fromArray($data['total'], dated: false), $data);
    }

    public function day(string $date): ?UsageDay
    {
        return $this->days[$date] ?? null;
    }

    /**
     * @return array<mixed>
     */
    public function toArray(): array
    {
        return $this->payload;
    }
}
