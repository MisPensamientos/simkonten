<?php

namespace App\Http\Requests;

use App\Models\InstagramAccount;
use App\Services\TimezoneService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RescheduleContentRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        $content = $this->route('content');

        return $content !== null && $this->user() !== null && $this->user()->can('reschedule', $content);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $content = $this->route('content');
        $isFirstSchedule = $content !== null && $content->scheduled_at === null;

        return [
            'new_scheduled_at' => [
                'required',
                'date',
            ],
            'reason' => $isFirstSchedule
                ? ['nullable', 'string', 'max:1000']
                : ['required', 'string', 'min:5', 'max:1000'],
            'instagram_account_id' => [
                'nullable',
                'integer',
                Rule::exists('instagram_accounts', 'id')->where(function ($query): void {
                    $query->where('status', InstagramAccount::STATUS_CONNECTED)
                        ->whereNull('superseded_at');
                }),
            ],
        ];
    }

    /**
     * Configure the validator instance.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $content = $this->route('content');
            $newScheduledAt = $this->input('new_scheduled_at');

            if ($content && $newScheduledAt) {
                try {
                    // Input datetime-local dianggap WITA (Asia/Makassar).
                    $newDate = TimezoneService::toUtcFromWita($newScheduledAt);

                    // Validasi user-facing: jadwal baru harus di masa mendatang (WITA).
                    if ($newDate && $newDate->lessThanOrEqualTo(now())) {
                        $validator->errors()->add(
                            'new_scheduled_at',
                            'Jadwal publikasi baru harus berada di masa mendatang.'
                        );
                    }

                    // Validasi: new_scheduled_at tidak boleh sama dengan scheduled_at saat ini
                    if ($content->scheduled_at && $newDate && $content->scheduled_at->equalTo($newDate)) {
                        $validator->errors()->add(
                            'new_scheduled_at',
                            'Jadwal baru tidak boleh sama persis dengan jadwal yang sedang aktif.'
                        );
                    }
                } catch (\Exception $e) {
                    // Penanganan parsing gagal ditangani oleh rule 'date'
                }
            }
        });
    }

    /**
     * Custom validation messages.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'new_scheduled_at.required' => 'Jadwal publikasi baru wajib ditentukan.',
            'new_scheduled_at.date' => 'Format jadwal publikasi baru tidak valid.',
            'new_scheduled_at.after' => 'Jadwal publikasi baru harus berada di masa mendatang.',
            'reason.required' => 'Alasan penjadwalan ulang (reschedule) wajib diisi.',
            'reason.min' => 'Alasan penjadwalan ulang minimal 5 karakter.',
            'reason.max' => 'Alasan penjadwalan ulang maksimal 1000 karakter.',
        ];
    }
}
