<?php

namespace App\Http\Controllers;

use App\Mail\AdminInvitationMail;
use App\Models\ActivityLog;
use App\Models\AdminInvitation;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class AdminInvitationController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', User::class);

        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
        ], [
            'email.required' => 'Alamat email calon admin wajib diisi.',
            'email.email' => 'Format alamat email tidak valid.',
            'email.unique' => 'Email tersebut sudah terdaftar di SIMKONTEN.',
        ]);

        $email = strtolower(trim($validated['email']));
        $plainToken = Str::random(64);
        $expiresAt = now()->addHours(24);

        $invitation = DB::transaction(function () use ($email, $plainToken, $expiresAt, $request): AdminInvitation {
            AdminInvitation::query()
                ->where('email', $email)
                ->whereNull('accepted_at')
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);

            $invitation = AdminInvitation::create([
                'email' => $email,
                'token_hash' => hash('sha256', $plainToken),
                'invited_by' => $request->user()->id,
                'expires_at' => $expiresAt,
            ]);

            ActivityLog::create([
                'user_id' => $request->user()->id,
                'activity' => 'INVITE_ADMIN',
                'description' => "Mengirim undangan akun admin ke {$email}",
                'created_at' => now(),
            ]);

            return $invitation;
        });

        $invitation->load('inviter');

        $acceptUrl = URL::temporarySignedRoute(
            'admin-invitations.accept',
            $expiresAt,
            [
                'invitation' => $invitation->id,
                'token' => $plainToken,
            ],
        );

        Mail::to($email)->send(new AdminInvitationMail($invitation, $acceptUrl));

        return back()->with('success', "Undangan admin berhasil dikirim ke {$email} (berlaku 24 jam).");
    }

    public function destroy(Request $request, AdminInvitation $invitation): RedirectResponse
    {
        Gate::authorize('create', User::class);

        if ($invitation->accepted_at !== null) {
            return back()->with('error', 'Undangan sudah diterima dan tidak dapat dibatalkan.');
        }

        if ($invitation->revoked_at === null) {
            $invitation->forceFill(['revoked_at' => now()])->save();

            ActivityLog::create([
                'user_id' => $request->user()->id,
                'activity' => 'REVOKE_ADMIN_INVITATION',
                'description' => "Membatalkan undangan akun admin untuk {$invitation->email}",
                'created_at' => now(),
            ]);
        }

        return back()->with('success', "Undangan admin untuk {$invitation->email} telah dibatalkan.");
    }

    public function showAccept(Request $request, AdminInvitation $invitation, string $token): View|RedirectResponse
    {
        if (! $this->isUsable($invitation, $token)) {
            return redirect()
                ->route('login')
                ->with('error', 'Tautan undangan admin tidak valid, sudah digunakan, atau telah kedaluwarsa.');
        }

        return view('auth.accept-admin-invitation', [
            'invitation' => $invitation->load('inviter'),
            'submitUrl' => $request->fullUrl(),
        ]);
    }

    public function accept(Request $request, AdminInvitation $invitation, string $token): RedirectResponse
    {
        if (! $this->isUsable($invitation, $token)) {
            return redirect()
                ->route('login')
                ->with('error', 'Tautan undangan admin tidak valid, sudah digunakan, atau telah kedaluwarsa.');
        }

        $request->merge([
            'username' => strtolower(trim((string) $request->input('username'))),
        ]);

        $validated = $request->validate([
            'username' => ['required', 'string', 'min:3', 'max:50', 'alpha_dash', 'unique:users,username'],
            'password' => ['required', 'string', 'confirmed', Password::min(8)],
        ], [
            'username.required' => 'Username wajib diisi.',
            'username.min' => 'Username minimal 3 karakter.',
            'username.max' => 'Username maksimal 50 karakter.',
            'username.alpha_dash' => 'Username hanya boleh berisi huruf, angka, garis bawah (_), atau tanda hubung (-).',
            'username.unique' => 'Username ini sudah digunakan.',
            'password.required' => 'Kata sandi wajib diisi.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak cocok.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
        ]);

        $user = DB::transaction(function () use ($invitation, $token, $validated): ?User {
            $locked = AdminInvitation::query()->lockForUpdate()->find($invitation->id);

            if (! $locked || ! $this->isUsable($locked, $token)) {
                return null;
            }

            $username = strtolower(trim($validated['username']));

            $user = User::create([
                'name' => $username,
                'username' => $username,
                'email' => $locked->email,
                'password' => Hash::make($validated['password']),
                'role' => User::ROLE_ADMIN,
                'is_active' => true,
                'email_verified_at' => now(),
            ]);

            $locked->forceFill(['accepted_at' => now()])->save();

            ActivityLog::create([
                'user_id' => $user->id,
                'activity' => 'ACCEPT_ADMIN_INVITATION',
                'description' => "Menerima undangan dan mengaktifkan akun admin: {$user->name} ({$user->email})",
                'created_at' => now(),
            ]);

            return $user;
        });

        if (! $user) {
            return redirect()
                ->route('login')
                ->with('error', 'Tautan undangan admin sudah tidak berlaku.');
        }

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()
            ->route('admin.dashboard')
            ->with('success', 'Akun administrator Anda berhasil diaktifkan. Selamat datang di SIMKONTEN.');
    }

    private function isUsable(AdminInvitation $invitation, string $token): bool
    {
        if (! $invitation->isPending()) {
            return false;
        }

        if (! $invitation->matchesToken($token)) {
            return false;
        }

        return ! User::query()->where('email', $invitation->email)->exists();
    }
}
