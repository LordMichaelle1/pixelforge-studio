<?php

namespace App\Http\Requests\Admin;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

final class ReportRequest extends FormRequest
{
    /** Pixelforge's usage endpoint covers at most 92 days. */
    public const int MAX_DAYS = 92;

    public const int DEFAULT_DAYS = 7;

    public function authorize(): bool
    {
        return $this->user()?->can('view-admin-report') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'user' => ['nullable', 'integer', 'exists:users,id'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if ($this->from()->greaterThan($this->to())) {
                $validator->errors()->add('from', 'The start date must be on or before the end date.');
            } elseif ($this->from()->diffInDays($this->to()) + 1 > self::MAX_DAYS) {
                $validator->errors()->add('from', 'Choose at most '.self::MAX_DAYS.' days, the most Pixelforge reports at once.');
            }
        }];
    }

    /**
     * Billing days are UTC days, like GET /v1/usage.
     */
    public function to(): CarbonImmutable
    {
        $to = $this->input('to');

        return is_string($to) && $to !== '' ? CarbonImmutable::parse($to, 'UTC')->startOfDay() : CarbonImmutable::now('UTC')->startOfDay();
    }

    public function from(): CarbonImmutable
    {
        $from = $this->input('from');

        return is_string($from) && $from !== '' ? CarbonImmutable::parse($from, 'UTC')->startOfDay() : $this->to()->subDays(self::DEFAULT_DAYS - 1);
    }

    public function userId(): ?int
    {
        return $this->filled('user') ? $this->integer('user') : null;
    }
}
