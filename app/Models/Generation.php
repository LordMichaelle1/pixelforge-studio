<?php

namespace App\Models;

use App\Enums\GenerationStatus;
use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Money columns are integer nanodollars (1e-9 USD).
 *
 * @property int $id
 * @property string $uuid
 * @property int $user_id
 * @property string $prompt
 * @property ImageSize $size
 * @property ImageQuality $quality
 * @property list<string> $reference_images
 * @property GenerationStatus $status
 * @property string|null $provider_id
 * @property array<string, string>|null $rates
 * @property int $markup_bps
 * @property int $estimated_charge_min_nano
 * @property int $estimated_charge_max_nano
 * @property int $hold_nano
 * @property int|null $input_text_tokens
 * @property int|null $input_image_tokens
 * @property int|null $output_tokens
 * @property int|null $reasoning_tokens
 * @property int|null $provider_cost_nano
 * @property int|null $charge_nano
 * @property CarbonImmutable|null $billed_on
 * @property string|null $image_url
 * @property CarbonImmutable|null $image_url_expires_at
 * @property string|null $failure_code
 * @property string|null $failure_message
 * @property int $submit_attempts
 * @property CarbonImmutable|null $provider_created_at
 * @property CarbonImmutable|null $provider_started_at
 * @property CarbonImmutable|null $provider_completed_at
 * @property CarbonImmutable|null $last_synced_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
class Generation extends Model
{
    /**
     * Every column is set by the actions that own the lifecycle, never from request input.
     *
     * @var list<string>
     */
    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'size' => ImageSize::class,
            'quality' => ImageQuality::class,
            'status' => GenerationStatus::class,
            'reference_images' => 'array',
            'rates' => 'array',
            'markup_bps' => 'integer',
            'estimated_charge_min_nano' => 'integer',
            'estimated_charge_max_nano' => 'integer',
            'hold_nano' => 'integer',
            'input_text_tokens' => 'integer',
            'input_image_tokens' => 'integer',
            'output_tokens' => 'integer',
            'reasoning_tokens' => 'integer',
            'provider_cost_nano' => 'integer',
            'charge_nano' => 'integer',
            'billed_on' => 'date',
            'image_url_expires_at' => 'datetime',
            'submit_attempts' => 'integer',
            'provider_created_at' => 'datetime',
            'provider_started_at' => 'datetime',
            'provider_completed_at' => 'datetime',
            'last_synced_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<LedgerEntry, $this>
     */
    public function ledgerEntries(): HasMany
    {
        return $this->hasMany(LedgerEntry::class);
    }
}
