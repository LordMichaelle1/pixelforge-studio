<?php

namespace App\Accounts;

use DomainException;

/**
 * A hold was attempted for an account that was closed in the meantime (a request racing the delete).
 */
final class AccountClosed extends DomainException
{
    public function __construct()
    {
        parent::__construct('This account has been deleted.');
    }
}
