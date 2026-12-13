<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'business_name' => 'required|string|max:191',
            'manager_name'  => 'required|string|min:3|max:191',
            'phone'         => ['required', 'regex:/^09\d{9}$/', 'unique:users,phone'],
            'password'      => 'required|string|min:6|confirmed',
        ];
    }
}