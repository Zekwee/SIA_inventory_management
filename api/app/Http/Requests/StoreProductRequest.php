<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $product = $this->route('product');
        $productId = is_object($product) ? $product->getKey() : $product;

        return [
            'name' => 'required|string|max:255',
            'sku' => ['required', 'string', 'max:255', Rule::unique('products', 'sku')->ignore($productId)],
            'description' => 'nullable|string',
            'category_id' => 'required|exists:categories,id',
            'supplier_id' => 'nullable|exists:suppliers,id',
            'unit_price' => 'required|numeric|min:0',
            'cost_price' => 'required|numeric|min:0',
            'quantity' => 'prohibited',
            'min_stock_level' => 'sometimes|integer|min:0',
            'max_stock_level' => 'sometimes|integer|min:0',
            'unit' => 'sometimes|string|max:50',
            'location' => 'nullable|string|max:255',
            'barcode' => 'nullable|string|max:255',
            'is_active' => 'sometimes|boolean',
        ];
    }
}
