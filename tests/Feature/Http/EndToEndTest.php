<?php

use App\Models\User;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * The whole path on real rows: buy credits, see the price, submit the form, the queued job reaches the
 * (faked) Pixelforge API, a signed webhook reports success, and History shows the actual cost.
 */
it('takes a generation from the form to a charged image in history', function () {
    fakePricing();
    $user = User::factory()->create();
    $this->actingAs($user);
    $uuid = '6f1c2a9e-3b7d-4e0a-9c55-2d8f1b4e7a10';

    $this->post(route('credits.store'), ['pack' => 5, 'token' => '0b6f2c1e-8a4d-4f3b-9e7a-1c2d3e4f5a6b']);

    $this->postJson(route('generations.estimate'), [
        'prompt' => 'A lighthouse on a cliff at dawn, oil painting',
        'size' => '1536x1024',
        'quality' => 'high',
        'reference_images' => ['https://example.com/style.png'],
    ])->assertJsonPath('affordable', true);

    // The sync queue runs SubmitGeneration as soon as the form commits.
    Http::fake(['pixelforge.test/v1/generations' => Http::response(generationPayload(['metadata' => ['generation_id' => $uuid]]), 202)]);
    $this->post(route('generations.store'), [
        'uuid' => $uuid,
        'prompt' => 'A lighthouse on a cliff at dawn, oil painting',
        'size' => '1536x1024',
        'quality' => 'high',
        'reference_images' => ['https://example.com/style.png'],
    ])->assertRedirect(route('generations.index'));

    $this->get(route('generations.index'))->assertInertia(fn (Assert $page) => $page
        ->loadDeferredProps(fn (Assert $reload) => $reload->where('generations.data.0.status', 'queued')));

    deliverWebhook($this, 'evt_1', 'generation.succeeded', succeededPayload(['metadata' => ['generation_id' => $uuid]]))
        ->assertStatus(202);

    // Worst case was 0.3680 at +25%; the actual 0.305510000 provider cost is charged as 0.381887500.
    $this->get(route('generations.index'))->assertInertia(fn (Assert $page) => $page
        ->where('billing.balance_nano', '4618112500')
        ->loadDeferredProps(fn (Assert $reload) => $reload
            ->where('generations.data.0.status', 'succeeded')
            ->where('generations.data.0.charge_nano', '381887500')));

    $this->artisan('ledger:verify')->assertSuccessful();
});
