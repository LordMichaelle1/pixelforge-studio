<?php

namespace App\Pixelforge\Data;

use App\Money\Usd;
use App\Pixelforge\InvalidProviderResponse;
use InvalidArgumentException;

/**
 * One UTC day (or the total) from GET /v1/usage: what Pixelforge billed for generations completed that day.
 */
final readonly class UsageDay
{
    public function __construct(
        public ?string $date,
        public int $generations,
        public int $inputTextTokens,
        public int $inputImageTokens,
        public int $outputTokens,
        public int $reasoningTokens,
        public Usd $cost,
    ) {}

    /**
     * @param  array<mixed>  $data
     */
    public static function fromArray(array $data, bool $dated = true): self
    {
        $date = $data['date'] ?? null;

        if ($dated && (! is_string($date) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1)) {
            throw new InvalidProviderResponse('Usage day has no YYYY-MM-DD date.');
        }

        $cost = $data['cost_usd'] ?? null;

        try {
            $usd = is_string($cost) ? Usd::fromDecimalString($cost) : throw new InvalidArgumentException('cost_usd is not a string');
        } catch (InvalidArgumentException $e) {
            throw new InvalidProviderResponse('Usage cost_usd is not an exact decimal string.', previous: $e);
        }

        return new self(
            $dated ? $date : null,
            self::count($data, 'generations'),
            self::count($data, 'input_text_tokens'),
            self::count($data, 'input_image_tokens'),
            self::count($data, 'output_tokens'),
            self::count($data, 'reasoning_tokens'),
            $usd,
        );
    }

    /**
     * @param  array<mixed>  $data
     */
    private static function count(array $data, string $key): int
    {
        $value = $data[$key] ?? null;

        if (! is_int($value) || $value < 0) {
            throw new InvalidProviderResponse("Usage field [{$key}] is missing or not a whole number.");
        }

        return $value;
    }
}
