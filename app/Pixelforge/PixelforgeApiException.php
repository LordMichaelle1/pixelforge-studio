<?php

namespace App\Pixelforge;

use Illuminate\Http\Client\Response;
use RuntimeException;

/**
 * A non-2xx answer from Pixelforge, in its documented error shape where possible.
 */
final class PixelforgeApiException extends RuntimeException
{
    public function __construct(
        public readonly ErrorCode $errorCode,
        public readonly int $status,
        string $message,
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct($message, $status);
    }

    public static function fromResponse(Response $response): self
    {
        $error = $response->json('error');
        $code = is_array($error) && is_string($error['code'] ?? null) ? ErrorCode::tryFrom($error['code']) : null;
        $message = is_array($error) && is_string($error['message'] ?? null) ? $error['message'] : null;
        $retryAfter = $response->header('Retry-After');

        return new self(
            $code ?? ErrorCode::Unknown,
            $response->status(),
            $message ?? "Pixelforge answered HTTP {$response->status()}.",
            is_numeric($retryAfter) ? max(0, (int) $retryAfter) : null,
        );
    }

    /**
     * True when the documentation guarantees the request created nothing. Other 5xx answers and
     * network failures are ambiguous: the generation may exist, so only an idempotent replay can tell.
     */
    public function createdNothing(): bool
    {
        return $this->errorCode === ErrorCode::Overloaded || ($this->status >= 400 && $this->status < 500);
    }
}
