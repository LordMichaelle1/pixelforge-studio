<?php

use App\Actions\ApplyProviderSnapshot;
use App\Actions\CreateGeneration;
use App\Billing\Ledger;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Models\Generation;
use App\Models\User;
use App\Money\Usd;
use App\Pixelforge\Data\GenerationData;
use App\Pixelforge\Data\PricingData;
use App\Pixelforge\Signature;
use Carbon\CarbonPeriod;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

// Real pages in Chromium (Playwright), served in this process, so Http::fake and the database are shared.
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Browser');

// Real concurrent transactions need committed rows that other connections can see, so no wrapping transaction.
pest()->extend(TestCase::class)
    ->use(DatabaseTruncation::class)
    ->in('Concurrency');

/**
 * The GET /v1/pricing sample from the Pixelforge docs.
 *
 * @return array<string, mixed>
 */
function pricingPayload(): array
{
    return json_decode((string) file_get_contents(__DIR__.'/Fixtures/pixelforge/pricing.json'), true, flags: JSON_THROW_ON_ERROR);
}

function docsPricing(): PricingData
{
    return PricingData::fromArray(pricingPayload());
}

/**
 * Serves the docs pricing sample from the faked Pixelforge API.
 */
function fakePricing(): void
{
    Http::fake(['pixelforge.test/v1/pricing' => Http::response(pricingPayload())]);
}

/**
 * The docs worked example: 400 characters, 2 references, high, 1536x1024. Charge range 0.357781250 to 0.467343750.
 *
 * @param  array<string, mixed>  $overrides
 */
function createGeneration(User $user, array $overrides = []): Generation
{
    $input = array_merge([
        'uuid' => (string) Str::uuid(),
        'prompt' => str_repeat('a', 400),
        'size' => ImageSize::Landscape,
        'quality' => ImageQuality::High,
        'referenceImages' => ['https://example.com/a.png', 'https://example.com/b.png'],
    ], $overrides);

    return app(CreateGeneration::class)->handle(
        $user,
        $input['uuid'],
        $input['prompt'],
        $input['size'],
        $input['quality'],
        $input['referenceImages'],
    );
}

function fundedUser(string $balance): User
{
    $user = User::factory()->create();

    if ($balance !== '0') {
        app(Ledger::class)->purchase($user, Usd::fromDecimalString($balance), (string) Str::uuid());
    }

    return $user->refresh();
}

function balanceOf(User $user): string
{
    return Usd::nano($user->refresh()->balance_nano)->toDecimalString();
}

/**
 * A Pixelforge generation object (the docs example), for faked responses.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function generationPayload(array $overrides = []): array
{
    return array_merge([
        'id' => 'gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K',
        'object' => 'generation',
        'status' => 'queued',
        'prompt' => 'A lighthouse on a cliff at dawn, oil painting',
        'size' => '1536x1024',
        'quality' => 'high',
        'reference_images' => [],
        'metadata' => [],
        'image_url' => null,
        'image_url_expires_at' => null,
        'usage' => null,
        'rates' => ['input_text_tokens' => '5.00', 'input_image_tokens' => '10.00', 'output_tokens' => '40.00', 'reasoning_tokens' => '12.50'],
        'error' => null,
        'created_at' => '2026-11-04T14:03:11Z',
        'started_at' => null,
        'completed_at' => null,
    ], $overrides);
}

/**
 * The docs succeeded example: provider cost 0.305510000, charge at +25% 0.381887500.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function succeededPayload(array $overrides = []): array
{
    return generationPayload(array_merge([
        'status' => 'succeeded',
        'image_url' => 'https://pixelforge.promptedit.dev/images/gen_01JC2Z8Q4N6V0M3H7X5T9R2B1K.png?expires=1762351409&signature=abc',
        'image_url_expires_at' => '2026-11-05T14:03:29Z',
        'usage' => ['input_text_tokens' => 12, 'input_image_tokens' => 765, 'output_tokens' => 6450, 'reasoning_tokens' => 3184, 'total_tokens' => 10411],
        'started_at' => '2026-11-04T14:03:13Z',
        'completed_at' => '2026-11-04T14:03:29Z',
    ], $overrides));
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function failedPayload(array $overrides = []): array
{
    return generationPayload(array_merge([
        'status' => 'failed',
        'error' => ['code' => 'generation_failed', 'message' => 'The model could not produce an image for this prompt.'],
        'started_at' => '2026-11-04T14:03:13Z',
        'completed_at' => '2026-11-04T14:03:20Z',
    ], $overrides));
}

/**
 * @return array{error: array{type: string, code: string, message: string}}
 */
function errorPayload(string $code, string $message = 'Rejected.'): array
{
    return ['error' => ['type' => 'invalid_request_error', 'code' => $code, 'message' => $message]];
}

/**
 * Runs $work in $workers forked processes, each on its own database connection, all released at once.
 *
 * @param  Closure(int): string  $work
 * @return list<string> each worker's result, or the class of what it threw
 */
