<?php

use App\Models\LedgerEntry;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('adds the chosen pack and says so', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->from(route('generations.create'))
        ->followingRedirects()
        ->post(route('credits.store'), ['pack' => 10, 'token' => '0b6f2c1e-8a4d-4f3b-9e7a-1c2d3e4f5a6b'])
        ->assertInertia(fn (Assert $page) => $page
            ->component('generations/Create')
            ->where('billing.balance_nano', '10000000000')
            ->hasFlash('toast.message', 'Added $10.00 in credits.'));
});

it('buys once when the button is pressed twice', function () {
    $user = User::factory()->create();
    $body = ['pack' => 5, 'token' => '0b6f2c1e-8a4d-4f3b-9e7a-1c2d3e4f5a6b'];

    $this->actingAs($user)->post(route('credits.store'), $body);
    $this->actingAs($user)->post(route('credits.store'), $body);

    expect(LedgerEntry::count())->toBe(1)
        ->and(balanceOf($user))->toBe('5.000000000');
});

it('only sells the fixed packs', function (array $body, string $field) {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('credits.store'), $body)->assertSessionHasErrors($field);

    expect(balanceOf($user))->toBe('0.000000000');
})->with([
    'any amount' => [['pack' => 1000, 'token' => '0b6f2c1e-8a4d-4f3b-9e7a-1c2d3e4f5a6b'], 'pack'],
    'no token' => [['pack' => 5], 'token'],
    'token not a UUID' => [['pack' => 5, 'token' => 'again'], 'token'],
]);

it('is only for signed-in users', function () {
    $this->post(route('credits.store'), ['pack' => 5, 'token' => '0b6f2c1e-8a4d-4f3b-9e7a-1c2d3e4f5a6b'])
        ->assertRedirect(route('login'));
});
