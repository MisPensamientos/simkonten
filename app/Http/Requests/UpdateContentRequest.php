<?php

namespace App\Http\Requests;

use App\Models\Content;
use App\Models\ContentType;
use App\Services\ContentMediaCompatibility;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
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
            'video_crops' => [
                'nullable',
                'string',
                'max:20000',
            ],
            'video_covers' => [
                'nullable',
                'array',
                'max:5',
            ],
            'video_covers.*' => [
                'nullable',
                'file',
                'mimes:jpg,jpeg,png,webp',
                'max:10240',
            ],
            'media' => [
                'nullable',
                'array',
                'max:5',
            ],
            'media.*' => [
                'file',
                'max:51200',
            ],
            'submit_action' => [
                'nullable',
                Rule::in(['draft', 'submit']),
            ],
        ];
    }

    /**
     * Validasi tambahan setelah aturan utama: perubahan jenis konten tidak boleh
     * membuat file materi yang sudah tersimpan menjadi tidak kompatibel (TASK-27),
     * serta memvalidasi media baru bila pengguna mengunggah ulang saat edit.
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

                $newContentTypeId = $this->input('content_type_id') ?: $content->content_type_id;
                $slug = ContentType::whereKey($newContentTypeId)->value('slug');
                $uploadedFiles = array_values(array_filter(
                    (array) $this->file('media', []),
                    fn ($item): bool => $item instanceof UploadedFile,
                ));

                if ($uploadedFiles !== []) {
                    if ($slug !== 'carousel' && count($uploadedFiles) > 1) {
                        $validator->errors()->add('media', 'Jenis konten ini hanya menerima satu berkas media.');

                        return;
                    }

                    if ($slug === 'carousel' && count($uploadedFiles) === 1) {
                        $singleFile = $uploadedFiles[0];
                        $ext = strtolower(pathinfo($singleFile->getClientOriginalName(), PATHINFO_EXTENSION));
                        $mime = strtolower((string) ($singleFile->getMimeType() ?: ''));
                        if (str_starts_with($mime, 'video/') || in_array($ext, ['mp4', 'mov', 'avi'], true)) {
                            $validator->errors()->add(
                                'media',
                                'Untuk 1 video gunakan jenis Reels atau Story. Tambahkan slide lain untuk membuat Carousel campur.',
                            );

                            return;
                        }
                    }

                    $compatibility = app(ContentMediaCompatibility::class);
                    foreach ($uploadedFiles as $uploadedFile) {
                        $error = $compatibility->compatibilityError($slug, $uploadedFile);
                        if ($error !== null) {
                            $validator->errors()->add('media', $error);
                            break;
                        }
                    }

                    return;
                }

                // Tidak ada file baru & tidak ada perubahan jenis konten: file existing tetap valid.
                if ((int) $newContentTypeId === (int) $content->content_type_id) {
                    return;
                }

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
