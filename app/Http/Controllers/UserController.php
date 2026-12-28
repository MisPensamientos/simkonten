<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateUserRequest;
use App\Models\ActivityLog;
use App\Models\AdminInvitation;
use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;

class UserController extends Controller
{
    /**
     * Menampilkan daftar pengguna dengan filter, pencarian, dan paginasi.
     */
    public function index(Request $request)
    {
        Gate::authorize('viewAny', User::class);

        $query = User::query();

        // Pencarian berdasarkan username, nama, atau email
        if ($request->filled('search')) {
            $search = trim($request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('username', 'like', "%{$search}%")
                    ->orWhere('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        // Filter status aktif
        if ($request->filled('is_active')) {
            $query->where('is_active', (bool) $request->input('is_active'));
        }

        $users = $query->latest('id')->paginate(10)->withQueryString();

        $totalUsers = User::count();
        $totalAdmin = User::where('role', User::ROLE_ADMIN)->count();
        $activeUsers = User::where('is_active', true)->count();
        $inactiveUsers = User::where('is_active', false)->count();
        $pendingInvitations = AdminInvitation::query()
            ->with('inviter')
            ->whereNull('accepted_at')
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->latest('id')
            ->get();

        return view('admin.users.index', compact(
            'users',
            'totalUsers',
            'totalAdmin',
            'activeUsers',
            'inactiveUsers',
            'pendingInvitations'
        ));
    }

    /**
     * Menyetujui dan mengaktifkan akun pengguna yang mendaftar mandiri, lalu mengirim notifikasi email.
     */
    public function approve(Request $request, User $user, NotificationService $notificationService)
    {
        Gate::authorize('update', $user);

        if ($user->is_active) {
            return back()->with('success', "Akun '{$user->name}' sudah berstatus aktif.");
        }

        $user->forceFill([
            'is_active' => true,
            'email_verified_at' => $user->email_verified_at ?? now(),
        ])->save();

        ActivityLog::create([
            'user_id' => $request->user()->id,
            'activity' => 'APPROVE_USER',
            'description' => "Menyetujui dan mengaktifkan akun pengguna: {$user->name} ({$user->email})",
            'created_at' => now(),
        ]);

        $notificationService->send(
            user: $user,
            title: 'Akun SIMKONTEN Anda telah diaktifkan',
            message: 'Selamat! Administrator telah menyetujui pendaftaran Anda. Anda sekarang dapat masuk ke SIMKONTEN menggunakan email dan kata sandi yang didaftarkan.',
            type: 'user_account_approved',
        );

        return back()->with('success', "Akun '{$user->name}' telah disetujui dan notifikasi aktivasi dikirim ke {$user->email}.");
    }

    /**
     * Menonaktifkan akun pengguna.
     */
    public function deactivate(Request $request, User $user)
    {
        Gate::authorize('update', $user);

        if ((int) $request->user()->id === (int) $user->id) {
            return back()->with('error', 'Anda tidak dapat menonaktifkan akun Anda sendiri.');
        }

        $user->forceFill(['is_active' => false])->save();

        ActivityLog::create([
            'user_id' => $request->user()->id,
            'activity' => 'DEACTIVATE_USER',
            'description' => "Menonaktifkan akun pengguna: {$user->name} ({$user->email})",
            'created_at' => now(),
        ]);

        return back()->with('success', "Akun '{$user->name}' telah dinonaktifkan.");
    }

    /**
     * Menampilkan detail profil pengguna.
     */
    public function show(User $user)
    {
        Gate::authorize('view', $user);

        $user->loadCount(['createdContents', 'contentFiles', 'schedules', 'notifications', 'activityLogs']);

        return view('admin.users.show', compact('user'));
    }

    /**
     * Menampilkan form edit pengguna.
     */
    public function edit(User $user)
    {
        Gate::authorize('update', $user);

        return view('admin.users.edit', compact('user'));
    }

    /**
     * Memperbarui data pengguna.
     */
    public function update(UpdateUserRequest $request, User $user)
    {
        Gate::authorize('update', $user);

        $validated = $request->validated();

        if (! empty($validated['password'])) {
            $validated['password'] = Hash::make($validated['password']);
        } else {
            unset($validated['password']);
        }

        $user->update($validated);

        ActivityLog::create([
            'user_id' => $request->user()->id,
            'activity' => 'UPDATE_USER',
            'description' => "Memperbarui data pengguna: {$user->name}",
            'created_at' => now(),
        ]);

        return redirect()
            ->route('admin.users.index')
            ->with('success', "Data pengguna '{$user->name}' berhasil diperbarui.");
    }

    /**
     * Menghapus pengguna.
     */
    public function destroy(Request $request, User $user)
    {
        Gate::authorize('delete', $user);

        if ((int) $request->user()->id === (int) $user->id) {
            return back()->with('error', 'Anda tidak dapat menghapus akun Anda sendiri.');
        }

        $hasRelatedRecords = $user->createdContents()->exists()
            || $user->contentFiles()->exists()
            || $user->schedules()->exists()
            || $user->activityLogs()->exists()
            || $user->notifications()->exists();

        if ($hasRelatedRecords) {
            return back()->with('error', "Pengguna '{$user->name}' tidak dapat dihapus karena memiliki riwayat data/aktivitas terkait. Silakan nonaktifkan akun pengguna melalui menu edit jika tidak lagi aktif.");
        }

        $userName = $user->name;
        $user->delete();

        ActivityLog::create([
            'user_id' => $request->user()->id,
            'activity' => 'DELETE_USER',
            'description' => "Menghapus pengguna: {$userName}",
            'created_at' => now(),
        ]);

        return redirect()
            ->route('admin.users.index')
            ->with('success', "Pengguna '{$userName}' berhasil dihapus.");
    }
}
