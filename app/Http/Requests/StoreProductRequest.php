<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreProductRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name'        => 'required_without:title|nullable|string|max:190',
            'title'       => 'required_without:name|nullable|string|max:190',
            'category'    => 'nullable|string|max:100',
            'price'       => 'nullable|numeric',
            'description' => 'nullable|string',
            'image'       => 'nullable|image|max:2048',
        ];
    }
}