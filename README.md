# SIMKONTEN

Sistem Informasi Manajemen Konten dan Publikasi Media Sosial berbasis web untuk mengelola produksi konten, tinjauan multiuser, penjadwalan WITA, publikasi multi-akun Instagram melalui Composio API, notifikasi otomatis, dan 5 laporan terstruktur.

## Stack Teknologi

- Backend: PHP 8.4, Laravel 13, Pest 5, Laravel Pint
- Frontend: Laravel Blade, Tailwind CSS 4, `ddfsn/blade-components`, Heroicons, Vite 8
- Publikasi & Notifikasi: Composio API (Instagram-only), Email, Web Push VAPID (`minishlink/web-push`)
- Zona Waktu: Penyimpanan UTC, tampilan WITA (`Asia/Makassar`) melalui `TimezoneService`

## Dokumentasi

Urutan baca wajib tersedia di [docs/README.md](docs/README.md):

1. `docs/README.md`
2. `docs/PRD.md`
3. `docs/architecture.md`
4. `docs/design.md`
5. `docs/workflow.md`
6. `docs/skill.md`
7. `docs/todo.md`

## Menjalankan Lokal

```powershell
composer install
npm install
php artisan key:generate
php artisan migrate --seed
npm run build
php artisan serve
```

Untuk pengujian dan format kode:

```powershell
php artisan test --compact
vendor/bin/pint --dirty --format agent
```
