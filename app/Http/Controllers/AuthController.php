<?php

namespace App\Http\Controllers;

use App\Http\Requests\RegisterUserRequest;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    private const MAX_LOGIN_ATTEMPTS = 5;

    private const LOGIN_DECAY_SECONDS = 60;

    /**
     * Menampilkan halaman login.
     */
    public function showLogin()
    {
        return view('auth.login');
    }

    /**
     * Menampilkan halaman registrasi mandiri untuk akun pengguna (perlu persetujuan admin).
     */
    public function showRegister()
    {
        return view('auth.register');
    }

    /**
     * Mendaftarkan pengguna baru dengan peran `user` dan status menunggu persetujuan admin.
     */
    public function register(RegisterUserRequest $request, NotificationService $notificationService)
    {
        $validated = $request->validated();
        $username = Str::lower(trim($validated['username']));

        $user = User::create([
            'name' => $username,
            'username' => $username,
            'email' => Str::lower(trim($validated['email'])),
            'password' => Hash::make($validated['password']),
            'role' => User::ROLE_USER,
            'is_active' => false,
        ]);

        ActivityLog::create([
            'user_id' => $user->id,
            'activity' => 'REGISTER_USER',
            'description' => "Pendaftaran akun baru menunggu persetujuan admin: {$user->name} ({$user->email})",
            'created_at' => now(),
        ]);

        // Kirim notifikasi email konfirmasi ke email pendaftar
        $notificationService->send(
            user: $user,
            title: 'Pendaftaran akun SIMKONTEN diterima',
            message: 'Pendaftaran akun Anda telah diterima dan sedang menunggu persetujuan aktivasi dari administrator. Kami akan mengirim notifikasi ke email ini setelah akun Anda diaktifkan.',
            type: 'user_registration_pending',
        );

        // Kirim notifikasi ke seluruh admin aktif agar segera meninjau aktivasi
        User::query()
            ->where('role', User::ROLE_ADMIN)
            ->where('is_active', true)
            ->get()
            ->each(function (User $admin) use ($notificationService, $user): void {
                $notificationService->send(
                    user: $admin,
                    title: 'Pendaftar pengguna baru menunggu aktivasi',
                    message: "{$user->name} ({$user->email}) mendaftar sebagai pengguna dan menunggu persetujuan aktivasi di menu Pengguna.",
                    type: 'user_registration_approval_needed',
                );
            });

        return redirect()
            ->route('login')
            ->with('status', 'Pendaftaran berhasil. Akun Anda sedang menunggu persetujuan aktivasi dari administrator. Notifikasi akan dikirim ke email Anda setelah disetujui.');
    }

    /**
     * Memproses login.
     */
    public function login(Request $request)
    {
        $credentials = $request->validate([
            'username' => [
                'required',
                'string',
            ],

            'password' => [
                'required',
                'string',
            ],
        ], [
            'username.required' => 'Username wajib diisi.',
            'password.required' => 'Kata sandi wajib diisi.',
        ]);

        $username = Str::lower(trim((string) $credentials['username']));
        $throttleKey = $this->throttleKey($request);

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_LOGIN_ATTEMPTS)) {
            event(new Lockout($request));

            throw ValidationException::withMessages([
                'username' => trans('auth.throttle', [
                    'seconds' => RateLimiter::availableIn($throttleKey),
                ]),
            ]);
        }

        // Deteksi akun yang kredensialnya benar namun masih menunggu persetujuan aktivasi admin
        $candidate = User::query()
            ->where('username', $username)
            ->first();

        if ($candidate && ! $candidate->is_active && Hash::check($credentials['password'], $candidate->password)) {
            RateLimiter::hit($throttleKey, self::LOGIN_DECAY_SECONDS);

            return back()
                ->withErrors([
                    'username' => 'Akun Anda belum aktif atau masih menunggu persetujuan aktivasi dari administrator.',
                ])
                ->onlyInput('username');
        }

        /*
         * Hanya user aktif yang boleh login.
         */
        $attemptCredentials = [
            'username' => $username,
            'password' => $credentials['password'],
            'is_active' => true,
        ];

        if (! Auth::attempt($attemptCredentials, $request->boolean('remember'))) {
            RateLimiter::hit($throttleKey, self::LOGIN_DECAY_SECONDS);

            return back()
                ->withErrors([
                    'username' => 'Username atau kata sandi tidak valid.',
                ])
                ->onlyInput('username');
        }

        RateLimiter::clear($throttleKey);

        /*
         * Mencegah session fixation.
         */
        $request->session()->regenerate();

        /*
         * Redirect ke dashboard bersama Admin atau Workspace Kreator.
         */
        return redirect()->route(request()->user()->isAdmin() ? 'admin.dashboard' : 'workspace.dashboard');
    }

    /**
     * Logout.
     */
    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    private function throttleKey(Request $request): string
    {
        return Str::transliterate(Str::lower(trim((string) $request->input('username'))).'|'.$request->ip());
    }
}