function race(int $workers, Closure $work): array
{
    $dir = storage_path('framework/testing/race-'.bin2hex(random_bytes(6)));
    mkdir($dir, recursive: true);

    // Children must never share the parent's socket.
    DB::disconnect();
    $pids = [];

    for ($i = 0; $i < $workers; $i++) {
        $pid = pcntl_fork();

        if ($pid === 0) {
            try {
                DB::reconnect();
                DB::select('SELECT 1');
                $deadline = microtime(true) + 10;

                while (! file_exists("{$dir}/go") && microtime(true) < $deadline) {
                    usleep(1_000);
                }

                $result = $work($i);
            } catch (Throwable $e) {
                $result = $e::class;
            }

            file_put_contents("{$dir}/{$i}", $result);
            // Say goodbye to Postgres properly, then skip PHPUnit's shutdown handlers in the child.
            DB::disconnect();
            posix_kill(posix_getpid(), SIGKILL);
        }

        $pids[] = $pid;
    }

    usleep(300_000);
    touch("{$dir}/go");

    // Never let a stuck worker hang the suite: give up after 30 seconds and fail loudly.
    $deadline = microtime(true) + 30;
    $running = $pids;

    while ($running !== [] && microtime(true) < $deadline) {
        $running = array_values(array_filter($running, fn (int $pid): bool => pcntl_waitpid($pid, $status, WNOHANG) === 0));
        usleep(5_000);
    }

    foreach ($running as $pid) {
        posix_kill($pid, SIGKILL);
        pcntl_waitpid($pid, $status);
    }

    if ($running !== []) {
        throw new RuntimeException(count($running).' race worker(s) did not finish within 30 seconds.');
    }

    $results = array_map(fn (int $i): string => (string) @file_get_contents("{$dir}/{$i}"), range(0, $workers - 1));
    array_map('unlink', glob("{$dir}/*") ?: []);
    rmdir($dir);

    return $results;
}

/**
 * Posts a webhook event to our endpoint, signed like Pixelforge signs it.
 *
 * @param  array<string, mixed>  $generation  the data.object generation
 */
function deliverWebhook(TestCase $test, string $eventId, string $type, array $generation, ?string $signature = null, int $attempt = 1): TestResponse
{
    $body = json_encode([
        'id' => $eventId,
        'object' => 'event',
        'type' => $type,
        'created_at' => '2026-11-04T14:03:29Z',
        'data' => ['object' => $generation],
    ], JSON_THROW_ON_ERROR);

    return postSignedWebhook($test, $body, $signature, $attempt);
}

function postSignedWebhook(TestCase $test, string $body, ?string $signature = null, int $attempt = 1): TestResponse
{
    $signature ??= app(Signature::class)->sign($body, now()->getTimestamp());

    return $test->call('POST', '/webhooks/pixelforge', server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_PIXELFORGE_SIGNATURE' => $signature,
        'HTTP_PIXELFORGE_DELIVERY_ATTEMPT' => (string) $attempt,
    ], content: $body);
}

/**
 * Runs $callback with the queue faked, then puts the real (sync) queue back.
 *
 * @template T
 *
 * @param  Closure(): T  $callback
 * @return T
 */
function withQueueFaked(Closure $callback): mixed
{
    $real = Queue::getFacadeRoot();
    Queue::fake();

    try {
        return $callback();
    } finally {
        Queue::swap($real);
    }
}

/**
 * A GET /v1/usage response with one row per given day (missing keys default to zero).
 *
 * @param  array<string, array<string, int|string>>  $days  date => partial usage row
 * @return array<string, mixed>
 */
function usagePayload(string $from, string $to, array $days = []): array
{
    $zero = ['generations' => 0, 'input_text_tokens' => 0, 'input_image_tokens' => 0, 'output_tokens' => 0, 'reasoning_tokens' => 0, 'cost_usd' => '0.000000000'];
    $rows = [];

    foreach (CarbonPeriod::create($from, $to) as $date) {
        $rows[] = ['date' => $date->toDateString(), ...$zero, ...($days[$date->toDateString()] ?? [])];
    }

    return ['object' => 'usage', 'start_date' => $from, 'end_date' => $to, 'data' => $rows, 'total' => $zero];
}

/**
 * Settles a generation as the docs succeeded example (provider cost 0.305510000, charge 0.381887500),
 * completed at the given UTC time.
 */
function succeedAt(Generation $generation, string $completedAt): void
{
    app(ApplyProviderSnapshot::class)->handle(GenerationData::fromArray(succeededPayload([
        'id' => 'gen_'.$generation->id,
        'metadata' => ['generation_id' => $generation->uuid],
        'completed_at' => $completedAt,
        'image_url_expires_at' => now()->addDay()->toIso8601ZuluString(),
    ])), 'webhook');
}
