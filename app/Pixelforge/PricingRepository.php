<?php

namespace App\Pixelforge;

use App\Pixelforge\Data\PricingData;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Log;
use UnexpectedValueException;

/**
 * Current Pixelforge pricing, cached for five minutes. If the provider is unreachable we keep
 * quoting the last pricing we saw rather than blocking estimates; billing never depends on this,
 * because each generation is settled at the rates Pixelforge returns on it.
 */
final class PricingRepository
{
    public const string CURRENT_KEY = 'pixelforge:pricing';

    public const string LAST_GOOD_KEY = 'pixelforge:pricing:last-good';

    private const int TTL_SECONDS = 300;

    private const int FALLBACK_TTL_SECONDS = 30;

    public function __construct(
        private readonly PixelforgeClient $client,
        private readonly Cache $cache,
    ) {}

    /**
     * @throws PricingUnavailable when the provider fails and no pricing has ever been fetched
     */
    public function current(): PricingData
    {
        $cached = $this->cache->get(self::CURRENT_KEY);

        if (is_array($cached)) {
            return PricingData::fromArray($cached);
        }

        try {
            $pricing = $this->client->pricing();
        } catch (ConnectionException|PixelforgeApiException|UnexpectedValueException $e) {
            return $this->lastGood($e);
        }

        $this->cache->put(self::CURRENT_KEY, $pricing->toArray(), self::TTL_SECONDS);
        $this->cache->forever(self::LAST_GOOD_KEY, $pricing->toArray());

        return $pricing;
    }

    private function lastGood(ConnectionException|PixelforgeApiException|UnexpectedValueException $cause): PricingData
    {
        $lastGood = $this->cache->get(self::LAST_GOOD_KEY);

        if (! is_array($lastGood)) {
            throw new PricingUnavailable('Pixelforge pricing is unavailable and none is cached.', previous: $cause);
        }

        Log::warning('Pixelforge pricing fetch failed, using the last known pricing.', ['error' => $cause->getMessage()]);

        // Back off briefly so an outage doesn't turn every estimate into a provider request.
        $this->cache->put(self::CURRENT_KEY, $lastGood, self::FALLBACK_TTL_SECONDS);

        return PricingData::fromArray($lastGood);
    }
}
