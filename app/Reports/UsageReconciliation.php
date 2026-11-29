<?php

namespace App\Reports;

use App\Enums\GenerationStatus;
use App\Money\Usd;
use App\Pixelforge\Data\UsageDay;
use App\Pixelforge\Data\UsageReport;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;

/**
 * Our own records, per UTC billing day, next to what Pixelforge billed this key (GET /v1/usage).
 * A day matches only when the generation count, all four token sums and the exact cost are equal.
 * Usage is per API key, so this always covers every user, whatever the report is filtered to.
 */
final class UsageReconciliation
{
    /**
     * @return array{days: list<array{date: string, ours: array<string, int|string>, pixelforge: array<string, int|string>|null, matches: bool}>, matches: bool, mismatched_days: int}
     */
    public function compare(CarbonImmutable $from, CarbonImmutable $to, UsageReport $usage): array
    {
        $ours = DB::table('generations')
            ->where('status', GenerationStatus::Succeeded->value)
            ->whereBetween('billed_on', [$from->toDateString(), $to->toDateString()])
            ->groupBy('billed_on')
            ->get([
                'billed_on',
                DB::raw('COUNT(*) AS generations'),
                DB::raw('SUM(input_text_tokens) AS input_text_tokens'),
                DB::raw('SUM(input_image_tokens) AS input_image_tokens'),
                DB::raw('SUM(output_tokens) AS output_tokens'),
                DB::raw('SUM(reasoning_tokens) AS reasoning_tokens'),
                DB::raw('SUM(provider_cost_nano) AS provider_cost_nano'),
            ])
            ->keyBy(fn (object $row): string => substr((string) $row->billed_on, 0, 10));

        $days = [];

        foreach (array_reverse(CarbonPeriod::create($from, $to)->toArray()) as $date) {
            $key = $date->toDateString();
            $row = $ours->get($key);
            $mine = new UsageDay(
                $key,
                (int) ($row->generations ?? 0),
                (int) ($row->input_text_tokens ?? 0),
                (int) ($row->input_image_tokens ?? 0),
                (int) ($row->output_tokens ?? 0),
                (int) ($row->reasoning_tokens ?? 0),
                Usd::nano((int) ($row->provider_cost_nano ?? 0)),
            );
            $theirs = $usage->day($key);

            $days[] = [
                'date' => $key,
                'ours' => self::present($mine),
                'pixelforge' => $theirs === null ? null : self::present($theirs),
                'matches' => $theirs !== null && self::same($mine, $theirs),
            ];
        }

        $mismatched = count(array_filter($days, fn (array $day): bool => ! $day['matches']));

        return ['days' => $days, 'matches' => $mismatched === 0, 'mismatched_days' => $mismatched];
    }

    private static function same(UsageDay $a, UsageDay $b): bool
    {
        return $a->generations === $b->generations
            && $a->inputTextTokens === $b->inputTextTokens
            && $a->inputImageTokens === $b->inputImageTokens
            && $a->outputTokens === $b->outputTokens
            && $a->reasoningTokens === $b->reasoningTokens
            && $a->cost->equals($b->cost);
    }

    /**
     * @return array<string, int|string>
     */
    private static function present(UsageDay $day): array
    {
        return [
            'generations' => $day->generations,
            'input_text_tokens' => $day->inputTextTokens,
            'input_image_tokens' => $day->inputImageTokens,
            'output_tokens' => $day->outputTokens,
            'reasoning_tokens' => $day->reasoningTokens,
            // Exact, nine places, exactly as Pixelforge writes cost_usd.
            'cost_usd' => $day->cost->toDecimalString(),
        ];
    }
}
