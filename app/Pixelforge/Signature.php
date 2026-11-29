<?php

namespace App\Pixelforge;

/**
 * Pixelforge-Signature: "t=<unix time>,v1=<hex HMAC-SHA256 of "<t>.<raw body>">", keyed with the whsec_ secret.
 *
 * The timestamp is inside the signed string, so a captured request can't be replayed later with a fresh
 * time: it stops verifying after the tolerance.
 */
final readonly class Signature
{
    public const string HEADER = 'Pixelforge-Signature';

    public function __construct(
        private string $secret,
        private int $toleranceSeconds,
    ) {}

    public function sign(string $body, int $timestamp): string
    {
        return "t={$timestamp},v1=".$this->hmac($body, $timestamp);
    }

    public function verify(string $body, ?string $header): bool
    {
        // Fail closed: with no secret configured, nothing verifies.
        if ($this->secret === '' || $header === null || $header === '') {
            return false;
        }

        $parts = [];

        foreach (explode(',', $header) as $pair) {
            [$key, $value] = array_pad(explode('=', trim($pair), 2), 2, '');
            $parts[$key] = $value;
        }

        $timestamp = $parts['t'] ?? '';
        $given = $parts['v1'] ?? '';

        if (! ctype_digit($timestamp) || $given === '') {
            return false;
        }

        if (abs(now()->getTimestamp() - (int) $timestamp) > $this->toleranceSeconds) {
            return false;
        }

        // Constant time, so response timing leaks nothing about the expected HMAC.
        return hash_equals($this->hmac($body, (int) $timestamp), $given);
    }

    private function hmac(string $body, int $timestamp): string
    {
        return hash_hmac('sha256', "{$timestamp}.{$body}", $this->secret);
    }
}
