<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\TimezoneService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ManageAdminAccountCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'admin:manage
        {action? : Aksi CRUD akun admin (list, create, update, toggle, delete)}
        {--id= : ID akun admin}
        {--email= : Email akun admin (untuk pencarian, create, atau update saat --id dipakai)}
        {--new-email= : Email baru saat mengubah akun admin}
        {--name= : Nama lengkap akun admin}
        {--password= : Kata sandi baru (minimal 8 karakter)}
        {--status= : Status akun saat create/update/toggle (active|inactive)}
        {--inactive : Buat akun admin baru dalam status nonaktif}
        {--force : Lewati konfirmasi interaktif saat menghapus akun}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Command prompt interaktif dan CLI untuk CRUD akun administrator SIMKONTEN.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $action = $this->argument('action');

        if ($action === null || trim((string) $action) === '') {
            return $this->runInteractiveMenu();
        }

        return $this->dispatchAction(strtolower(trim((string) $action)));
    }

    /**
     * Menjalankan menu prompt interaktif berulang sampai pengguna keluar.
     */
    private function runInteractiveMenu(): int
    {
        $this->info('=== Pengelolaan Akun Admin SIMKONTEN ===');

        while (true) {
            $choice = $this->choice(
                'Pilih aksi pengelolaan akun admin',
                [
                    'list' => 'Daftar akun admin',
                    'create' => 'Buat akun admin baru',
                    'update' => 'Ubah akun admin',
                    'toggle' => 'Aktifkan / Nonaktifkan akun admin',
                    'delete' => 'Hapus akun admin',
                    'exit' => 'Keluar',
                ],
                'list'
            );

            if ($choice === 'exit') {
                $this->line('Selesai mengelola akun admin.');

                return self::SUCCESS;
            }

            $this->dispatchAction((string) $choice, interactiveLoop: true);
            $this->newLine();
        }
    }

    /**
     * Mengarahkan eksekusi ke handler aksi CRUD yang sesuai.
     */
    private function dispatchAction(string $action, bool $interactiveLoop = false): int
    {
        return match ($action) {
            'list' => $this->handleList(),
            'create' => $this->handleCreate($interactiveLoop),
            'update' => $this->handleUpdate($interactiveLoop),
            'toggle' => $this->handleToggle($interactiveLoop),
            'delete' => $this->handleDelete($interactiveLoop),
            default => $this->handleUnknownAction($action),
        };
    }

    private function handleUnknownAction(string $action): int
    {
        $this->error("Aksi '{$action}' tidak dikenali. Gunakan salah satu: list, create, update, toggle, delete.");

        return self::INVALID;
    }

    /**
     * Menampilkan seluruh akun dengan role admin.
     */
    private function handleList(): int
    {
        $admins = User::query()
            ->where('role', User::ROLE_ADMIN)
            ->withCount([
                'createdContents',
                'contentFiles',
                'schedules',
                'activityLogs',
                'notifications',
                'instagramAccounts',
            ])
            ->orderBy('id')
            ->get();

        if ($admins->isEmpty()) {
            $this->warn('Belum ada akun admin yang terdaftar.');

            return self::SUCCESS;
        }

        $rows = $admins->map(function (User $admin): array {
            $relatedTotal = (int) $admin->created_contents_count
                + (int) $admin->content_files_count
                + (int) $admin->schedules_count
                + (int) $admin->activity_logs_count
                + (int) $admin->notifications_count
                + (int) $admin->instagram_accounts_count;

            return [
                $admin->id,
                $admin->name,
                $admin->email,
                $admin->is_active ? 'Aktif' : 'Nonaktif',
                $relatedTotal,
                TimezoneService::formatHumanWita($admin->created_at) ?? '-',
            ];
        })->all();

        $this->table(['ID', 'Nama', 'Email', 'Status', 'Relasi Data', 'Dibuat (WITA)'], $rows);
        $this->line("Total akun admin: {$admins->count()} (Aktif: {$admins->where('is_active', true)->count()})");

        return self::SUCCESS;
    }

    /**
     * Membuat akun admin baru.
     */
    private function handleCreate(bool $interactiveLoop = false): int
    {
        $name = ! $interactiveLoop ? $this->option('name') : null;
        $email = ! $interactiveLoop ? $this->option('email') : null;
        $password = ! $interactiveLoop ? $this->option('password') : null;
        $statusOption = ! $interactiveLoop ? $this->option('status') : null;
        $inactiveFlag = ! $interactiveLoop && (bool) $this->option('inactive');

        if ($name === null || trim((string) $name) === '') {
            $name = (string) $this->ask('Nama lengkap admin');
        }

        if ($email === null || trim((string) $email) === '') {
            $email = (string) $this->ask('Email admin');
        }

        if ($password === null || (string) $password === '') {
            $password = (string) $this->secret('Kata sandi (minimal 8 karakter)');
            $confirmation = (string) $this->secret('Konfirmasi kata sandi');

            if ($password !== $confirmation) {
                $this->error('Konfirmasi kata sandi tidak cocok.');

                return self::FAILURE;
            }
        }

        $isActive = true;
        if ($inactiveFlag) {
            $isActive = false;
        } elseif ($statusOption !== null && trim((string) $statusOption) !== '') {
            $parsedStatus = $this->parseStatusOption((string) $statusOption);
            if ($parsedStatus === null) {
                $this->error("Nilai --status tidak valid ('{$statusOption}'). Gunakan 'active' atau 'inactive'.");

                return self::INVALID;
            }
            $isActive = $parsedStatus;
        } elseif ($interactiveLoop) {
            $isActive = $this->confirm('Aktifkan akun admin ini sekarang?', true);
        }

        $data = [
            'name' => trim((string) $name),
            'email' => strtolower(trim((string) $email)),
            'password' => (string) $password,
        ];

        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email:rfc', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $admin = User::query()->create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
            'role' => User::ROLE_ADMIN,
            'is_active' => $isActive,
        ]);

        if ($isActive) {
            $admin->forceFill(['email_verified_at' => now()])->save();
        }

        $statusLabel = $admin->is_active ? 'Aktif' : 'Nonaktif';
        $this->info("Akun admin berhasil dibuat: #{$admin->id} {$admin->name} ({$admin->email}) [{$statusLabel}].");

        return self::SUCCESS;
    }

    /**
     * Memperbarui data akun admin yang sudah ada.
     */
    private function handleUpdate(bool $interactiveLoop = false): int
    {
        $admin = $this->resolveTargetAdmin($interactiveLoop);
        if ($admin === null) {
            return self::FAILURE;
        }

        $hasIdOption = ! $interactiveLoop && $this->option('id') !== null && trim((string) $this->option('id')) !== '';
        $nameOption = ! $interactiveLoop ? $this->option('name') : null;
        $newEmailOption = ! $interactiveLoop ? $this->option('new-email') : null;
        if ($newEmailOption === null && $hasIdOption) {
            $newEmailOption = $this->option('email');
        }
        $passwordOption = ! $interactiveLoop ? $this->option('password') : null;
        $statusOption = ! $interactiveLoop ? $this->option('status') : null;

        $hasDirectUpdates = ($nameOption !== null && trim((string) $nameOption) !== '')
            || ($newEmailOption !== null && trim((string) $newEmailOption) !== '')
            || ($passwordOption !== null && (string) $passwordOption !== '')
            || ($statusOption !== null && trim((string) $statusOption) !== '');

        $name = $admin->name;
        $email = $admin->email;
        $password = null;
        $isActive = (bool) $admin->is_active;

        if ($hasDirectUpdates) {
            if ($nameOption !== null && trim((string) $nameOption) !== '') {
                $name = trim((string) $nameOption);
            }
            if ($newEmailOption !== null && trim((string) $newEmailOption) !== '') {
                $email = strtolower(trim((string) $newEmailOption));
            }
            if ($passwordOption !== null && (string) $passwordOption !== '') {
                $password = (string) $passwordOption;
            }
            if ($statusOption !== null && trim((string) $statusOption) !== '') {
                $parsedStatus = $this->parseStatusOption((string) $statusOption);
                if ($parsedStatus === null) {
                    $this->error("Nilai --status tidak valid ('{$statusOption}'). Gunakan 'active' atau 'inactive'.");

                    return self::INVALID;
                }
                $isActive = $parsedStatus;
            }
        } else {
            $name = trim((string) $this->ask('Nama lengkap admin', $admin->name));
            $email = strtolower(trim((string) $this->ask('Email admin', $admin->email)));

            if ($this->confirm('Ubah kata sandi akun admin ini?', false)) {
                $password = (string) $this->secret('Kata sandi baru (minimal 8 karakter)');
                $confirmation = (string) $this->secret('Konfirmasi kata sandi baru');

                if ($password !== $confirmation) {
                    $this->error('Konfirmasi kata sandi tidak cocok.');

                    return self::FAILURE;
                }
            }

            $statusChoice = $this->choice(
                'Status akun admin',
                ['active' => 'Aktif', 'inactive' => 'Nonaktif'],
                $admin->is_active ? 'active' : 'inactive'
            );
            $isActive = $statusChoice === 'active';
        }

        if ($admin->is_active && ! $isActive && $this->activeAdminCount() <= 1) {
            $this->error('Tidak dapat menonaktifkan satu-satunya akun admin yang masih aktif.');

            return self::FAILURE;
        }

        $data = [
            'name' => $name,
            'email' => $email,
        ];
        $rules = [
            'name' => ['required', 'string', 'max:100'],
            'email' => [
                'required',
                'string',
                'email:rfc',
                'max:255',
                Rule::unique('users', 'email')->ignore($admin->id),
            ],
        ];

        if ($password !== null) {
            $data['password'] = $password;
            $rules['password'] = ['required', 'string', 'min:8'];
        }

        $validator = Validator::make($data, $rules);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $payload = [
            'name' => $data['name'],
            'email' => $data['email'],
            'is_active' => $isActive,
        ];

        if ($password !== null) {
            $payload['password'] = $password;
        }

        $admin->update($payload);

        if ($isActive && $admin->email_verified_at === null) {
            $admin->forceFill(['email_verified_at' => now()])->save();
        }

        $statusLabel = $admin->is_active ? 'Aktif' : 'Nonaktif';
        $this->info("Akun admin #{$admin->id} ({$admin->email}) berhasil diperbarui [{$statusLabel}].");

        return self::SUCCESS;
    }

    /**
     * Mengaktifkan atau menonaktifkan akun admin.
     */
    private function handleToggle(bool $interactiveLoop = false): int
    {
        $admin = $this->resolveTargetAdmin($interactiveLoop);
        if ($admin === null) {
            return self::FAILURE;
        }

        $statusOption = ! $interactiveLoop ? $this->option('status') : null;
        if ($statusOption !== null && trim((string) $statusOption) !== '') {
            $targetStatus = $this->parseStatusOption((string) $statusOption);
            if ($targetStatus === null) {
                $this->error("Nilai --status tidak valid ('{$statusOption}'). Gunakan 'active' atau 'inactive'.");

                return self::INVALID;
            }
        } else {
            $targetStatus = ! (bool) $admin->is_active;
        }

        if ($admin->is_active && ! $targetStatus && $this->activeAdminCount() <= 1) {
            $this->error('Tidak dapat menonaktifkan satu-satunya akun admin yang masih aktif.');

            return self::FAILURE;
        }

        $admin->forceFill([
            'is_active' => $targetStatus,
            'email_verified_at' => $targetStatus ? ($admin->email_verified_at ?? now()) : $admin->email_verified_at,
        ])->save();

        $statusLabel = $targetStatus ? 'Aktif' : 'Nonaktif';
        $this->info("Status akun admin #{$admin->id} ({$admin->email}) diubah menjadi {$statusLabel}.");

        return self::SUCCESS;
    }

    /**
     * Menghapus akun admin secara permanen dengan proteksi integritas data.
     */
    private function handleDelete(bool $interactiveLoop = false): int
    {
        $admin = $this->resolveTargetAdmin($interactiveLoop);
        if ($admin === null) {
            return self::FAILURE;
        }

        if ($admin->is_active && $this->activeAdminCount() <= 1) {
            $this->error('Tidak dapat menghapus satu-satunya akun admin yang masih aktif.');

            return self::FAILURE;
        }

        $hasRelatedRecords = $admin->createdContents()->exists()
            || $admin->contentFiles()->exists()
            || $admin->schedules()->exists()
            || $admin->activityLogs()->exists()
            || $admin->notifications()->exists()
            || $admin->instagramAccounts()->exists();

        if ($hasRelatedRecords) {
            $this->error("Akun admin '{$admin->name}' ({$admin->email}) tidak dapat dihapus karena masih memiliki riwayat data/aktivitas terkait.");
            $this->line("Gunakan: php artisan admin:manage toggle --id={$admin->id} --status=inactive untuk menonaktifkan akun ini.");

            return self::FAILURE;
        }

        $force = ! $interactiveLoop && (bool) $this->option('force');
        if (! $force) {
            $confirmed = $this->confirm(
                "Hapus permanen akun admin #{$admin->id} '{$admin->name}' ({$admin->email})?",
                false
            );

            if (! $confirmed) {
                $this->warn('Penghapusan akun admin dibatalkan.');

                return self::SUCCESS;
            }
        }

        $deletedLabel = "#{$admin->id} {$admin->name} ({$admin->email})";
        $admin->delete();

        $this->info("Akun admin {$deletedLabel} berhasil dihapus permanen.");

        return self::SUCCESS;
    }

    /**
     * Mencari akun admin target dari --id, --email, atau pilihan interaktif.
     */
    private function resolveTargetAdmin(bool $interactiveLoop = false): ?User
    {
        $idOption = ! $interactiveLoop ? $this->option('id') : null;
        $emailOption = ! $interactiveLoop ? $this->option('email') : null;

        if ($idOption !== null && trim((string) $idOption) !== '') {
            $user = User::query()->find((int) $idOption);

            return $this->ensureAdminUser($user, "ID {$idOption}");
        }

        if ($emailOption !== null && trim((string) $emailOption) !== '') {
            $normalizedEmail = strtolower(trim((string) $emailOption));
            $user = User::query()->where('email', $normalizedEmail)->first();

            return $this->ensureAdminUser($user, $normalizedEmail);
        }

        $admins = User::query()
            ->where('role', User::ROLE_ADMIN)
            ->orderBy('id')
            ->get();

        if ($admins->isEmpty()) {
            $this->error('Belum ada akun admin yang tersedia.');

            return null;
        }

        $choices = [];
        foreach ($admins as $admin) {
            $statusLabel = $admin->is_active ? 'Aktif' : 'Nonaktif';
            $choices[(string) $admin->id] = "#{$admin->id} {$admin->name} <{$admin->email}> [{$statusLabel}]";
        }

        $selectedId = $this->choice('Pilih akun admin', $choices);

        return $admins->firstWhere('id', (int) $selectedId);
    }

    /**
     * Memastikan user ditemukan dan benar-benar memiliki role admin.
     */
    private function ensureAdminUser(?User $user, string $identifier): ?User
    {
        if ($user === null) {
            $this->error("Akun admin dengan referensi '{$identifier}' tidak ditemukan.");

            return null;
        }

        if (! $user->isAdmin()) {
            $this->error("Akun '{$user->email}' bukan akun admin (role: {$user->role}). Command ini hanya untuk akun admin.");

            return null;
        }

        return $user;
    }

    private function activeAdminCount(): int
    {
        return User::query()
            ->where('role', User::ROLE_ADMIN)
            ->where('is_active', true)
            ->count();
    }

    private function parseStatusOption(string $value): ?bool
    {
        return match (strtolower(trim($value))) {
            'active', 'aktif', '1', 'true' => true,
            'inactive', 'nonaktif', '0', 'false' => false,
            default => null,
        };
    }
}
