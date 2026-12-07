<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StorePublicationMetricRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'views' => [
                'nullable',
                'integer',
                'min:0',
                'max:18446744073709551615',
            ],
            'likes' => [
                'nullable',
                'integer',
                'min:0',
                'max:18446744073709551615',
            ],
            'comments' => [
                'nullable',
                'integer',
                'min:0',
                'max:18446744073709551615',
            ],
            'shares' => [
                'nullable',
                'integer',
                'min:0',
                'max:18446744073709551615',
            ],
            'recorded_at' => [
                'nullable',
                'date',
            ],
        ];
    }

    /**
     * Custom validation messages.
     */
    public function messages(): array
    {
        return [
            'views.integer' => 'Jumlah views harus berupa bilangan bulat.',
            'views.min' => 'Jumlah views tidak boleh bernilai negatif.',
            'likes.integer' => 'Jumlah likes harus berupa bilangan bulat.',
            'likes.min' => 'Jumlah likes tidak boleh bernilai negatif.',
            'comments.integer' => 'Jumlah comments harus berupa bilangan bulat.',
            'comments.min' => 'Jumlah comments tidak boleh bernilai negatif.',
            'shares.integer' => 'Jumlah shares harus berupa bilangan bulat.',
            'shares.min' => 'Jumlah shares tidak boleh bernilai negatif.',
            'recorded_at.date' => 'Format waktu pencatatan (recorded_at) tidak valid.',
        ];
    }
}
