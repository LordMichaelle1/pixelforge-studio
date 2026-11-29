<?php

namespace App\Enums;

enum SnapshotOutcome: string
{
    /** The generation moved forward. */
    case Applied = 'applied';

    /** Old news: the generation is already at this status or beyond. */
    case Stale = 'stale';

    /** No generation of ours matches (another app on the same key, or a deleted row). */
    case UnknownGeneration = 'unknown_generation';
}
