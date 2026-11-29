<?php

namespace App\Reports;

use App\Enums\GenerationStatus;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;

/**
 * What users were charged, what Pixelforge charged us, and the difference, per UTC billing day and user.
 *
 * Only succeeded generations carry a charge (a database CHECK guarantees it), and each is counted on the
 * day Pixelforge billed it (`billed_on`, the UTC day it completed), so the provider cost column lines up
 * with GET /v1/usage day for day. Everything is summed from stored integers: no rounding happens here.
 */
final class ProfitReport
{
    /**
     * @return array{
     *     days: list<array{date: string, rows: list<array{user_id: int, email: string, generations: int, charge_nano: string, provider_cost_nano: string, profit_nano: string}>, total: array{generations: int, charge_nano: string, provider_cost_nano: string, profit_nano: string}}>,
     *     total: array{generations: int, charge_nano: string, provider_cost_nano: string, profit_nano: string}
     * }
     */
    public function build(CarbonImmutable $from, CarbonImmutable $to, ?int $userId = null): array
    {
        $rows = DB::table('generations')
            ->join('users', 'users.id', '=', 'generations.user_id')
            ->where('generations.status', GenerationStatus::Succeeded->value)
            ->whereBetween('generations.billed_on', [$from->toDateString(), $to->toDateString()])
            ->when($userId !== null, fn ($query) => $query->where('generations.user_id', $userId))
            ->groupBy('generations.billed_on', 'users.id', 'users.email')
            ->orderBy('generations.billed_on')
            ->orderBy('users.email')
            ->get([
                'generations.billed_on',
                'users.id as user_id',
                'users.email',
                DB::raw('COUNT(*) AS generations'),
                DB::raw('SUM(generations.charge_nano) AS charge_nano'),
                DB::raw('SUM(generations.provider_cost_nano) AS provider_cost_nano'),
            ])
            ->groupBy(fn (object $row): string => substr((string) $row->billed_on, 0, 10));

        $days = [];
        $grand = self::emptyTotal();

        // Every day in the range, newest first, including days with no generations.
        foreach (array_reverse(CarbonPeriod::create($from, $to)->toArray()) as $date) {
            $key = $date->toDateString();
            $dayRows = [];
            $dayTotal = self::emptyTotal();

            foreach ($rows->get($key, []) as $row) {
                $line = self::line((int) $row->generations, (int) $row->charge_nano, (int) $row->provider_cost_nano);
                $dayRows[] = ['user_id' => (int) $row->user_id, 'email' => (string) $row->email, ...self::format($line)];
                $dayTotal = self::add($dayTotal, $line);
            }

            $grand = self::add($grand, $dayTotal);
            $days[] = ['date' => $key, 'rows' => $dayRows, 'total' => self::format($dayTotal)];
        }

        return ['days' => $days, 'total' => self::format($grand)];
    }

    /**
     * @return array{generations: int, charge: int, cost: int}
     */
    private static function line(int $generations, int $charge, int $cost): array
    {
        return ['generations' => $generations, 'charge' => $charge, 'cost' => $cost];
    }

    /**
     * @return array{generations: int, charge: int, cost: int}
     */
    private static function emptyTotal(): array
    {
        return self::line(0, 0, 0);
    }

    /**
     * @param  array{generations: int, charge: int, cost: int}  $a
     * @param  array{generations: int, charge: int, cost: int}  $b
     * @return array{generations: int, charge: int, cost: int}
     */
    private static function add(array $a, array $b): array
    {
        return self::line($a['generations'] + $b['generations'], $a['charge'] + $b['charge'], $a['cost'] + $b['cost']);
    }

    /**
     * Money leaves as strings of nanodollars, so the browser never rounds it.
     *
     * @param  array{generations: int, charge: int, cost: int}  $line
     * @return array{generations: int, charge_nano: string, provider_cost_nano: string, profit_nano: string}
     */
    private static function format(array $line): array
    {
        return [
            'generations' => $line['generations'],
            'charge_nano' => (string) $line['charge'],
            'provider_cost_nano' => (string) $line['cost'],
            'profit_nano' => (string) ($line['charge'] - $line['cost']),
        ];
    }
}
