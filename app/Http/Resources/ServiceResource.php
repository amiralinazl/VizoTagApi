<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class ServiceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'            => $this->id,
            'name'          => $this->name,
            'description'   => $this->description,
            'price'         => (int) $this->price,
            'durationValue' => (int) $this->duration_value,
            'durationUnit'  => $this->duration_unit,
            'image'         => $this->image ? url(Storage::url($this->image)) : null,
        ];
    }
}