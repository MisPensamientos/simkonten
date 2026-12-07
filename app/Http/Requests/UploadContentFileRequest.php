<?php

namespace App\Http\Requests;

use App\Services\ContentMediaCompatibility;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class UploadContentFileRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $content = $this->route('content');

        return $content !== null && $this->user() !== null && $this->user()->can('uploadFile', $content);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'file' => [
                'required',
                'file',
                'max:25600', // Maks 25 MB
                'mimes:jpg,jpeg,png,webp,gif,pdf,doc,docx,xls,xlsx,ppt,pptx,txt,zip,mp4,mov,avi,mp3,wav',
            ],
        ];
    }

    /**
     * Configure the validator instance.
     */
    public function after(): array
    {
        return [
            function ($validator): void {
                $content = $this->route('content');
                $uploadedFile = $this->file('file');

                if (! $content || ! $uploadedFile) {
                    return;
                }

                $error = app(ContentMediaCompatibility::class)
                    ->compatibilityError($content->contentType?->slug, $uploadedFile);

                if ($error !== null) {
                    $validator->errors()->add('file', $error);
                }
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
            'file.required' => 'File materi konten wajib dipilih.',
            'file.file' => 'Input yang diunggah harus berupa file yang valid.',
            'file.max' => 'Ukuran file tidak boleh melebihi 25 MB.',
            'file.mimes' => 'Format file tidak diizinkan. Format yang didukung: gambar (jpg, jpeg, png, webp, gif), dokumen (pdf, doc, docx, xls, xlsx, ppt, pptx, txt, zip), video (mp4, mov, avi), atau audio (mp3, wav).',
        ];
    }
}
