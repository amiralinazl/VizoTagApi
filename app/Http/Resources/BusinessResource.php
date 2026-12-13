<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class BusinessResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'          => $this->id,
            'name'        => $this->name,
            'slug'        => $this->slug,
            'description' => $this->description,
            // چون در مدل Business.php متد catalog() تعریف شده، همین مقدار به تنهایی آدرس کامل است:
            'catalog'     => $this->catalog,
            'logo'        => $this->logo ? (str_starts_with($this->logo, 'http') ? $this->logo : Storage::disk('public')->url($this->logo)) : null,
            'about'       => $this->about ?? ['title' => null, 'description' => null],
            'contact'     => $this->contact ?? ['phone' => null, 'whatsapp' => null, 'address' => null],
            'social'      => $this->social ?? ['instagram' => null, 'telegram' => null, 'website' => null],
            'theme'       => $this->theme ?? ['primary' => '#1683c7', 'secondary' => '#36a9e1'],
            'products'    => ProductResource::collection($this->whenLoaded('products')),
            'services'    => ServiceResource::collection($this->whenLoaded('services')),
        ];
    }
}