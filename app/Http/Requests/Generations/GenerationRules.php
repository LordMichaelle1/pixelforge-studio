<?php

namespace App\Http\Requests\Generations;

use App\Enums\ImageQuality;
use App\Enums\ImageSize;
use Illuminate\Validation\Rule;

/**
 * One definition of a valid generation request, shared by the estimate and the submit, so the price a
 * user sees is always for something they are allowed to submit. Mirrors Pixelforge's documented limits.
 */
final class GenerationRules
{
    public const int PROMPT_MAX = 4000;

    public const int REFERENCE_IMAGES_MAX = 4;

    /**
     * @return array<string, mixed>
     */
    public static function rules(bool $promptRequired): array
    {
        return [
            'prompt' => [$promptRequired ? 'required' : 'nullable', 'string', 'max:'.self::PROMPT_MAX],
            'size' => ['required', Rule::enum(ImageSize::class)],
            'quality' => ['required', Rule::enum(ImageQuality::class)],
            'reference_images' => ['present', 'array', 'max:'.self::REFERENCE_IMAGES_MAX],
            'reference_images.*' => ['required', 'string', 'url:http,https', 'max:2048'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function attributes(): array
    {
        return ['reference_images.*' => 'reference image URL'];
    }
}
