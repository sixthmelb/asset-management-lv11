<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

// Auth Resource
class AuthResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     */
    public function toArray(Request $request): array
    {
        return [
            'user' => new UserResource($this->resource),
            'token' => $this->when(isset($this->token), $this->token),
            'token_type' => $this->when(isset($this->token), 'Bearer'),
            'permissions' => $this->resource->role?->permissions ?? [],
            'active_assignments' => $this->when(
                $this->resource->relationLoaded('assetAssignments'),
                fn() => AssetAssignmentResource::collection(
                    $this->resource->assetAssignments->where('status', 'active')
                )
            ),
        ];
    }
}