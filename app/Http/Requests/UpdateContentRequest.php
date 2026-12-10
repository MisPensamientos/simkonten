<?php

namespace App\Http\Requests;

use App\Models\Content;
use App\Models\ContentType;
use App\Services\ContentMediaCompatibility;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateContentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $content = $this->route('content');

        return $this->user() !== null && $this->user()->can('update', $content);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $content = $this->route('content');

        // Status PUBLISHED tidak boleh diturunkan kembali.
        // Role user hanya boleh menyimpan pada status editable (DRAFT / REVISION), tidak boleh menyetujui sendiri (APPROVED).
        if ($content && $content->status === Content::STATUS_PUBLISHED) {
            $allowedStatuses = [Content::STATUS_PUBLISHED];
        } elseif ($this->user()?->isUser()) {
            $allowedStatuses = Content::EDITABLE_STATUSES;
        } else {
            $allowedStatuses = [Content::STATUS_DRAFT, Content::STATUS_REVISION, Content::STATUS_APPROVED];
        }

        return [
            'content_type_id' => [
                'required',
                Rule::exists('content_types', 'id')
                    ->where('is_active', true)
                    ->whereIn('slug', ContentType::CANONICAL_SLUGS),
            ],
            'aspect_ratio' => [
                'nullable',
                Rule::in(array_keys(Content::ASPECT_RATIOS)),
            ],
            'title' => [
                'required',
                'string',
                'max:255',
            ],
            'description' => [
                'nullable',
                'string',
            ],
            'caption' => [
                'nullable',
                'string',
            ],
            'hashtags' => [
                'nullable',
                'string',
                'max:500',
            ],
            'status' => [
                'required',
                Rule::in($allowedStatuses),
            ],
            'scheduled_at' => $this->user()?->isAdmin()
                ? ['nullable', 'date']
                : ['prohibited'],
            'submit_action' => [
                'nullable',
                Rule::in(['draft', 'submit']),
            ],
        ];
    }

    /**
     * Validasi tambahan setelah aturan utama: perubahan jenis konten tidak boleh
     * membuat file materi yang sudah tersimpan menjadi tidak kompatibel (TASK-27).
     *
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function ($validator): void {
                $content = $this->route('content');

                if (! $content) {
                    return;
                }

                $newContentTypeId = $this->input('content_type_id');

                // Tidak ada perubahan jenis konten: file existing tetap valid.
                if ($newContentTypeId === null || (int) $newContentTypeId === (int) $content->content_type_id) {
                    return;
                }

                $slug = ContentType::whereKey($newContentTypeId)->value('slug');

                $incompatible = app(ContentMediaCompatibility::class)
                    ->incompatibleStoredFileNames($slug, $content->files()->get(['id', 'file_name', 'file_type']));

                if ($incompatible === []) {
                    return;
                }

                $validator->errors()->add(
                    'content_type_id',
                    'Jenis konten tidak dapat diubah karena file materi yang sudah tersimpan tidak kompatibel: '
                    .implode(', ', $incompatible)
                    .'. Ganti atau hapus file tersebut terlebih dahulu.',
                );
            },
        ];
    }

    /**
     * Custom validation messages.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'content_type_id.required' => 'Jenis konten wajib dipilih.',
            'content_type_id.exists' => 'Jenis konten yang dipilih tidak valid atau sudah nonaktif.',
            'title.required' => 'Judul konten wajib diisi.',
            'title.max' => 'Judul konten maksimal 255 karakter.',
            'status.required' => 'Status konten wajib diisi.',
            'status.in' => 'Status konten tidak valid atau konten yang sudah dipublikasikan tidak dapat diturunkan statusnya.',
            'scheduled_at.prohibited' => 'Penjadwalan tayang hanya dapat diatur oleh administrator.',
        ];
    }
}
