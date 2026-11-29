<?php

use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

it('creates a verified admin with a one-time random password', function () {
    $this->artisan('admin:create', ['email' => 'reviewer@example.com'])
        ->expectsOutputToContain('Password (shown once):')
        ->assertSuccessful();

    $admin = User::query()->where('email', 'reviewer@example.com')->sole();
    expect($admin->isAdmin())->toBeTrue()
        ->and($admin->email_verified_at)->not->toBeNull()
        ->and(Hash::check('password', $admin->password))->toBeFalse();
});

it('promotes an existing account without touching its password', function () {
    $user = User::factory()->create(['email' => 'ops@example.com']);
    $hash = $user->password;

    $this->artisan('admin:create', ['email' => 'ops@example.com'])->assertSuccessful();

    expect($user->refresh()->is_admin)->toBeTrue()
        ->and($user->password)->toBe($hash);
});

it('refuses something that is not an email', function () {
    $this->artisan('admin:create', ['email' => 'not-an-email'])->assertFailed();
    expect(User::count())->toBe(0);
});

it('reconciles from the command line and fails on any difference', function (string $theirCost, int $exit) {
    Queue::fake();
    fakePricing();
    succeedAt(createGeneration(fundedUser('5.00')), '2026-11-04T10:00:00Z');
    Http::fake(['pixelforge.test/v1/usage*' => fn (Request $request) => Http::response(usagePayload($request['start_date'], $request['end_date'], [
        '2026-11-04' => ['generations' => 1, 'input_text_tokens' => 12, 'input_image_tokens' => 765, 'output_tokens' => 6450, 'reasoning_tokens' => 3184, 'cost_usd' => $theirCost],
    ]))]);

    $this->artisan('pixelforge:reconcile-usage', ['--from' => '2026-11-03', '--to' => '2026-11-04'])->assertExitCode($exit);
})->with([
    'matches' => ['0.305510000', 0],
    'one nanodollar apart' => ['0.305510001', 1],
]);

it('refuses a range Pixelforge cannot answer', function () {
    $this->artisan('pixelforge:reconcile-usage', ['--from' => '2026-01-01', '--to' => '2026-11-04'])->assertExitCode(2);
});
