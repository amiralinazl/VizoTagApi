<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BusinessProfileResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'           => $this->id,
            'name'         => $this->name,
            'catalog'      => $this->catalog,
            'displayName'  => $this->display_name,
            'slug'         => $this->slug,
            'theme'        => $this->theme,
            'headline'     => $this->headline,
            'description'  => $this->description,
            'phone'        => $this->phone,
            'email'        => $this->email,
            'address'      => $this->address,
            'latitude'     => $this->latitude !== null ? (string) $this->latitude : null,
            'longitude'    => $this->longitude !== null ? (string) $this->longitude : null,
            'neshan_url'   => $this->neshan_url,
            'balad_url'    => $this->balad_url,
            'whatsapp'     => $this->whatsapp,
            'telegram'     => $this->telegram,
            'instagram'    => $this->instagram,
            'linkedin'     => $this->linkedin,
            'website'      => $this->website,

            // فیلدهای جدید
            'eitaa'        => $this->eitaa,
            'rubika'       => $this->rubika,
            'soroush'      => $this->soroush,

            'logo'         => $this->logo ? url('storage/' . $this->logo) : null,
            'cover'        => $this->cover ? url('storage/' . $this->cover) : null,
            
            'bank_cards'   => $this->bank_cards ?? [],
        ];
    }
}