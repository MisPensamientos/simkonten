# Kontrak Kerja Agen SIMKONTEN

Dokumen ini menjadi kontrak kerja teknis untuk setiap perubahan kode di repositori **SIMKONTEN**.

## 1. Stack yang Diizinkan dan Dilarang

- **Wajib**: PHP 8.4, Laravel 13, Blade, Tailwind CSS 4, `ddfsn/blade-components` (`<x-ui.*>`), Heroicons, Pest 5, Laravel Pint, Vite 8.
- **Dilarang**: React, Vue, Inertia, Livewire, shadcn, Phosphor, atau warna mentah di luar token `resources/css/app.css`.

## 2. Aturan Domain Inti

- Dua role (`admin`, `user`) dengan penegakan di middleware, Policy, FormRequest, dan query scope.
- Lima status konten kanonik (`DRAFT`, `SUBMITTED`, `REVISION`, `APPROVED`, `PUBLISHED`).
- Empat tipe konten kanonik (`single_image`, `carousel`, `reels`, `story`) dengan validasi rasio aspek (`4/5`, `1/1`, `9/16`).
- Platform publikasi dikunci hanya ke **Instagram** (`Platform::instagramOnly()`).
- Semua waktu disimpan UTC di database dan ditampilkan WITA (`Asia/Makassar`) via `TimezoneService`.

## 3. Standar TDD dan Verifikasi

- Tulis test Pest 5 untuk setiap perilaku baru dan pastikan test gagal sebelum implementasi, lalu lulus setelah implementasi.
- Selalu jalankan `php artisan test --compact`, `vendor/bin/pint --dirty --format agent`, dan `npm run build` sebelum menyatakan tugas selesai.
- Pastikan tidak ada sisa nama lama di kode, command, email, atau tampilan.
