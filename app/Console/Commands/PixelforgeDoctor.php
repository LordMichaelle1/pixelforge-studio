<?php

namespace App\Console\Commands;

use App\Pixelforge\PixelforgeApiException;
use App\Pixelforge\PixelforgeClient;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/**
 * Run after a deploy (or when setting up locally) to confirm Pixelforge is wired up before anyone
 * pays for a generation. It only reads: pricing, and a one-item list to prove the key works.
 */
#[Signature('pixelforge:doctor')]
#[Description('Check the Pixelforge key, webhook secret and connectivity, and print the webhook URL to register')]
final class PixelforgeDoctor extends Command
{
    public function handle(PixelforgeClient $client): int
    {
        // Every check runs and prints, even after one fails, so one run shows everything to fix.
        $results = [
            $this->check('API key is set', (string) config('pixelforge.api_key') !== ''),
            $this->check('Webhook secret is set (whsec_...)', str_starts_with((string) config('pixelforge.webhook_secret'), 'whsec_')),
            $this->check('Queue runs on Redis', config('queue.default') === 'redis', required: false),
            $this->attempt('Pricing is reachable', fn () => $client->pricing()),
            $this->attempt('API key is accepted', fn () => $client->verifyKey()),
        ];

        $this->newLine();
        $this->line('Register this webhook URL on the key in the Pixelforge dashboard:');
        $this->line('  '.route('webhooks.pixelforge'));

        return in_array(false, $results, true) ? self::FAILURE : self::SUCCESS;
    }

    private function check(string $label, bool $passed, bool $required = true): bool
    {
        $this->components->twoColumnDetail($label, $passed ? '<fg=green>ok</>' : ($required ? '<fg=red>missing</>' : '<fg=yellow>check</>'));

        return $passed || ! $required;
    }

    /**
     * @param  callable(): mixed  $probe
     */
    private function attempt(string $label, callable $probe): bool
    {
        try {
            $probe();
        } catch (PixelforgeApiException $e) {
            $this->components->twoColumnDetail($label, "<fg=red>{$e->status} {$e->errorCode->value}</>");

            return false;
        } catch (Throwable $e) {
            $this->components->twoColumnDetail($label, '<fg=red>'.class_basename($e).'</>');

            return false;
        }

        $this->components->twoColumnDetail($label, '<fg=green>ok</>');

        return true;
    }
}
