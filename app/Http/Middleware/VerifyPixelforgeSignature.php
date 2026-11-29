<?php

namespace App\Http\Middleware;

use App\Pixelforge\Signature;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

final class VerifyPixelforgeSignature
{
    public function __construct(private readonly Signature $signature) {}

    public function handle(Request $request, Closure $next): Response
    {
        // Checked against the raw bytes, before anything parses the JSON.
        if ($this->signature->verify($request->getContent(), $request->header(Signature::HEADER))) {
            return $next($request);
        }

        // Logged, never stored: a public endpoint that saved every forged request would be an easy
        // way to fill the database.
        Log::warning('Rejected a Pixelforge webhook with a missing or invalid signature.', [
            'ip' => $request->ip(),
            'event_id_header' => $request->header('Pixelforge-Event-Id'),
            'bytes' => strlen($request->getContent()),
        ]);

        return response()->json(['error' => 'Invalid signature.'], 401);
    }
}
