<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreServiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name'          => 'required|string|max:191',
            'description'   => 'required|string',
            'price'         => 'required|numeric|min:0',
            'durationValue' => 'required|integer|min:1',
            'durationUnit'  => 'required|string|in:روز,ماه,سال',
            'image'         => 'nullable|image|mimes:jpeg,png,jpg,webp|max:2048',
        ];
    }
}