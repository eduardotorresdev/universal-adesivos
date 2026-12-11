<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class FotoRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     *
     * @return bool
     */
    public function authorize()
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, mixed>
     */
    public function rules()
    {
        return [
            'foto' => 'required|image|mimes:jpg,png,webp|max:5000',
            'style' => 'nullable|string|in:fit,fill',
            'namespace' => 'nullable|string|max:255',
            'width' => 'required|integer',
            'height' => 'required|integer',
            'width_thumb' => 'nullable|integer',
            'height_thumb' => 'nullable|integer',
        ];
    }
}
