<?php

namespace App\Billing;

use DomainException;

/**
 * A form token that was already used for a different request (another user, amount or prompt).
 */
final class IdempotencyKeyReused extends DomainException {}
