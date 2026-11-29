<?php

namespace App\Money;

use InvalidArgumentException;

/**
 * Pixelforge's per-token prices. The provider quotes USD per 1M tokens as strings;
 * we hold exact nanodollars per token and keep the original strings for storage.
 */
final readonly class Rates
{
    public const array TOKEN_TYPES = ['input_text_tokens', 'input_image_tokens', 'output_tokens', 'reasoning_tokens'];

    private const int TOKENS_PER_QUOTE = 1_000_000;

    /**
     * @param  array<string, string>  $quoted
     */
    private function __construct(
        public int $inputTextNano,
        public int $inputImageNano,
        public int $outputNano,
        public int $reasoningNano,
        private array $quoted,
    ) {}

    /**
     * @param  array<mixed>  $rates  the provider's `rates` object
     */
    public static function fromProvider(array $rates): self
    {
        $perToken = [];
        $quoted = [];

        foreach (self::TOKEN_TYPES as $type) {
            $rate = $rates[$type] ?? null;

            if (! is_string($rate)) {
                throw new InvalidArgumentException("Missing or non-string rate for [{$type}].");
            }

            $perMillion = Usd::fromDecimalString($rate);

            if ($perMillion->isNegative() || $perMillion->nano % self::TOKENS_PER_QUOTE !== 0) {
                throw UnsupportedRatePrecision::for($type, $rate);
            }

            $perToken[$type] = intdiv($perMillion->nano, self::TOKENS_PER_QUOTE);
            $quoted[$type] = $rate;
        }

        return new self(
            $perToken['input_text_tokens'],
            $perToken['input_image_tokens'],
            $perToken['output_tokens'],
            $perToken['reasoning_tokens'],
            $quoted,
        );
    }

    /**
     * The rates exactly as the provider quoted them, for storing on a generation.
     *
     * @return array<string, string>
     */
    public function toArray(): array
    {
        return $this->quoted;
    }
}
