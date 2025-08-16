<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreAssetRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->hasPermission('assets.create');
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'name' => 'required|string|max:255',
            'description' => 'nullable|string|max:1000',
            'category' => 'required|string|max:100',
            'purchase_price' => 'nullable|numeric|min:0|max:999999999.99',
            'purchase_date' => 'nullable|date|before_or_equal:today',
            'manufacturer' => 'nullable|string|max:100',
            'model' => 'nullable|string|max:100',
            'serial_number' => 'nullable|string|max:100|unique:assets,serial_number',
            'specifications' => 'nullable|array',
            'specifications.*' => 'string|max:255',
        ];
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Asset name is required',
            'category.required' => 'Asset category is required',
            'purchase_price.numeric' => 'Purchase price must be a valid number',
            'purchase_price.min' => 'Purchase price cannot be negative',
            'purchase_date.before_or_equal' => 'Purchase date cannot be in the future',
            'serial_number.unique' => 'Serial number already exists',
        ];
    }
}

