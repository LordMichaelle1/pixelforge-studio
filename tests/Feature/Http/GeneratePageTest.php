<?php

use App\Actions\FailGeneration;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Queue::fake();
    fakePricing();
});

it('sends guests to log in', function () {
    $this->get(route('generations.create'))->assertRedirect(route('login'));
});

it('shows the form with the options Pixelforge accepts', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('generations.create'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('generations/Create')
            ->where('sizes.0', ['value' => '1024x1024', 'label' => 'Square'])
            ->has('sizes', 3)
            ->has('qualities', 3)
            ->where('limits', ['prompt' => 4000, 'referenceImages' => 4])
            ->where('prefill', null));
});

it('prefills the form from a failed generation when trying again', function () {
    $user = fundedUser('1.00');
    $failed = createGeneration($user, ['prompt' => 'a red fox [fail]', 'referenceImages' => ['https://example.com/a.png']]);
    app(FailGeneration::class)->handle($failed, 'generation_failed', 'x');

    $this->actingAs($user)
        ->get(route('generations.create', ['retry' => $failed->uuid]))
        ->assertInertia(fn (Assert $page) => $page->where('prefill', [
            'prompt' => 'a red fox [fail]',
            'size' => '1536x1024',
            'quality' => 'high',
            'reference_images' => ['https://example.com/a.png'],
        ]));
});

it('never prefills from someone else\'s generation', function () {
    $theirs = createGeneration(fundedUser('1.00'));

    $this->actingAs(User::factory()->create())
        ->get(route('generations.create', ['retry' => $theirs->uuid]))
        ->assertInertia(fn (Assert $page) => $page->where('prefill', null));
});

it('shares the balance as a string and keeps billing fields out of the user object', function () {
    $this->actingAs(fundedUser('12.34'))
        ->get(route('generations.create'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('billing.balance_nano', '12340000000')
            ->where('billing.credit_packs', [
                ['value' => 5, 'label' => '$5'],
                ['value' => 10, 'label' => '$10'],
                ['value' => 25, 'label' => '$25'],
            ])
            ->missing('auth.user.balance_nano')
            ->missing('auth.user.is_admin'));
});
