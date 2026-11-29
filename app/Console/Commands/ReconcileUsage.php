<?php

namespace App\Console\Commands;

use App\Http\Requests\Admin\ReportRequest;
use App\Pixelforge\PixelforgeClient;
use App\Reports\UsageReconciliation;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('pixelforge:reconcile-usage {--from= : First UTC day (YYYY-MM-DD), default 7 days ago} {--to= : Last UTC day, default today}')]
#[Description('Compare our recorded provider costs with GET /v1/usage day by day; exits 1 on any mismatch')]
final class ReconcileUsage extends Command
{
    public function handle(PixelforgeClient $client, UsageReconciliation $reconciliation): int
    {
        $to = $this->day($this->option('to')) ?? CarbonImmutable::now('UTC')->startOfDay();
        $from = $this->day($this->option('from')) ?? $to->subDays(ReportRequest::DEFAULT_DAYS - 1);

        if ($from->greaterThan($to) || $from->diffInDays($to) + 1 > ReportRequest::MAX_DAYS) {
            $this->components->error('Choose a range of 1 to '.ReportRequest::MAX_DAYS.' days.');

            return self::INVALID;
        }

        // Always fresh: this is the check, so no cache.
        $result = $reconciliation->compare($from, $to, $client->usage($from, $to));

        $this->table(
            ['Day', 'Ours', 'Pixelforge', 'Match'],
            array_map(fn (array $day): array => [
                $day['date'],
                "{$day['ours']['generations']} / \${$day['ours']['cost_usd']}",
                $day['pixelforge'] === null ? 'missing' : "{$day['pixelforge']['generations']} / \${$day['pixelforge']['cost_usd']}",
                $day['matches'] ? 'yes' : 'NO',
            ], $result['days']),
        );

        if ($result['matches']) {
            $this->components->info('Every day matches Pixelforge.');

            return self::SUCCESS;
        }

        $this->components->error("{$result['mismatched_days']} day(s) differ from Pixelforge.");

        return self::FAILURE;
    }

    private function day(mixed $value): ?CarbonImmutable
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1
            ? CarbonImmutable::parse($value, 'UTC')->startOfDay()
            : null;
    }
}
