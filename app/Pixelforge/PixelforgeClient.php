<?php

namespace App\Pixelforge;

use App\Models\Generation;
use App\Pixelforge\Data\CreatedGeneration;
use App\Pixelforge\Data\GenerationData;
use App\Pixelforge\Data\PricingData;
use App\Pixelforge\Data\UsageReport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * Thin HTTP client for the Pixelforge API. It never retries: retries belong to queued jobs,
 * where every attempt is visible and no worker sleeps.
 */
final class PixelforgeClient
{
    public function __construct(
        private readonly HttpFactory $http,
        private readonly string $baseUrl,
        private readonly string $apiKey,
    ) {}

    /**
     * Public, no key needed.
     *
     * @throws ConnectionException|PixelforgeApiException|InvalidProviderResponse
     */
    public function pricing(): PricingData
    {
        return PricingData::fromArray($this->json($this->request()->get('pricing')));
    }

    /**
     * Submits a saved generation. The request is built only from the stored row and keyed by its uuid,
     * so any retry is the same request and Pixelforge returns the original instead of creating another.
     *
     * @throws ConnectionException|PixelforgeApiException|InvalidProviderResponse
     */
    public function createGeneration(Generation $generation): CreatedGeneration
    {
        $payload = [
            'prompt' => $generation->prompt,
            'size' => $generation->size->value,
            'quality' => $generation->quality->value,
            // Lets a webhook that beats this response find our row.
            'metadata' => ['generation_id' => $generation->uuid],
        ];

        if ($generation->reference_images !== []) {
            $payload['reference_images'] = $generation->reference_images;
        }

        $response = $this->authenticated()
            ->withHeader('Idempotency-Key', $generation->uuid)
            ->post('generations', $payload);

        return new CreatedGeneration(
            GenerationData::fromArray($this->json($response)),
            $response->header('Idempotent-Replayed') === 'true',
        );
    }

    /**
     * @throws ConnectionException|PixelforgeApiException|InvalidProviderResponse
     */
    public function getGeneration(string $providerId): GenerationData
    {
        return GenerationData::fromArray($this->json($this->authenticated()->get('generations/'.rawurlencode($providerId))));
    }

    /**
     * What Pixelforge billed this key per UTC day, both dates inclusive (at most 92 days).
     *
     * @throws ConnectionException|PixelforgeApiException|InvalidProviderResponse
     */
    public function usage(CarbonImmutable $from, CarbonImmutable $to): UsageReport
    {
        return UsageReport::fromArray($this->json($this->authenticated()->get('usage', [
            'start_date' => $from->toDateString(),
            'end_date' => $to->toDateString(),
        ])));
    }

    /**
     * Confirms the API key works without creating anything: lists at most one generation.
     *
     * @throws ConnectionException|PixelforgeApiException|InvalidProviderResponse
     */
    public function verifyKey(): void
    {
        $this->json($this->authenticated()->get('generations', ['limit' => 1]));
    }

    private function request(): PendingRequest
    {
        return $this->http->baseUrl($this->baseUrl)
            ->acceptJson()
            ->asJson()
            ->connectTimeout(5)
            ->timeout(15);
    }

    private function authenticated(): PendingRequest
    {
        return $this->request()->withToken($this->apiKey);
    }

    /**
     * @return array<mixed>
     *
     * @throws PixelforgeApiException|InvalidProviderResponse
     */
    private function json(Response $response): array
    {
        if (! $response->successful()) {
            throw PixelforgeApiException::fromResponse($response);
        }

        $body = $response->json();

        if (! is_array($body)) {
            throw new InvalidProviderResponse('Pixelforge returned a body that is not a JSON object.');
        }

        return $body;
    }
}
