# Dokumentasi SIMKONTEN

Folder ini memuat dokumentasi resmi **SIMKONTEN** yang disusun sebelum kode aplikasi dimigrasi dari nol. Seluruh implementasi mengikuti dokumen di folder ini.

## Daftar Dokumen

| Berkas | Isi | Boleh diubah oleh |
| --- | --- | --- |
| `PRD.md` | Produk, dua role, alur tinjauan, 5 status, 4 tipe konten kanonik, 5 form input, 5 laporan, media, penjadwalan, publikasi Instagram-only, dan notifikasi | Product Owner |
| `architecture.md` | Stack, dua role, policy, 12 tabel inti bersih, layanan, job, command, rute, zona waktu, keamanan, dan variabel lingkungan | Agen Pelaksana setelah putusan sesuai |
| `design.md` | Tema Warm Linen & Terracotta Editorial, floating pill sidebar, bahasa Indonesia sederhana, token warna WCAG AA, tipografi, komponen, dan cetak laporan | Agen Pelaksana setelah putusan sesuai |
| `workflow.md` | Peran, tahap kerja, urutan 30 commit atomik, audit, aturan dokumen, commit, dan lingkungan pengembangan | Product Owner |
| `skill.md` | Batas kerja agen, alat, TDD Pest 5, standar frontend dan backend, larangan, dan definisi selesai | Product Owner |
| `todo.md` | Sumber kebenaran status pekerjaan dan checklist 9 fase | Agen Pelaksana setelah putusan sesuai |
| `README.md` | Indeks dokumen dan urutan baca | Product Owner |

## Urutan Baca Wajib

1. `AGENTS.md` di root repo.
2. `docs/README.md`.
3. `docs/PRD.md`.
4. `docs/architecture.md`.
5. `docs/design.md`.
6. `docs/workflow.md`.
7. `docs/todo.md`.

`docs/skill.md` dibaca sebelum menulis kode dan menjadi kontrak kerja agen.

## Aturan Singkat

- Frontend hanya Laravel Blade, Tailwind CSS 4, `ddfsn/blade-components` (`<x-ui.*>`), dan Heroicons.
- Backend Laravel 13, PHP 8.4, Pest 5, dan Laravel Pint.
- Platform publikasi dikunci hanya untuk **Instagram** melalui Composio API.
- Semua waktu disimpan UTC dan ditampilkan WITA melalui `TimezoneService`.
- Jangan membaca, menyalin, atau meng-commit `.env` dan rahasia apa pun.
