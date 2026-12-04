<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AdjustStockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'type' => 'required|in:in,out,adjustment',
            'quantity' => 'required_unless:type,adjustment|integer|min:1',
            'counted_quantity' => 'required_if:type,adjustment|integer|min:0',
            'reason' => 'required|string|max:255',
            'sales_order_reference' => 'required_if:type,out|nullable|string|max:100',
            'notes' => 'nullable|string',
        ];
    }
}
