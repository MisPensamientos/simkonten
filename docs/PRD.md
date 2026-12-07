# PRD SIMKONTEN

Dokumen ini menjelaskan produk, pengguna, alur, cakupan, dan aturan bisnis **SIMKONTEN**. Keputusan teknis ada di `architecture.md` dan keputusan tampilan ada di `design.md`.

## 1. Ringkasan Produk

SIMKONTEN adalah sistem internal untuk mengelola produksi konten media sosial, tinjauan multiuser, penjadwalan publikasi WITA, publikasi multi-akun Instagram melalui Composio API, notifikasi otomatis, serta 5 output laporan terstruktur.

Fitur utama:

- pengelolaan konten (`caption`, `hashtags`, `aspect_ratio`) dan file media privat berversi,
- alur tinjauan multiuser (`DRAFT`, `SUBMITTED`, `REVISION`, `APPROVED`, `PUBLISHED`),
- kalender dan penjadwalan publikasi berbasis WITA dengan deteksi terlambat dinamis,
- publikasi manual dan terjadwal multi-akun **Instagram** melalui Composio API,
- pencatatan dan sinkronisasi metrik performa Instagram,
- notifikasi dalam aplikasi, email, dan Web Push VAPID,
- 5 output laporan ramah cetak (`@media print`) dan jejak log aktivitas.

Seluruh layar berada di balik proses masuk. Tidak ada situs publik dan tidak ada pendaftaran mandiri.

## 2. Pengguna dan Peran

| Peran | Keterangan |
| --- | --- |
| `admin` | Meninjau konten, memutuskan `APPROVED` atau `REVISION`, menjadwalkan, menerbitkan ke Instagram, mengelola akun Instagram, metrik, 5 laporan, pengguna, dan log aktivitas |
| `user` | Membuat, mengunggah media, mengubah konten miliknya saat `DRAFT`/`REVISION`, mengirim tinjauan, serta melihat jadwal dan notifikasi miliknya |
| Sistem | Menjalankan command pengingat jadwal (`simkonten:process-schedules`) dan publikasi terjadwal (`publishing:process-scheduled`) |

Aturan isolasi peran:

- Hanya ada dua role: `admin` dan `user`. Tidak ada unit kerja, PIC, atau collaborator.
- `contents.created_by` mencatat pemilik konten dan menjadi batas visibilitas role `user`.
- Role `user` ditolak (HTTP 403) pada rute tinjauan, penjadwalan admin, akun Instagram, publikasi, metrik, laporan, pengguna, dan log aktivitas.

## 3. Spesifikasi 5 Form Input dan 5 Output Laporan

### 5 Form Input

1. **Form Input Data Konten**: judul, jenis konten kanonik, rasio aspek (`4/5`, `1/1`, `9/16`), deskripsi, caption, hashtag (dinormalisasi otomatis menjadi `#tag` unik), dan status.
2. **Form Input Media Konten**: unggah media langsung saat buat konten atau halaman file konten, validasi format/ukuran, penyimpanan privat, dan riwayat versi file.
3. **Form Input Jadwal Konten**: penjadwalan tanggal dan jam WITA (disimpan UTC) khusus admin untuk konten `APPROVED`, tercatat pada riwayat tabel `schedules`.
4. **Form Input Data Publikasi**: pemilihan akun Instagram tujuan, status publikasi (`draft`, `pending`, `published`, `failed`), serta tautan publikasi (opsional bila belum terbit).
5. **Form Input Metrik Publikasi**: pencatatan manual `views`, `likes`, `comments`, `shares`, dan waktu rekam, ditambah sinkronisasi otomatis dari Composio API (`INSTAGRAM_GET_IG_MEDIA_INSIGHTS`).

### 5 Output Laporan (Khusus Admin, Ramah Cetak)

1. **Laporan Informasi Konten** (`/admin/reports/contents`): ringkasan judul, jenis, rasio, hashtag, pemilik, dan status konten.
2. **Laporan Media Konten** (`/admin/reports/media`): daftar berkas media privat, versi, tipe MIME, ukuran, dan waktu unggah WITA.
3. **Laporan Informasi Jadwal** (`/admin/reports/schedules`): perbandingan jadwal rencana vs realisasi terbit (`Tepat waktu`, `Terlambat`, `Belum terbit`, `Tanpa jadwal`).
4. **Laporan Riwayat Publikasi** (`/admin/reports/publications`): daftar percobaan dan hasil publikasi per akun Instagram.
5. **Laporan Performa Konten** (`/admin/reports/performance`): agregasi dan rincian views, likes, comments, shares beserta tombol segarkan metrik Instagram.

## 4. Aturan Status, Tipe Konten, dan Rasio Aspek

Status konten kanonik:

| Status | Arti | Perubahan Berikutnya |
| --- | --- | --- |
| `DRAFT` | Konten baru dibuat dan masih dapat diubah pemilik | Menjadi `SUBMITTED` |
| `SUBMITTED` | Menunggu tinjauan admin, isi terkunci | Menjadi `REVISION` atau `APPROVED` |
| `REVISION` | Admin meminta perbaikan dengan catatan wajib | Menjadi `SUBMITTED` setelah diperbaiki |
| `APPROVED` | Disetujui admin, siap dijadwalkan dan diterbitkan | Menjadi `PUBLISHED` setelah terbit |
| `PUBLISHED` | Sudah terbit, final, tidak dapat diubah atau dihapus | Final |

Tipe konten kanonik dan aturan rasio:

| Tipe | Media | Rasio Aspek yang Diizinkan |
| --- | --- | --- |
| `single_image` | Satu gambar | `4/5` (default) atau `1/1` |
| `carousel` | Beberapa gambar berurutan | `4/5` (default) atau `1/1` |
| `reels` | Satu video vertikal | `9/16` (wajib) |
| `story` | Satu gambar atau video vertikal | `9/16` (wajib) |

Aturan tambahan:

- Kondisi terlambat bukan status, melainkan dihitung dinamis dari `scheduled_at < now()` selama status bukan `PUBLISHED`.
- Platform aktif dikunci hanya pada `instagram`.
- Unduhan dan pengiriman media ke Instagram memakai URL bertanda tangan sementara (`media.temporary-signed`).
