<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreCustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name'        => 'required|string|min:3|max:191',
            'phone'       => ['required', 'regex:/^09\d{9}$/'],
            'birthDay'    => 'required|integer|between:1,31',
            'birthMonth'  => 'required|string|max:50',
            'birthYear'   => 'required|integer|between:1300,1500',
            'category'    => 'required|string|in:ثابت,وفادار,رهگذر',
            'description' => 'nullable|string',
        ];
    }
}