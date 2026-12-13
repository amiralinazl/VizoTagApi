<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name'           => 'required|string|max:255',
            'catalog'        => 'nullable|sometimes|file|mimes:pdf|max:15360', // حداکثر ۱۵ مگابایت، فقط PDF
            'remove_catalog' => 'nullable|boolean',
        ];
    }
}