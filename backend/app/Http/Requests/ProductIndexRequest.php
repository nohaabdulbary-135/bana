<?php

namespace App\Http\Requests;

use App\Filament\Resources\Products\Schemas\ProductForm;
use App\Models\Product;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ProductIndexRequest extends FormRequest
{
    public const SORTS = ['new', 'price_asc', 'price_desc'];

    public const MAX_PER_PAGE = 50;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            // Which shelf: frames unless asked otherwise.
            'kind' => ['nullable', Rule::in(array_keys(Product::KINDS))],
            'category' => ['nullable', 'string', 'max:255'],
            // A second category narrowing the first: the glasses type after the audience.
            'type' => ['nullable', 'string', 'max:255'],
            'brand' => ['nullable', 'string', 'max:255'],
            'shape' => ['nullable', Rule::in(array_keys(ProductForm::SHAPES))],
            'q' => ['nullable', 'string', 'max:100'],
            'on_sale' => ['nullable', 'boolean'],
            'sort' => ['nullable', Rule::in(self::SORTS)],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
        ];
    }
}
