<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AssetResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'asset_code' => $this->asset_code,
            'name' => $this->name,
            'description' => $this->description,
            'category' => $this->category,
            'status' => $this->status,
            'purchase_price' => $this->purchase_price,
            'purchase_date' => $this->purchase_date?->format('Y-m-d'),
            'manufacturer' => $this->manufacturer,
            'model' => $this->model,
            'serial_number' => $this->serial_number,
            'specifications' => $this->specifications ?? [],
            'is_assigned' => $this->isAssigned(),
            'created_at' => $this->created_at->format('Y-m-d H:i:s'),
            'updated_at' => $this->updated_at->format('Y-m-d H:i:s'),
            'current_assignment' => new AssetAssignmentResource($this->whenLoaded('currentAssignment')),
            'assignments_count' => $this->when(
                $this->relationLoaded('assignments'),
                fn() => $this->assignments->count()
            ),
        ];
    }
}