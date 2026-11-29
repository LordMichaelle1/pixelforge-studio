<?php

namespace App\Pixelforge;

use App\Pixelforge\Data\UsageReport;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * GET /v1/usage, cached for a minute so refreshing the admin report doesn't spend the request budget.
 */
final class UsageRepository
{
    private const int TTL_SECONDS = 60;

    public function __construct(
        private readonly PixelforgeClient $client,
        private readonly Cache $cache,
    ) {}

    public function between(CarbonImmutable $from, CarbonImmutable $to): UsageReport
    {
        $key = 'pixelforge:usage:'.$from->toDateString().':'.$to->toDateString();
        $cached = $this->cache->get($key);

        if (is_array($cached)) {
            return UsageReport::fromArray($cached);
        }

        $report = $this->client->usage($from, $to);
        $this->cache->put($key, $report->toArray(), self::TTL_SECONDS);

        return $report;
    }
}
