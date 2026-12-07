# Alur Kerja SIMKONTEN

Dokumen ini menetapkan tahapan migrasi dari nol, urutan 30 commit atomik, aturan verifikasi, dan aturan commit **SIMKONTEN**.

## 1. Tahap Migrasi dari Nol (9 Fase, 30 Commit Atomik)

| Fase | Commit | Fokus |
| --- | --- | --- |
| 0 | `C01`–`C04` | Inisialisasi repositori dan dokumentasi awal |
| 1 | `C05`–`C10` | UI Kit, tema Warm Terracotta, shell role-aware, 12 tabel bersih, model, factory, dan seeder |
| 2 | `C11`–`C12` | Autentikasi, middleware role, dan CRUD pengguna |
| 3 | `C13`–`C16` | Manajemen konten, rasio aspek, unggah media privat, versi file, dan pratinjau |
| 4 | `C17` | Antrean tinjauan konten multiuser |
| 5 | `C18`–`C19` | Kalender bulanan, jadwal WITA, dan otomasi `simkonten:process-schedules` |
| 6 | `C20`–`C23` | Klien Composio, multi-akun Instagram, publikasi idempoten, dan metrik |
| 7 | `C24`–`C26` | Notifikasi database, email, dan Web Push VAPID |
| 8 | `C27`–`C29` | 5 output laporan ramah cetak, dashboard role-aware, dan log aktivitas |
| 9 | `C30` | Verifikasi penuh, audit nol sisa nama lama, dan pembaruan `docs/todo.md` |

## 2. Gerbang Verifikasi Sebelum Commit

| Pemeriksaan | Perintah | Syarat Lulus |
| --- | --- | --- |
| Test backend | `php artisan test --compact` | 0 failed |
| Format PHP | `vendor/bin/pint --dirty --format agent` | 0 pelanggaran |
| Build aset UI | `npm run build` | Build sukses |

## 3. Aturan Commit

- Satu fitur atomik per commit dengan format `type(scope): subject` dalam bahasa Indonesia, maksimal 72 karakter, tanpa emoji.
- Jangan meng-commit `.env`, berkas SQLite lokal, atau kredensial API.
- Jangan menghapus test yang sudah lulus tanpa persetujuan Product Owner.
