<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'name'        => $this->name,
            'category'    => $this->category, // اضافه شود
            'description' => $this->description,
            'is_featured' => (bool) $this->is_featured,
            'price'       => $this->price,
            'image'       => $this->image ? asset('storage/' . $this->image) : null,
            'created_at'  => $this->created_at?->toIso8601String(),
        ];
    }
}