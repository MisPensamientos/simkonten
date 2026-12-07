<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Models\ActivityLog;
use App\Models\User;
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

        // Pencarian berdasarkan nama atau email
        if ($request->filled('search')) {
            $search = trim($request->input('search'));
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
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

        return view('admin.users.index', compact(
            'users',
            'totalUsers',
            'totalAdmin',
            'activeUsers',
            'inactiveUsers'
        ));
    }

    /**
     * Menampilkan form tambah pengguna.
     */
    public function create()
    {
        Gate::authorize('create', User::class);

        return view('admin.users.create');
    }

    /**
     * Menyimpan pengguna baru.
     */
    public function store(StoreUserRequest $request)
    {
        Gate::authorize('create', User::class);

        $validated = $request->validated();
        $validated['password'] = Hash::make($validated['password']);
        $user = User::create($validated);

        ActivityLog::create([
            'user_id' => $request->user()->id,
            'activity' => 'CREATE_USER',
            'description' => "Menambahkan pengguna baru: {$user->name} ({$user->email})",
            'created_at' => now(),
        ]);

        return redirect()
            ->route('admin.users.index')
            ->with('success', "Pengguna '{$user->name}' berhasil ditambahkan.");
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
