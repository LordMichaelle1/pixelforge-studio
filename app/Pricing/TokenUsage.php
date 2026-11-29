<?php

namespace App\Pricing;

use InvalidArgumentException;

final readonly class TokenUsage
{
    public function __construct(
        public int $inputText,
        public int $inputImage,
        public int $output,
        public int $reasoning,
    ) {
        if (min($inputText, $inputImage, $output, $reasoning) < 0) {
            throw new InvalidArgumentException('Token counts cannot be negative.');
        }
    }

    /**
     * @param  array<mixed>  $usage  the provider's `usage` object
     */
    public static function fromProvider(array $usage): self
    {
        $count = static function (string $key) use ($usage): int {
            $value = $usage[$key] ?? null;

            if (! is_int($value)) {
                throw new InvalidArgumentException("Usage field [{$key}] is missing or not an integer.");
            }

            return $value;
        };

        return new self(
            $count('input_text_tokens'),
            $count('input_image_tokens'),
            $count('output_tokens'),
            $count('reasoning_tokens'),
        );
    }
}
