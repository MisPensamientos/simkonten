<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StorePushSubscriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'endpoint' => ['required', 'string', 'max:4096', 'url'],
            'keys' => ['required', 'array'],
            'keys.p256dh' => ['required', 'string', 'max:512', 'regex:/^[A-Za-z0-9_-]+={0,2}$/'],
            'keys.auth' => ['required', 'string', 'max:512', 'regex:/^[A-Za-z0-9_-]+={0,2}$/'],
            'content_encoding' => ['nullable', 'string', 'in:aes128gcm,aesgcm'],
        ];
    }

    public function after(): array
    {
        return [function ($validator): void {
            if ($this->filled('endpoint') && parse_url($this->input('endpoint'), PHP_URL_SCHEME) !== 'https') {
                $validator->errors()->add('endpoint', 'Endpoint Web Push harus menggunakan HTTPS.');
            }
        }];
    }
}
