<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use App\Models\Asset;
use App\Models\User;

class AssignAssetRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->hasPermission('assignments.create');
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'asset_id' => 'required|exists:assets,id',
            'assigned_to' => 'required|exists:users,id',
            'heavy_equipment_unit' => 'nullable|string|max:255',
            'assignment_notes' => 'nullable|string|max:1000',
            'expected_return_date' => 'nullable|date|after:today',
        ];
    }

    /**
     * Configure the validator instance.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            // Check if asset is available
            if ($this->asset_id) {
                $asset = Asset::find($this->asset_id);
                if ($asset && !$asset->isAvailable()) {
                    $validator->errors()->add('asset_id', 'Asset is not available for assignment');
                }
            }

            // Check if user is active
            if ($this->assigned_to) {
                $user = User::find($this->assigned_to);
                if ($user && $user->status !== 'active') {
                    $validator->errors()->add('assigned_to', 'Cannot assign asset to inactive user');
                }
            }

            // Prevent self-assignment for regular users
            if (!$this->user()->isSuperAdmin() && !$this->user()->isAdmin()) {
                if ($this->assigned_to != $this->user()->id) {
                    $validator->errors()->add('assigned_to', 'You can only assign assets to yourself');
                }
            }
        });
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        return [
            'asset_id.required' => 'Asset selection is required',
            'asset_id.exists' => 'Selected asset does not exist',
            'assigned_to.required' => 'User assignment is required',
            'assigned_to.exists' => 'Selected user does not exist',
            'expected_return_date.after' => 'Expected return date must be in the future',
            'heavy_equipment_unit.max' => 'Equipment unit name is too long',
            'assignment_notes.max' => 'Assignment notes are too long',
        ];
    }
}

class UpdateAssignmentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->hasPermission('assignments.update');
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'heavy_equipment_unit' => 'sometimes|nullable|string|max:255',
            'assignment_notes' => 'sometimes|nullable|string|max:1000',
            'expected_return_date' => 'sometimes|nullable|date',
        ];
    }

    /**
     * Configure the validator instance.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $assignment = $this->route('assignment');
            
            // Check if assignment is active
            if ($assignment && !$assignment->isActive()) {
                $validator->errors()->add('assignment', 'Cannot update inactive assignment');
            }
        });
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        return [
            'heavy_equipment_unit.max' => 'Equipment unit name is too long',
            'assignment_notes.max' => 'Assignment notes are too long',
            'expected_return_date.date' => 'Expected return date must be a valid date',
        ];
    }
}

class ReturnAssetRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->hasPermission('assignments.update');
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'return_notes' => 'nullable|string|max:1000',
            'condition_notes' => 'nullable|string|max:1000',
            'new_status' => 'nullable|in:available,maintenance,damaged',
        ];
    }

    /**
     * Configure the validator instance.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $assignment = $this->route('assignment');
            
            // Check if assignment is active
            if ($assignment && !$assignment->isActive()) {
                $validator->errors()->add('assignment', 'Assignment is not active');
            }
        });
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        return [
            'return_notes.max' => 'Return notes are too long',
            'condition_notes.max' => 'Condition notes are too long',
            'new_status.in' => 'Invalid asset status',
        ];
    }
}

class MarkAssetRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user()->hasPermission('assignments.update');
    }

    /**
     * Get the validation rules that apply to the request.
     */
    public function rules(): array
    {
        return [
            'notes' => 'required|string|max:1000',
        ];
    }

    /**
     * Configure the validator instance.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $assignment = $this->route('assignment');
            
            // Check if assignment is active
            if ($assignment && !$assignment->isActive()) {
                $validator->errors()->add('assignment', 'Assignment is not active');
            }
        });
    }

    /**
     * Get custom messages for validator errors.
     */
    public function messages(): array
    {
        return [
            'notes.required' => 'Notes are required for this action',
            'notes.max' => 'Notes are too long',
        ];
    }
}