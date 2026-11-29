<?php

namespace App\Accounts;

use DomainException;

/**
 * An account can't be closed while money is held for a generation that hasn't finished.
 */
final class GenerationsStillRunning extends DomainException
{
    public function __construct(public readonly int $count)
    {
        parent::__construct($count === 1
            ? 'One of your generations is still running. You can delete your account once it finishes.'
            : "{$count} of your generations are still running. You can delete your account once they finish.");
    }
}
