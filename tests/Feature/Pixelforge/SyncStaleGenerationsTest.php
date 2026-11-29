<?php

use App\Console\Commands\SyncStaleGenerations;
use App\Enums\GenerationStatus;
use App\Jobs\SubmitGeneration;
use App\Jobs\SyncGeneration;
use App\Models\Generation;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    Queue::fake();
    fakePricing();
});

/**
 * @param  array<string, mixed>  $state
 */
function generationIn(array $state): Generation
{
    $generation = createGeneration(fundedUser('1.00'));
    // Timestamps are part of what the sweeper looks at, so set them directly.
    Generation::withoutTimestamps(fn () => $generation->forceFill($state)->save());

    return $generation->refresh();
}

function acceptedWith(string $status, ?string $lastSynced, int $i = 1): Generation
{
    return generationIn([
        'status' => $status,
        'provider_id' => "gen_{$i}",
        'rates' => generationPayload()['rates'],
        'last_synced_at' => $lastSynced === null ? null : now()->modify($lastSynced),
    ]);
}

function pushedSyncs(): array
{
    return Queue::pushed(SyncGeneration::class)->map(fn (SyncGeneration $job) => $job->generation->id)->sort()->values()->all();
}

it('polls accepted generations it has not heard about for a minute', function () {
    $quiet = acceptedWith('processing', '-2 minutes', 1);
    $never = acceptedWith('queued', null, 2);
    acceptedWith('processing', '-20 seconds', 3);
    generationIn([]); // pending, nothing to poll yet
    generationIn(['status' => 'failed', 'provider_id' => 'gen_4', 'failure_code' => 'generation_failed', 'last_synced_at' => now()->subHour()]);

    $this->artisan('generations:sync-stale')->assertSuccessful();

    expect(pushedSyncs())->toBe([$quiet->id, $never->id]);
    Queue::assertPushedOn('provider', SyncGeneration::class);
});

it('polls the longest-silent generations first, and only so many per run', function () {
    $oldest = acceptedWith('processing', '-1 hour', 0);
    foreach (range(1, SyncStaleGenerations::SYNC_LIMIT + 4) as $i) {
        acceptedWith('processing', '-5 minutes', $i);
    }

    $this->artisan('generations:sync-stale');

    Queue::assertPushed(SyncGeneration::class, SyncStaleGenerations::SYNC_LIMIT);
    expect(pushedSyncs())->toContain($oldest->id);
});

it('leaves most of the request budget to new submissions', function () {
    // Of our 50 requests a minute, a sweep leaves at least 20 for people pressing Generate.
    $sweep = SyncStaleGenerations::SYNC_LIMIT + SyncStaleGenerations::RESUBMIT_LIMIT;

    expect((int) config('pixelforge.requests_per_minute') - $sweep)->toBeGreaterThanOrEqual(20);
});

it('re-submits pending generations with no submit activity for two minutes', function () {
    $stuck = generationIn(['updated_at' => now()->subMinutes(3), 'created_at' => now()->subMinutes(3)]);
    generationIn(['updated_at' => now()->subSeconds(30), 'created_at' => now()->subMinutes(3)]);
    acceptedWith('queued', '-10 minutes');

    // Ignore the jobs CreateGeneration itself queued.
    Queue::fake();
    $this->artisan('generations:sync-stale');

    Queue::assertPushed(SubmitGeneration::class, 1);
    Queue::assertPushed(SubmitGeneration::class, fn (SubmitGeneration $job) => $job->generation->is($stuck));
});

it('gives up on generations Pixelforge never confirmed within an hour, for free', function () {
    $abandoned = generationIn(['created_at' => now()->subMinutes(61), 'updated_at' => now()->subMinutes(10)]);
    $young = generationIn(['created_at' => now()->subMinutes(59), 'updated_at' => now()->subMinutes(10)]);
    $acceptedLate = acceptedWith('queued', '-30 seconds');
    Generation::withoutTimestamps(fn () => $acceptedLate->forceFill(['created_at' => now()->subHours(2)])->save());

    Queue::fake();
    $this->artisan('generations:sync-stale');

    $abandoned->refresh();
    expect($abandoned->status)->toBe(GenerationStatus::Failed)
        ->and($abandoned->failure_code)->toBe('submission_unconfirmed')
        ->and(balanceOf($abandoned->user))->toBe('1.000000000')
        ->and($young->refresh()->status)->toBe(GenerationStatus::Pending)
        ->and($acceptedLate->refresh()->status)->toBe(GenerationStatus::Queued);
    Queue::assertNotPushed(SubmitGeneration::class, fn (SubmitGeneration $job) => $job->generation->is($abandoned));
});

it('runs both safety nets on a schedule, on one server at a time', function () {
    $events = collect(app(Schedule::class)->events())->keyBy(fn (Event $event) => trim(str($event->command)->after('artisan')->replace(["'", '"'], '')));

    expect($events['generations:sync-stale']->expression)->toBe('* * * * *')
        ->and($events['generations:sync-stale']->withoutOverlapping)->toBeTrue()
        ->and($events['generations:sync-stale']->onOneServer)->toBeTrue()
        ->and($events['webhooks:retry-unprocessed']->expression)->toBe('*/5 * * * *');
});
