# Panduan Desain SIMKONTEN

Dokumen ini menetapkan identitas visual, palet token WCAG AA, tipografi, shell navigasi, komponen, empat keadaan data, dan aturan cetak **SIMKONTEN**.

## 1. Arah Visual: Warm Linen & Terracotta Editorial

- **Bahasa Antarmuka**: Bahasa Indonesia sederhana, langsung, tanpa jargon pemasaran AI dan tanpa em dash.
- **Palet Warna (Terverifikasi WCAG AA >= 4.5:1)**:
  - Kanvas: `--color-canvas-100: #faf6f1`, `--color-canvas-50: #fdfbf8`, `--color-canvas-200: #f3eae0`
  - Permukaan: `--color-surface: #ffffff`, garis `--color-line-100: #e9dfd4`, `--color-line-200: #ddd0c2`
  - Teks: `--color-navy-900: #2d241e` (14.12:1), `--color-soft-500: #66584d` (6.36:1 di kanvas), `--color-soft-600: #5c4d42` (6.69:1 di sidebar)
  - Aksen Terracotta: `--color-primary-700: #9e6547` (tombol utama dengan `#fffbf7`, 4.63:1), `--color-primary-800: #865339` (tautan/aksen teks, 6.34:1)
  - Status: Sage (`#466343` / `#f2f6f1`), Sand Gold (`#8f682e` / `#fcf8ef`), Dusty Coral Rose (`#963a32` / `#fdf3f2`)
  - Kapsul Sidebar: gradasi `#f6efe7` -> `#f2e8dc` -> `#eae0d3`, teks `#3b2e26` (10.81:1)

## 2. Tipografi dan Hierarki

- **Judul Halaman (`h1`, `.font-heading`)**: `Lora` serif untuk karakter editorial.
- **Antarmuka, Tabel, Angka**: `Outfit` sans-serif dengan `tabular-nums` pada seluruh metrik dan tanggal.
- **Label**: Sentence case tenang tanpa uppercase tracking ekstrem.

## 3. Shell Navigasi dan Layout Dua Role

- **Header penuh atas**: identitas `SM SIMKONTEN.`, tombol utama `Buat Konten`, profil pengguna, dan tombol `Menu` berlabel pada layar mobile (`< lg`).
- **Floating Pill Sidebar di bawah header**: kapsul `rounded-[28px]` dengan cutout kanan `.sidebar-pill-active` yang menyatu ke kanvas `#faf6f1`.
- **Menu role-aware**:
  - `admin`: Dashboard, Tinjauan, Konten, Akun Instagram, Laporan, Kalender, Notifikasi, Pengguna, Log Aktivitas.
  - `user`: Dashboard, Konten Saya, Jadwal, Notifikasi.

## 4. Komponen, Radius, dan Aksesibilitas

- Seluruh kontrol memakai komponen `<x-ui.*>` (`ddfsn/blade-components`) dan ikon Heroicons (`aria-hidden="true"` pada ikon dekoratif).
- Skala radius berjenjang: `rounded-md` (tag/hashtag), `rounded-lg` (tombol/input/tab), `rounded-2xl` (kartu/panel), `rounded-full` (kapsul aktif, avatar, status badge).
- Elevasi selektif: kartu dan tabel rata dengan border hangat; shadow hanya untuk kapsul sidebar dan modal dialog.
- Wajib menyediakan 4 keadaan data (terisi, kosong, memuat, galat), skip-link keyboard, fokus `:focus-visible`, `cursor: pointer` pada kontrol aktif, tap target minimal 44px di mobile, serta dukungan `@media print` pada 5 halaman laporan.
