<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateAssetRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->hasPermission('assets.update');
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        $assetId = $this->route('asset')->id;

        return [
            'name' => 'sometimes|required|string|max:255',
            'description' => 'sometimes|nullable|string|max:1000',
            'category' => 'sometimes|required|string|max:100',
            'status' => 'sometimes|required|in:available,assigned,maintenance,damaged',
            'purchase_price' => 'sometimes|nullable|numeric|min:0|max:999999999.99',
            'purchase_date' => 'sometimes|nullable|date|before_or_equal:today',
            'manufacturer' => 'sometimes|nullable|string|max:100',
            'model' => 'sometimes|nullable|string|max:100',
            'serial_number' => 'sometimes|nullable|string|max:100|unique:assets,serial_number,' . $assetId,
            'specifications' => 'sometimes|nullable|array',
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
            'status.in' => 'Invalid asset status',
            'purchase_price.numeric' => 'Purchase price must be a valid number',
            'purchase_price.min' => 'Purchase price cannot be negative',
            'purchase_date.before_or_equal' => 'Purchase date cannot be in the future',
            'serial_number.unique' => 'Serial number already exists',
        ];
    }
}

