<?php

namespace App\Models;

use App\Enums\WebhookOutcome;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * A signed Pixelforge webhook delivery, stored once per event id.
 *
 * @property int $id
 * @property string $event_id
 * @property string $type
 * @property string|null $provider_generation_id
 * @property int|null $delivery_attempt
 * @property string $payload
 * @property CarbonImmutable $received_at
 * @property CarbonImmutable|null $processed_at
 * @property WebhookOutcome|null $outcome
 */
class WebhookEvent extends Model
{
    public $timestamps = false;

    /** @var list<string> */
    protected $guarded = [];

    /**
     * Event types that carry a generation we act on.
     */
    public const array GENERATION_TYPES = ['generation.processing', 'generation.succeeded', 'generation.failed'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'delivery_attempt' => 'integer',
            'received_at' => 'datetime',
            'processed_at' => 'datetime',
            'outcome' => WebhookOutcome::class,
        ];
    }
}
