<?php

namespace App\Enums;

/**
 * What processing a webhook event did, kept on the event for support and debugging.
 */
enum WebhookOutcome: string
{
    case Applied = 'applied';
    case Stale = 'stale';
    case UnknownGeneration = 'unknown_generation';

    /** ping, or an event type we don't act on. Acknowledged so Pixelforge stops retrying. */
    case Ignored = 'ignored';

    /** Signed, but the generation inside couldn't be parsed. The polling sweeper will catch up. */
    case InvalidPayload = 'invalid_payload';

    public static function fromSnapshot(SnapshotOutcome $outcome): self
    {
        return match ($outcome) {
            SnapshotOutcome::Applied => self::Applied,
            SnapshotOutcome::Stale => self::Stale,
            SnapshotOutcome::UnknownGeneration => self::UnknownGeneration,
        };
    }
}
