# EVKIN Baseline System — Implementation Tracker

Tracker resmi implementasi sistem setup data awal & baseline EVKIN berdasarkan [blueprint-baseline-evkin.md](file:///home/dev/.gemini/antigravity/brain/57812612-b2b2-4050-a83c-dd466e03b7ad/blueprint-baseline-evkin.md).
Seluruh issue dikelola melalui **Beads (`bd`)** dan telah selesai diimplementasikan 100%.

---

## 🗺️ Dependency Graph & Execution Order

```mermaid
flowchart TD
    evkin-qap["[P0] evkin-qap<br/>Graceful fallback token _Prev<br/>(COMPLETED)"]
    evkin-n9e["[P1] evkin-n9e<br/>Migrasi kolom is_baseline (3 tabel)<br/>(COMPLETED)"]
    evkin-5sn["[P2] evkin-5sn<br/>Guard HitungJob & filter agregasi<br/>(COMPLETED)"]
    evkin-mm9["[P3] evkin-mm9<br/>Guard storeResults (kedua helper)<br/>(COMPLETED)"]
    evkin-afi["[P4] evkin-afi<br/>RecalcCascadeHelper & TransaksiInputsController<br/>(COMPLETED)"]
    evkin-dum["[P5] evkin-dum<br/>BaselineInputController & setup endpoint<br/>(COMPLETED)"]
    evkin-3kq["[P6] evkin-3kq<br/>Unit & Feature Tests (verifikasi penuh)<br/>(COMPLETED)"]

    evkin-n9e --> evkin-5sn
    evkin-n9e --> evkin-mm9
    evkin-5sn --> evkin-afi
    evkin-mm9 --> evkin-afi
    evkin-n9e --> evkin-dum
    evkin-mm9 --> evkin-dum
    evkin-qap --> evkin-3kq
    evkin-afi --> evkin-3kq
    evkin-dum --> evkin-3kq
```

---

## 📋 Checklist Pekerjaan & Status Implementasi

### 1. [x] Issue `evkin-qap` [P0] — Graceful Fallback Token `_Prev` pada Formula
- [x] **File Diubah:** [`app/Helpers/HitungPerhitunganReportsHelper.php`](file:///mnt/DATA/php/evkin/app/Helpers/HitungPerhitunganReportsHelper.php#L194-L211)
- [x] **Logika:** Ubah `replaceKode()` agar mengembalikan `'0'` saat token tidak ada / `$inputs` kosong. Konstanta numerik (seperti `100` atau `0.5`) dan operator matematika tetap dipertahankan. Mencegah `FormulaHelper` menggugurkan seluruh formula menjadi `0.0`.
- [x] **Verifikasi Unit Test:** [`tests/Unit/Helpers/HitungPerhitunganReportsHelperTest.php`](file:///mnt/DATA/php/evkin/tests/Unit/Helpers/HitungPerhitunganReportsHelperTest.php) (4 test assertions lulus).
- [x] **Status Beads:** `✓ closed`

### 2. [x] Issue `evkin-n9e` [P1] — Migrasi Kolom `is_baseline` & Model `$fillable`
- [x] **Migrasi Dibuat & Dijalankan:**
  - [x] [`database/migrations/2026_11_30_074619_add_is_baseline_to_rekap_input_tahunans_table.php`](file:///mnt/DATA/php/evkin/database/migrations/2026_11_30_074619_add_is_baseline_to_rekap_input_tahunans_table.php)
  - [x] [`database/migrations/2026_11_30_074623_add_is_baseline_to_perhitungan_reports_table.php`](file:///mnt/DATA/php/evkin/database/migrations/2026_11_30_074623_add_is_baseline_to_perhitungan_reports_table.php)
  - [x] [`database/migrations/2026_11_30_074628_add_is_baseline_to_transaksi_inputs_table.php`](file:///mnt/DATA/php/evkin/database/migrations/2026_11_30_074628_add_is_baseline_to_transaksi_inputs_table.php) (menambahkan index komposit `['year', 'month', 'is_baseline']`).
- [x] **Model Diperbarui:**
  - [x] [`app/Models/Transaksi/TransaksiInputs.php`](file:///mnt/DATA/php/evkin/app/Models/Transaksi/TransaksiInputs.php#L25) (tambah `'is_baseline'` ke `$fillable` dan `casts()`).
  - [x] [`app/Models/Transaksi/RekapInputTahunans.php`](file:///mnt/DATA/php/evkin/app/Models/Transaksi/RekapInputTahunans.php#L28) (tambah `'is_baseline'` ke `$fillable` dan `casts()`).
  - [x] [`app/Models/Transaksi/PerhitunganReports.php`](file:///mnt/DATA/php/evkin/app/Models/Transaksi/PerhitunganReports.php#L36) (tambah `'is_baseline'` ke `$fillable` dan `casts()`).
- [x] **Status Beads:** `✓ closed`

### 3. [x] Issue `evkin-5sn` [P2] — Guard `HitungJob` & Filter Agregasi Tahunan
- [x] **File Diubah:**
  - [x] [`app/Jobs/HitungJob.php`](file:///mnt/DATA/php/evkin/app/Jobs/HitungJob.php#L32-L41) — Memeriksa apakah tahun merupakan baseline (`RekapInputTahunans::where('year', $this->year)->where('is_baseline', true)->exists()`). Jika ya, eksekusi kalkulasi dilewati dan dicatat ke log info.
  - [x] [`app/Helpers/HitungInputTahunanHelper.php`](file:///mnt/DATA/php/evkin/app/Helpers/HitungInputTahunanHelper.php#L26-L30) — Menambahkan filter `where('is_baseline', false)` pada query `TransaksiInputs` agar transaksi Desember $T-1$ yang berstatus baseline tidak merusak agregasi tahunan $T-1$.
- [x] **Status Beads:** `✓ closed`

### 4. [x] Issue `evkin-mm9` [P2] — Guard `storeResults()` pada Kedua Helper
- [x] **File Diubah:**
  - [x] [`app/Helpers/HitungInputTahunanHelper.php`](file:///mnt/DATA/php/evkin/app/Helpers/HitungInputTahunanHelper.php#L95-L125) — Memfilter keluar record yang berstatus `is_baseline = true` sebelum mengeksekusi `upsert()`.
  - [x] [`app/Helpers/HitungPerhitunganReportsHelper.php`](file:///mnt/DATA/php/evkin/app/Helpers/HitungPerhitunganReportsHelper.php#L218-L248) — Memfilter keluar report yang berstatus `is_baseline = true` sebelum `upsert()`.
- [x] **Proteksi Kolom:** Memastikan kolom `'is_baseline'` tidak pernah masuk ke parameter update columns (argumen ke-3 `upsert()`).
- [x] **Status Beads:** `✓ closed`

### 5. [x] Issue `evkin-afi` [P2] — Forward Cascade Recalculation
- [x] **File Baru:** [`app/Helpers/RecalcCascadeHelper.php`](file:///mnt/DATA/php/evkin/app/Helpers/RecalcCascadeHelper.php) (~75 LOC).
  - [x] `dispatchFrom(int $year, int $startMonth)`: mendispatch `HitungJob` berurutan dari bulan $M$ sampai batas bulan aktif terakhir yang belum dikunci.
  - [x] Forward boundary check: menghormati batas lock periode (`LockTransaksiInputs`).
  - [x] Cross-year cascade: jika bulan Desember dihitung ulang dan Januari tahun berikutnya aktif serta tidak dikunci, otomatis memicu cascade pada tahun berikutnya.
- [x] **Integrasi:** [`app/Http/Controllers/Transaksi/TransaksiInputsController.php`](file:///mnt/DATA/php/evkin/app/Http/Controllers/Transaksi/TransaksiInputsController.php#L97) (menggantikan single job dispatch).
- [x] **Verifikasi Unit Test:** [`tests/Unit/Helpers/RecalcCascadeHelperTest.php`](file:///mnt/DATA/php/evkin/tests/Unit/Helpers/RecalcCascadeHelperTest.php) (3 assertions lulus).
- [x] **Status Beads:** `✓ closed`

### 6. [x] Issue `evkin-dum` [P3] — Endpoint dan Form UI Setup Baseline
- [x] **Backend Controller:** [`app/Http/Controllers/Master/BaselineInputController.php`](file:///mnt/DATA/php/evkin/app/Http/Controllers/Master/BaselineInputController.php) (147 LOC, role admin only).
  - [x] `index()`: Menyajikan data master inputs, nilai baseline Desember $T-1$, nilai rekap $T-1$, dan status lock.
  - [x] `store()`: Menyimpan transaksi Desember $T-1$ (`is_baseline=true`, `is_locked=true`) dan Rekap Tahunan $T-1$ (`is_baseline=true`) secara atomik dalam `DB::transaction()`.
  - [x] Immutability Guard: Memblokir perubahan baseline jika tahun $T+1$ sudah memiliki transaksi aktif non-baseline.
- [x] **FormRequest:** [`app/Http/Requests/Master/BaselineInputRequest.php`](file:///mnt/DATA/php/evkin/app/Http/Requests/Master/BaselineInputRequest.php) (Sqid decoding otomatis).
- [x] **Role Middleware Fix:** [`app/Helpers/RoleHelper.php`](file:///mnt/DATA/php/evkin/app/Helpers/RoleHelper.php#L15-L39) diperbaiki agar mendukung parsing role comma-separated (`'1,4'`).
- [x] **Routing:** [`routes/master.php`](file:///mnt/DATA/php/evkin/routes/master.php#L81-L84) (`GET /master/baseline`, `POST /master/baseline`).
- [x] **Frontend Page:** [`resources/js/pages/master/baseline/index.tsx`](file:///mnt/DATA/php/evkin/resources/js/pages/master/baseline/index.tsx) (React 19, Tailwind CSS v4, Alert badge, form handling via `useForm`).
- [x] **Status Beads:** `✓ closed`

### 7. [x] Issue `evkin-3kq` [P1] — Unit dan Feature Tests Komprehensif
- [x] [`tests/Unit/Helpers/HitungPerhitunganReportsHelperTest.php`](file:///mnt/DATA/php/evkin/tests/Unit/Helpers/HitungPerhitunganReportsHelperTest.php) (4 tests / 4 assertions)
- [x] [`tests/Unit/Helpers/RecalcCascadeHelperTest.php`](file:///mnt/DATA/php/evkin/tests/Unit/Helpers/RecalcCascadeHelperTest.php) (3 tests / 3 assertions)
- [x] [`tests/Feature/BaselineSystemTest.php`](file:///mnt/DATA/php/evkin/tests/Feature/BaselineSystemTest.php) (6 tests / 18 assertions)
- [x] **Status Beads:** `✓ closed`

---

## 📊 Matriks Status Beads Issue (`bd stats`)

| ID Issue | Prioritas | Tipe | Judul | Dependensi | Status Akhir |
| :---: | :---: | :---: | :--- | :---: | :---: |
| `evkin-qap` | **P0** | `bug` | Graceful fallback token `_Prev` pada `replaceKode` | *None* | `✓ closed` |
| `evkin-n9e` | **P1** | `task` | Migrasi kolom `is_baseline` di 3 tabel & Model `$fillable` | *None* | `✓ closed` |
| `evkin-5sn` | **P2** | `task` | Guard `HitungJob` & filter agregasi `HitungInputTahunanHelper` | `evkin-n9e` | `✓ closed` |
| `evkin-mm9` | **P2** | `task` | Guard `storeResults` pada kedua Helper agar tidak menimpa baseline | `evkin-n9e` | `✓ closed` |
| `evkin-afi` | **P2** | `feature` | Implementasi `RecalcCascadeHelper` & integrasi `TransaksiInputsController` | `evkin-5sn`, `evkin-mm9` | `✓ closed` |
| `evkin-dum` | **P3** | `feature` | Endpoint dan Form `BaselineInputController` untuk setup data awal | `evkin-n9e`, `evkin-mm9` | `✓ closed` |
| `evkin-3kq` | **P1** | `task` | Unit dan Feature Tests untuk sistem baseline & recalculation | `evkin-qap`, `evkin-afi`, `evkin-dum` | `✓ closed` |

---

## 🔍 Hasil Quality Gates
- **PHPUnit Suite:** `13 passed (25 assertions)` dalam `2.20s`
- **Laravel Pint:** `17 files passed` (0 syntax / style issues)
- **Vite Bundler:** `✓ built in 12.63s` (kompilasi React 19 + Tailwind v4 sukses tanpa error)
- **Beads Issue Database:** `Total 7 | Closed 7 (100%) | Open 0`
