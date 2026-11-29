<?php

namespace App\Http\Requests\Generations;

use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use App\Pricing\GenerationSpec;
use Illuminate\Foundation\Http\FormRequest;

final class EstimateRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        // The prompt may still be empty while the user is choosing a size.
        return GenerationRules::rules(promptRequired: false);
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return GenerationRules::attributes();
    }

    public function spec(): GenerationSpec
    {
        return new GenerationSpec(
            (string) $this->validated('prompt'),
            $this->enum('size', ImageSize::class) ?? ImageSize::Square,
            $this->enum('quality', ImageQuality::class) ?? ImageQuality::Medium,
            count((array) $this->validated('reference_images')),
        );
    }
}
