<?php

namespace App\Pixelforge\Data;

/**
 * The 202 from POST /v1/generations. A replay (same Idempotency-Key) returns the generation as it is now,
 * so its status may already be past queued.
 */
final readonly class CreatedGeneration
{
    public function __construct(
        public GenerationData $generation,
        public bool $replayed,
    ) {}
}
