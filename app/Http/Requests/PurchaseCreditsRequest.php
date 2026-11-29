<?php

namespace App\Http\Requests;

use App\Enums\CreditPack;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class PurchaseCreditsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'pack' => ['required', 'integer', Rule::enum(CreditPack::class)],
            // One per click on the button, so a double click or retried request buys once.
            'token' => ['required', 'uuid'],
        ];
    }

    public function pack(): CreditPack
    {
        return CreditPack::from($this->integer('pack'));
    }
}
