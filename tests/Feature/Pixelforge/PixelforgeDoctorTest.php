<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

it('passes when the key, secret and API all check out, and only reads', function () {
    Http::fake([
        'pixelforge.test/v1/pricing' => Http::response(pricingPayload()),
        'pixelforge.test/v1/generations*' => Http::response(['object' => 'list', 'data' => [], 'has_more' => false, 'next_cursor' => null]),
    ]);
    config(['queue.default' => 'redis']);

    $this->artisan('pixelforge:doctor')
        ->expectsOutputToContain('/webhooks/pixelforge')
        ->assertSuccessful();

    Http::assertNotSent(fn (Request $request) => $request->method() !== 'GET');
    Http::assertSent(fn (Request $request) => $request->url() === 'https://pixelforge.test/v1/generations?limit=1'
        && $request->header('Authorization') === ['Bearer pf_test_key']);
});

it('fails when the key is rejected', function () {
    Http::fake([
        'pixelforge.test/v1/pricing' => Http::response(pricingPayload()),
        'pixelforge.test/v1/generations*' => Http::response(errorPayload('invalid_api_key'), 401),
    ]);

    $this->artisan('pixelforge:doctor')
        ->expectsOutputToContain('401 invalid_api_key')
        ->assertFailed();
});

it('fails when the key or secret is missing', function (array $config) {
    Http::fake(['pixelforge.test/*' => Http::response(pricingPayload())]);
    config($config);

    $this->artisan('pixelforge:doctor')->assertFailed();
})->with([
    'no key' => [['pixelforge.api_key' => '']],
    'secret without whsec_' => [['pixelforge.webhook_secret' => 'secret']],
]);
