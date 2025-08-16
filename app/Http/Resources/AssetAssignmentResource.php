<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;


class AssetAssignmentResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'heavy_equipment_unit' => $this->heavy_equipment_unit,
            'assignment_notes' => $this->assignment_notes,
            'assigned_date' => $this->assigned_date->format('Y-m-d'),
            'expected_return_date' => $this->expected_return_date?->format('Y-m-d'),
            'actual_return_date' => $this->actual_return_date?->format('Y-m-d'),
            'status' => $this->status,
            'return_notes' => $this->return_notes,
            'condition_notes' => $this->condition_notes,
            'is_active' => $this->isActive(),
            'is_overdue' => $this->isOverdue(),
            'days_until_return' => $this->getDaysUntilReturn(),
            'assignment_duration' => $this->getAssignmentDuration(),
            'created_at' => $this->created_at->format('Y-m-d H:i:s'),
            'updated_at' => $this->updated_at->format('Y-m-d H:i:s'),
            'asset' => new AssetResource($this->whenLoaded('asset')),
            'assigned_to' => new UserResource($this->whenLoaded('assignedTo')),
            'assigned_by' => new UserResource($this->whenLoaded('assignedBy')),
        ];
    }
}
