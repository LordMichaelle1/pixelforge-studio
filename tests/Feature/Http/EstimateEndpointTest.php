<?php

use App\Models\User;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Http;

beforeEach(fn () => fakePricing());

/**
 * @param  array<string, mixed>  $overrides
 */
function estimateBody(array $overrides = []): array
{
    return array_merge([
        'prompt' => str_repeat('a', 400),
        'size' => '1536x1024',
        'quality' => 'high',
        'reference_images' => ['https://example.com/a.png', 'https://example.com/b.png'],
    ], $overrides);
}

it('prices the docs worked example to the nanodollar', function () {
    $this->actingAs(fundedUser('1.00'))
        ->postJson(route('generations.estimate'), estimateBody())
        ->assertOk()
        ->assertExactJson([
            'charge_min_nano' => '357781250',
            'charge_max_nano' => '467343750',
            'markup_bps' => 2500,
            'tokens' => [
                'input_text' => ['min' => 85, 'max' => 115],
                'input_image' => ['min' => 1530, 'max' => 1530],
                'output' => ['min' => 6450, 'max' => 6450],
                'reasoning' => ['min' => 1000, 'max' => 8000],
            ],
            'balance_nano' => '1000000000',
            'affordable' => true,
        ]);
});

it('says when the balance cannot cover the maximum', function (string $balance, bool $affordable) {
    $this->actingAs(fundedUser($balance))
        ->postJson(route('generations.estimate'), estimateBody())
        ->assertJsonPath('affordable', $affordable);
})->with([
    'one nanodollar short' => ['0.467343749', false],
    'exactly enough' => ['0.467343750', true],
    'new account' => ['0', false],
]);

it('prices an empty prompt while the user is still choosing settings', function () {
    $this->actingAs(User::factory()->create())
        ->postJson(route('generations.estimate'), estimateBody(['prompt' => '', 'reference_images' => []]))
        ->assertOk()
        ->assertJsonPath('tokens.input_text', ['min' => 0, 'max' => 0]);
});

it('rejects requests Pixelforge would reject', function (array $body, string $field) {
    $this->actingAs(User::factory()->create())
        ->postJson(route('generations.estimate'), estimateBody($body))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'unknown size' => [['size' => '512x512'], 'size'],
    'unknown quality' => [['quality' => 'ultra'], 'quality'],
    'five references' => [['reference_images' => array_fill(0, 5, 'https://example.com/a.png')], 'reference_images'],
    'not a URL' => [['reference_images' => ['not a url']], 'reference_images.0'],
    'not http' => [['reference_images' => ['ftp://example.com/a.png']], 'reference_images.0'],
    'prompt too long' => [['prompt' => str_repeat('a', 4001)], 'prompt'],
]);

it('answers 503 when pricing is unavailable', function () {
    Http::swap(new HttpFactory);
    Http::preventStrayRequests();
    Http::fake(['pixelforge.test/v1/pricing' => Http::response(status: 503)]);

    $this->actingAs(User::factory()->create())
        ->postJson(route('generations.estimate'), estimateBody())
        ->assertServiceUnavailable()
        ->assertJsonPath('message', 'Pixelforge pricing is unavailable right now.');
});

it('is only for signed-in users', function () {
    $this->postJson(route('generations.estimate'), estimateBody())->assertUnauthorized();
});
