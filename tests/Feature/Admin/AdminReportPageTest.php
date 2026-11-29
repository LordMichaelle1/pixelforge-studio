<?php

use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Queue::fake();
    $this->travelTo(now()->setDate(2026, 11, 10)->setTime(12, 0));
});

function admin(): User
{
    $user = User::factory()->create();
    $user->forceFill(['is_admin' => true])->save();

    return $user;
}

function fakeUsage(array $days = [], int $status = 200): void
{
    Http::fake([
        'pixelforge.test/v1/pricing' => Http::response(pricingPayload()),
        'pixelforge.test/v1/usage*' => $status === 200
            ? fn (Request $request) => Http::response(usagePayload($request['start_date'], $request['end_date'], $days))
            : Http::response(errorPayload('overloaded'), $status),
    ]);
}

it('is for operators only', function (Closure $who, int $status) {
    fakeUsage();

    $this->actingAs($who())->get(route('admin.report'))->assertStatus($status);
})->with([
    'admin flag' => [fn () => admin(), 200],
    'listed in ADMIN_EMAILS' => [function () {
        config(['pixelforge.admin_emails' => ['ops@example.com']]);

        return User::factory()->create(['email' => 'ops@example.com']);
    }, 200],
    'ordinary user' => [fn () => User::factory()->create(), 403],
]);

it('sends guests to log in', function () {
    $this->get(route('admin.report'))->assertRedirect(route('login'));
});

it('shows the link only to operators', function (bool $isAdmin) {
    $user = $isAdmin ? admin() : User::factory()->create();

    $this->actingAs($user)->get(route('generations.create'))
        ->assertInertia(fn (Assert $page) => $page->where('auth.can.viewAdminReport', $isAdmin));
})->with([true, false]);

it('defaults to the last seven UTC days and renders the report from our records', function () {
    fakeUsage();
    $user = fundedUser('5.00');
    succeedAt(createGeneration($user), '2026-11-09T08:00:00Z');

    $this->actingAs(admin())->get(route('admin.report'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Report')
            ->where('filters', ['from' => '2026-11-04', 'to' => '2026-11-10', 'user' => null])
            ->has('report.days', 7)
            ->where('report.total.charge_nano', '381887500')
            ->where('report.total.provider_cost_nano', '305510000')
            ->missing('reconciliation'));
});

it('loads the comparison with Pixelforge after the page paints', function () {
    fakeUsage(['2026-11-09' => [
        'generations' => 1, 'input_text_tokens' => 12, 'input_image_tokens' => 765,
        'output_tokens' => 6450, 'reasoning_tokens' => 3184, 'cost_usd' => '0.305510000',
    ]]);
    succeedAt(createGeneration(fundedUser('5.00')), '2026-11-09T08:00:00Z');

    $this->actingAs(admin())->get(route('admin.report'))
        ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload
            ->where('reconciliation.available', true)
            ->where('reconciliation.matches', true)
            ->has('reconciliation.days', 7)));

    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/usage')
        && $request['start_date'] === '2026-11-04' && $request['end_date'] === '2026-11-10');
});

it('still shows our numbers when Pixelforge usage is unavailable', function () {
    fakeUsage(status: 503);

    $this->actingAs(admin())->get(route('admin.report'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('report.days', 7)
            ->loadDeferredProps(fn (Assert $reload) => $reload->where('reconciliation.available', false)));
});

it('asks Pixelforge at most once a minute for the same range', function () {
    fakeUsage();
    $admin = admin();

    foreach (range(1, 3) as $i) {
        $this->actingAs($admin)->get(route('admin.report'))
            ->assertInertia(fn (Assert $page) => $page->loadDeferredProps(fn (Assert $reload) => $reload->has('reconciliation')));
    }

    Http::assertSentCount(1);
});

it('filters by date range and user on the server', function () {
    fakeUsage();
    $alice = fundedUser('5.00');
    $bob = fundedUser('5.00');
    succeedAt(createGeneration($alice), '2026-11-02T08:00:00Z');
    succeedAt(createGeneration($bob), '2026-11-02T09:00:00Z');

    $this->actingAs(admin())->get(route('admin.report', ['from' => '2026-11-01', 'to' => '2026-11-03', 'user' => $bob->id]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('filters.user', $bob->id)
            ->has('report.days', 3)
            ->where('report.total.generations', 1)
            ->where('report.days.1.rows.0.email', $bob->email));
});

it('rejects ranges it cannot reconcile', function (array $query, string $field) {
    $this->actingAs(admin())->get(route('admin.report', $query))->assertSessionHasErrors($field);
})->with([
    'start after end' => [['from' => '2026-11-05', 'to' => '2026-11-01'], 'from'],
    'more than 92 days' => [['from' => '2026-08-01', 'to' => '2026-11-10'], 'from'],
    'not a date' => [['from' => 'yesterday'], 'from'],
    'unknown user' => [['user' => 999999], 'user'],
]);

it('accepts exactly 92 days', function () {
    fakeUsage();

    $this->actingAs(admin())->get(route('admin.report', ['from' => '2026-08-11', 'to' => '2026-11-10']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('report.days', 92));
});

it('opens Horizon to the same operators', function () {
    $gate = Gate::forUser(admin());

    expect($gate->allows('viewHorizon'))->toBeTrue()
        ->and(Gate::forUser(User::factory()->create())->allows('viewHorizon'))->toBeFalse();
});
