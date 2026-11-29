<?php

use App\Accounts\AccountClosed;
use App\Accounts\WebhookPayloadRedactor;
use App\Actions\AnonymiseUser;
use App\Enums\GenerationStatus;
use App\Enums\WebhookOutcome;
use App\Models\Generation;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Reports\ProfitReport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

beforeEach(fn () => fakePricing());

const SECRET_PROMPT = 'My neighbour Ada Okafor at 12 Marina Road, as a watercolour';

/**
 * A user whose one generation was settled by a signed webhook, so the account has money history and a stored payload.
 */
function settledAccount(TestCase $test): Generation
{
    $generation = withQueueFaked(fn () => createGeneration(fundedUser('1.00'), ['prompt' => SECRET_PROMPT]));

    deliverWebhook($test, 'evt_settle', 'generation.succeeded', settledWebhookObject($generation))->assertStatus(202);

    return $generation->refresh();
}

/**
 * @return array<string, mixed>
 */
function settledWebhookObject(Generation $generation): array
{
    return succeededPayload([
        'id' => 'gen_'.$generation->id,
        'prompt' => SECRET_PROMPT,
        'reference_images' => ['https://example.com/ada.png'],
        'metadata' => ['generation_id' => $generation->uuid],
        'image_url_expires_at' => now()->addDay()->toIso8601ZuluString(),
    ]);
}

function deleteAccount(User $user): TestResponse
{
    return test()->actingAs($user)->from(route('profile.edit'))->delete(route('profile.destroy'), ['password' => 'password']);
}

it('anonymises the account and keeps every number the books need', function () {
    $generation = settledAccount($this);
    $user = $generation->user;
    $user->forceFill(['is_admin' => true])->save();
    $email = $user->email;
    DB::table('password_reset_tokens')->insert(['email' => $email, 'token' => Hash::make('t'), 'created_at' => now()]);
    DB::table('sessions')->insert(['id' => 'other-device', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()]);
    $entries = LedgerEntry::query()->orderBy('id')->get()->toArray();

    deleteAccount($user)->assertSessionHasNoErrors()->assertRedirect(route('home'));

    $this->assertGuest();
    $user->refresh();
    expect($user->name)->toBe('Deleted user')
        ->and($user->email)->toBe("deleted-user-{$user->id}@anonymised.invalid")
        ->and($user->anonymised_at)->not->toBeNull()
        ->and($user->is_admin)->toBeFalse()
        ->and(Hash::check('password', $user->password))->toBeFalse()
        ->and(DB::table('sessions')->where('user_id', $user->id)->exists())->toBeFalse()
        ->and(DB::table('password_reset_tokens')->where('email', $email)->exists())->toBeFalse();

    $generation->refresh();
    expect($generation->prompt)->toBe('')
        ->and($generation->reference_images)->toBe([])
        ->and($generation->image_url)->toBeNull()
        ->and($generation->status)->toBe(GenerationStatus::Succeeded)
        ->and($generation->charge_nano)->toBe(381_887_500)
        ->and($generation->provider_cost_nano)->toBe(305_510_000)
        ->and($generation->input_text_tokens)->not->toBeNull();

    // The ledger is untouched, and the leftover credit stays on the row, so the balance still equals the entries.
    expect(LedgerEntry::query()->orderBy('id')->get()->toArray())->toBe($entries)
        ->and(balanceOf($user))->toBe('0.618112500');
    $this->artisan('ledger:verify')->assertExitCode(0);

    $payload = WebhookEvent::query()->sole()->payload;
    expect($payload)->not->toContain('Ada Okafor')
        ->not->toContain('ada.png')
        ->and(json_decode($payload, true)['data']['object']['usage'])->toBe(succeededPayload()['usage']);
});

it('no longer lets anyone sign in with the old email and password', function () {
    $user = fundedUser('0');
    $email = $user->email;

    deleteAccount($user);
    $this->post(route('login.store'), ['email' => $email, 'password' => 'password']);

    $this->assertGuest();
});

it('keeps the deleted account\'s generations in the admin report under the placeholder email', function () {
    $generation = settledAccount($this);
    $before = app(ProfitReport::class)->build(CarbonImmutable::parse('2026-11-04'), CarbonImmutable::parse('2026-11-04'));

    app(AnonymiseUser::class)->handle($generation->user);

    $after = app(ProfitReport::class)->build(CarbonImmutable::parse('2026-11-04'), CarbonImmutable::parse('2026-11-04'));
    expect($after['total'])->toBe($before['total'])
        ->and($after['total']['generations'])->toBe(1)
        ->and($after['days'][0]['rows'][0]['email'])->toBe("deleted-user-{$generation->user_id}@anonymised.invalid");
});

it('refuses while a generation is still running, because its money is still held', function () {
    $generation = withQueueFaked(fn () => createGeneration(fundedUser('1.00')));
    $user = $generation->user;

    deleteAccount($user)
        ->assertSessionHasErrors(['password' => 'One of your generations is still running. You can delete your account once it finishes.'])
        ->assertRedirect(route('profile.edit'));

    $this->assertAuthenticatedAs($user);
    expect($user->refresh()->anonymised_at)->toBeNull()
        ->and($generation->refresh()->prompt)->not->toBe('');
});

it('counts every running generation in the refusal', function () {
    $user = fundedUser('2.00');
    withQueueFaked(fn () => [createGeneration($user), createGeneration($user)]);

    deleteAccount($user)->assertSessionHasErrors(['password' => '2 of your generations are still running. You can delete your account once they finish.']);
});

it('still asks for the current password', function () {
    $user = fundedUser('0');

    $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'wrong'])->assertSessionHasErrors('password');

    expect($user->refresh()->anonymised_at)->toBeNull();
});

it('stores a late redelivery without the prompt and does not charge again', function () {
    $generation = settledAccount($this);
    app(AnonymiseUser::class)->handle($generation->user);

    deliverWebhook($this, 'evt_late', 'generation.succeeded', settledWebhookObject($generation), attempt: 4)->assertStatus(202);

    $late = WebhookEvent::query()->where('event_id', 'evt_late')->sole();
    expect($late->outcome)->toBe(WebhookOutcome::Stale)
        ->and($late->payload)->not->toContain('Ada Okafor')
        ->and(LedgerEntry::query()->where('type', 'charge')->count())->toBe(1)
        ->and(balanceOf($generation->user))->toBe('0.618112500');
});

it('keeps the prompt in webhooks for accounts that still exist', function () {
    settledAccount($this);

    expect(WebhookEvent::query()->sole()->payload)->toContain('Ada Okafor');
});

it('rejects a hold for an account deleted while the request was running, and saves nothing', function () {
    $user = fundedUser('1.00');
    app(AnonymiseUser::class)->handle($user);

    expect(fn () => withQueueFaked(fn () => createGeneration($user)))->toThrow(AccountClosed::class);

    expect(Generation::query()->count())->toBe(0)
        ->and(balanceOf($user))->toBe('1.000000000');
});

it('does nothing the second time', function () {
    $user = fundedUser('0');
    app(AnonymiseUser::class)->handle($user);
    $first = $user->refresh()->anonymised_at;

    $this->travel(1)->minutes();
    app(AnonymiseUser::class)->handle($user);

    expect($user->refresh()->anonymised_at->equalTo($first))->toBeTrue();
});

it('leaves a payload it cannot read as it is', function () {
    expect(WebhookPayloadRedactor::redact('not json'))->toBe('not json')
        ->and(WebhookPayloadRedactor::redact('{"data":{"object":{"id":"gen_1"}}}'))->toBe('{"data":{"object":{"id":"gen_1"}}}');
});
