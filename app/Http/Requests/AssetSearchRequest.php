<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AssetSearchRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->hasPermission('assets.read');
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'query' => 'required|string|min:2|max:255',
            'category' => 'nullable|string|max:100',
            'status' => 'nullable|in:available,assigned,maintenance,damaged',
            'manufacturer' => 'nullable|string|max:100',
            'price_min' => 'nullable|numeric|min:0',
            'price_max' => 'nullable|numeric|min:0|gte:price_min',
            'purchase_date_from' => 'nullable|date',
            'purchase_date_to' => 'nullable|date|after_or_equal:purchase_date_from',
        ];
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        return [
            'query.required' => 'Search query is required',
            'query.min' => 'Search query must be at least 2 characters',
            'price_max.gte' => 'Maximum price must be greater than or equal to minimum price',
            'purchase_date_to.after_or_equal' => 'End date must be after or equal to start date',
        ];
    }
}