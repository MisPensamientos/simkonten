<?php

namespace App\Http\Requests;

use App\Models\InstagramAccount;
use App\Models\Publication;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePublicationRequest extends FormRequest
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
        $content = $this->route('content');
        $contentId = $content ? $content->id : null;

        return [
            'platform_id' => [
                'required',
                'integer',
                Rule::exists('platforms', 'id')->where(function ($query) {
                    $query->where('is_active', true)
                        ->where('slug', 'instagram');
                }),
                Rule::unique('publications', 'platform_id')->where(function ($query) use ($contentId) {
                    $query->where('content_id', $contentId);

                    if ($this->filled('instagram_account_id')) {
                        $query->where('instagram_account_id', $this->input('instagram_account_id'));
                    } else {
                        $query->whereNull('instagram_account_id');
                    }

                    return $query;
                }),
            ],
            'instagram_account_id' => [
                'nullable',
                'integer',
                Rule::exists('instagram_accounts', 'id')->where(function ($query) {
                    $query->where('status', InstagramAccount::STATUS_CONNECTED)
                        ->whereNull('superseded_at');
                }),
            ],
            'status' => [
                'nullable',
                Rule::in([
                    Publication::STATUS_DRAFT,
                    Publication::STATUS_PENDING,
                    Publication::STATUS_PUBLISHED,
                    Publication::STATUS_FAILED,
                ]),
            ],
            'publication_url' => [
                Rule::requiredIf(fn (): bool => ($this->input('status') ?? Publication::STATUS_PUBLISHED) === Publication::STATUS_PUBLISHED),
                'nullable',
                'url',
                'max:255',
            ],
            'published_at' => [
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
            'platform_id.required' => 'Platform publikasi wajib dipilih.',
            'platform_id.exists' => 'Platform yang dipilih tidak valid atau sedang tidak aktif.',
            'platform_id.unique' => 'Konten ini sudah pernah dipublikasikan pada platform dan akun yang dipilih.',
            'instagram_account_id.exists' => 'Akun Instagram yang dipilih tidak valid atau tidak terhubung.',
            'status.in' => 'Status publikasi tidak valid.',
            'publication_url.url' => 'Format URL publikasi tidak valid (harus menyertakan http:// atau https://).',
            'publication_url.max' => 'URL publikasi maksimal 255 karakter.',
            'published_at.date' => 'Format tanggal dan waktu publikasi tidak valid.',
        ];
    }
}
