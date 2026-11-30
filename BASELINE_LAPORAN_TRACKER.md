# Baseline Laporan Akhir (Desember 2024) Implementation Tracker

Dokumen ini melacak eksekusi implementasi **Baseline Laporan Akhir Desember 2024 (H1 + H2 + H3)** berbasis Beads Issue Tracker.

---

## 📋 Claim Order & Issue Summary

| Order | Issue ID | Judul Issue | Status | Assignee |
| :---: | :---: | :--- | :---: | :---: |
| 1 | `evkin-ciq` | **T1: Backend Core Fixes & Guards (Formula, Reports, Job, DataProvider)** | `open` | - |
| 2 | `evkin-pn0` | **T2: Baseline Services, Requests & Controllers (H1 & H2)** | `open` (blocked by `evkin-ciq`) | - |
| 3 | `evkin-rc2` | **T3: Frontend Baseline 3-Tab UI & Table Display Fixes** | `open` (blocked by `evkin-pn0`) | - |
| 4 | `evkin-qg0` | **T4: Automated Testing & Quality Gates Verification** | `open` (blocked by `evkin-rc2`) | - |

---

## 🛠️ Rincian Tugas per Tahap

### 1. `evkin-ciq` — T1: Backend Core Fixes & Guards
- [ ] Fix regex pembagian nol di `app/Helpers/FormulaHelper.php` L82: `/\/\s*0+(?:\.0+)?(?![0-9.])/` agar tidak memblokir pembagian desimal valid seperti `/ 0.5`.
- [ ] Fix grouping `where(function ($q) ...)` di `app/Models/Transaksi/PerhitunganReports.php` L96–L109 agar filter search berlaku untuk tahun berjalan dan baseline tahun lalu.
- [ ] Fix filter `$report->year == $this->year` di `prepareArchivementData()` pada:
  - `app/Services/PerhitunganReport/Kepmendagri/PerhitunganReportDataProvider.php`
  - `app/Services/PerhitunganReport/Pupr/PerhitunganReportDataProvider.php`
  agar baris `2024-12` tidak menimpa capaian `2025-12`.
- [ ] Perkuat guard di `app/Jobs/HitungJob.php` L33–L50 agar skip kalkulasi jika `PerhitunganReports` baseline ada dan tahun target tidak memiliki transaksi aktif `is_baseline=false`.
- [ ] Update `app/Helpers/HitungPerhitunganReportsHelper.php`:
  - Implementasi deteksi token `*_Prev` yang tidak ditemukan di array input pembanding (`findMissingPrevKodes`).
  - Set `nilai = 0.0, nilai_indicator = 0, nilai_bobot = 0.0` jika `_Prev` missing untuk mencegah skor indikator palsu (`1` atau `5`).
  - Tambahkan guard di `TransaksiInputsController::store()` agar menolak overwrite jika periode berstatus `is_baseline = true`.

### 2. `evkin-pn0` — T2: Baseline Services, Requests & Controllers (H1 & H2)
- [ ] Buat service `app/Services/Baseline/BaselinePrevExtractor.php` untuk mem-parsing token `<kode>_Prev` dari `master_reports.formula` dan memetakan input yang dibutuhkan.
- [ ] Buat service `app/Services/Baseline/BaselineReportService.php` untuk menangani batch `upsert()` ke `perhitungan_reports` (`is_baseline = true`, `month = 12`) beserta penguncian `LockTransaksiInputs($year, 12)`.
- [ ] Buat FormRequest `app/Http/Requests/Master/BaselineReportRequest.php` dengan Sqid decoding `master_report_ids` di `prepareForValidation()`.
- [ ] Buat FormRequest `app/Http/Requests/Master/BaselinePrevRequest.php` dengan Sqid decoding `master_input_ids` di `prepareForValidation()`.
- [ ] Buat controller `app/Http/Controllers/Master/BaselineReportController.php` dengan aksi `store()` dan `destroy()`.
- [ ] Perbarui `app/Http/Controllers/Master/BaselineInputController.php`:
  - Update `index()` mengirim props `masterReports`, `baselineReports`, `prevInputs`, `missingPrevWarnings`, `hasLockedNextYear`.
  - Tambahkan method `storePrev()` untuk menyimpan nilai pembanding `_Prev` ke `transaksi_inputs` (`is_baseline = true, is_locked = true`) dan memicu `RecalcCascadeHelper::dispatchFrom($year + 1, 1)`.
  - Perbaiki `store()` dan `BaselineInputRequest` agar tidak memaksakan nilai kosong menjadi `0.0`.
- [ ] Registrasi routes baru di `routes/master.php` dalam middleware `['auth', 'role:'.config('master.allowed_roles')]`.
- [ ] Update `PerhitunganReportsResource` dan `PerhitunganReportsController::index` untuk mengirim flag `isBaseline` dan daftar `missingPrevWarnings`.

### 3. `evkin-rc2` — T3: Frontend Baseline 3-Tab UI & Table Display Fixes
- [ ] Perbaiki hook `resources/js/hooks/use-perhitungan-report.ts` L62 agar fallback ke `0` saat `reports` hanya berisi baseline tahun lalu (mencegah `-Infinity`).
- [ ] Perbaiki komponen tabel laporan:
  - `resources/js/components/reports/table/perhitungan_report/nilai_cells.tsx`: nilai `0` eksplisit tampil `0` (bukan `-`).
  - `resources/js/components/reports/table/perhitungan_report/nilai_tahun_lalu_cells.tsx`: dukungan rendering indikator `withRules`.
- [ ] Tambahkan menu link `Setup Baseline` di `resources/js/hooks/use-sidebar.tsx` pada grup `Data Master`.
- [ ] Tambahkan banner alert `missingPrevWarnings` di `resources/js/pages/report/perhitungan_reports/index.tsx` dengan link langsung ke tab `_Prev`.
- [ ] Refactor `resources/js/pages/master/baseline/index.tsx` menjadi 3 tab modular:
  - **Tab 1:** `BaselineReportsTab.tsx` (Injeksi Laporan Akhir Des 2024 per master report + preview indikator / dropdown rules).
  - **Tab 2:** `BaselinePrevTab.tsx` (Input Parameter Pembanding `_Prev` minimal).
  - **Tab 3:** `BaselineTransaksiTab.tsx` (Transaksi mentah & rekap tahunan penuh eksisting).

### 4. `evkin-qg0` — T4: Automated Testing & Quality Gates Verification
- [ ] Tulis Unit Test `tests/Unit/Services/BaselinePrevExtractorTest.php`.
- [ ] Tulis Unit Test `tests/Unit/Helpers/HitungPerhitunganReportsHelperBaselineTest.php`.
- [ ] Tulis Feature Test `tests/Feature/BaselineReportControllerTest.php`.
- [ ] Tulis Feature Test `tests/Feature/PerhitunganReportsBaselineIntegrationTest.php`.
- [ ] Jalankan dan pastikan lolos seluruh quality gates di container Sail:
  - `vendor/bin/sail artisan test --compact`
  - `vendor/bin/sail bin pint --dirty`
  - `vendor/bin/sail npm run lint`
  - `vendor/bin/sail npm run format:check`
  - `vendor/bin/sail npm run types`
  - `vendor/bin/sail npm run build`

---

## 📌 Catatan Protokol Eksekusi
- Jalankan claim issue terlebih dahulu (`bd update <id> --claim`) sebelum memulai tahap terkait.
- Setelah selesai per tahap, tutup issue dengan `bd close <id>`.
- Commit terpisah per masalah (atomic commits) dan pastikan `git push` berhasil.
