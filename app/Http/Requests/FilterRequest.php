<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class FilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'filter_name' => ['required', 'string', 'max:100'],
            'filter_description' => ['nullable', 'string'],
        ];
    }

    public function messages(): array
    {
        return [
            'filter_name.required' => 'Вкажіть назву мітки.',
            'filter_name.string' => 'Назва мітки має бути рядком.',
            'filter_name.max' => 'Назва мітки не може містити більше 100 символів.',
            'filter_description.string' => 'Опис мітки має бути рядком.',
        ];
    }
}
