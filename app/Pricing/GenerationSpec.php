<?php

namespace App\Pricing;

use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use InvalidArgumentException;

/**
 * The parts of a generation request that decide its price.
 */
final readonly class GenerationSpec
{
    public function __construct(
        public string $prompt,
        public ImageSize $size,
        public ImageQuality $quality,
        public int $referenceImageCount = 0,
    ) {
        if ($referenceImageCount < 0) {
            throw new InvalidArgumentException('Reference image count cannot be negative.');
        }
    }

    /**
     * Pixelforge counts Unicode characters, not bytes.
     */
    public function promptCharacters(): int
    {
        return mb_strlen($this->prompt, 'UTF-8');
    }
}
