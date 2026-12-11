<?php

namespace App\Http\Requests;

use App\Models\Blog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

class BlogRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['filters' => $this->input('filters', [])]);
    }

    public function authorize(): bool
    {
        // FormRequest validation runs before the controller; deny access first.
        $blog = $this->route('blog');
        Gate::authorize($blog instanceof Blog ? 'update' : 'create', $blog ?? Blog::class);

        return true;
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:500'],
            'text' => ['nullable', 'string'],
            'category_id' => ['bail', 'nullable', 'integer', 'exists:category,category_id'],
            'filters' => ['array'],
            'filters.*' => ['bail', 'required', 'integer', 'distinct', 'exists:filter,filter_id'],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => 'Вкажіть заголовок новини.',
            'title.string' => 'Заголовок має бути рядком.',
            'title.max' => 'Заголовок не може містити більше 200 символів.',
            'description.string' => 'Короткий опис має бути рядком.',
            'description.max' => 'Короткий опис не може містити більше 500 символів.',
            'text.string' => 'Текст новини має бути рядком.',
            'category_id.integer' => 'Оберіть коректну категорію.',
            'category_id.exists' => 'Обрана категорія не існує.',
            'filters.array' => 'Мітки мають бути масивом.',
            'filters.*.required' => 'Оберіть коректну мітку.',
            'filters.*.integer' => 'Оберіть коректну мітку.',
            'filters.*.distinct' => 'Мітки не повинні повторюватися.',
            'filters.*.exists' => 'Обрана мітка не існує.',
        ];
    }
}
