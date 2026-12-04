<?php

use App\Actions\ApplyProviderSnapshot;
use App\Pixelforge\Data\GenerationData;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

// A 1x1 PNG, so the History card shows an image without the browser fetching anything external.
const TINY_PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

/**
 * Pixelforge accepts the generation, echoing back the metadata the form's uuid was sent in.
 */
function acceptSubmissions(): void
{
    Http::fake([
        'pixelforge.test/v1/pricing' => Http::response(pricingPayload()),
        'pixelforge.test/v1/generations' => fn (Request $request) => Http::response(
            generationPayload(['metadata' => $request['metadata']]),
            202,
        ),
    ]);
}

it('shows the price before submitting and blocks what the balance cannot cover', function () {
    fakePricing();
    $this->actingAs(fundedUser('0.40'));

    // 400 characters, High, Landscape, no references: up to 0.358575000 at Pixelforge, 0.448218750 to us.
    visit('/generate')
        ->assertSee('Generate an image')
        ->type('prompt', str_repeat('a', 400))
        ->click('Landscape')
        ->click('High')
        ->assertSee('Up to $0.4483')
        ->assertSee('As low as')
        ->assertSee('You need $0.4483 and you have $0.4000.')
        ->assertSee('Buy credits to continue')
        ->assertNoJavaScriptErrors();
});

it('takes a generation from the form to a charged image in history', function () {
    acceptSubmissions();
    $user = fundedUser('1.00');
    $this->actingAs($user);

    $page = visit('/generate')
        ->type('prompt', str_repeat('a', 400))
        ->click('Landscape')
        ->click('High')
        ->assertSee('Up to $0.4483')
        ->assertSee('$0.5517') // balance after reserving
        ->click('main button[type="submit"]')
        ->assertPathIs('/generations')
        ->assertSee('Generation submitted. Up to $0.4483 is reserved until it finishes.')
        ->assertSee('Queued')
        ->assertSee('Estimated')
        ->assertSee('$0.3387 to $0.4483')
        ->assertSee('Reserved');

    // Pixelforge finishes it; History notices on its next poll.
    $generation = $user->generations()->sole();
    app(ApplyProviderSnapshot::class)->handle(GenerationData::fromArray(succeededPayload([
        'metadata' => ['generation_id' => $generation->uuid],
        'image_url' => TINY_PNG,
        'image_url_expires_at' => now()->addDay()->toIso8601ZuluString(),
    ])), 'webhook');

    // The card keeps the estimate it was quoted next to what it actually cost.
    $page->assertSee('Ready')
        ->assertSee('Charged')
        ->assertSee('$0.3387 to $0.4483')
        ->assertDontSee('Reserved')
        ->assertSee('Image ready. Charged $0.3819.')
        ->assertSee('$0.6181') // header balance: 1.00 - 0.381887500, rounded down
        ->assertDontSee('Open full size')
        ->click('button[aria-label="View the full image"]')
        ->assertSee('Open full size')
        ->keys('[role="dialog"]', 'Escape')
        ->assertDontSee('Open full size')
        ->assertNoJavaScriptErrors();
});

it('explains a rejected prompt and charges nothing', function () {
    Http::fake([
        'pixelforge.test/v1/pricing' => Http::response(pricingPayload()),
        'pixelforge.test/v1/generations' => Http::response(errorPayload('content_policy_violation', 'The prompt was rejected.'), 400),
    ]);
    $this->actingAs(fundedUser('1.00'));

    visit('/generate')
        ->type('prompt', 'a lighthouse [blocked]')
        ->assertSee('Up to $')
        ->click('main button[type="submit"]')
        ->assertPathIs('/generations')
        ->assertSee('Failed')
        ->assertSee('The prompt was rejected.')
        ->assertSee('You were not charged.')
        ->assertSee('Estimated')
        ->assertSee('Not charged')
        ->assertSee('Try again')
        ->assertSee('$1.0000')
        ->assertNoJavaScriptErrors();
});
