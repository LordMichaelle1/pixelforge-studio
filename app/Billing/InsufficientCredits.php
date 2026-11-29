<?php

namespace App\Billing;

use App\Money\Usd;
use DomainException;

final class InsufficientCredits extends DomainException
{
    public function __construct(public readonly Usd $required, public readonly Usd $available)
    {
        parent::__construct("This generation can cost up to \${$required} and the balance is \${$available}.");
    }
}
