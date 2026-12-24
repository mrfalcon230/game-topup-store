<?php

namespace App\Http\Requests;

use App\Enums\Currency;
use App\Models\Product;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Product::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'sku' => ['required', 'string', 'max:64', 'unique:products,sku'],
            'name' => ['required', 'string', 'max:160'],
            'platform' => ['required', 'string', 'max:60'],
            'region' => ['sometimes', 'string', 'size:2'],
            'description' => ['nullable', 'string', 'max:2000'],
            'price_minor' => ['required', 'integer', 'min:1'],
            'currency' => ['required', Rule::enum(Currency::class)],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
