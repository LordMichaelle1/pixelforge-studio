<?php

namespace App\Http\Resources;

use App\Enums\FailureCode;
use App\Enums\GenerationStatus;
use App\Models\Generation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A generation as the History page needs it. Money goes out as strings of nanodollars, so JavaScript never
 * rounds it; the browser formats it with BigInt.
 *
 * @mixin Generation
 */
final class GenerationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $expired = $this->image_url_expires_at !== null && $this->image_url_expires_at->isPast();

        return [
            'uuid' => $this->uuid,
            'prompt' => $this->prompt,
            'size' => $this->size->value,
            'size_label' => $this->size->label(),
            'quality' => $this->quality->value,
            'quality_label' => $this->quality->label(),
            'reference_images' => $this->reference_images,
            'status' => $this->status->value,
            'finished' => $this->status->isTerminal(),
            'estimated_charge_min_nano' => (string) $this->estimated_charge_min_nano,
            'estimated_charge_max_nano' => (string) $this->estimated_charge_max_nano,
            'charge_nano' => $this->charge_nano === null ? null : (string) $this->charge_nano,
            'image_url' => $expired ? null : $this->image_url,
            'image_expired' => $expired,
            'failure_message' => $this->status === GenerationStatus::Failed ? $this->failureMessage() : null,
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }

    private function failureMessage(): string
    {
        // Pixelforge's own wording is the most specific reason for a rejected prompt. Its "You were not
        // charged" sentence is dropped because the card always says that itself.
        if ($this->failure_code === FailureCode::ContentPolicyViolation->value && $this->failure_message !== null) {
            $reason = trim((string) preg_replace('/\s*You were not charged\.?/i', '', $this->failure_message));

            return $reason !== '' ? $reason : FailureCode::ContentPolicyViolation->message();
        }

        return FailureCode::messageFor($this->failure_code);
    }
}
