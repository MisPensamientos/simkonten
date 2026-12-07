# Status Pekerjaan SIMKONTEN

Sumber kebenaran status migrasi 30 commit atomik (`C01` sampai `C30`).  
Keterangan: `[x]` selesai dengan bukti, `[ ]` belum dikerjakan.

## Fase 0: Inisialisasi dan Dokumentasi

- [x] `C01` Inisialisasi repositori dasar Laravel 13 (`chore(init)`)
- [x] `C02` Dokumentasi produk `README.md`, `docs/README.md`, `docs/PRD.md` (`docs(product)`)
- [x] `C03` Dokumentasi arsitektur 12 tabel dan desain Warm Terracotta (`docs(spec)`)
- [x] `C04` Dokumentasi alur kerja, kontrak agen, dan daftar todo (`docs(workflow)`)

## Fase 1: Fondasi UI, Konfigurasi, dan Skema Database

- [ ] `C05` Pasang `ddfsn/blade-components`, token Warm Terracotta, dan `config/services.php`
- [ ] `C06` Komponen dasar `<x-ui.*>` dan badge status
- [ ] `C07` Shell role-aware, floating pill sidebar di bawah header, dan `TimezoneService`
- [ ] `C08` Migrasi skema bersih 12 tabel inti
- [ ] `C09` 12 Model Eloquent, relasi, dan scope inti
- [ ] `C10` Factory dan seeder master data kanonik

## Fase 2: Autentikasi dan Pengguna

- [ ] `C11` Login, logout, dan middleware `role`
- [ ] `C12` CRUD pengguna dan `UserPolicy`

## Fase 3: Konten, Media, Rasio Aspek, dan Versi File

- [ ] `C13` `ContentPolicy`, validasi, dan CRUD dasar konten
- [ ] `C14` Komponen form rasio, daftar, dan detail konten
- [ ] `C15` Unggah media privat, versi file, dan signed URL
- [ ] `C16` Komponen kartu dan panggung pratinjau media

## Fase 4: Tinjauan Konten

- [ ] `C17` Antrean tinjauan, persetujuan, dan revisi multiuser

## Fase 5: Kalender, Penjadwalan, dan Otomasi

- [ ] `C18` Jadwal konten WITA dan kalender bulanan
- [ ] `C19` Otomasi pengingat dan command `simkonten:process-schedules`

## Fase 6: Integrasi Instagram (Composio) dan Publikasi

- [ ] `C20` Klien API Composio dan resolver identitas akun
- [ ] `C21` Manajemen multi-akun Instagram dan UI
- [ ] `C22` Layanan publikasi idempoten dan job antrean terjadwal
- [ ] `C23` UI publikasi manual dan pencatatan/sinkronisasi metrik

## Fase 7: Notifikasi dan Web Push

- [ ] `C24` Notifikasi database dan tampilan daftar
- [ ] `C25` Pengiriman notifikasi email
- [ ] `C26` Pasang `minishlink/web-push`, langganan VAPID, dan service worker

## Fase 8: 5 Laporan, Dashboard, dan Log Aktivitas

- [ ] `C27` Service, controller, dan 5 output laporan ramah cetak
- [ ] `C28` Dashboard admin dan workspace user
- [ ] `C29` Pencatatan dan filter log aktivitas

## Fase 9: Verifikasi Akhir

- [ ] `C30` Audit akhir seluruh test, Pint, Vite build, dan pembaruan `docs/todo.md`
