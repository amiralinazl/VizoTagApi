<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name'        => 'sometimes|required|string|min:3|max:191',
            'phone'       => ['sometimes', 'required', 'regex:/^09\d{9}$/'],
            'birthDay'    => 'sometimes|required|integer|between:1,31',
            'birthMonth'  => 'sometimes|required|string|max:50',
            'birthYear'   => 'sometimes|required|integer|between:1300,1500',
            'category'    => 'sometimes|required|string|in:ثابت,وفادار,رهگذر',
            'description' => 'nullable|string',
        ];
    }
}