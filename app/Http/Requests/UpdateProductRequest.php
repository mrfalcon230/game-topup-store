<?php

namespace App\Http\Requests;

use App\Enums\Currency;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('product')) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'sku' => ['sometimes', 'string', 'max:64', Rule::unique('products', 'sku')->ignore($this->route('product'))],
            'name' => ['sometimes', 'string', 'max:160'],
            'platform' => ['sometimes', 'string', 'max:60'],
            'region' => ['sometimes', 'string', 'size:2'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'price_minor' => ['sometimes', 'integer', 'min:1'],
            'currency' => ['sometimes', Rule::enum(Currency::class)],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
