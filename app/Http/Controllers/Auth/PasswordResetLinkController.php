<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\PasswordResetMail;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;
use Throwable;

class PasswordResetLinkController extends Controller
{
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'identifier' => ['required', 'string', 'max:255'],
        ], [
            'identifier.required' => 'Username atau alamat email wajib diisi.',
        ]);

        $identifier = strtolower(trim($validated['identifier']));

        $user = User::query()
            ->whereRaw('LOWER(username) = ?', [$identifier])
            ->orWhereRaw('LOWER(email) = ?', [$identifier])
            ->first();

        if (! $user) {
            return back()
                ->withInput($request->only('identifier'))
                ->withErrors([
                    'identifier' => 'Akun dengan username atau email tersebut tidak ditemukan.',
                ]);
        }

        if (! $user->is_active) {
            return back()
                ->withInput($request->only('identifier'))
                ->withErrors([
                    'identifier' => 'Akun ini belum aktif. Hubungi administrator untuk aktivasi akun.',
                ]);
        }

        $token = Password::broker()->createToken($user);
        $resetUrl = url(route('password.reset', [
            'token' => $token,
            'email' => $user->email,
        ], false));

        $expireMinutes = (int) config('auth.passwords.users.expire', 60);

        try {
            Mail::to($user->email)->send(new PasswordResetMail($user, $resetUrl, $expireMinutes));
        } catch (Throwable $e) {
            Log::error('Gagal mengirim email atur ulang kata sandi.', [
                'user_id' => $user->id,
                'email' => $user->email,
                'error' => $e->getMessage(),
            ]);

            return back()
                ->withInput($request->only('identifier'))
                ->withErrors([
                    'identifier' => 'Gagal mengirim email atur ulang kata sandi. Periksa konfigurasi SMTP server.',
                ]);
        }

        ActivityLog::create([
            'user_id' => $user->id,
            'activity' => 'PASSWORD_RESET_REQUESTED',
            'description' => "Mengirim tautan atur ulang kata sandi ke {$user->email}",
            'created_at' => now(),
        ]);

        return back()->with(
            'status',
            'Tautan atur ulang kata sandi telah dikirim ke '.$this->maskEmail((string) $user->email).'.'
        );
    }

    private function maskEmail(string $email): string
    {
        if (! str_contains($email, '@')) {
            return $email;
        }

        [$local, $domain] = explode('@', $email, 2);
        $visible = mb_substr($local, 0, min(2, mb_strlen($local)));

        return $visible.'***@'.$domain;
    }
}
