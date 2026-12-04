<?php

use App\Actions\ApplyProviderSnapshot;
use App\Actions\FailGeneration;
use App\Models\Generation;
use App\Models\User;
use App\Pixelforge\Data\GenerationData;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Queue::fake();
    fakePricing();
});

function succeed(Generation $generation, array $overrides = []): void
{
    app(ApplyProviderSnapshot::class)->handle(GenerationData::fromArray(succeededPayload([
        'id' => 'gen_'.$generation->id,
        'metadata' => ['generation_id' => $generation->uuid],
        // The docs example's expiry is long past; keep the image live unless a test says otherwise.
        'image_url_expires_at' => now()->addDay()->toIso8601ZuluString(),
        ...$overrides,
    ])), 'webhook');
}

it('paints first, then loads the list', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('generations.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('generations/Index')
            ->missing('generations')
            ->where('filter', 'all')
            ->loadDeferredProps(fn (Assert $reload) => $reload->has('generations.data', 0)));
});

it('shows estimates and actual costs as exact strings', function () {
    $user = fundedUser('2.00');
    $pending = createGeneration($user);
    $done = createGeneration($user);
    succeed($done);

    $this->actingAs($user)
        ->get(route('generations.index'))
        ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload
            ->has('generations.data', 2)
            ->where('generations.data.0.uuid', $done->uuid)
            ->where('generations.data.0.status', 'succeeded')
            ->where('generations.data.0.finished', true)
            ->where('generations.data.0.estimated_charge_max_nano', '467343750')
            ->where('generations.data.0.charge_nano', '381887500')
            ->where('generations.data.0.image_url', fn (string $url) => str_starts_with($url, 'https://pixelforge.promptedit.dev/images/'))
            ->where('generations.data.1.uuid', $pending->uuid)
            ->where('generations.data.1.status', 'pending')
            ->where('generations.data.1.finished', false)
            ->where('generations.data.1.charge_nano', null)));
});

it('explains failures in plain words', function (string $code, ?string $providerMessage, string $shown) {
    $user = fundedUser('1.00');
    $generation = createGeneration($user);
    app(FailGeneration::class)->handle($generation, $code, $providerMessage ?? 'raw');

    $this->actingAs($user)
        ->get(route('generations.index'))
        ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload
            ->where('generations.data.0.failure_message', $shown)
            ->where('generations.data.0.charge_nano', null)));
})->with([
    'blocked prompt keeps Pixelforge\'s wording' => ['content_policy_violation', 'The prompt was rejected.', 'The prompt was rejected.'],
    'blocked prompt drops Pixelforge\'s own not-charged line' => ['content_policy_violation', 'Your prompt was rejected by our content policy. You were not charged.', 'Your prompt was rejected by our content policy.'],
    'blocked prompt with nothing else to say' => ['content_policy_violation', 'You were not charged.', 'Pixelforge rejected this prompt. Try rewording it.'],
    'overloaded' => ['provider_unavailable', null, 'Pixelforge is overloaded right now. Try again in a few minutes.'],
    'daily quota' => ['daily_limit_reached', null, "Pixelforge's daily limit is used up. Try again after midnight UTC."],
    'a code we have never seen' => ['brand_new_code', null, 'The generation failed.'],
]);

it('hides an image link once it has expired', function () {
    $user = fundedUser('1.00');
    succeed(createGeneration($user), ['image_url_expires_at' => now()->subMinute()->toIso8601ZuluString()]);

    $this->actingAs($user)
        ->get(route('generations.index'))
        ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload
            ->where('generations.data.0.image_url', null)
            ->where('generations.data.0.image_expired', true)));
});

it('filters by status in the query', function (string $filter, int $count) {
    $user = fundedUser('5.00');
    createGeneration($user);
    succeed(createGeneration($user));
    $failed = createGeneration($user);
    app(FailGeneration::class)->handle($failed, 'generation_failed', 'x');

    $this->actingAs($user)
        ->get(route('generations.index', ['status' => $filter]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filter', $filter === 'nonsense' ? 'all' : $filter)
            ->loadDeferredProps(fn (Assert $reload) => $reload->has('generations.data', $count)));
})->with([
    ['all', 3],
    ['active', 1],
    ['succeeded', 1],
    ['failed', 1],
    ['nonsense', 3],
]);

it('only ever shows your own generations', function () {
    createGeneration(fundedUser('1.00'));

    $this->actingAs(User::factory()->create())
        ->get(route('generations.index'))
        ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload->has('generations.data', 0)));
});

it('pages through history twelve at a time, newest first', function () {
    $user = fundedUser('25.00');
    $uuids = collect(range(1, 14))->map(fn () => createGeneration($user)->uuid);

    $this->actingAs($user)
        ->get(route('generations.index', ['page' => 2]))
        ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload
            ->has('generations.data', 2)
            ->where('generations.meta.last_page', 2)
            ->where('generations.data.1.uuid', $uuids->first())));
});

it('refreshes just the list and the balance when polled', function () {
    $user = fundedUser('1.00');
    createGeneration($user);

    $this->actingAs($user)
        ->get(route('generations.index'))
        ->assertInertia(fn (Assert $page) => $page->reloadOnly(['generations', 'billing'], fn (Assert $reload) => $reload
            ->has('generations.data', 1)
            ->where('billing.balance_nano', '532656250')
            ->missing('filters')));
});
