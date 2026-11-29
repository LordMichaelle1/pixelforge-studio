<?php

use App\Providers\AppServiceProvider;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

afterEach(fn () => TrustProxies::flushState());

function schemeSeenBehindProxy(?string $trusted): string
{
    config(['pixelforge.trusted_proxies' => $trusted]);
    app()->getProvider(AppServiceProvider::class)->boot();
    Route::get('/_scheme', fn (Request $request) => $request->getScheme());

    return test()->get('/_scheme', ['X-Forwarded-Proto' => 'https', 'X-Forwarded-For' => '203.0.113.9'])->getContent();
}

it('trusts the load balancer when configured, so the app sees https', function () {
    expect(schemeSeenBehindProxy('*'))->toBe('https');
});

it('ignores forwarded headers by default', function () {
    expect(schemeSeenBehindProxy(null))->toBe('http');
});
