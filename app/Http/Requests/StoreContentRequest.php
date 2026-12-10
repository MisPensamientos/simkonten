<?php

namespace App\Http\Requests;

use App\Models\Content;
use App\Models\ContentType;
use App\Services\ContentMediaCompatibility;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

class StoreContentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null && $this->user()->can('create', Content::class);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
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
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function ($validator): void {
                $contentTypeId = $this->input('content_type_id');
                if (! $contentTypeId) {
                    return;
                }

                $slug = ContentType::whereKey($contentTypeId)->value('slug');
                $allowedRatios = Content::allowedAspectRatiosForType($slug);
                $ratio = $this->input('aspect_ratio');

                if ($ratio !== null && $ratio !== '' && ! in_array($ratio, $allowedRatios, true)) {
                    $validator->errors()->add(
                        'aspect_ratio',
                        'Rasio aspek yang dipilih tidak sesuai dengan jenis konten ini.',
                    );
                }

                $files = $this->file('media', []);
                if (! is_array($files) || $files === []) {
                    if ($this->input('submit_action') === 'submit') {
                        $validator->errors()->add(
                            'media',
                            'Unggah minimal satu berkas media untuk langsung mengirim tinjauan.',
                        );
                    }

                    return;
                }

                if ($slug !== 'carousel' && count($files) > 1) {
                    $validator->errors()->add(
                        'media',
                        'Jenis konten ini hanya menerima satu berkas media.',
                    );

                    return;
                }

                if ($slug === 'carousel' && count($files) === 1) {
                    $singleFile = $files[0] ?? null;
                    if ($singleFile instanceof UploadedFile) {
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
                }

                $compatibility = app(ContentMediaCompatibility::class);
                foreach ($files as $uploadedFile) {
                    if (! $uploadedFile instanceof UploadedFile) {
                        continue;
                    }

                    $error = $compatibility->compatibilityError($slug, $uploadedFile);
                    if ($error !== null) {
                        $validator->errors()->add('media', $error);
                        break;
                    }
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'content_type_id.required' => 'Jenis konten wajib dipilih.',
            'content_type_id.exists' => 'Jenis konten yang dipilih tidak valid atau sudah nonaktif.',
            'aspect_ratio.in' => 'Rasio aspek yang dipilih tidak valid.',
            'title.required' => 'Judul konten wajib diisi.',
            'title.max' => 'Judul konten maksimal 255 karakter.',
            'scheduled_at.prohibited' => 'Penjadwalan tayang hanya dapat diatur oleh administrator.',
            'media.max' => 'Maksimal 5 file media yang dapat diunggah sekaligus.',
            'media.*.max' => 'Ukuran setiap file media maksimal 50 MB.',
        ];
    }
}
