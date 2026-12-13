<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateBusinessProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }
    protected function prepareForValidation(): void
    {
        if ($this->has('bank_cards') && is_string($this->bank_cards)) {
            $decoded = json_decode($this->bank_cards, true);
            $this->merge([
                'bank_cards' => json_last_error() === JSON_ERROR_NONE ? $decoded : []
            ]);
        }
    }

    public function rules(): array
    {
        return [
            'name'                      => 'nullable|string|max:190',
            'businessName'              => 'nullable|string|max:190',
            'displayName'               => 'nullable|string|max:190',
            'display_name'              => 'nullable|string|max:190',
            'headline'                  => 'nullable|string|max:190',
            'description'               => 'nullable|string|max:2000',
            'bio'                       => 'nullable|string|max:2000',
            'phone'                     => 'nullable|string|max:20',
            'email'                     => 'nullable|email|max:190',
            'address'                   => 'nullable|string|max:500',
            'latitude'                  => 'nullable|numeric|between:-90,90',
            'longitude'                 => 'nullable|numeric|between:-180,180',
            'neshan_url'                => 'nullable|string|max:500',
            'balad_url'                 => 'nullable|string|max:500',
            'theme'                     => 'nullable|string|max:50',
            'is_public'                 => 'nullable|boolean',
            'whatsapp'                  => 'nullable|string|max:100',
            'telegram'                  => 'nullable|string|max:100',
            'instagram'                 => 'nullable|string|max:100',
            'linkedin'                  => 'nullable|string|max:100',
            'website'                   => 'nullable|string|max:190',
            'eitaa'                     => 'nullable|string|max:100',
            'rubika'                    => 'nullable|string|max:100',
            'soroush'                   => 'nullable|string|max:100',
            'logo'                      => 'nullable|file|image|max:4096',
            'cover'                     => 'nullable|file|image|max:6144',
            'remove_logo'               => 'nullable|boolean',
            'remove_cover'              => 'nullable|boolean',
            'bank_cards'                => 'nullable|array|max:5',
            'bank_cards.*.card_number'  => 'required|digits:16',
            'bank_cards.*.holder_name'  => 'nullable|string|max:100',
            'bank_cards.*.bank_name'    => 'nullable|string|max:50',
            'catalog'        => 'nullable|sometimes|file|mimes:pdf|max:15360',
            'remove_catalog' => 'nullable|boolean',
        ];
    }
}