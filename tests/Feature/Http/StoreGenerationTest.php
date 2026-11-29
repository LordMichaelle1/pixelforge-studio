<?php

use App\Enums\GenerationStatus;
use App\Jobs\SubmitGeneration;
use App\Models\Generation;
use App\Models\LedgerEntry;
use App\Models\User;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Queue::fake();
    fakePricing();
});

/**
 * @param  array<string, mixed>  $overrides
 */
function formBody(array $overrides = []): array
{
    return array_merge([
        'uuid' => '6f1c2a9e-3b7d-4e0a-9c55-2d8f1b4e7a10',
        'prompt' => str_repeat('a', 400),
        'size' => '1536x1024',
        'quality' => 'high',
        'reference_images' => ['https://example.com/a.png', 'https://example.com/b.png'],
    ], $overrides);
}

it('saves the generation, reserves the maximum and queues it', function () {
    $user = fundedUser('1.00');

    $this->actingAs($user)
        ->post(route('generations.store'), formBody())
        ->assertRedirect(route('generations.index'));

    $generation = Generation::query()->sole();
    expect($generation->uuid)->toBe('6f1c2a9e-3b7d-4e0a-9c55-2d8f1b4e7a10')
        ->and($generation->status)->toBe(GenerationStatus::Pending)
        ->and($generation->hold_nano)->toBe(467_343_750)
        ->and(balanceOf($user))->toBe('0.532656250');
    Queue::assertPushed(SubmitGeneration::class, 1);
});

it('tells the user what was reserved', function () {
    $this->actingAs(fundedUser('1.00'))
        ->followingRedirects()
        ->post(route('generations.store'), formBody())
        ->assertInertia(fn (Assert $page) => $page
            ->component('generations/Index')
            ->hasFlash('toast.type', 'success')
            ->hasFlash('toast.message', 'Generation submitted. Up to $0.4674 is reserved until it finishes.'));
});

it('creates one generation when the form is submitted twice', function () {
    $user = fundedUser('1.00');

    $this->actingAs($user)->post(route('generations.store'), formBody());
    $this->actingAs($user)->post(route('generations.store'), formBody());

    expect(Generation::count())->toBe(1)
        ->and(LedgerEntry::query()->where('type', 'hold')->count())->toBe(1)
        ->and(balanceOf($user))->toBe('0.532656250');
    Queue::assertPushed(SubmitGeneration::class, 1);
});

it('refuses what the balance cannot cover, in plain words, and saves nothing', function () {
    $this->actingAs(fundedUser('0.10'))
        ->post(route('generations.store'), formBody())
        ->assertSessionHasErrors(['balance' => 'This can cost up to $0.4674 and your balance is $0.1000.']);

    expect(Generation::count())->toBe(0);
    Queue::assertNothingPushed();
});

it('rejects a form token reused for a different generation', function () {
    $user = fundedUser('2.00');
    $this->actingAs($user)->post(route('generations.store'), formBody());

    $this->actingAs($user)
        ->post(route('generations.store'), formBody(['prompt' => 'something else']))
        ->assertSessionHasErrors('uuid');

    expect(Generation::count())->toBe(1);
});

it('validates the request like Pixelforge would', function (array $body, string $field) {
    $this->actingAs(fundedUser('1.00'))
        ->post(route('generations.store'), formBody($body))
        ->assertSessionHasErrors($field);

    expect(Generation::count())->toBe(0);
})->with([
    'no prompt' => [['prompt' => ''], 'prompt'],
    'prompt over 4,000 characters' => [['prompt' => str_repeat('é', 4001)], 'prompt'],
    'unknown size' => [['size' => '2048x2048'], 'size'],
    'unknown quality' => [['quality' => 'ultra'], 'quality'],
    'five references' => [['reference_images' => array_fill(0, 5, 'https://example.com/a.png')], 'reference_images'],
    'reference not a URL' => [['reference_images' => ['hello']], 'reference_images.0'],
    'no form token' => [['uuid' => ''], 'uuid'],
    'form token not a UUID' => [['uuid' => 'twice'], 'uuid'],
]);

it('accepts exactly 4,000 characters, counted as characters not bytes', function () {
    $this->actingAs(fundedUser('1.00'))
        ->post(route('generations.store'), formBody(['prompt' => str_repeat('é', 4000)]))
        ->assertSessionHasNoErrors();
});

it('keeps the form and explains when pricing is unavailable', function () {
    Http::swap(new HttpFactory);
    Http::preventStrayRequests();
    Http::fake(['pixelforge.test/v1/pricing' => Http::response(status: 503)]);

    $this->actingAs(fundedUser('1.00'))
        ->from(route('generations.create'))
        ->followingRedirects()
        ->post(route('generations.store'), formBody())
        ->assertInertia(fn (Assert $page) => $page
            ->component('generations/Create')
            ->hasFlash('toast.type', 'error'));

    expect(Generation::count())->toBe(0);
});

it('is only for signed-in users', function () {
    $this->post(route('generations.store'), formBody())->assertRedirect(route('login'));
    expect(User::count())->toBe(0);
});
