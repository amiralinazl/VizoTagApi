<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateServiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name'          => 'sometimes|required|string|max:191',
            'description'   => 'sometimes|required|string',
            'price'         => 'sometimes|required|numeric|min:0',
            'durationValue' => 'sometimes|required|integer|min:1',
            'durationUnit'  => 'sometimes|required|string|in:روز,ماه,سال',
            'image'         => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
        ];
    }
}