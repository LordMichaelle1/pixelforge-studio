<?php

namespace App\Pixelforge\Data;

use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Money\Rates;
use App\Pixelforge\InvalidProviderResponse;
use App\Pricing\TokenRange;
use InvalidArgumentException;
use UnexpectedValueException;

/**
 * GET /v1/pricing: the rates plus the token rules used to estimate a generation's cost.
 */
final readonly class PricingData
{
    /**
     * @param  array<string, array<string, int>>  $outputTokens  quality => size => tokens
     * @param  array<string, TokenRange>  $reasoningTokens  quality => range
     * @param  array<mixed>  $payload
     */
    private function __construct(
        public Rates $rates,
        public int $charactersPerTextToken,
        public int $textTokenVarianceBps,
        public int $tokensPerReferenceImage,
        private array $outputTokens,
        private array $reasoningTokens,
        private array $payload,
    ) {}

    /**
     * @param  array<mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        try {
            $rates = Rates::fromProvider(self::arrayAt($data, 'rates'));
        } catch (InvalidArgumentException|UnexpectedValueException $e) {
            throw new InvalidProviderResponse('Pricing rates are invalid: '.$e->getMessage(), previous: $e);
        }

        $tokens = self::arrayAt($data, 'tokens');
        $output = self::arrayAt($tokens, 'output');
        $reasoning = self::arrayAt($tokens, 'reasoning');

        $outputTokens = [];
        $reasoningTokens = [];

        foreach (ImageQuality::cases() as $quality) {
            $bySize = self::arrayAt($output, $quality->value);

            foreach (ImageSize::cases() as $size) {
                $outputTokens[$quality->value][$size->value] = self::countAt($bySize, $size->value);
            }

            $range = self::arrayAt($reasoning, $quality->value);

            try {
                $reasoningTokens[$quality->value] = new TokenRange(self::countAt($range, 'min'), self::countAt($range, 'max'));
            } catch (InvalidArgumentException $e) {
                throw new InvalidProviderResponse("Reasoning range for [{$quality->value}] is invalid.", previous: $e);
            }
        }

        $charactersPerToken = self::countAt($tokens, 'characters_per_text_token');

        if ($charactersPerToken < 1) {
            throw new InvalidProviderResponse('characters_per_text_token must be at least 1.');
        }

        return new self(
            $rates,
            $charactersPerToken,
            self::varianceBps($tokens['text_token_variance'] ?? null),
            self::countAt($tokens, 'per_reference_image'),
            $outputTokens,
            $reasoningTokens,
            $data,
        );
    }

    public function outputTokens(ImageQuality $quality, ImageSize $size): int
    {
        return $this->outputTokens[$quality->value][$size->value];
    }

    public function reasoningTokens(ImageQuality $quality): TokenRange
    {
        return $this->reasoningTokens[$quality->value];
    }

    /**
     * The payload as received, so it can be cached and rebuilt with fromArray().
     *
     * @return array<mixed>
     */
    public function toArray(): array
    {
        return $this->payload;
    }

    /**
     * The variance arrives as a JSON number (0.15). It only scales a token estimate, never money,
     * so it is converted once to whole basis points and no float goes further.
     */
    private static function varianceBps(mixed $variance): int
    {
        if (! is_int($variance) && ! is_float($variance)) {
            throw new InvalidProviderResponse('text_token_variance is missing or not a number.');
        }

        $bps = (int) round($variance * 10_000);

        if ($bps < 0 || $bps >= 10_000) {
            throw new InvalidProviderResponse("text_token_variance [{$variance}] is out of range.");
        }

        return $bps;
    }

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    private static function arrayAt(array $data, string $key): array
    {
        $value = $data[$key] ?? null;

        if (! is_array($value)) {
            throw new InvalidProviderResponse("Pricing field [{$key}] is missing or not an object.");
        }

        return $value;
    }

    /**
     * @param  array<mixed>  $data
     */
    private static function countAt(array $data, string $key): int
    {
        $value = $data[$key] ?? null;

        if (! is_int($value) || $value < 0) {
            throw new InvalidProviderResponse("Pricing field [{$key}] is missing or not a whole number.");
        }

        return $value;
    }
}
