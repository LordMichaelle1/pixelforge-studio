<?php

namespace App\Http\Requests\Generations;

use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use Illuminate\Foundation\Http\FormRequest;

final class StoreGenerationRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Made by the form when it opens: submitting the same form twice creates one generation.
            'uuid' => ['required', 'uuid'],
            ...GenerationRules::rules(promptRequired: true),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return GenerationRules::attributes();
    }

    public function size(): ImageSize
    {
        return $this->enum('size', ImageSize::class) ?? ImageSize::Square;
    }

    public function quality(): ImageQuality
    {
        return $this->enum('quality', ImageQuality::class) ?? ImageQuality::Medium;
    }

    /**
     * @return list<string>
     */
    public function referenceImages(): array
    {
        return array_values(array_map(strval(...), (array) $this->validated('reference_images')));
    }
}
